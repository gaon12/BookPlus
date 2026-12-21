<?php

namespace MediaWiki\Extension\BookPlus;

final class BookLookup {
	/** @param list<BookProvider> $providers In priority order. */
	public function __construct(
		private readonly array $providers,
		private readonly ?BookProvider $coverProvider = null,
	) {
	}

	public function findBook( string $isbn, ?float $deadline = null ): ?Book {
		$cover = $this->coverProvider;
		foreach ( $this->providers as $provider ) {
			if ( $deadline !== null && hrtime( true ) >= $deadline ) {
				break;
			}
			if ( $provider === $cover ) {
				$cover = null;
			}
			try {
				$book = $provider->findBook( $isbn );
			} catch ( ProviderUnavailable ) {
				continue;
			}
			if ( $book !== null ) {
				if ( $book->coverUrl !== '' || $cover === null ||
					( $deadline !== null && hrtime( true ) >= $deadline )
				) {
					return $book;
				}
				return $this->addCover( $cover, $isbn, $book );
			}
		}
		return null;
	}

	private function addCover( BookProvider $provider, string $isbn, Book $book ): Book {
		try {
			$coverBook = $provider->findBook( $isbn );
		} catch ( ProviderUnavailable ) {
			return $book;
		}
		return $coverBook !== null && $coverBook->coverUrl !== '' ? $book->withCoverFrom( $coverBook ) : $book;
	}
}
