<?php

namespace MediaWiki\Extension\BookPlus;

/** Bind the remaining catalogs and the original expiry to one ISBN across API requests. */
final class CoverContinuation {
	public function __construct( private readonly string $secret ) {
	}

	public function issue( string $isbn, float $expires, array $remaining ): string {
		$data = base64_encode( json_encode( [ $expires, $remaining ], JSON_THROW_ON_ERROR ) );
		return $data . '.' . $this->signature( $isbn, $data );
	}

	/** @return array{float,list<string>}|null */
	public function read( string $isbn, string $token ): ?array {
		if ( strlen( $token ) > 1024 || !str_contains( $token, '.' ) ) {
			return null;
		}
		[ $data, $signature ] = explode( '.', $token, 2 );
		if ( !hash_equals( $this->signature( $isbn, $data ), $signature ) ) {
			return null;
		}
		[ $expires, $remaining ] = json_decode( base64_decode( $data ), true, 8, JSON_THROW_ON_ERROR );
		return $expires > microtime( true ) ? [ $expires, $remaining ] : null;
	}

	private function signature( string $isbn, string $data ): string {
		return hash_hmac( 'sha256', "BookPlus:cover:$isbn:$data", $this->secret );
	}
}
