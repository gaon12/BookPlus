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
		[ $book, $remaining ] = $this->findStage( $isbn, $deadline );
		if ( !$remaining ) {
			return $book;
		}
		[ $cover ] = $this->findStage( $isbn, $deadline, $remaining );
		return $cover ? $book->withCoverFrom( $cover ) : $book;
	}

	/**
	 * A non-null list resumes the lookup for a cover only.
	 * @param string $isbn
	 * @param float|null $deadline Monotonic time in nanoseconds
	 * @param list<int|string>|null $remaining
	 * @return array{?Book,list<int|string>}
	 */
	public function findStage( string $isbn, ?float $deadline, ?array $remaining = null ): array {
		$providers = $this->providers;
		if ( $remaining !== null ) {
			$eligible = array_diff( $remaining, $this->metadataOnly );
			$providers = array_intersect_key( $providers, array_flip( $eligible ) );
		}
		$visited = 0;
		foreach ( $providers as $provider ) {
			$visited++;
			if ( $deadline !== null && hrtime( true ) >= $deadline ) {
				break;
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
				return [ $book, [] ];
			}
			if ( $remaining === null ) {
				$pending = array_slice( array_keys( $providers ), $visited );
				return [ $book, array_values( array_diff( $pending, $this->metadataOnly ) ) ];
			}
		}
		return [ null, [] ];
	}
}
