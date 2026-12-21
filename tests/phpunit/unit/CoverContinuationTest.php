<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use MediaWiki\Extension\BookPlus\CoverContinuation;
use PHPUnit\Framework\TestCase;

/** @covers \MediaWiki\Extension\BookPlus\CoverContinuation */
final class CoverContinuationTest extends TestCase {
	public function testContinuationIsBoundToIsbnStateAndDeadline(): void {
		$tokens = new CoverContinuation( 'test-secret' );
		$isbn = '9784101010014';
		$expires = microtime( true ) + 8;
		$token = $tokens->issue( $isbn, $expires, [ 'open-library' ] );
		$this->assertSame( [ $expires, [ 'open-library' ] ], $tokens->read( $isbn, $token ) );
		$this->assertNull( $tokens->read( '9780980200447', $token ) );
		$this->assertNull( $tokens->read( $isbn, 'x' . $token ) );
		$this->assertNull( $tokens->read( $isbn, $tokens->issue( $isbn, 1, [ 'kakao' ] ) ) );
	}
}
