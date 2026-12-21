<?php

namespace MediaWiki\Extension\BookPlus;

/** Display fields for one edition, with an optional cover from a second source. */
final class Book {
	public function __construct(
		public readonly string $title,
		public readonly string $sourceMessage,
		public readonly string $sourceUrl,
		public readonly string $authors = '',
		public readonly string $publisher = '',
		public readonly string $published = '',
		public readonly string $pages = '',
		public readonly string $description = '',
		public readonly string $coverUrl = '',
		public readonly string $attributionImageUrl = '',
		public readonly string $attributionMessage = '',
		public readonly string $publishedMessage = 'bookplus-published',
		public readonly string $coverSourceUrl = '',
		public readonly string $largeCoverUrl = '',
	) {
	}

	/** Use a cover from another provider without changing the bibliographic record. */
	public function withCoverFrom( Book $coverBook ): self {
		return new self( ...array_replace( get_object_vars( $this ), [
			'coverUrl' => $coverBook->coverUrl,
			'largeCoverUrl' => $coverBook->largeCoverUrl,
			'coverSourceUrl' => $coverBook->sourceUrl,
			'attributionImageUrl' => $this->attributionImageUrl ?: $coverBook->attributionImageUrl,
			'attributionMessage' => $this->attributionMessage ?: $coverBook->attributionMessage,
		] ) );
	}

	public static function text( mixed $value ): string {
		return is_string( $value ) || is_int( $value ) ? trim( (string)$value ) : '';
	}

	/** Convert a description with HTML markup to text for escaped rendering. */
	public static function description( mixed $value ): string {
		$text = preg_replace( '#<br\s*/?>|</p>#i', ' ', self::text( $value ) );
		return trim( html_entity_decode( strip_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** Accept only known provider hosts and upgrade their legacy HTTP links. */
	public static function httpsUrl( mixed $value, array $hosts ): string {
		$url = preg_replace( '#^http://#i', 'https://', self::text( $value ) );
		if ( !str_starts_with( $url, 'https://' ) ||
			preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ||
			!filter_var( $url, FILTER_VALIDATE_URL )
		) {
			return '';
		}
		$parts = parse_url( $url );
		if ( !in_array( strtolower( $parts['host'] ?? '' ), $hosts, true ) ||
			isset( $parts['user'] ) || isset( $parts['port'] )
		) {
			return '';
		}
		return $url;
	}
}
