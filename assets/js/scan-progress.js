/*
 * Site Owner SEO: reads the website's pages in the background and shows the progress on the dashboard.
 * Each step reads a couple of pages. When none are left the page reloads to show the full results.
 */
( function () {
	'use strict';

	var box = document.getElementById( 'sos-scan' );
	if ( ! box ) {
		return;
	}

	var data = box.dataset;
	var total = parseInt( data.total, 10 ) || 0;
	var bar = box.querySelector( 'progress' );
	var label = box.querySelector( '.sos-scan-count' );
	var steps = 0;
	var stuck = 0;
	var last = parseInt( data.pending, 10 );

	function show( pending ) {
		var done = Math.max( 0, total - pending );
		if ( bar ) {
			bar.max = total;
			bar.value = done;
		}
		if ( label ) {
			label.textContent = data.count.replace( '%1$s', String( done ) ).replace( '%2$s', String( total ) );
		}
	}

	function fail() {
		var note = box.querySelector( '.sos-scan-error' );
		if ( note ) {
			note.hidden = false;
		}
		if ( bar ) {
			bar.hidden = true;
		}
	}

	function step() {
		var body = new URLSearchParams();
		body.append( 'action', data.action );
		body.append( 'nonce', data.nonce );

		fetch( data.url, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( 'scan failed' );
				}
				var pending = result.data.pending;
				show( pending );
				stuck = pending >= last ? stuck + 1 : 0;
				last = pending;
				steps++;
				if ( 0 === pending ) {
					window.location.reload();
				} else if ( stuck >= 5 || steps > 5000 ) {
					fail(); // Nothing moves; stop instead of asking forever.
				} else {
					window.setTimeout( step, 300 );
				}
			} )
			.catch( fail );
	}

	show( last );
	step();
}() );
