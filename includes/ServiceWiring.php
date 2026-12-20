<?php

namespace MediaWiki\Extension\BookPlus;

use MediaWiki\Extension\BookPlus\Provider\OpenLibraryProvider;
use MediaWiki\MediaWikiServices;

return [
	'BookPlus.BookLookup' => static function ( MediaWikiServices $services ): BookLookup {
		$http = $services->getHttpRequestFactory();
		$client = new JsonClient( $http->createGuzzleClient( [
			'timeout' => 2,
			'connect_timeout' => 1,
			'read_timeout' => 1,
			'headers' => [ 'User-Agent' => 'BookPlus ' . $http->getUserAgent() ],
		] ) );
		$cache = $services->getMainWANObjectCache();

		return new BookLookup( [
			new CachedBookProvider( $cache, 'open-library', new OpenLibraryProvider( $client ) ),
		] );
	},
];
