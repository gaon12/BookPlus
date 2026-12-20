<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Isbn;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;

final class GoogleBooksProvider implements BookProvider {
	public function __construct(
		private readonly CatalogClient $client,
		private readonly string $apiKey,
	) {
	}

	public function findBook( string $isbn ): ?Book {
		$payload = $this->client->getJson( 'https://www.googleapis.com/books/v1/volumes', [
			'q' => "isbn:$isbn",
			'key' => $this->apiKey,
			'maxResults' => 5,
			'fields' => 'items(id,volumeInfo(title,authors,publisher,publishedDate,pageCount,'
				. 'description,industryIdentifiers,imageLinks,infoLink)),totalItems',
		] );
		if ( !isset( $payload['totalItems'] ) ) {
			throw new ProviderUnavailable( 'Google Books did not return a search result.' );
		}

		foreach ( (array)( $payload['items'] ?? [] ) as $item ) {
			$volume = $item['volumeInfo'] ?? [];
			$title = Book::text( $volume['title'] ?? null );
			if ( $title === '' || !self::matchesIsbn( $volume['industryIdentifiers'] ?? [], $isbn ) ) {
				continue;
			}

			$id = Book::text( $item['id'] ?? null );
			$bookUrl = Book::httpsUrl( $volume['infoLink'] ?? null, [ 'books.google.com' ] );
			if ( $bookUrl === '' ) {
				$bookUrl = $id === '' ? "https://books.google.com/books?vid=ISBN$isbn"
					: 'https://books.google.com/books?id=' . rawurlencode( $id );
			}
			$authors = array_filter( array_map( [ Book::class, 'text' ], (array)( $volume['authors'] ?? [] ) ) );

			return new Book(
				title: $title,
				sourceMessage: 'bookplus-source-googlebooks',
				sourceUrl: $bookUrl,
				authors: implode( ', ', $authors ),
				publisher: Book::text( $volume['publisher'] ?? null ),
				published: Book::text( $volume['publishedDate'] ?? null ),
				pages: Book::text( $volume['pageCount'] ?? null ),
				description: Book::description( $volume['description'] ?? null ),
				coverUrl: Book::httpsUrl(
					$volume['imageLinks']['thumbnail'] ?? $volume['imageLinks']['smallThumbnail'] ?? null,
					[ 'books.google.com', 'books.googleusercontent.com' ]
				),
				attributionImageUrl: 'https://books.google.com/googlebooks/images/poweredby.png',
				attributionMessage: 'bookplus-attribution-googlebooks'
			);
		}
		return null;
	}

	private static function matchesIsbn( mixed $identifiers, string $isbn ): bool {
		foreach ( (array)$identifiers as $identifier ) {
			if ( in_array( $identifier['type'] ?? null, [ 'ISBN_10', 'ISBN_13' ], true ) &&
				Isbn::canonicalize( Book::text( $identifier['identifier'] ?? null ) ) === $isbn
			) {
				return true;
			}
		}
		return false;
	}
}
