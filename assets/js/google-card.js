/*
 * Site Owner SEO: loads the "How Google sees you" card in the background, so the dashboard opens at once.
 * The server answers with ready, escaped HTML. "Check again now" and "Try again" ask Google again.
 */
( function () {
	'use strict';

	var card = document.getElementById( 'sos-google' );
	if ( ! card || ! card.dataset.action ) {
		return;
	}
	var body = card.querySelector( '.sos-google-body' );
	var data = card.dataset;

	function ask( force ) {
		var form = new URLSearchParams();
		form.append( 'action', data.action );
		form.append( 'nonce', data.nonce );
		if ( force ) {
			form.append( 'force', '1' );
		}
		card.setAttribute( 'aria-busy', 'true' );
		return fetch( data.url, { method: 'POST', credentials: 'same-origin', body: form } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( answer ) {
				if ( answer && answer.success && answer.data && typeof answer.data.html === 'string' ) {
					body.innerHTML = answer.data.html;
				}
			} )
			.catch( function () {
				// Leave what is shown; the next visit tries again.
			} )
			.then( function () {
				card.setAttribute( 'aria-busy', 'false' );
			} );
	}

	card.addEventListener( 'click', function ( event ) {
		var target = event.target;
		if ( target && target.classList && target.classList.contains( 'sos-google-refresh' ) ) {
			event.preventDefault();
			body.innerHTML = '<p class="sos-muted" role="status">' + ( body.getAttribute( 'data-wait' ) || '…' ) + '</p>';
			ask( true );
		}
	} );

	if ( data.loading === '1' ) {
		ask( false );
	}
}() );
