<?php

namespace MediaWiki\Extension\BookPlus;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiMain;
use MediaWiki\Extension\BookPlus\Provider\CountryBookProvider;
use MediaWiki\MainConfigNames;
use Wikimedia\ParamValidator\ParamValidator;
use Wikimedia\ParamValidator\TypeDef\StringDef;

final class ApiBookPlus extends ApiBase {
	public function __construct(
		ApiMain $mainModule,
		string $moduleName,
		private readonly CountryBookProvider $lookup,
	) {
		parent::__construct( $mainModule, $moduleName );
	}

	/** @inheritDoc */
	public function execute(): void {
		$params = $this->extractRequestParams();
		$isbn = Isbn::canonicalize( $params['isbn'] );
		if ( $isbn === null ) {
			$this->dieWithError( 'bookplus-invalid-isbn', 'invalidisbn' );
		}
		if ( $this->getUser()->pingLimiter( 'bookplus' ) ) {
			$this->dieWithError( 'apierror-ratelimited', 'ratelimited', null, 429 );
		}
		$this->getMain()->setCacheMode( 'private' );
		$tokens = new CoverContinuation( $this->getConfig()->get( MainConfigNames::SecretKey ) );
		$data = [];
		if ( $params['covercontinue'] !== null ) {
			$state = $tokens->read( $isbn, $params['covercontinue'] );
			if ( $state === null ) {
				$this->dieWithError( 'bookplus-invalid-continuation', 'invalidcontinuation' );
			}
			[ $cover ] = $this->lookup->lookupStage( $isbn, $state[0], $state[1] );
			if ( $cover ) {
				$data = [
					'coverUrl' => $cover->coverUrl,
					'largeCoverUrl' => $cover->largeCoverUrl,
					'coverSourceUrl' => $cover->sourceUrl,
					'attributionImageUrl' => $cover->attributionImageUrl,
					'attributionMessage' => $cover->attributionMessage,
				];
			}
		} else {
			$expires = microtime( true ) + CountryBookProvider::LOOKUP_TIMEOUT_SECONDS;
			[ $book, $remaining ] = $this->lookup->lookupStage( $isbn, $expires );
			if ( $book ) {
				$data['book'] = get_object_vars( $book );
				if ( $remaining && microtime( true ) < $expires ) {
					$data['covercontinue'] = $tokens->issue( $isbn, $expires, $remaining );
				}
			}
		}
		$data['found'] = (bool)$data;
		$this->getResult()->addValue( null, $this->getModuleName(), $data );
	}

	/** @inheritDoc */
	protected function getAllowedParams(): array {
		return [
			'isbn' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => true,
				StringDef::PARAM_MAX_BYTES => 64,
			],
			'covercontinue' => [
				ParamValidator::PARAM_TYPE => 'string',
				StringDef::PARAM_MAX_BYTES => 1024,
			],
		];
	}
}
