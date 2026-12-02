/*
 * Site Owner SEO: SEO Management page helpers.
 * - filters the list of pages while typing
 * - "Reset to default" empties a field, "Restore previous value" brings back what was saved
 * - warns before leaving the page with unsaved changes
 * Text is only ever read or written as text, never as HTML.
 */
( function () {
	'use strict';

	// 1. Find a page.
	var box = document.querySelector( '.sos-find' );
	if ( box ) {
		var input = document.getElementById( 'sos-find-q' );
		var items = Array.prototype.slice.call( box.querySelectorAll( '.sos-find-list > li' ) );
		var note = document.getElementById( 'sos-find-count' );
		var filter = function () {
			var q = input.value.trim().toLowerCase();
			var shown = 0;
			items.forEach( function ( li ) {
				var match = '' === q || ( li.getAttribute( 'data-find' ) || '' ).indexOf( q ) !== -1;
				li.hidden = ! match;
				if ( match ) {
					shown++;
				}
			} );
			if ( 0 === shown ) {
				note.textContent = box.dataset.none;
			} else if ( 1 === shown ) {
				note.textContent = box.dataset.one;
			} else {
				note.textContent = box.dataset.many.replace( '%s', String( shown ) );
			}
		};
		input.addEventListener( 'input', filter );
		filter();
		var current = box.querySelector( '.is-current' );
		if ( current && current.scrollIntoView ) {
			current.scrollIntoView( { block: 'nearest' } );
		}
	}

	// 2. Reset (fills the suggested value) and restore.
	var form = document.querySelector( '.sos-form' );
	if ( ! form ) {
		return;
	}
	var dirty = false;
	var saving = false;

	function field( id ) {
		return document.getElementById( id );
	}

	function refresh( el ) {
		var wrap = el.closest( '.sos-field' );
		var restore = wrap ? wrap.querySelector( '.sos-reset' ) : null;
		if ( restore ) {
			restore.hidden = el.value === ( el.getAttribute( 'data-initial' ) || '' );
		}
	}

	Array.prototype.forEach.call( form.querySelectorAll( '.sos-input[data-initial]' ), function ( el ) {
		el.addEventListener( 'input', function () {
			dirty = true;
			refresh( el );
		} );
	} );

	function setValue( el, value ) {
		el.value = value;
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) ); // Keeps the preview and counters in step.
		el.focus();
	}

	Array.prototype.forEach.call( form.querySelectorAll( '.sos-clear' ), function ( btn ) {
		btn.addEventListener( 'click', function () {
			var el = field( btn.getAttribute( 'data-target' ) );
			if ( el ) {
				setValue( el, el.getAttribute( 'data-default' ) || '' );
			}
		} );
	} );
	Array.prototype.forEach.call( form.querySelectorAll( '.sos-reset' ), function ( btn ) {
		btn.addEventListener( 'click', function () {
			var el = field( btn.getAttribute( 'data-target' ) );
			if ( el ) {
				setValue( el, el.getAttribute( 'data-initial' ) || '' );
			}
		} );
	} );

	// 2b. Reset or restore every field at once.
	var toolsMsg = document.getElementById( 'sos-tools-msg' );
	function all( selector, clear, message ) {
		Array.prototype.forEach.call( form.querySelectorAll( selector ), function ( btn ) {
			var el = field( btn.getAttribute( 'data-target' ) );
			if ( el ) {
				el.value = clear ? ( el.getAttribute( 'data-default' ) || '' ) : ( el.getAttribute( 'data-initial' ) || '' );
				el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
		} );
		if ( toolsMsg ) {
			toolsMsg.textContent = message;
		}
	}
	var resetAll = document.getElementById( 'sos-reset-all' );
	var restoreAll = document.getElementById( 'sos-restore-all' );
	if ( resetAll && toolsMsg ) {
		resetAll.addEventListener( 'click', function () {
			all( '.sos-clear', true, toolsMsg.getAttribute( 'data-reset' ) || '' );
		} );
	}
	if ( restoreAll && toolsMsg ) {
		restoreAll.addEventListener( 'click', function () {
			all( '.sos-reset', false, toolsMsg.getAttribute( 'data-restore' ) || '' );
		} );
	}

	// 2c. Confirm before changing the address of a live page, or before a canonical points to another language.
	var live = document.getElementById( 'sos-live' );
	var slugField = field( 'sos_slug' );
	var dialog = document.getElementById( 'sos-confirm' );
	var confirmed = false;
	if ( dialog ) {
		var yes = document.getElementById( 'sos-confirm-yes' );
		var no = document.getElementById( 'sos-confirm-no' );
		var slugBox = document.getElementById( 'sos-confirm-slug' );
		var canonBox = document.getElementById( 'sos-confirm-canon' );
		var canonWarn = document.getElementById( 'sos_canonical-warn' );
		form.addEventListener( 'submit', function ( event ) {
			var slugChanged = !! ( live && '1' === live.value && slugField ) && slugField.value.trim() !== ( slugField.getAttribute( 'data-initial' ) || '' ).trim();
			var canonical = !! canonWarn && ! canonWarn.hidden;
			if ( confirmed || ( ! slugChanged && ! canonical ) ) {
				return;
			}
			event.preventDefault();
			slugBox.hidden = ! slugChanged;
			canonBox.hidden = ! canonical;
			canonBox.textContent = canonical ? canonWarn.textContent : '';
			if ( slugChanged ) {
				var addr = document.getElementById( 'sos-fulladdr' );
				document.getElementById( 'sos-confirm-new' ).textContent = addr ? addr.textContent : slugField.value;
				var preview = document.getElementById( 'sos-preview' );
				document.getElementById( 'sos-confirm-old' ).textContent = preview ? preview.getAttribute( 'data-url' ) : '';
			}
			dialog.hidden = false;
			yes.focus();
		}, true );
		yes.addEventListener( 'click', function () {
			confirmed = true;
			saving = true;
			dialog.hidden = true;
			form.submit();
		} );
		no.addEventListener( 'click', function () {
			dialog.hidden = true;
			var target = ! slugBox.hidden && slugField ? slugField : field( 'sos_canonical' );
			if ( target ) {
				target.focus();
			}
		} );
		dialog.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				no.click();
			}
		} );
	}

	// 3. Unsaved changes.
	Array.prototype.forEach.call( form.querySelectorAll( 'input[name^="sos_alt"]' ), function ( el ) {
		el.addEventListener( 'input', function () {
			dirty = true;
		} );
	} );
	form.addEventListener( 'submit', function ( event ) {
		saving = ! event.defaultPrevented;
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( dirty && ! saving ) {
			event.preventDefault();
			event.returnValue = form.getAttribute( 'data-unsaved' ) || '';
		}
	} );
}() );
