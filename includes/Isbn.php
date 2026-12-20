<?php

namespace MediaWiki\Extension\BookPlus;

final class Isbn {
	/** Return a valid ISBN-13, converting equivalent ISBN-10 values. */
	public static function canonicalize( string $isbn ): ?string {
		$isbn = strtoupper( preg_replace( '/[\s-]+/', '', $isbn ) );
		if ( preg_match( '/^97[89][0-9]{10}$/D', $isbn ) ) {
			return self::addIsbn13CheckDigit( substr( $isbn, 0, 12 ) ) === $isbn ? $isbn : null;
		}

		if ( !preg_match( '/^[0-9]{9}[0-9X]$/D', $isbn ) ) {
			return null;
		}

		$stem = '978' . substr( $isbn, 0, 9 );
		$isbn13 = self::addIsbn13CheckDigit( $stem );
		return self::toIsbn10( $isbn13 ) === $isbn ? $isbn13 : null;
	}

	/** Only ISBNs in the 978 range have an ISBN-10 equivalent. */
	public static function toIsbn10( string $isbn13 ): ?string {
		if ( !str_starts_with( $isbn13, '978' ) ) {
			return null;
		}

		$stem = substr( $isbn13, 3, 9 );
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += (int)$stem[$i] * ( $i + 1 );
		}

		$digit = $sum % 11;
		return $stem . ( $digit === 10 ? 'X' : $digit );
	}

	private static function addIsbn13CheckDigit( string $stem ): string {
		$sum = 0;
		for ( $i = 0; $i < 12; $i++ ) {
			$sum += (int)$stem[$i] * ( $i % 2 === 0 ? 1 : 3 );
		}
		return $stem . ( ( 10 - $sum % 10 ) % 10 );
	}
}
