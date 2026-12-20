<?php

namespace MediaWiki\Extension\BookPlus;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use RuntimeException;

final class CatalogClient {
	private const MAX_BYTES = 512 * 1024;

	public function __construct( private readonly ClientInterface $http ) {
	}

	/** @throws ProviderUnavailable */
	public function getJson( string $endpoint, array $query ): array {
		$content = $this->get( $endpoint, $query, 'application/json' );
		$payload = json_decode( $content, true, 64 );
		if ( !is_array( $payload ) ) {
			throw new ProviderUnavailable( 'The book provider returned invalid JSON.' );
		}
		return $payload;
	}

	/** @throws ProviderUnavailable */
	public function getXml( string $endpoint, array $query ): DOMXPath {
		$content = $this->get( $endpoint, $query, 'application/xml, text/xml' );
		$document = new DOMDocument();
		if ( !$document->loadXML( $content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ||
			$document->doctype !== null
		) {
			throw new ProviderUnavailable( 'The book provider returned invalid or unsupported XML.' );
		}
		return new DOMXPath( $document );
	}

	private function get( string $endpoint, array $query, string $accept ): string {
		try {
			$response = $this->http->request( 'GET', $endpoint, [
				'query' => $query,
				'headers' => [ 'Accept' => $accept ],
				'allow_redirects' => false,
				'http_errors' => false,
				'stream' => true,
			] );
			$body = $response->getBody();
			try {
				$content = $response->getStatusCode() === 200
					? Utils::copyToString( $body, self::MAX_BYTES + 1 )
					: '';
			} finally {
				$body->close();
			}
		} catch ( GuzzleException | RuntimeException ) {
			// Transport exceptions can include the URL with credentials.
			throw new ProviderUnavailable( 'The book provider request failed.' );
		}

		if ( $content === '' || strlen( $content ) > self::MAX_BYTES ) {
			throw new ProviderUnavailable( 'The book provider returned an empty or oversized response.' );
		}
		return $content;
	}
}
