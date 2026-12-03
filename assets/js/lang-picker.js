/*
 * Site Owner SEO: language list with search. Works without this script (a plain list of links);
 * the script only adds the search box and closing the list with Escape or a click elsewhere.
 */
( function () {
	'use strict';
	Array.prototype.forEach.call( document.querySelectorAll( '.sos-lang-dd' ), function ( dd ) {
		var search = dd.querySelector( '.sos-lang-search' );
		var items = Array.prototype.slice.call( dd.querySelectorAll( '.sos-lang-list > li' ) );
		var none = dd.querySelector( '.sos-lang-none' );
		if ( search ) {
			search.addEventListener( 'input', function () {
				var q = search.value.trim().toLowerCase();
				var shown = 0;
				items.forEach( function ( li ) {
					var a = li.querySelector( 'a' );
					var match = '' === q || ( a.getAttribute( 'data-name' ) || '' ).indexOf( q ) !== -1;
					li.hidden = ! match;
					shown += match ? 1 : 0;
				} );
				if ( none ) {
					none.hidden = shown > 0;
				}
			} );
		}
		dd.addEventListener( 'toggle', function () {
			if ( dd.open && search ) {
				search.focus();
			}
		} );
		dd.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && dd.open ) {
				dd.open = false;
				var summary = dd.querySelector( 'summary' );
				if ( summary ) {
					summary.focus();
				}
			}
		} );
		document.addEventListener( 'click', function ( event ) {
			if ( dd.open && ! dd.contains( event.target ) ) {
				dd.open = false;
			}
		} );
	} );
}() );
