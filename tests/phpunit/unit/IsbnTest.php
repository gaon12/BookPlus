<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use MediaWiki\Extension\BookPlus\Isbn;
use PHPUnit\Framework\TestCase;

/** @covers \MediaWiki\Extension\BookPlus\Isbn */
final class IsbnTest extends TestCase {
	public function testIsbn10AndIsbn13ShareTheSameCanonicalNumber(): void {
		$this->assertSame( '9780804429573', Isbn::canonicalize( '0-8044-2957-x' ) );
		$this->assertSame( '9780804429573', Isbn::canonicalize( '978 0 8044 2957 3' ) );
		$this->assertSame( '080442957X', Isbn::toIsbn10( '9780804429573' ) );
		$this->assertNull( Isbn::toIsbn10( '9791168473696' ) );
	}

	public function testInvalidInputIsRejected(): void {
		$this->assertNull( Isbn::canonicalize( '9780804429574' ) );
		$this->assertNull( Isbn::canonicalize( '1234567890128' ) );
		$this->assertNull( Isbn::canonicalize( '9780804429573&key=other' ) );
	}
}
