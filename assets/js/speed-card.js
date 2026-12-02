/*
 * Site Owner SEO: asks for the page speed in the background, one way of measuring after the other,
 * then reloads so the card shows the saved scores. A failure shows a plain message and a Retry button.
 */
( function () {
	'use strict';

	var card = document.getElementById( 'sos-speed' );
	if ( ! card || ! card.dataset.pending ) {
		return;
	}

	var data = card.dataset;
	var queue = data.pending.split( ',' ).filter( Boolean );
	var errorBox = card.querySelector( '.sos-speed-error' );
	var loading = card.querySelector( '.sos-speed-loading' );
	var failed = false;

	function ask( strategy, force ) {
		var body = new URLSearchParams();
		body.append( 'action', data.action );
		body.append( 'nonce', data.nonce );
		body.append( 'strategy', strategy );
		if ( force ) {
			body.append( 'force', '1' );
		}
		return fetch( data.url, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} );
	}

	function showError( reason ) {
		failed = true;
		if ( loading ) {
			loading.hidden = true;
		}
		if ( errorBox ) {
			errorBox.hidden = false;
			var note = errorBox.querySelector( '[data-reason="' + reason + '"]' ) || errorBox.querySelector( '[data-reason="network"]' );
			Array.prototype.forEach.call( errorBox.querySelectorAll( '[data-reason]' ), function ( el ) {
				el.hidden = el !== note;
			} );
		}
	}

	function run( force ) {
		failed = false;
		if ( errorBox ) {
			errorBox.hidden = true;
		}
		if ( loading ) {
			loading.hidden = false;
		}
		var chain = Promise.resolve();
		queue.forEach( function ( strategy ) {
			chain = chain.then( function () {
				if ( failed ) {
					return null;
				}
				return ask( strategy, force ).then( function ( answer ) {
					if ( ! answer || ! answer.success ) {
						showError( answer && answer.data && answer.data.reason ? answer.data.reason : 'network' );
					}
				} );
			} );
		} );
		chain.then( function () {
			if ( ! failed ) {
				window.location.reload();
			}
		} ).catch( function () {
			showError( 'network' );
		} );
	}

	var retry = card.querySelector( '.sos-speed-retry' );
	if ( retry ) {
		retry.addEventListener( 'click', function () {
			run( true );
		} );
	}
	run( false );
}() );
