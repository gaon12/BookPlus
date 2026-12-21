<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Isbn;

final class OpenBDProvider implements BookProvider {
	public function __construct( private readonly CatalogClient $client ) {
	}

	public function findBook( string $isbn ): ?Book {
		$data = $this->client->getJson( 'https://api.openbd.jp/v1/get', [ 'isbn' => $isbn ] );
		$record = $data[0] ?? null;
		$summary = $record['summary'] ?? [];
		$title = Book::text( $summary['title'] ?? null );
		if ( $title === '' || Isbn::canonicalize( Book::text( $summary['isbn'] ?? null ) ) !== $isbn ) {
			return null;
		}

		$description = '';
		foreach ( (array)( $record['onix']['CollateralDetail']['TextContent'] ?? [] ) as $entry ) {
			if ( in_array( $entry['TextType'] ?? null, [ '02', '03' ], true ) ) {
				$description = Book::description( $entry['Text'] ?? null );
				if ( $description !== '' ) {
					break;
				}
			}
		}
		$date = Book::text( $summary['pubdate'] ?? null );
		$date = preg_replace( '/^(\d{4})(\d{2})(\d{2})$/D', '$1-$2-$3', $date );
		$date = preg_replace( '/^(\d{4})(\d{2})$/D', '$1-$2', $date );
		return new Book(
			title: trim( $title . ' ' . Book::text( $summary['volume'] ?? null ) ),
			sourceMessage: 'bookplus-source-openbd',
			sourceUrl: "https://www.hanmoto.com/bd/isbn/$isbn",
			authors: Book::text( $summary['author'] ?? null ),
			publisher: Book::text( $summary['publisher'] ?? null ),
			published: $date,
			description: $description,
			coverUrl: Book::httpsUrl( $summary['cover'] ?? null, [ 'cover.openbd.jp', 'api.openbd.jp' ] )
		);
	}
}
