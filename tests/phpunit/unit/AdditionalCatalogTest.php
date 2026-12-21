<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MediaWiki\Extension\BookPlus\BookLookup;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Provider\KakaoBooksProvider;
use MediaWiki\Extension\BookPlus\Provider\OpenBDProvider;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

/**
 * @covers \MediaWiki\Extension\BookPlus\Provider\KakaoBooksProvider
 * @covers \MediaWiki\Extension\BookPlus\Provider\OpenBDProvider
 * @covers \MediaWiki\Extension\BookPlus\CatalogClient
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 */
final class AdditionalCatalogTest extends TestCase {
	private array $history = [];

	private function client( array ...$responses ): CatalogClient {
		$queue = array_map( static fn ( $data ) => new Response( 200, [], json_encode( $data ) ), $responses );
		$stack = HandlerStack::create( new MockHandler( $queue ) );
		$stack->push( Middleware::history( $this->history ) );
		return new CatalogClient( new Client( [ 'handler' => $stack ] ) );
	}

	public function testKakaoSendsKeyOnlyInHeaderAndMatchesEdition(): void {
		$isbn = '9788996991342';
		$client = $this->client( [ 'documents' => [
			[ 'isbn' => '9784101010014', 'title' => 'Wrong' ],
			[
				'isbn' => '8996991341 9788996991342',
				'title' => '미움받을 용기',
				'authors' => [ 'A', 'B' ],
				'datetime' => '2014-11-17T00:00:00.000+09:00',
				'contents' => '<b>Test</b>',
				'thumbnail' => 'https://search1.kakaocdn.net/thumb/x',
				'url' => 'https://search.daum.net.evil.test/',
			],
		] ], [ 'documents' => [] ] );
		$book = ( new KakaoBooksProvider( $client, 'test-key' ) )->findBook( $isbn );
		$this->assertSame( '미움받을 용기', $book->title );
		$this->assertSame( 'A, B', $book->authors );
		$this->assertSame( '2014-11-17', $book->published );
		$this->assertSame( 'Test', $book->description );
		$this->assertSame( 'https://search1.kakaocdn.net/thumb/x', $book->coverUrl );
		$this->assertSame( "https://search.daum.net/search?w=book&q=$isbn", $book->sourceUrl );
		$request = $this->history[0]['request'];
		$this->assertSame( 'KakaoAK test-key', $request->getHeaderLine( 'Authorization' ) );
		$this->assertSame(
			"https://dapi.kakao.com/v3/search/book?target=isbn&query=$isbn",
			(string)$request->getUri()
		);
		$this->assertFalse( $this->history[0]['options']['allow_redirects'] );
		$this->assertNull( ( new OpenBDProvider( $client ) )->findBook( $isbn ) );
		$this->assertFalse( $this->history[1]['request']->hasHeader( 'Authorization' ) );
	}

	public function testOpenBDMatchesOnlyTheRequestedEdition(): void {
		$isbn = '9784101010014';
		$client = $this->client( [ null ], [ [ 'summary' => [ 'isbn' => '9788996991342', 'title' => 'Wrong' ] ] ],
			[ [
				'summary' => [
					'isbn' => $isbn, 'title' => '吾輩は猫である', 'pubdate' => '200306',
					'cover' => 'https://evil.test/cover',
				],
				'onix' => [ 'CollateralDetail' => [ 'TextContent' => [
					[ 'TextType' => '03', 'Text' => '<p>Example</p>' ],
				] ] ],
			] ]
		);
		$provider = new OpenBDProvider( $client );
		$this->assertNull( $provider->findBook( $isbn ) );
		$this->assertNull( $provider->findBook( $isbn ) );
		$book = $provider->findBook( $isbn );
		$this->assertSame( '吾輩は猫である', $book->title );
		$this->assertSame( '2003-06', $book->published );
		$this->assertSame( 'Example', $book->description );
		$this->assertSame( '', $book->coverUrl );
		$this->assertSame( "https://api.openbd.jp/v1/get?isbn=$isbn", (string)$this->history[0]['request']->getUri() );
	}

	public function testRejectsOversizedResponsesWithoutReadingTheBody(): void {
		$body = $this->createMock( StreamInterface::class );
		$body->expects( $this->never() )->method( 'read' );
		$body->expects( $this->once() )->method( 'close' );
		$response = new Response( 200, [ 'Content-Length' => '524289' ], $body );
		$handler = HandlerStack::create( new MockHandler( [ $response ] ) );
		$client = new CatalogClient( new Client( [ 'handler' => $handler ] ) );
		$this->expectException( ProviderUnavailable::class );
		$client->getJson( 'https://example.test/books', [] );
	}

	public function testDeadlineStopsFurtherLookupsAndLimitsRequestTime(): void {
		$provider = $this->createMock( BookProvider::class );
		$provider->expects( $this->never() )->method( 'findBook' );
		$this->assertNull( ( new BookLookup( [ $provider ] ) )->findBook( '9784101010014', 0 ) );
		$client = $this->client( [ null ] );
		$client->setDeadline( hrtime( true ) + 500_000_000 );
		$endpoint = 'https://example.test/books';
		$this->assertSame( [ null ], $client->getJson( $endpoint, [] ) );
		$this->assertLessThanOrEqual( 0.5, $this->history[0]['options']['timeout'] );
		$client->setDeadline( 0 );
		$this->expectExceptionCode( ProviderUnavailable::BUDGET_EXHAUSTED );
		$this->expectException( ProviderUnavailable::class );
		$client->getJson( $endpoint, [] );
	}
}
