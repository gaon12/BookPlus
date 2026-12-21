<?php

namespace MediaWiki\Extension\BookPlus;

use MediaWiki\Html\Html;
use MediaWiki\Specials\Hook\BookInformationHook;

final class BookInformationHandler implements BookInformationHook {
	/** @inheritDoc */
	public function onBookInformation( $isbn, $output ): void {
		// MediaWiki also calls this hook after warning about an invalid ISBN.
		$canonicalIsbn = Isbn::canonicalize( $isbn );
		if ( $canonicalIsbn === null ) {
			return;
		}

		$output->addModuleStyles( 'ext.bookPlus.styles' );
		$output->addModules( 'ext.bookPlus' );
		$heading = Html::element( 'h2', [], $output->msg( 'bookplus-heading' )->text() );
		$cover = Html::element( 'span', [
			'class' => 'bookplus-cover bookplus-skeleton',
			'aria-hidden' => 'true',
		] );
		$line = Html::element( 'span', [ 'class' => 'bookplus-line bookplus-skeleton' ] );
		$details = Html::rawElement( 'div', [
			'class' => 'cdx-card__text',
			'aria-hidden' => 'true',
		], str_repeat( $line, 4 ) . Html::element( 'span', [ 'dir' => 'ltr' ], 'ISBN ' . $canonicalIsbn ) );
		$card = Html::rawElement( 'div', [
			'class' => 'cdx-card bookplus-card',
		], $cover . $details );
		$output->addHTML( Html::rawElement( 'section', [
			'class' => 'bookplus bookplus-loading',
			'data-isbn' => $canonicalIsbn,
			'aria-label' => $output->msg( 'bookplus-heading' )->text(),
			'aria-live' => 'polite',
			'aria-busy' => 'true',
		], $heading . $card ) );
	}
}
