( function () {
	'use strict';

	function element( tag, className, text ) {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function sourceLink( url, message ) {
		const link = element( 'a', 'external', mw.msg( message ) );
		link.href = url;
		link.rel = 'noreferrer';
		return link;
	}

	function image( className, url, alt ) {
		const img = element( 'img', className );
		img.alt = alt;
		img.referrerPolicy = 'no-referrer';
		img.src = url;
		return img;
	}

	function addAttribution( source, data ) {
		if ( data.attributionImageUrl && !source.querySelector( '.bookplus-attribution' ) ) {
			source.append( image( 'bookplus-attribution', data.attributionImageUrl,
				mw.msg( data.attributionMessage ) ) );
		}
	}

	function showDetails( card, book, isbn ) {
		const info = card.querySelector( '.cdx-card__text' );
		const title = element( 'h3', 'cdx-card__text__title', book.title );
		title.dir = 'auto';
		const details = element( 'dl', 'bookplus-details' );
		[
			[ 'bookplus-authors', book.authors ],
			[ 'bookplus-publisher', book.publisher ],
			[ book.publishedMessage, book.published ],
			[ 'bookplus-pages', book.pages ],
			[ 'bookplus-isbn', isbn ]
		].forEach( ( [ key, value ] ) => {
			if ( value ) {
				const dd = element( 'dd', '', value );
				dd.dir = key === 'bookplus-isbn' ? 'ltr' : 'auto';
				details.append( element( 'dt', '', mw.msg( key ) ), dd );
			}
		} );
		info.replaceChildren( title, details );
		if ( book.description ) {
			const description = element( 'p', 'cdx-card__text__description', book.description );
			description.dir = 'auto';
			info.append( description );
		}
		const source = element( 'p', 'bookplus-source' );
		source.append( sourceLink( book.sourceUrl, book.sourceMessage ) );
		addAttribution( source, book );
		info.append( source );
		info.removeAttribute( 'aria-hidden' );
		card.classList.remove( 'bookplus-loading' );
		card.setAttribute( 'aria-busy', 'false' );
	}

	function coverButton( img, title, largeUrl ) {
		const button = element( 'button', 'bookplus-zoom' );
		const label = mw.msg( 'bookplus-enlarge-cover', title );
		button.type = 'button';
		button.title = label;
		button.setAttribute( 'aria-label', label );
		button.setAttribute( 'aria-haspopup', 'dialog' );
		button.append( img );
		button.addEventListener( 'click', () => {
			const dialog = element( 'dialog', 'bookplus-viewer' );
			dialog.setAttribute( 'aria-label', label );
			const close = element( 'button', 'bookplus-close', '×' );
			close.type = 'button';
			close.setAttribute( 'aria-label', mw.msg( 'bookplus-close-cover' ) );
			const preview = img.cloneNode();
			preview.className = 'bookplus-preview';
			preview.alt = title;
			dialog.append( close, preview );
			close.addEventListener( 'click', () => dialog.close() );
			dialog.addEventListener( 'click', ( event ) => {
				if ( event.target === dialog ) {
					dialog.close();
				}
			} );
			dialog.addEventListener( 'close', () => dialog.remove(), { once: true } );
			document.body.append( dialog );
			dialog.showModal();

			// Keep the loaded thumbnail visible until a larger image is available.
			if ( largeUrl && largeUrl !== img.src ) {
				const large = image( 'bookplus-preview', largeUrl, title );
				large.onload = () => {
					if ( dialog.open && large.naturalWidth > img.naturalWidth ) {
						preview.replaceWith( large );
					}
				};
			}
		} );
		return button;
	}

	function showCover( card, data ) {
		const slot = card.querySelector( '.bookplus-cover' );
		function fallback() {
			slot.className = 'bookplus-cover bookplus-cover--placeholder';
		}
		if ( !data || !data.coverUrl ) {
			fallback();
			return;
		}
		const img = image( 'bookplus-cover', data.coverUrl, '' );
		const timeout = setTimeout( () => {
			img.onload = img.onerror = null;
			fallback();
		}, 8000 );
		img.onerror = () => {
			clearTimeout( timeout );
			fallback();
		};
		img.onload = () => {
			clearTimeout( timeout );
			const title = card.querySelector( '.cdx-card__text__title' ).textContent;
			slot.replaceWith( coverButton( img, title, data.largeCoverUrl ) );
			if ( data.coverSourceUrl ) {
				const source = card.querySelector( '.bookplus-source' );
				source.append( sourceLink( data.coverSourceUrl, 'bookplus-cover-source' ) );
				addAttribution( source, data );
			}
		};
	}

	function unavailable( card ) {
		const icon = element( 'span', 'cdx-message__icon' );
		icon.setAttribute( 'aria-hidden', 'true' );
		card.className = 'bookplus cdx-message';
		card.replaceChildren( icon, element( 'div', 'cdx-message__content', mw.msg( 'bookplus-unavailable' ) ) );
		card.setAttribute( 'aria-busy', 'false' );
	}

	function load( card ) {
		const api = new mw.Api();
		const isbn = card.dataset.isbn;
		const params = { action: 'bookplus', isbn: isbn, formatversion: 2 };
		api.get( params, { timeout: 10000 } ).then( ( result ) => {
			const data = result.bookplus;
			if ( !data || !data.book ) {
				unavailable( card );
				return;
			}
			showDetails( card, data.book, isbn );
			if ( !data.covercontinue ) {
				showCover( card, data.book );
				return;
			}
			api.get( Object.assign( { covercontinue: data.covercontinue }, params ), { timeout: 10000 } )
				.then( ( response ) => showCover( card, response.bookplus ), () => showCover( card ) );
		}, () => unavailable( card ) );
	}

	$( () => {
		document.querySelectorAll( '.bookplus-loading[data-isbn]' ).forEach( load );
	} );
}() );
