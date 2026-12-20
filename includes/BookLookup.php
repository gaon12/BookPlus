<?php

namespace MediaWiki\Extension\BookPlus;

final class BookLookup {
	/** @param list<BookProvider> $providers In priority order. */
	public function __construct( private readonly array $providers ) {
	}

	public function findBook( string $isbn ): ?Book {
		foreach ( $this->providers as $provider ) {
			try {
				$book = $provider->findBook( $isbn );
			} catch ( ProviderUnavailable ) {
				continue;
			}
			if ( $book !== null ) {
				return $book;
			}
		}
		return null;
	}
}
