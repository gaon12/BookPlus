<?php

namespace MediaWiki\Extension\BookPlus;

use MediaWiki\Html\Html;
use MediaWiki\Output\OutputPage;
use MediaWiki\Specials\Hook\BookInformationHook;

final class BookInformationHandler implements BookInformationHook {
	public function __construct( private readonly BookProvider $lookup ) {
	}

	/** @inheritDoc */
	public function onBookInformation( $isbn, $output ): void {
		// MediaWiki also calls this hook after warning about an invalid ISBN.
		$canonicalIsbn = Isbn::canonicalize( $isbn );
		if ( $canonicalIsbn === null ) {
			return;
		}

		$output->addModuleStyles( 'ext.bookPlus.styles' );
		$book = $this->lookup->findBook( $canonicalIsbn );
		if ( $book === null ) {
			$icon = Html::element( 'span', [ 'class' => 'cdx-message__icon', 'aria-hidden' => 'true' ] );
			$message = Html::element(
				'div',
				[ 'class' => 'cdx-message__content' ],
				$output->msg( 'bookplus-unavailable' )->text()
			);
			$output->addHTML( Html::rawElement( 'div', [ 'class' => 'bookplus cdx-message' ], $icon . $message ) );
			return;
		}

		$output->addHTML( $this->renderBook( $output, $book, $canonicalIsbn ) );
	}

	private function renderBook( OutputPage $output, Book $book, string $isbn ): string {
		$heading = Html::element( 'h2', [], $output->msg( 'bookplus-heading' )->text() );
		$cover = $book->coverUrl === ''
			? Html::element( 'span', [
				'class' => 'bookplus-cover bookplus-cover--placeholder',
				'aria-hidden' => 'true',
			] )
			: Html::element( 'img', [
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
					. Html::element( 'dd', [ 'dir' => $label === 'bookplus-isbn' ? 'ltr' : 'auto' ], $value );
			}
		}
		$details = Html::rawElement( 'dl', [ 'class' => 'bookplus-details' ], $details );
		$description = $book->description === '' ? '' : Html::element( 'p', [
			'class' => 'cdx-card__text__description',
			'dir' => 'auto',
		], $book->description );
		$source = Html::element( 'a', [
			'class' => 'external',
			'href' => $book->sourceUrl,
			'rel' => 'noreferrer',
		], $output->msg( $book->sourceMessage )->text() );
		if ( $book->coverSourceUrl !== '' ) {
			$source .= Html::element( 'a', [
				'class' => 'external',
				'href' => $book->coverSourceUrl,
				'rel' => 'noreferrer',
			], $output->msg( 'bookplus-cover-source' )->text() );
		}
		$attribution = $book->attributionImageUrl === '' ? '' : Html::element( 'img', [
			'class' => 'bookplus-attribution',
			'src' => $book->attributionImageUrl,
			'alt' => $output->msg( $book->attributionMessage )->text(),
			'referrerpolicy' => 'no-referrer',
		] );

		$title = Html::element( 'h3', [ 'class' => 'cdx-card__text__title', 'dir' => 'auto' ], $book->title );
		$info = $title . $details . $description
			. Html::rawElement( 'p', [ 'class' => 'bookplus-source' ], $source . $attribution );
		$card = $cover . Html::rawElement( 'div', [ 'class' => 'cdx-card__text' ], $info );
		return Html::rawElement(
			'section',
			[ 'class' => 'bookplus' ],
			$heading . Html::rawElement( 'div', [ 'class' => 'cdx-card bookplus-card' ], $card )
		);
	}
}
