<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Isbn;

final class OpenLibraryProvider implements BookProvider {
	public function __construct( private readonly CatalogClient $client ) {
	}

	public function findBook( string $isbn ): ?Book {
		$keys = [ "ISBN:$isbn" ];
		$isbn10 = Isbn::toIsbn10( $isbn );
		if ( $isbn10 !== null ) {
			$keys[] = "ISBN:$isbn10";
		}
		$payload = $this->client->getJson( 'https://openlibrary.org/api/books', [
			'bibkeys' => implode( ',', $keys ),
			'jscmd' => 'data',
			'format' => 'json',
		] );

		foreach ( $keys as $key ) {
			$record = $payload[$key] ?? null;
			$title = Book::text( $record['title'] ?? null );
			if ( $title === '' ) {
				continue;
			}

			$hosts = [ 'covers.openlibrary.org' ];
			$large = Book::httpsUrl( $record['cover']['large'] ?? null, $hosts );
			$preview = Book::httpsUrl( $record['cover']['medium'] ?? null, $hosts )
				?: Book::httpsUrl( $record['cover']['small'] ?? null, $hosts );
			return new Book(
				title: $title,
				sourceMessage: 'bookplus-source-openlibrary',
				sourceUrl: Book::httpsUrl( $record['url'] ?? null, [ 'openlibrary.org' ] )
					?: "https://openlibrary.org/isbn/$isbn",
				authors: self::names( $record['authors'] ?? null ),
				publisher: self::names( $record['publishers'] ?? null ),
				published: Book::text( $record['publish_date'] ?? null ),
				pages: Book::text( $record['number_of_pages'] ?? null ),
				coverUrl: $preview ?: $large,
				largeCoverUrl: $large
			);
		}
		return null;
	}

	private static function names( mixed $entries ): string {
		$names = [];
		foreach ( (array)$entries as $entry ) {
			$name = Book::text( $entry['name'] ?? null );
			if ( $name !== '' ) {
				$names[] = $name;
			}
		}
		return implode( ', ', $names );
	}
}
