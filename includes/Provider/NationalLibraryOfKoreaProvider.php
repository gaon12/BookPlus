<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Isbn;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;

final class NationalLibraryOfKoreaProvider implements BookProvider {
	public function __construct(
		private readonly CatalogClient $client,
		private readonly string $apiKey,
	) {
	}

	public function findBook( string $isbn ): ?Book {
		if ( !str_starts_with( $isbn, '97889' ) && !str_starts_with( $isbn, '97911' ) ) {
			return null;
		}

		$payload = $this->client->getJson( 'https://www.nl.go.kr/seoji/SearchApi.do', [
			'cert_key' => $this->apiKey,
			'result_style' => 'json',
			'isbn' => $isbn,
			'page_no' => 1,
			'page_size' => 5,
		] );
		if ( ( $payload['RESULT'] ?? '' ) === 'ERROR' ) {
			throw new ProviderUnavailable( 'The National Library of Korea could not complete the search.' );
		}

		foreach ( (array)( $payload['docs'] ?? [] ) as $record ) {
			$title = Book::text( $record['TITLE'] ?? null );
			$recordIsbn = Isbn::canonicalize( Book::text( $record['EA_ISBN'] ?? null ) );
			if ( $title === '' || $recordIsbn !== $isbn ) {
				continue;
			}

			$published = preg_replace(
				'/^([0-9]{4})([0-9]{2})([0-9]{2})$/D',
				'$1-$2-$3',
				Book::text( $record['PUBLISH_PREDATE'] ?? null )
			);
			$description = Book::description( $record['BOOK_INTRODUCTION'] ?? null )
				?: Book::description( $record['BOOK_SUMMARY'] ?? null );
			return new Book(
				title: $title,
				sourceMessage: 'bookplus-source-nlk',
				sourceUrl: 'https://www.nl.go.kr/seoji/contents/S80100000000.do'
					. "?schM=intgr_detail_view_isbn&isbn=$isbn",
				authors: Book::text( $record['AUTHOR'] ?? null ),
				publisher: Book::text( $record['PUBLISHER'] ?? null ),
				published: $published,
				pages: Book::text( $record['PAGE'] ?? null ),
				description: $description,
				coverUrl: Book::httpsUrl(
					$record['TITLE_URL'] ?? null,
					[ 'www.nl.go.kr', 'seoji.nl.go.kr', 'nl.go.kr' ]
				),
				publishedMessage: 'bookplus-expected-publication'
			);
		}
		return null;
	}
}
