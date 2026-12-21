<?php

namespace MediaWiki\Extension\BookPlus;

use Wikimedia\ObjectCache\WANObjectCache;

final class CachedBookProvider implements BookProvider {
	public function __construct(
		private readonly WANObjectCache $cache,
		private readonly string $providerId,
		private readonly BookProvider $provider,
	) {
	}

	public function findBook( string $isbn ): ?Book {
		$key = $this->cache->makeKey( 'bookplus', 'v1', $this->providerId, $isbn );
		$fields = $this->cache->getWithSetCallback(
			$key,
			WANObjectCache::TTL_DAY,
			function ( $old, &$ttl ) use ( $isbn ): array {
				try {
					$book = $this->provider->findBook( $isbn );
				} catch ( ProviderUnavailable $error ) {
					$ttl = $error->getCode() === ProviderUnavailable::BUDGET_EXHAUSTED
						? WANObjectCache::TTL_UNCACHEABLE
						: 60;
					return [];
				}
				if ( $book === null ) {
					$ttl = 900;
					return [];
				}
				return get_object_vars( $book );
			},
			[ 'lockTSE' => 5 ]
		);
		return $fields ? new Book( ...$fields ) : null;
	}
}
