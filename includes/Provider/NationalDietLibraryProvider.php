<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Isbn;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;

final class NationalDietLibraryProvider implements BookProvider {
	public function __construct( private readonly CatalogClient $client ) {
	}

	public function findBook( string $isbn ): ?Book {
		$xml = $this->client->getXml( 'https://ndlsearch.ndl.go.jp/api/opensearch', [
			'isbn' => $isbn,
			'dpid' => 'iss-ndl-opac',
			'cnt' => 5,
		] );
		$xml->registerNamespace( 'dc', 'http://purl.org/dc/elements/1.1/' );
		$xml->registerNamespace( 'dcterms', 'http://purl.org/dc/terms/' );
		$xml->registerNamespace( 'rdf', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#' );
		if ( !$xml->query( '/rss/channel' )->length ) {
			throw new ProviderUnavailable( 'NDL Search did not return an OpenSearch result.' );
		}

		foreach ( $xml->query( '/rss/channel/item' ) as $item ) {
			$title = $xml->evaluate( 'normalize-space(title)', $item );
			$identifiers = $xml->query(
				'dcterms:identifier[@rdf:datatype="http://ndl.go.jp/dcndl/terms/ISBN"]',
				$item
			);
			if ( $title === '' ) {
				continue;
			}
			foreach ( $identifiers as $identifier ) {
				if ( Isbn::canonicalize( $identifier->textContent ) !== $isbn ) {
					continue;
				}
				$sourceUrl = Book::httpsUrl(
					$xml->evaluate( 'normalize-space(link)', $item ),
					[ 'ndlsearch.ndl.go.jp' ]
				);
				$authors = [];
				foreach ( $xml->query( 'dc:creator', $item ) as $creator ) {
					$authors[] = trim( $creator->textContent );
				}
				return new Book(
					title: $title,
					sourceMessage: 'bookplus-source-ndl',
					sourceUrl: $sourceUrl ?: "https://ndlsearch.ndl.go.jp/search?keyword=$isbn",
					authors: implode( ', ', array_filter( $authors ) ),
					publisher: $xml->evaluate( 'normalize-space(dc:publisher)', $item ),
					published: $xml->evaluate( 'normalize-space(dcterms:issued)', $item )
						?: $xml->evaluate( 'normalize-space(dc:date)', $item )
				);
			}
		}
		return null;
	}
}
