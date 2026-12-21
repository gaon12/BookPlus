<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookLookup;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;

final class CountryBookProvider implements BookProvider {
	private const LOOKUP_TIMEOUT_SECONDS = 8;

	/**
	 * @param array<int|string,string> $countriesByPrefix Longest matching prefix wins
	 * @param array<string,array<string,BookProvider>> $byCountry Providers keyed by ID
	 * @param string $defaultCountry First choice for an unmapped ISBN
	 * @param array<string,BookProvider> $worldwide Providers keyed by ID
	 */
	public function __construct(
		private readonly array $countriesByPrefix,
		private readonly array $byCountry,
		private readonly string $defaultCountry,
		private readonly array $worldwide,
		private readonly ?CatalogClient $client = null,
	) {
	}

	public function findBook( string $isbn ): ?Book {
		$country = $this->defaultCountry;
		for ( $length = strlen( $isbn ); $length >= 4; $length-- ) {
			$prefix = substr( $isbn, 0, $length );
			if ( isset( $this->countriesByPrefix[$prefix] ) ) {
				$country = $this->countriesByPrefix[$prefix];
				break;
			}
		}

		// Array union keeps the first occurrence of each provider ID.
		$ordered = ( $this->byCountry[$country] ?? [] ) + $this->worldwide;
		foreach ( $this->byCountry as $providers ) {
			$ordered += $providers;
		}
		$lookup = new BookLookup( array_values( $ordered ), $this->worldwide['open-library'] ?? null );
		$deadline = hrtime( true ) + self::LOOKUP_TIMEOUT_SECONDS * 1e9;
		$this->client?->setDeadline( $deadline );
		try {
			return $lookup->findBook( $isbn, $deadline );
		} finally {
			$this->client?->setDeadline( null );
		}
	}
}
