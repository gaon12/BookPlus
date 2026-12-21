<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\Provider\CountryBookProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\Book
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 * @covers \MediaWiki\Extension\BookPlus\Provider\CountryBookProvider
 */
final class CountryBookProviderTest extends TestCase {
	public function testExplicitCatalogSettingsReplaceTheDefaults(): void {
		$manifest = json_decode(
			file_get_contents( dirname( __DIR__, 3 ) . '/extension.json' ), true, 512, JSON_THROW_ON_ERROR
		);
		// MediaWiki otherwise merges disabled catalogs back in and renumbers numeric ISBN prefixes.
		foreach ( [ 'BookPlusIsbnCountries', 'BookPlusCountryProviders', 'BookPlusWorldwideProviders' ] as $key ) {
			$this->assertSame( 'provide_default', $manifest['config'][$key]['merge_strategy'], $key );
		}
	}

	public function testMostSpecificPrefixWinsAndStopsAfterAnExactMatch(): void {
		$isbn = '9782070612758';
		$expected = new Book(
			'Le petit prince', 'source', 'https://example.test/', coverUrl: 'https://example.test/x'
		);
		$belgian = $this->createMock( BookProvider::class );
		$belgian->expects( $this->never() )->method( 'findBook' );
		$french = $this->createMock( BookProvider::class );
		$french->expects( $this->once() )->method( 'findBook' )->with( $isbn )->willReturn( $expected );
		$world = $this->createMock( BookProvider::class );
		$world->expects( $this->never() )->method( 'findBook' );

		$router = new CountryBookProvider(
			[ '9782' => 'BE', '978207' => 'FR' ],
			[ 'BE' => [ 'be' => $belgian ], 'FR' => [ 'fr' => $french ] ],
			'',
			[ 'world' => $world ]
		);
		$this->assertSame( $expected, $router->findBook( $isbn ) );
	}

	public function testUnmatchedIsbnTriesConfiguredDefaultThenWorldwideCatalog(): void {
		$isbn = '9780980200447';
		$expected = new Book( 'Slow reading', 'source', 'https://example.test/' );
		$local = $this->createMock( BookProvider::class );
		$local->expects( $this->once() )->method( 'findBook' )->with( $isbn )->willReturn( null );
		$world = $this->createMock( BookProvider::class );
		$world->expects( $this->once() )->method( 'findBook' )->with( $isbn )->willReturn( $expected );

		$router = new CountryBookProvider(
			[ '9782' => 'FR' ],
			[ 'FR' => [ 'local' => $local ] ],
			'FR',
			[ 'world' => $world ]
		);
		$this->assertSame( $expected, $router->findBook( $isbn ) );
	}

	public function testReturnsMetadataBeforeCallingRemainingCoverProviders(): void {
		$first = $this->createMock( BookProvider::class );
		$first->expects( $this->once() )->method( 'findBook' )->willReturn( null );
		$record = new Book( 'First', 'source', 'https://example.test/' );
		$local = $this->createMock( BookProvider::class );
		$local->expects( $this->once() )->method( 'findBook' )->willReturn( $record );
		$cover = $this->createMock( BookProvider::class );
		$cover->expects( $this->once() )->method( 'findBook' )->with( '9784101010014' )
			->willReturn( new Book( 'Cover', 'source', 'https://example.test/', coverUrl: 'https://example.test/x' ) );
		$router = new CountryBookProvider(
			[ '9784' => 'JP' ],
			[ 'JP' => [ 'first' => $first, 'ndl' => $local ], 'FR' => [ 'bnf' => $first ] ],
			'',
			[ 'open-library' => $cover ]
		);
		$expires = microtime( true ) + 8;
		[ $book, $remaining ] = $router->lookupStage( '9784101010014', $expires );
		$this->assertSame( $record, $book );
		$this->assertSame( [ 'open-library' ], $remaining );
		$this->assertSame( [ null, [] ], $router->lookupStage( '9784101010014', 0, $remaining ) );
		[ $image ] = $router->lookupStage( '9784101010014', $expires, $remaining );
		$this->assertSame( 'https://example.test/x', $image->coverUrl );
	}

	public function testExpandsInOrderWithoutDuplicates(): void {
		$calls = [];
		$providers = [];
		foreach ( [ 'kr', 'jp', 'openbd', 'world', 'fr' ] as $id ) {
			$provider = $this->createStub( BookProvider::class );
			$provider->method( 'findBook' )->willReturnCallback(
				static function () use ( &$calls, $id ) {
					$calls[] = $id;
					return $id === 'fr' ? new Book( 'Found', 'source', 'https://example.test/' ) : null;
				}
			);
			$providers[$id] = $provider;
		}
		$router = new CountryBookProvider(
			[ '9784' => 'JP' ],
			[
				'KR' => [ 'kr' => $providers['kr'] ],
				'JP' => [ 'jp' => $providers['jp'], 'openbd' => $providers['openbd'] ],
				'FR' => [ 'fr' => $providers['fr'] ],
			],
			'',
			[ 'jp' => $providers['jp'], 'world' => $providers['world'] ]
		);
		$this->assertSame( 'Found', $router->findBook( '9784101010014' )->title );
		$this->assertSame( [ 'jp', 'openbd', 'world', 'kr', 'fr' ], $calls );
		$calls = [];
		$this->assertSame( 'Found', $router->findBook( '9780980200447' )->title );
		$this->assertSame( [ 'jp', 'world', 'kr', 'openbd', 'fr' ], $calls );
	}
}
