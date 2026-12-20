<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookLookup;
use MediaWiki\Extension\BookPlus\BookProvider;

final class CountryBookProvider implements BookProvider {
	/**
	 * @param array<int|string,string> $countriesByPrefix ISBN-13 prefix to catalog country code
	 * @param array<string,BookLookup> $lookupsByCountry Country code to ordered catalog lookup
	 * @param string $defaultCountry Catalog country to try when no ISBN prefix matches
	 */
	public function __construct(
		private readonly array $countriesByPrefix,
		private readonly array $lookupsByCountry,
		private readonly string $defaultCountry,
	) {
	}

	public function findBook( string $isbn ): ?Book {
		// An individual publisher prefix can override a broader registration group.
		for ( $length = strlen( $isbn ); $length >= 4; $length-- ) {
			$prefix = substr( $isbn, 0, $length );
			if ( isset( $this->countriesByPrefix[$prefix] ) ) {
				$country = $this->countriesByPrefix[$prefix];
				return ( $this->lookupsByCountry[$country] ?? null )?->findBook( $isbn );
			}
		}
		return ( $this->lookupsByCountry[$this->defaultCountry] ?? null )?->findBook( $isbn );
	}
}
