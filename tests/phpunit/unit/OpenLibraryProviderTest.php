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
use MediaWiki\Extension\BookPlus\Provider\OpenLibraryProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\Book
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 * @covers \MediaWiki\Extension\BookPlus\Isbn
 * @covers \MediaWiki\Extension\BookPlus\CatalogClient
 * @covers \MediaWiki\Extension\BookPlus\Provider\OpenLibraryProvider
 * @covers \MediaWiki\Extension\BookPlus\ProviderUnavailable
 */
final class OpenLibraryProviderTest extends TestCase {
	private const ISBN = '9780980200447';

	public function testUsesEquivalentIsbnAndReturnsSafeMetadata(): void {
		$history = [];
		$stack = HandlerStack::create( new MockHandler( [ new Response( 200, [], json_encode( [
			'ISBN:098020044X' => [
				'title' => 'Slow reading',
				'authors' => [ [ 'name' => 'John Miedema' ], [ 'name' => [] ] ],
				'publishers' => [ [ 'name' => 'Litwin Books' ] ],
				'number_of_pages' => 80,
				'cover' => [
					'medium' => 'http://covers.openlibrary.org/b/id/5546156-M.jpg',
					'large' => 'https://covers.openlibrary.org/b/id/5546156-L.jpg',
				],
				'url' => 'https://openlibrary.org@invalid.example/books/OL22853304M',
			],
		] ) ) ] ) );
		$stack->push( Middleware::history( $history ) );
		$provider = new OpenLibraryProvider( new CatalogClient( new Client( [ 'handler' => $stack ] ) ) );
		$book = $provider->findBook( self::ISBN );

		$this->assertInstanceOf( Book::class, $book );
		$this->assertSame( 'Slow reading', $book->title );
		$this->assertSame( 'John Miedema', $book->authors );
		$this->assertSame( 'Litwin Books', $book->publisher );
		$this->assertSame( '80', $book->pages );
		$this->assertSame( 'https://covers.openlibrary.org/b/id/5546156-M.jpg', $book->coverUrl );
		$this->assertSame( 'https://covers.openlibrary.org/b/id/5546156-L.jpg', $book->largeCoverUrl );
		$this->assertSame( 'https://openlibrary.org/isbn/' . self::ISBN, $book->sourceUrl );
		parse_str( $history[0]['request']->getUri()->getQuery(), $query );
		$this->assertSame( 'ISBN:9780980200447,ISBN:098020044X', $query['bibkeys'] );
	}

	public function testProviderFailureFallsThroughToNextProvider(): void {
		$client = new Client( [ 'handler' => HandlerStack::create( new MockHandler( [
			new Response( 302, [ 'Location' => 'https://invalid.example/' ] ),
		] ) ) ] );
		$next = $this->createMock( BookProvider::class );
		$book = new Book( 'Slow reading', 'bookplus-source-openlibrary', 'https://openlibrary.org' );
		$next->expects( $this->once() )->method( 'findBook' )->with( self::ISBN )->willReturn( $book );
		$lookup = new BookLookup( [ new OpenLibraryProvider( new CatalogClient( $client ) ), $next ] );

		$this->assertSame( $book, $lookup->findBook( self::ISBN ) );
	}

	public function testReturnsNullWhenNoRequestedEditionExists(): void {
		$client = new Client( [ 'handler' => HandlerStack::create( new MockHandler( [
			new Response( 200, [], '{"ISBN:9780262033848":{"title":"Another edition"}}' ),
		] ) ) ] );
		$provider = new OpenLibraryProvider( new CatalogClient( $client ) );

		$this->assertNull( $provider->findBook( self::ISBN ) );
	}
}
