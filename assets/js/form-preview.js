/*
 * Site Owner SEO: live Google-style preview and character counters in the SEO Management form.
 * Everything is written with textContent, so typed text is never treated as HTML.
 */
( function () {
	'use strict';

	var box = document.getElementById( 'sos-preview' );
	if ( ! box ) {
		return;
	}

	var data = box.dataset;
	var fields = {
		title: document.getElementById( 'sos_title' ),
		description: document.getElementById( 'sos_description' ),
		slug: document.getElementById( 'sos_slug' )
	};
	var out = {
		site: box.querySelector( '.sos-serp-name' ),
		url: box.querySelector( '.sos-serp-url' ),
		title: box.querySelector( '.sos-serp-title' ),
		desc: box.querySelector( '.sos-serp-desc' )
	};
	var limits = {
		title: { min: parseInt( data.titleMin, 10 ), max: parseInt( data.titleMax, 10 ) },
		description: { min: parseInt( data.descMin, 10 ), max: parseInt( data.descMax, 10 ) }
	};

	function length( text ) {
		return Array.from( text ).length; // Counts letters, not UTF-16 pieces, so Arabic and emoji are exact.
	}

	function fill( template, value ) {
		return template.replace( '%s', String( value ) );
	}

	function displayUrl() {
		var parsed;
		try {
			parsed = new URL( data.url );
		} catch ( e ) {
			return data.url;
		}
		var segments = parsed.pathname.split( '/' ).filter( Boolean ).map( function ( part ) {
			try {
				return decodeURIComponent( part );
			} catch ( e ) {
				return part;
			}
		} );
		var slug = fields.slug ? fields.slug.value.trim().toLowerCase().replace( /\s+/g, '-' ) : '';
		var index = segments.lastIndexOf( data.slug );
		if ( slug && data.slug && index !== -1 ) {
			segments[ index ] = slug;
		}
		return [ parsed.host ].concat( segments ).join( ' › ' );
	}

	function counter( key ) {
		var field = fields[ key ];
		var note = document.getElementById( 'sos_' + key + '-counter' );
		if ( ! field || ! note ) {
			return;
		}
		var count = length( field.value.trim() );
		var state = 'good';
		var label = data.good;
		if ( 0 === count ) {
			state = 'empty';
			label = '';
		} else if ( count < limits[ key ].min ) {
			state = 'short';
			label = data.short;
		} else if ( count > limits[ key ].max ) {
			state = 'long';
			label = data.long;
		}
		note.textContent = fill( data.count, count ) + ( label ? ' · ' + label : '' );
		note.className = 'sos-counter sos-counter-' + state;
	}

	function fullAddress() {
		var slug = fields.slug ? fields.slug.value.trim().toLowerCase().replace( /\s+/g, '-' ) : '';
		var url = data.url;
		if ( slug && data.slug ) {
			var at = url.lastIndexOf( data.slug );
			if ( at !== -1 ) {
				url = url.slice( 0, at ) + slug + url.slice( at + data.slug.length );
			}
		}
		return url;
	}

	var bases = {};
	var names = {};
	try {
		bases = JSON.parse( data.langBases || '{}' ) || {};
		names = JSON.parse( data.langNames || '{}' ) || {};
	} catch ( e ) {
		bases = {};
	}

	// The language a canonical address belongs to, or '' (the longest matching language address wins).
	window.sosCanonicalLang = function ( value ) {
		var best = '';
		var bestLength = 0;
		Object.keys( bases ).forEach( function ( code ) {
			if ( value.indexOf( bases[ code ] ) === 0 && bases[ code ].length > bestLength ) {
				best = code;
				bestLength = bases[ code ].length;
			}
		} );
		return best;
	};

	function extras() {
		var canon = document.getElementById( 'sos_canonical' );
		var canonWarn = document.getElementById( 'sos_canonical-warn' );
		if ( canon && canonWarn ) {
			var other = data.lang ? window.sosCanonicalLang( canon.value.trim() ) : '';
			var differs = '' !== other && other !== data.lang;
			canonWarn.hidden = ! differs;
			canonWarn.textContent = differs ? ( canonWarn.getAttribute( 'data-text' ) || '' ).replace( '%1$s', names[ other ] || other ).replace( '%2$s', names[ data.lang ] || data.lang ) : '';
		}
		var title = fields.title ? fields.title.value.trim() : '';
		var warn = document.getElementById( 'sos_title-warn' );
		if ( warn ) {
			var n = length( title );
			warn.hidden = n <= limits.title.max;
			warn.textContent = fill( warn.getAttribute( 'data-text' ) || '', n );
		}
		[ 'title', 'description' ].forEach( function ( key ) {
			var note = document.getElementById( 'sos_' + key + '-empty' );
			if ( note && fields[ key ] ) {
				note.hidden = '' !== fields[ key ].value.trim();
			}
		} );
		var addr = document.getElementById( 'sos-fulladdr' );
		if ( addr ) {
			addr.textContent = fullAddress();
		}
		var slugWarn = document.getElementById( 'sos_slug-warn' );
		if ( slugWarn && fields.slug ) {
			slugWarn.hidden = '1' !== data.live || fields.slug.value.trim() === ( fields.slug.getAttribute( 'data-initial' ) || '' ).trim();
		}
	}

	if ( fields.title ) {
		fields.title.placeholder = data.fallbackTitle + ' – ' + data.site;
	}
	if ( fields.description ) {
		fields.description.placeholder = data.noDescription;
	}

	function update() {
		extras();
		var title = fields.title ? fields.title.value.trim() : '';
		var description = fields.description ? fields.description.value.trim() : '';

		out.site.textContent = data.site;
		out.url.textContent = displayUrl();
		out.title.textContent = '' !== title ? title : data.fallbackTitle;
		out.desc.textContent = '' !== description ? description : data.noDescription;
		out.desc.classList.toggle( 'sos-serp-muted', '' === description );

		counter( 'title' );
		counter( 'description' );
	}

	[ fields.title, fields.description, fields.slug, document.getElementById( 'sos_canonical' ) ].forEach( function ( field ) {
		if ( field ) {
			field.addEventListener( 'input', update );
		}
	} );
	update();
}() );
