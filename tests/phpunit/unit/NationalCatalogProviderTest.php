<?php

namespace MediaWiki\Extension\BookPlus\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use MediaWiki\Extension\BookPlus\Book;
use MediaWiki\Extension\BookPlus\CatalogClient;
use MediaWiki\Extension\BookPlus\Provider\NationalDietLibraryProvider;
use MediaWiki\Extension\BookPlus\Provider\SruBookProvider;
use MediaWiki\Extension\BookPlus\ProviderUnavailable;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\BookPlus\Book
 * @covers \MediaWiki\Extension\BookPlus\CatalogClient
 * @covers \MediaWiki\Extension\BookPlus\Isbn
 * @covers \MediaWiki\Extension\BookPlus\Provider\NationalDietLibraryProvider
 * @covers \MediaWiki\Extension\BookPlus\Provider\SruBookProvider
 * @covers \MediaWiki\Extension\BookPlus\ProviderUnavailable
 */
final class NationalCatalogProviderTest extends TestCase {
	public function testFrenchCatalogUsesExactIsbnAndOfficialRecordLink(): void {
		$client = $this->sru( <<<'XML'
			<dc:identifier>http://catalogue.bnf.fr/ark:/12148/cb41023439w</dc:identifier>
			<dc:identifier>ISBN 9782070612758</dc:identifier>
			<dc:title>Le petit prince</dc:title>
			<dc:creator>Antoine de Saint-Exupéry</dc:creator>
			<dc:publisher>Gallimard</dc:publisher>
			<dc:date>2007</dc:date>
			<dc:format>1 vol. (113 p.) ; 18 cm</dc:format>
			XML );
		$book = SruBookProvider::france( $client )->findBook( '9782070612758' );
		$this->assertInstanceOf( Book::class, $book );
		$this->assertSame( 'Le petit prince', $book->title );
		$this->assertSame( 'Antoine de Saint-Exupéry', $book->authors );
		$this->assertSame( '113', $book->pages );
		$this->assertSame( 'https://catalogue.bnf.fr/ark:/12148/cb41023439w', $book->sourceUrl );
	}

	public function testGermanCatalogReadsQualifiedIsbnAndCatalogId(): void {
		$client = $this->sru( <<<'XML'
			<dc:identifier xsi:type="tel:ISBN">978-3-518-42438-4 kart.</dc:identifier>
			<dc:identifier xsi:type="dnb:IDN">104663948X</dc:identifier>
			<dc:title>Dmitri</dc:title>
			<dc:format>303 S.</dc:format>
			XML );
		$book = SruBookProvider::germany( $client )->findBook( '9783518424384' );
		$this->assertInstanceOf( Book::class, $book );
		$this->assertSame( 'Dmitri', $book->title );
		$this->assertSame( '303', $book->pages );
		$this->assertSame( 'https://d-nb.info/104663948X', $book->sourceUrl );
	}

	public function testSruDoesNotAcceptAnUnrelatedEdition(): void {
		$client = $this->sru( '<dc:identifier>ISBN 9782070612758</dc:identifier><dc:title>Le petit prince</dc:title>' );
		$this->assertNull( SruBookProvider::france( $client )->findBook( '9783518424384' ) );
	}

	public function testJapaneseCatalogReadsRssMetadata(): void {
		$client = $this->client( <<<'XML'
			<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"
				xmlns:dcterms="http://purl.org/dc/terms/" xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">
				<channel><item>
					<title>吾輩は猫である</title>
					<link>https://ndlsearch.ndl.go.jp/books/R100000002-I000000000000</link>
					<dc:creator>夏目漱石</dc:creator>
					<dc:publisher>新潮社</dc:publisher>
					<dcterms:issued>2003</dcterms:issued>
					<dcterms:identifier rdf:datatype="http://ndl.go.jp/dcndl/terms/ISBN">
						978-4-10-101001-4
					</dcterms:identifier>
				</item></channel>
			</rss>
			XML );
		$book = ( new NationalDietLibraryProvider( $client ) )->findBook( '9784101010014' );
		$this->assertInstanceOf( Book::class, $book );
		$this->assertSame( '吾輩は猫である', $book->title );
		$this->assertSame( '夏目漱石', $book->authors );
		$this->assertSame( '2003', $book->published );
		$this->assertStringStartsWith( 'https://ndlsearch.ndl.go.jp/books/', $book->sourceUrl );
	}

	public function testCatalogClientRejectsXmlWithADoctype(): void {
		$client = $this->client( '<!DOCTYPE rss><rss><channel/></rss>' );
		$this->expectException( ProviderUnavailable::class );
		$client->getXml( 'https://example.test/catalog', [] );
	}

	private function sru( string $record ): CatalogClient {
		return $this->client( <<<XML
			<searchRetrieveResponse xmlns="http://www.loc.gov/zing/srw/">
				<records><record><recordData>
					<dcRecord xmlns:dc="http://purl.org/dc/elements/1.1/"
						xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
						$record
					</dcRecord>
				</recordData></record></records>
			</searchRetrieveResponse>
			XML );
	}

	private function client( string $body ): CatalogClient {
		$stack = HandlerStack::create( new MockHandler( [ new Response( 200, [], $body ) ] ) );
		return new CatalogClient( new Client( [ 'handler' => $stack ] ) );
	}
}
