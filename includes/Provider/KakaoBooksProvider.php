<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Isbn;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;

final class KakaoBooksProvider implements BookProvider {
	public function __construct(
		private readonly CatalogClient $client,
		private readonly string $apiKey,
	) {
	}

	public function findBook( string $isbn ): ?Book {
		$data = $this->client->getJson( 'https://dapi.kakao.com/v3/search/book', [
			'target' => 'isbn',
			'query' => $isbn,
		], [ 'Authorization' => 'KakaoAK ' . $this->apiKey ] );
		if ( !is_array( $data['documents'] ?? null ) ) {
			throw new ProviderUnavailable( 'Kakao returned an invalid result.' );
		}
		foreach ( $data['documents'] as $row ) {
			$title = Book::description( $row['title'] ?? null );
			$ids = preg_split( '/\s+/', Book::text( $row['isbn'] ?? null ) );
			if ( $title === '' || !in_array( $isbn, array_map( Isbn::canonicalize( ... ), $ids ), true ) ) {
				continue;
			}
			$url = Book::httpsUrl( $row['url'] ?? null, [ 'search.daum.net', 'book.daum.net' ] );
			$authors = array_map( Book::text( ... ), (array)( $row['authors'] ?? [] ) );
			return new Book(
				title: $title,
				sourceMessage: 'bookplus-source-kakao',
				sourceUrl: $url ?: "https://search.daum.net/search?w=book&q=$isbn",
				authors: implode( ', ', array_filter( $authors ) ),
				publisher: Book::text( $row['publisher'] ?? null ),
				published: substr( Book::text( $row['datetime'] ?? null ), 0, 10 ),
				description: Book::description( $row['contents'] ?? null ),
				coverUrl: Book::httpsUrl( $row['thumbnail'] ?? null, [
					'search1.kakaocdn.net', 'search2.kakaocdn.net', 'search3.kakaocdn.net',
					'search4.kakaocdn.net', 't1.daumcdn.net',
				] )
			);
		}
		return null;
	}
}
