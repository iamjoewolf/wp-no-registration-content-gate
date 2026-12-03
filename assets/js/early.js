/**
 * Early click capture. Inlined in wp_head (not deferred) so gated links
 * cannot navigate away before gate.js has loaded. Expects window.wnrcgEarly
 * to already hold { q: [], ready: false, cfg: { ... } }.
 */
( function () {
	'use strict';

	var E = window.wnrcgEarly;
	if ( ! E || E.bound ) {
		return;
	}
	E.bound = true;
	E.q = E.q || [];
	var C = E.cfg || {};

	function parseHref( href ) {
		try {
			return new URL( href, window.location.href );
		} catch ( err ) {
			return null;
		}
	}

	function extensionOf( url ) {
		var path = url.pathname || '';
		var last = path.split( '/' ).pop() || '';
		var dot = last.lastIndexOf( '.' );
		return dot > -1 ? last.slice( dot + 1 ).toLowerCase() : '';
	}

	function isGated( anchor ) {
		if ( ! anchor || ! anchor.getAttribute ) {
			return false;
		}
		var href = anchor.getAttribute( 'href' );
		if ( ! href || href.charAt( 0 ) === '#' || anchor.getAttribute( 'data-wnrcg-pass' ) === '1' ) {
			return false;
		}
		if ( anchor.closest( '.wnrcg-modal, .wnrcg-page-form, .wnrcg-no-gate, #wpadminbar' ) ) {
			return false;
		}
		var url = parseHref( href );
		if ( ! url || ( url.protocol !== 'http:' && url.protocol !== 'https:' ) ) {
			return false;
		}
		if ( anchor.getAttribute( 'data-wnrcg-gated' ) === '1' || anchor.closest( '[data-wnrcg-gate]' ) ) {
			return true;
		}
		var classes = C.optinClasses || [];
		var i;
		for ( i = 0; i < classes.length; i++ ) {
			if ( classes[ i ] && ( anchor.classList.contains( classes[ i ] ) || anchor.closest( '.' + classes[ i ] ) ) ) {
				return true;
			}
		}
		if ( ! C.linkGate ) {
			return false;
		}
		return url.origin === window.location.origin && ( C.extensions || [] ).indexOf( extensionOf( url ) ) > -1;
	}

	function onClick( event ) {
		if ( E.ready || event.defaultPrevented ) {
			return;
		}
		if ( event.type === 'auxclick' && event.button !== 1 ) {
			return;
		}
		var anchor = event.target.closest && event.target.closest( 'a[href]' );
		if ( ! isGated( anchor ) ) {
			return;
		}
		event.preventDefault();
		E.q.push( anchor );
	}

	document.addEventListener( 'click', onClick, true );
	document.addEventListener( 'auxclick', onClick, true );
} )();
