<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookLookup;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\Provider\CountryBookProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\Book
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 * @covers \MediaWiki\Extension\BookPlus\Provider\CountryBookProvider
 */
final class CountryBookProviderTest extends TestCase {
	public function testMostSpecificPrefixWinsAndStopsAfterAnExactMatch(): void {
		$isbn = '9782070612758';
		$expected = new Book( 'Le petit prince', 'source', 'https://example.test/' );
		$belgian = $this->createMock( BookProvider::class );
		$belgian->expects( $this->never() )->method( 'findBook' );
		$french = $this->createMock( BookProvider::class );
		$french->expects( $this->once() )->method( 'findBook' )->with( $isbn )->willReturn( $expected );
		$world = $this->createMock( BookProvider::class );
		$world->expects( $this->never() )->method( 'findBook' );

		$router = new CountryBookProvider(
			[ '9782' => 'BE', '978207' => 'FR' ],
			[ 'BE' => new BookLookup( [ $belgian ] ), 'FR' => new BookLookup( [ $french ] ) ],
			''
		);
		$this->assertSame( $expected, ( new BookLookup( [ $router, $world ] ) )->findBook( $isbn ) );
	}

	public function testUnmatchedIsbnTriesConfiguredDefaultThenWorldwideCatalog(): void {
		$isbn = '9780980200447';
		$expected = new Book( 'Slow reading', 'source', 'https://example.test/' );
		$local = $this->createMock( BookProvider::class );
		$local->expects( $this->once() )->method( 'findBook' )->with( $isbn )->willReturn( null );
		$world = $this->createMock( BookProvider::class );
		$world->expects( $this->once() )->method( 'findBook' )->with( $isbn )->willReturn( $expected );

		$router = new CountryBookProvider( [ '9782' => 'FR' ], [ 'FR' => new BookLookup( [ $local ] ) ], 'FR' );
		$this->assertSame( $expected, ( new BookLookup( [ $router, $world ] ) )->findBook( $isbn ) );
	}
}
