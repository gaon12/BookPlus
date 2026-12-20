<?php

namespace MediaWiki\Extension\BookPlus;

use MediaWiki\Extension\BookPlus\Provider\CountryBookProvider;
use MediaWiki\Extension\BookPlus\Provider\GoogleBooksProvider;
use MediaWiki\Extension\BookPlus\Provider\NationalDietLibraryProvider;
use MediaWiki\Extension\BookPlus\Provider\NationalLibraryOfKoreaProvider;
use MediaWiki\Extension\BookPlus\Provider\OpenLibraryProvider;
use MediaWiki\Extension\BookPlus\Provider\SruBookProvider;
use MediaWiki\MediaWikiServices;

return [
	'BookPlus.BookLookup' => static function ( MediaWikiServices $services ): BookLookup {
		$http = $services->getHttpRequestFactory();
		$client = new CatalogClient( $http->createGuzzleClient( [
			'timeout' => 3,
			'connect_timeout' => 1,
			'read_timeout' => 2,
			'headers' => [ 'User-Agent' => 'BookPlus ' . $http->getUserAgent() ],
		] ) );
		$cache = $services->getMainWANObjectCache();
		$config = $services->getMainConfig();

		$providers = [
			'ndl' => new CachedBookProvider( $cache, 'ndl', new NationalDietLibraryProvider( $client ) ),
			'bnf' => new CachedBookProvider( $cache, 'bnf', SruBookProvider::france( $client ) ),
			'dnb' => new CachedBookProvider( $cache, 'dnb', SruBookProvider::germany( $client ) ),
			'open-library' => new CachedBookProvider( $cache, 'open-library', new OpenLibraryProvider( $client ) ),
		];
		$nationalLibraryKey = trim( $config->get( 'BookPlusNationalLibraryOfKoreaApiKey' ) );
		if ( $nationalLibraryKey !== '' ) {
			$providers['nlk'] = new NationalLibraryOfKoreaProvider( $client, $nationalLibraryKey );
		}
		$googleKey = trim( $config->get( 'BookPlusGoogleBooksApiKey' ) );
		if ( $googleKey !== '' ) {
			$providers['google-books'] = new GoogleBooksProvider( $client, $googleKey );
		}

		// Keep the order from LocalSettings and skip providers that need an unconfigured key.
		$selectProviders = static function ( array $ids ) use ( $providers ): array {
			$selected = [];
			foreach ( $ids as $id ) {
				if ( isset( $providers[$id] ) ) {
					$selected[$id] = $providers[$id];
				}
			}
			return array_values( $selected );
		};
		$countryLookups = [];
		foreach ( $config->get( 'BookPlusCountryProviders' ) as $country => $ids ) {
			$countryLookups[$country] = new BookLookup( $selectProviders( $ids ) );
		}
		$countryProvider = new CountryBookProvider(
			$config->get( 'BookPlusIsbnCountries' ),
			$countryLookups,
			$config->get( 'BookPlusDefaultCountry' )
		);
		$worldwideIds = $config->get( 'BookPlusWorldwideProviders' );
		return new BookLookup(
			[ $countryProvider, ...$selectProviders( $worldwideIds ) ],
			in_array( 'open-library', $worldwideIds, true ) ? $providers['open-library'] : null
		);
	},
];
