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
		$pending = $this->providers;
		foreach ( $this->providers as $id => $provider ) {
			unset( $pending[$id] );
			if ( $deadline !== null && hrtime( true ) >= $deadline ) {
				break;
			}
			if ( $remaining !== null && ( !in_array( $id, $remaining, true ) ||
				in_array( $id, $this->metadataOnly, true ) )
			) {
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
				return [ $book, [] ];
			}
			if ( $remaining === null ) {
				return [ $book, array_values( array_diff( array_keys( $pending ), $this->metadataOnly ) ) ];
			}
		}
		return [ null, [] ];
	}
}
