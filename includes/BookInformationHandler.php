<?php

namespace MediaWiki\Extension\BookPlus;

use MediaWiki\Hook\BookInformationHook;
use MediaWiki\Html\Html;
use MediaWiki\Output\OutputPage;

final class BookInformationHandler implements BookInformationHook {
	public function __construct( private readonly BookLookup $lookup ) {
	}

	/** @inheritDoc */
	public function onBookInformation( $isbn, $output ): void {
		// MediaWiki also calls this hook after warning about an invalid ISBN.
		$canonicalIsbn = Isbn::canonicalize( $isbn );
		if ( $canonicalIsbn === null ) {
			return;
		}

		$book = $this->lookup->findBook( $canonicalIsbn );
		if ( $book === null ) {
			$output->addHTML( Html::element( 'p', [], $output->msg( 'bookplus-unavailable' )->text() ) );
			return;
		}

		$output->addModuleStyles( 'ext.bookPlus.styles' );
		$output->addHTML( $this->renderBook( $output, $book, $canonicalIsbn ) );
	}

	private function renderBook( OutputPage $output, Book $book, string $isbn ): string {
		$heading = Html::element( 'h2', [], $output->msg( 'bookplus-heading' )->text() );
		$cover = $book->coverUrl === '' ? '' : Html::element( 'img', [
			'class' => 'bookplus-cover',
			'src' => $book->coverUrl,
			'alt' => '',
			'loading' => 'lazy',
			'referrerpolicy' => 'no-referrer',
		] );
		$details = '';
		foreach ( [
			'bookplus-authors' => $book->authors,
			'bookplus-publisher' => $book->publisher,
			$book->publishedMessage => $book->published,
			'bookplus-pages' => $book->pages,
			'bookplus-isbn' => $isbn,
		] as $label => $value ) {
			if ( $value !== '' ) {
				$details .= Html::element( 'dt', [], $output->msg( $label )->text() )
					. Html::element( 'dd', [], $value );
			}
		}
		$details = Html::rawElement( 'dl', [ 'class' => 'bookplus-details' ], $details );
		$description = $book->description === '' ? '' : Html::element( 'p', [], $book->description );
		$source = Html::element( 'a', [
			'class' => 'external',
			'href' => $book->sourceUrl,
			'rel' => 'noreferrer',
		], $output->msg( $book->sourceMessage )->text() );
		$attribution = $book->attributionImageUrl === '' ? '' : Html::element( 'img', [
			'class' => 'bookplus-attribution',
			'src' => $book->attributionImageUrl,
			'alt' => $output->msg( $book->attributionMessage )->text(),
			'referrerpolicy' => 'no-referrer',
		] );

		$info = Html::element( 'h3', [], $book->title ) . $details . $description
			. Html::rawElement( 'p', [], $source . $attribution );
		$card = $cover . Html::rawElement( 'div', [ 'class' => 'bookplus-info' ], $info );
		return Html::rawElement(
			'section',
			[ 'class' => 'bookplus' ],
			$heading . Html::rawElement( 'div', [ 'class' => 'bookplus-card' ], $card )
		);
	}
}
