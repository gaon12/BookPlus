<?php

namespace MediaWiki\Extension\BookPlus;

interface BookProvider {
	/**
	 * Look up a validated, canonical ISBN-13. Return null when no exact edition is present
	 * or this provider does not cover the ISBN.
	 *
	 * @throws ProviderUnavailable when the request fails or the response cannot be used
	 */
	public function findBook( string $isbn ): ?Book;
}
