<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MediaWiki\Extension\BookPlus\BookLookup;
use MediaWiki\Extension\BookPlus\BookProvider;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\CatalogClient
 * @covers \MediaWiki\Extension\BookPlus\BookLookup
 */
final class AdditionalCatalogTest extends TestCase {
	private array $history = [];

	private function client( array ...$responses ): CatalogClient {
		$queue = array_map( static fn ( $data ) => new Response( 200, [], json_encode( $data ) ), $responses );
		$stack = HandlerStack::create( new MockHandler( $queue ) );
		$stack->push( Middleware::history( $this->history ) );
		return new CatalogClient( new Client( [ 'handler' => $stack ] ) );
	}

	public function testDeadlineStopsFurtherLookupsAndLimitsRequestTime(): void {
		$provider = $this->createMock( BookProvider::class );
		$provider->expects( $this->never() )->method( 'findBook' );
		$this->assertNull( ( new BookLookup( [ $provider ] ) )->findBook( '9784101010014', 0 ) );
		$client = $this->client( [ null ] );
		$client->setDeadline( hrtime( true ) + 500_000_000 );
		$endpoint = 'https://example.test/books';
		$this->assertSame( [ null ], $client->getJson( $endpoint, [] ) );
		$this->assertLessThanOrEqual( 0.5, $this->history[0]['options']['timeout'] );
		$client->setDeadline( 0 );
		$this->expectException( ProviderUnavailable::class );
		$client->getJson( $endpoint, [] );
	}
}
