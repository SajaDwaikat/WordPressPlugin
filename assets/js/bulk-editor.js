/*
 * Site Owner SEO: Bulk editor.
 * - keeps what was typed in the browser (sessionStorage) while the person changes language, searches or moves
 *   between pages, and shows how many pages have unsaved changes, per language
 * - updates the length counter under each box while typing
 * - sends all changes with one button
 * Text is only ever read or written as text, never as HTML.
 */
( function () {
	'use strict';

	var KEY = 'sosBulkChanges';
	var bar = document.getElementById( 'sos-bulk-save' );
	if ( ! bar ) {
		return;
	}
	var table = document.querySelector( '.sos-bulk-table' );
	var tabs = Array.prototype.slice.call( document.querySelectorAll( '[data-pending-for]' ) );
	var langs = {};
	try {
		langs = JSON.parse( bar.getAttribute( 'data-langs' ) || '{}' ) || {};
	} catch ( e ) {
		langs = {};
	}
	var currentLang = ( bar.querySelector( 'input[name="sos_lang"]' ) || {} ).value || '';
	var leaving = false;
	var saving = false;

	function load() {
		try {
			var data = JSON.parse( window.sessionStorage.getItem( KEY ) || '{}' );
			return data && 'object' === typeof data ? data : {};
		} catch ( e ) {
			return {};
		}
	}
	function store( data ) {
		try {
			window.sessionStorage.setItem( KEY, JSON.stringify( data ) );
		} catch ( e ) {
			// Storage can be unavailable; the changes then live only on this page load.
		}
	}
	var state = load();

	// After a save, forget what was saved. Pages that failed (listed by the server) stay.
	var notice = document.getElementById( 'sos-bulk-notice' );
	if ( notice ) {
		var keep = ( notice.getAttribute( 'data-keep' ) || '' ).split( ',' ).filter( Boolean );
		Object.keys( state ).forEach( function ( id ) {
			if ( keep.indexOf( id ) === -1 ) {
				delete state[ id ];
			}
		} );
		store( state );
	}

	function counter( el, value ) {
		var kind = el.getAttribute( 'data-for' );
		var min = parseInt( el.getAttribute( 'data-min' ), 10 );
		var max = parseInt( el.getAttribute( 'data-max' ), 10 );
		var text = value.trim();
		var len = Array.from ? Array.from( text ).length : text.length; // Characters, not code units.
		var st = 'good';
		var label = table.getAttribute( 'data-t-good' );
		if ( 0 === len ) {
			st = 'empty';
			label = table.getAttribute( 'data-t-empty' );
		} else if ( len < min ) {
			st = 'too_short';
			label = table.getAttribute( 'data-t-short' );
		} else if ( len > max ) {
			st = 'too_long';
			label = table.getAttribute( 'data-t-long' );
		}
		el.textContent = len + ' / ' + max + ' · ' + label;
		el.className = 'sos-bulk-count sos-state-' + st;
		return kind;
	}

	function rowFields( tr ) {
		return {
			title: tr.querySelector( '.sos-bulk-title' ),
			desc: tr.querySelector( '.sos-bulk-desc' )
		};
	}

	function refreshRow( tr ) {
		var f = rowFields( tr );
		if ( ! f.title || ! f.desc ) {
			return;
		}
		var counts = tr.querySelectorAll( '.sos-bulk-count' );
		Array.prototype.forEach.call( counts, function ( c ) {
			counter( c, 'title' === c.getAttribute( 'data-for' ) ? f.title.value : f.desc.value );
		} );
		var id = tr.getAttribute( 'data-id' );
		var tag = tr.querySelector( '.sos-changed-tag' );
		var changed = !! state[ id ];
		tr.classList.toggle( 'is-changed', changed );
		if ( tag ) {
			tag.hidden = ! changed;
		}
	}

	function summary() {
		var ids = Object.keys( state );
		var total = ids.length;
		var per = {};
		ids.forEach( function ( id ) {
			var l = state[ id ].lang || '';
			per[ l ] = ( per[ l ] || 0 ) + 1;
		} );
		bar.hidden = 0 === total;
		var count = document.getElementById( 'sos-bulk-count' );
		var split = document.getElementById( 'sos-bulk-split' );
		var submit = document.getElementById( 'sos-bulk-submit' );
		count.textContent = 1 === total ? bar.getAttribute( 'data-one' ) : bar.getAttribute( 'data-many' ).replace( '%s', String( total ) );
		submit.textContent = 1 === total ? bar.getAttribute( 'data-save-one' ) : bar.getAttribute( 'data-save-many' ).replace( '%s', String( total ) );
		var parts = [];
		Object.keys( per ).forEach( function ( l ) {
			parts.push( ( langs[ l ] || l ) + ' ' + per[ l ] );
		} );
		split.textContent = parts.length > 1 || ( parts.length && Object.keys( langs ).length > 1 ) ? parts.join( ', ' ) + ' ·' : '';
		tabs.forEach( function ( tab ) {
			var n = per[ tab.getAttribute( 'data-pending-for' ) ] || 0;
			tab.hidden = 0 === n;
			tab.textContent = n ? String( n ) : '';
		} );
	}

	function onInput( tr ) {
		var f = rowFields( tr );
		var id = tr.getAttribute( 'data-id' );
		var same = f.title.value === ( f.title.getAttribute( 'data-initial' ) || '' ) && f.desc.value === ( f.desc.getAttribute( 'data-initial' ) || '' );
		if ( same ) {
			delete state[ id ];
		} else {
			state[ id ] = { title: f.title.value, description: f.desc.value, lang: currentLang };
		}
		store( state );
		refreshRow( tr );
		summary();
	}

	if ( table ) {
		Array.prototype.forEach.call( table.querySelectorAll( 'tbody tr[data-id]' ), function ( tr ) {
			var f = rowFields( tr );
			if ( ! f.title || ! f.desc ) {
				return;
			}
			var id = tr.getAttribute( 'data-id' );
			if ( state[ id ] ) {
				f.title.value = state[ id ].title;
				f.desc.value = state[ id ].description;
			}
			refreshRow( tr );
			f.title.addEventListener( 'input', function () {
				onInput( tr );
			} );
			f.desc.addEventListener( 'input', function () {
				onInput( tr );
			} );
		} );
	}
	summary();

	document.getElementById( 'sos-bulk-discard' ).addEventListener( 'click', function () {
		state = {};
		store( state );
		if ( table ) {
			Array.prototype.forEach.call( table.querySelectorAll( 'tbody tr[data-id]' ), function ( tr ) {
				var f = rowFields( tr );
				if ( f.title && f.desc ) {
					f.title.value = f.title.getAttribute( 'data-initial' ) || '';
					f.desc.value = f.desc.getAttribute( 'data-initial' ) || '';
					refreshRow( tr );
				}
			} );
		}
		summary();
	} );

	bar.addEventListener( 'submit', function () {
		var out = {};
		Object.keys( state ).forEach( function ( id ) {
			out[ id ] = { title: state[ id ].title, description: state[ id ].description };
		} );
		document.getElementById( 'sos-bulk-changes' ).value = JSON.stringify( out );
		saving = true;
	} );

	// Moving inside the editor (language, search, page) keeps the changes, so it needs no warning.
	var filter = document.getElementById( 'sos-bulk-filter' );
	if ( filter ) {
		filter.addEventListener( 'submit', function () {
			leaving = true;
		} );
		var show = document.getElementById( 'sos-bulk-show' );
		if ( show ) {
			show.addEventListener( 'change', function () {
				leaving = true;
				filter.submit();
			} );
		}
		var apply = filter.querySelector( '.sos-bulk-apply' );
		if ( apply ) {
			apply.hidden = true; // The list changes when the choice changes, and Enter searches.
		}
	}
	document.addEventListener( 'click', function ( event ) {
		var a = event.target.closest ? event.target.closest( '.sos-seg-item, .sos-pager a, .sos-lang-list a' ) : null;
		if ( a ) {
			leaving = true;
		}
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( ! saving && ! leaving && Object.keys( state ).length ) {
			event.preventDefault();
			event.returnValue = bar.getAttribute( 'data-leave' ) || '';
		}
	} );
}() );
