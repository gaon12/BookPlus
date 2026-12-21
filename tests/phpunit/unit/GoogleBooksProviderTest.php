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
use MediaWiki\Extension\BookPlus\Provider\GoogleBooksProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\Book
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 * @covers \MediaWiki\Extension\BookPlus\Isbn
 * @covers \MediaWiki\Extension\BookPlus\CatalogClient
 * @covers \MediaWiki\Extension\BookPlus\Provider\GoogleBooksProvider
 */
final class GoogleBooksProviderTest extends TestCase {
	private const ISBN = '9780980200447';

	public function testReturnsTheMatchingEditionAndUsesTheGoogleApiKey(): void {
		$history = [];
		$client = $this->clientWithResults( [
			[
				'id' => 'other',
				'volumeInfo' => [
					'title' => 'Other book',
					'industryIdentifiers' => [ [ 'type' => 'ISBN_13', 'identifier' => '9780804429573' ] ],
				],
			],
			[
				'id' => '4LQU1YwhY6kC',
				'volumeInfo' => [
					'title' => 'Slow reading',
					'authors' => [ 'John Miedema' ],
					'publishedDate' => '2009',
					'industryIdentifiers' => [ [ 'type' => 'ISBN_10', 'identifier' => '098020044X' ] ],
					'description' => '<p>Read &amp; reflect.</p><p>Take your time.</p>',
					'imageLinks' => [
						'thumbnail' => 'https://invalid.example/cover.jpg',
						'large' => 'https://invalid.example/large.jpg',
					],
				],
			],
		], $history );
		$provider = new GoogleBooksProvider( $client, 'test-key' );
		$book = $provider->findBook( self::ISBN );

		$this->assertInstanceOf( Book::class, $book );
		$this->assertSame( 'Slow reading', $book->title );
		$this->assertSame( 'John Miedema', $book->authors );
		$this->assertSame( '2009', $book->published );
		$this->assertSame( 'Read & reflect. Take your time.', $book->description );
		$this->assertSame( '', $book->coverUrl );
		$this->assertSame( '', $book->largeCoverUrl );
		$this->assertSame( 'https://books.google.com/books?id=4LQU1YwhY6kC', $book->sourceUrl );
		$this->assertSame( 'bookplus-attribution-googlebooks', $book->attributionMessage );
		$uri = $history[0]['request']->getUri();
		$this->assertSame( 'www.googleapis.com', $uri->getHost() );
		parse_str( $uri->getQuery(), $query );
		$this->assertSame( 'isbn:' . self::ISBN, $query['q'] );
		$this->assertSame( 'test-key', $query['key'] );
	}

	public function testRecordWithoutMatchingIsbnFallsThrough(): void {
		$history = [];
		$client = $this->clientWithResults( [
			[ 'volumeInfo' => [ 'title' => 'A record without an ISBN' ] ],
		], $history );
		$provider = new GoogleBooksProvider( $client, 'test-key' );
		$next = $this->createMock( BookProvider::class );
		$next->expects( $this->once() )->method( 'findBook' )->with( self::ISBN )->willReturn( null );

		$this->assertNull( ( new BookLookup( [ $provider, $next ] ) )->findBook( self::ISBN ) );
	}

	private function clientWithResults( array $items, array &$history ): CatalogClient {
		$response = new Response( 200, [], json_encode( [ 'totalItems' => count( $items ), 'items' => $items ] ) );
		$stack = HandlerStack::create( new MockHandler( [ $response ] ) );
		$stack->push( Middleware::history( $history ) );
		return new CatalogClient( new Client( [ 'handler' => $stack ] ) );
	}
}
