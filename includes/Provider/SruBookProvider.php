<?php

namespace MediaWiki\Extension\BookPlus\Provider;

use Closure;
use DOMElement;
use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Isbn;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;

/** Looks up editions in the French and German national catalogs, which both offer Dublin Core over SRU. */
final class SruBookProvider implements BookProvider {
	private function __construct(
		private readonly CatalogClient $client,
		private readonly string $endpoint,
		private readonly string $version,
		private readonly string $schema,
		private readonly string $queryFormat,
		private readonly string $sourceMessage,
		private readonly string $searchUrl,
		private readonly Closure $recordUrl,
	) {
	}

	public static function france( CatalogClient $client ): self {
		return new self(
			$client,
			'https://catalogue.bnf.fr/api/SRU',
			'1.2',
			'dublincore',
			'bib.isbn any "%s"',
			'bookplus-source-bnf',
			'https://catalogue.bnf.fr/rechercher.do?motRecherche=',
			static fn ( DOMElement $id ): string => Book::httpsUrl( $id->textContent, [ 'catalogue.bnf.fr' ] )
		);
	}

	public static function germany( CatalogClient $client ): self {
		return new self(
			$client,
			'https://services.dnb.de/sru/dnb',
			'1.1',
			'oai_dc',
			'num=%s',
			'bookplus-source-dnb',
			'https://portal.dnb.de/opac.htm?method=simpleSearch&query=',
			static function ( DOMElement $id ): string {
				$value = trim( $id->textContent );
				return $id->getAttributeNS( 'http://www.w3.org/2001/XMLSchema-instance', 'type' ) === 'dnb:IDN' &&
					preg_match( '/^[0-9]+[0-9X]$/D', $value ) ? "https://d-nb.info/$value" : '';
			}
		);
	}

	public function findBook( string $isbn ): ?Book {
		$xml = $this->client->getXml( $this->endpoint, [
			'version' => $this->version,
			'operation' => 'searchRetrieve',
			'query' => sprintf( $this->queryFormat, $isbn ),
			'recordSchema' => $this->schema,
			'maximumRecords' => 5,
		] );
		$xml->registerNamespace( 'srw', 'http://www.loc.gov/zing/srw/' );
		$xml->registerNamespace( 'dc', 'http://purl.org/dc/elements/1.1/' );
		if ( !$xml->evaluate( '/srw:searchRetrieveResponse' )->length ||
			$xml->evaluate( '/srw:searchRetrieveResponse/srw:diagnostics' )->length
		) {
			throw new ProviderUnavailable( 'The national catalog did not return an SRU search result.' );
		}

		foreach ( $xml->query( '/srw:searchRetrieveResponse/srw:records/srw:record/srw:recordData/*' ) as $record ) {
			$title = $xml->evaluate( 'normalize-space(dc:title)', $record );
			$isMatch = false;
			$sourceUrl = '';
			foreach ( $xml->query( 'dc:identifier', $record ) as $id ) {
				// SRU records can include an ISBN label and text such as the price or binding.
				if ( preg_match( '/^(?:ISBN\s*:?\s*)?([-0-9X]+)(?:\s|$)/i', trim( $id->textContent ), $match ) &&
					Isbn::canonicalize( $match[1] ) === $isbn
				) {
					$isMatch = true;
				}
				$sourceUrl = $sourceUrl ?: ( $this->recordUrl )( $id );
			}
			if ( !$isMatch || $title === '' ) {
				continue;
			}
			$authors = [];
			foreach ( $xml->query( 'dc:creator', $record ) as $author ) {
				$authors[] = trim( $author->textContent );
			}
			$format = $xml->evaluate( 'normalize-space(dc:format)', $record );
			preg_match( '/\b([0-9]+)\s*(?:p|S)\./i', $format, $pages );

			return new Book(
				title: $title,
				sourceMessage: $this->sourceMessage,
				sourceUrl: $sourceUrl ?: $this->searchUrl . $isbn,
				authors: implode( ', ', array_filter( $authors ) ),
				publisher: $xml->evaluate( 'normalize-space(dc:publisher)', $record ),
				published: $xml->evaluate( 'normalize-space(dc:date)', $record ),
				pages: $pages[1] ?? ''
			);
		}
		return null;
	}
}
