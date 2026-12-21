<?php

namespace MediaWiki\Extension\BookPlus;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

final class CatalogClient {
	private const MAX_BYTES = 512 * 1024;

	private ?float $deadline = null;

	public function setDeadline( ?float $deadline ): void {
		$this->deadline = $deadline;
	}

	public function __construct( private readonly ClientInterface $http ) {
	}

	/** @throws ProviderUnavailable */
	public function getJson( string $endpoint, array $query, array $headers = [] ): array {
		$content = $this->get( $endpoint, $query, 'application/json', $headers );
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

	private function get( string $endpoint, array $query, string $accept, array $headers = [] ): string {
		$options = [];
		if ( $this->deadline !== null ) {
			$remaining = ( $this->deadline - hrtime( true ) ) / 1e9;
			if ( $remaining < 0.01 ) {
				throw new ProviderUnavailable( 'The lookup timed out.', ProviderUnavailable::BUDGET_EXHAUSTED );
			}
			$options = [
				'timeout' => min( 3, $remaining ),
				'connect_timeout' => min( 1, $remaining ),
				'read_timeout' => min( 2, $remaining ),
			];
		}
		try {
			$response = $this->http->request( 'GET', $endpoint, $options + [
				'query' => $query,
				'headers' => [ 'Accept' => $accept ] + $headers,
				'allow_redirects' => false,
				'http_errors' => false,
				'stream' => true,
			] );
			$body = $response->getBody();
			try {
				$content = '';
				if ( $response->getStatusCode() === 200 &&
					(int)$response->getHeaderLine( 'Content-Length' ) <= self::MAX_BYTES
				) {
					while ( !$body->eof() && strlen( $content ) <= self::MAX_BYTES ) {
						$chunk = $body->read( min( 8192, self::MAX_BYTES + 1 - strlen( $content ) ) );
						if ( $this->deadline !== null && hrtime( true ) >= $this->deadline ) {
							throw new ProviderUnavailable( 'The lookup timed out.' );
						}
						if ( $chunk === '' ) {
							break;
						}
						$content .= $chunk;
					}
				}
			} finally {
				$body->close();
			}
		} catch ( GuzzleException | RuntimeException ) {
			if ( $this->deadline !== null && hrtime( true ) >= $this->deadline ) {
				throw new ProviderUnavailable( 'The lookup timed out.', ProviderUnavailable::BUDGET_EXHAUSTED );
			}
			// Transport exceptions can include the URL with credentials.
			throw new ProviderUnavailable( 'The book provider request failed.' );
		}

		if ( $content === '' || strlen( $content ) > self::MAX_BYTES ) {
			throw new ProviderUnavailable( 'The book provider returned an empty or oversized response.' );
		}
		return $content;
	}
}
