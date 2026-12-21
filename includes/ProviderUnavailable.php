<?php

namespace MediaWiki\Extension\BookPlus;

use RuntimeException;

final class ProviderUnavailable extends RuntimeException {
	/** The caller ran out of time. Other readers may still reach this catalog. */
	public const BUDGET_EXHAUSTED = 1;
}
