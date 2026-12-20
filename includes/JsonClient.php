<?php

namespace MediaWiki\Extension\BookPlus;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use RuntimeException;

final class JsonClient {
	private const MAX_BYTES = 512 * 1024;

	public function __construct( private readonly ClientInterface $http ) {
	}

	/** @throws ProviderUnavailable */
	public function get( string $endpoint, array $query ): array {
		try {
			$response = $this->http->request( 'GET', $endpoint, [
				'query' => $query,
				'headers' => [ 'Accept' => 'application/json' ],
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

		$payload = strlen( $content ) <= self::MAX_BYTES ? json_decode( $content, true, 64 ) : null;
		if ( !is_array( $payload ) ) {
			throw new ProviderUnavailable( 'The book provider returned an unusable response.' );
		}
		return $payload;
	}
}
