<?php

namespace MediaWiki\Extension\BookPlus;

final class BookLookup {
	/**
	 * @param array<int|string,BookProvider> $providers In priority order
	 * @param list<string> $metadataOnly Provider IDs that never return a cover
	 */
	public function __construct(
		private readonly array $providers,
		private readonly array $metadataOnly = [],
	) {
	}

	public function findBook( string $isbn, ?float $deadline = null ): ?Book {
		$primary = null;
		foreach ( $this->providers as $id => $provider ) {
			if ( $deadline !== null && hrtime( true ) >= $deadline ) {
				break;
			}
			if ( $primary !== null && in_array( $id, $this->metadataOnly, true ) ) {
				continue;
			}
			try {
				$book = $provider->findBook( $isbn );
			} catch ( ProviderUnavailable ) {
				continue;
			}
			if ( $book === null ) {
				continue;
			}
			if ( $book->coverUrl !== '' ) {
				return $primary ? $primary->withCoverFrom( $book ) : $book;
			}
			$primary ??= $book;
		}
		return $primary;
	}
}
