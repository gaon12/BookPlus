<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookLookup;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Provider\NationalLibraryOfKoreaProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\Book
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 * @covers \MediaWiki\Extension\BookPlus\Isbn
 * @covers \MediaWiki\Extension\BookPlus\CatalogClient
 * @covers \MediaWiki\Extension\BookPlus\Provider\NationalLibraryOfKoreaProvider
 * @covers \MediaWiki\Extension\BookPlus\ProviderUnavailable
 */
final class NationalLibraryOfKoreaProviderTest extends TestCase {
	private const ISBN = '9791195866786';

	public function testUsesKoreanIsbnAndDisplaysTheExactEdition(): void {
		$history = [];
		$provider = $this->providerWithResponse( [
			'PAGE_NO' => '1',
			'TOTAL_COUNT' => '2',
			'docs' => [
				[ 'EA_ISBN' => '9788901044002', 'TITLE' => 'A different edition' ],
				[
					'EA_ISBN' => self::ISBN,
					'TITLE' => '안녕하세요, 오늘의 동네서점',
					'AUTHOR' => '동네서점',
					'PUBLISHER' => '동네서점',
					'PUBLISH_PREDATE' => '20200623',
					'PAGE' => '176',
					'BOOK_INTRODUCTION' => '<p>동네서점을 소개합니다.</p>',
					'TITLE_URL' => 'http://www.nl.go.kr/seoji/cover.jpg',
				],
			],
		], $history );
		$book = $provider->findBook( self::ISBN );

		$this->assertInstanceOf( Book::class, $book );
		$this->assertSame( '안녕하세요, 오늘의 동네서점', $book->title );
		$this->assertSame( '동네서점', $book->authors );
		$this->assertSame( '동네서점', $book->publisher );
		$this->assertSame( '2020-06-23', $book->published );
		$this->assertSame( 'bookplus-expected-publication', $book->publishedMessage );
		$this->assertSame( '176', $book->pages );
		$this->assertSame( '동네서점을 소개합니다.', $book->description );
		$this->assertSame( 'https://www.nl.go.kr/seoji/cover.jpg', $book->coverUrl );
		$this->assertStringEndsWith( 'schM=intgr_detail_view_isbn&isbn=' . self::ISBN, $book->sourceUrl );
		$uri = $history[0]['request']->getUri();
		$this->assertSame( 'https://www.nl.go.kr/seoji/SearchApi.do', $uri->getScheme() . '://' .
			$uri->getHost() . $uri->getPath() );
		parse_str( $uri->getQuery(), $query );
		$this->assertSame( self::ISBN, $query['isbn'] );
		$this->assertSame( 'test-key', $query['cert_key'] );
		$this->assertSame( 'json', $query['result_style'] );
	}

	public function testAlsoQueriesForeignRegistrationGroups(): void {
		$history = [];
		$provider = $this->providerWithResponse( [ 'TOTAL_COUNT' => '0', 'docs' => [] ], $history );

		$this->assertNull( $provider->findBook( '9780980200447' ) );
		$this->assertStringContainsString( 'isbn=9780980200447', $history[0]['request']->getUri()->getQuery() );
		$this->assertCount( 1, $history );
	}

	public function testErrorResponseFallsThroughToWorldwideLookup(): void {
		$history = [];
		$provider = $this->providerWithResponse( [ 'RESULT' => 'ERROR', 'ERR_CODE' => '011' ], $history );
		$next = $this->createMock( BookProvider::class );
		$expected = new Book( 'Fallback edition', 'bookplus-source-openlibrary', 'https://openlibrary.org/' );
		$next->expects( $this->once() )->method( 'findBook' )->with( self::ISBN )->willReturn( $expected );

		$this->assertSame( $expected, ( new BookLookup( [ $provider, $next ] ) )->findBook( self::ISBN ) );
	}

	private function providerWithResponse( array $payload, array &$history ): NationalLibraryOfKoreaProvider {
		$stack = HandlerStack::create( new MockHandler( [ new Response( 200, [], json_encode( $payload ) ) ] ) );
		$stack->push( Middleware::history( $history ) );
		$client = new CatalogClient( new Client( [ 'handler' => $stack ] ) );
		return new NationalLibraryOfKoreaProvider( $client, 'test-key' );
	}
}
