<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookLookup;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\Book
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 * @covers \MediaWiki\Extension\BookPlus\ProviderUnavailable
 */
final class BookCoverLookupTest extends TestCase {
	private const ISBN = '9782070612758';
	private const COVER_URL = 'https://covers.openlibrary.org/b/id/2137711-M.jpg';

	public function testUsesCoverFromTheSameIsbnAndKeepsThePrimaryCatalogDetails(): void {
		$primary = new Book(
			'Le petit prince',
			'bookplus-source-bnf',
			'https://catalogue.bnf.fr/ark:/12148/cb41023439w',
			publisher: 'Gallimard'
		);
		$cover = new Book(
			'Le Petit Prince',
			'bookplus-source-openlibrary',
			'https://openlibrary.org/isbn/' . self::ISBN,
			coverUrl: self::COVER_URL,
			largeCoverUrl: 'https://covers.openlibrary.org/b/id/2137711-L.jpg'
		);
		$lookup = new BookLookup( [ $this->provider( $primary ), $this->provider( $cover ) ] );

		$result = $lookup->findBook( self::ISBN );

		$this->assertSame( $primary->title, $result->title );
		$this->assertSame( $primary->publisher, $result->publisher );
		$this->assertSame( $primary->sourceMessage, $result->sourceMessage );
		$this->assertSame( $primary->sourceUrl, $result->sourceUrl );
		$this->assertSame( self::COVER_URL, $result->coverUrl );
		$this->assertSame( $cover->sourceUrl, $result->coverSourceUrl );
		$this->assertSame( $cover->largeCoverUrl, $result->largeCoverUrl );
	}

	public function testDoesNotLookUpAnotherCoverWhenThePrimaryCatalogHasOne(): void {
		$primary = new Book(
			'Le petit prince',
			'bookplus-source-openlibrary',
			'https://openlibrary.org/',
			coverUrl: self::COVER_URL
		);
		$cover = $this->createMock( BookProvider::class );
		$cover->expects( $this->never() )->method( 'findBook' );
		$lookup = new BookLookup( [ $this->provider( $primary ), $cover ] );

		$this->assertSame( $primary, $lookup->findBook( self::ISBN ) );
	}

	public function testDoesNotLookUpTheSameProviderTwiceWhenItsRecordHasNoCover(): void {
		$primary = new Book( 'Le petit prince', 'bookplus-source-openlibrary', 'https://openlibrary.org/' );
		$provider = $this->provider( $primary );
		$lookup = new BookLookup( [ $provider ] );

		$this->assertSame( $primary, $lookup->findBook( self::ISBN ) );
	}

	public function testKeepsTheBookWhenTheCoverProviderIsUnavailable(): void {
		$primary = new Book( 'Le petit prince', 'bookplus-source-bnf', 'https://catalogue.bnf.fr/' );
		$cover = $this->createMock( BookProvider::class );
		$cover->expects( $this->once() )->method( 'findBook' )->with( self::ISBN )
			->willThrowException( new ProviderUnavailable() );
		$lookup = new BookLookup( [ $this->provider( $primary ), $cover ] );

		$this->assertSame( $primary, $lookup->findBook( self::ISBN ) );
	}

	public function testDoesNotRetryAnEarlierCoverMiss(): void {
		$cover = $this->createMock( BookProvider::class );
		$cover->expects( $this->once() )->method( 'findBook' )->willReturn( null );
		$book = new Book( 'Test', 'source', 'https://example.test/' );
		$lookup = new BookLookup( [ $cover, $this->provider( $book ) ] );
		$this->assertSame( $book, $lookup->findBook( self::ISBN ) );
	}

	public function testContinuesAfterMissingCoverAndErrorAndKeepsAttribution(): void {
		$primary = new Book( 'Primary', 'source', 'https://example.test/' );
		$empty = new Book( 'Other', 'source', 'https://example.test/other' );
		$error = $this->createMock( BookProvider::class );
		$error->expects( $this->once() )->method( 'findBook' )->with( self::ISBN )
			->willThrowException( new ProviderUnavailable() );
		$google = new Book(
			'Translated', 'bookplus-source-googlebooks', 'https://books.google.com/books?id=x',
			coverUrl: 'https://books.google.com/cover',
			attributionImageUrl: 'https://books.google.com/googlebooks/images/poweredby.png',
			attributionMessage: 'bookplus-attribution-googlebooks'
		);
		$last = $this->createMock( BookProvider::class );
		$last->expects( $this->never() )->method( 'findBook' );
		$lookup = new BookLookup( [
			$this->provider( $primary ), $this->provider( $empty ), $error, $this->provider( $google ), $last,
		] );
		$result = $lookup->findBook( self::ISBN );
		$this->assertSame( $primary->title, $result->title );
		$this->assertSame( $google->coverUrl, $result->coverUrl );
		$this->assertSame( $google->sourceUrl, $result->coverSourceUrl );
		$this->assertSame( $google->attributionImageUrl, $result->attributionImageUrl );
		$this->assertSame( $google->attributionMessage, $result->attributionMessage );
	}

	private function provider( Book $book ): BookProvider {
		$provider = $this->createMock( BookProvider::class );
		$provider->expects( $this->once() )->method( 'findBook' )->with( self::ISBN )->willReturn( $book );
		return $provider;
	}
}
