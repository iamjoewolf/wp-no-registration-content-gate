/**
 * Download gate – front end.
 * No dependencies. Works with links added after page load (event delegation).
 */
( function () {
	'use strict';

	var cfg = window.wnrcgConfig;
	if ( ! cfg ) {
		return;
	}

	var modal = document.getElementById( 'wnrcg-modal' );
	var dialog = modal ? modal.querySelector( '.wnrcg-modal__dialog' ) : null;
	var modalForm = modal ? modal.querySelector( '.wnrcg-form' ) : null;
	var activeLink = null; // Link that opened the modal.
	var activePostId = 0; // Page/section gate that opened the modal.
	var returnFocus = null;
	var nonce = cfg.nonce;
	var turnstileLoading = null;

	/* ---------- helpers ---------- */

	function isKnown() {
		return document.cookie.split( ';' ).some( function ( c ) {
			return c.trim() === cfg.flagCookie + '=1';
		} );
	}

	function sameOrigin( url ) {
		return url.origin === window.location.origin;
	}

	function extOf( url ) {
		var path = url.pathname || '';
		var last = path.split( '/' ).pop() || '';
		var dot = last.lastIndexOf( '.' );
		return dot > -1 ? last.slice( dot + 1 ).toLowerCase() : '';
	}

	function parse( href ) {
		try {
			return new URL( href, window.location.href );
		} catch ( e ) {
			return null;
		}
	}

	/**
	 * Decide whether a link is gated. Returns the parsed URL or null.
	 */
	function gatedUrl( a ) {
		if ( ! a || ! a.getAttribute ) {
			return null;
		}
		var href = a.getAttribute( 'href' );
		if ( ! href || href.charAt( 0 ) === '#' || a.dataset.wnrcgPass === '1' ) {
			return null;
		}
		if ( a.closest( '.wnrcg-modal, .wnrcg-page-form, .wnrcg-no-gate, #wpadminbar' ) ) {
			return null;
		}
		var url = parse( href );
		if ( ! url || ( url.protocol !== 'http:' && url.protocol !== 'https:' ) ) {
			return null; // mailto:, tel:, javascript: …
		}
		if ( a.getAttribute( 'data-wnrcg-gated' ) === '1' || a.closest( '[data-wnrcg-gate]' ) ) {
			return url;
		}
		var classes = cfg.optinClasses && cfg.optinClasses.length ? cfg.optinClasses : [ cfg.optinClass, 'wnrcg-download' ];
		var i;
		for ( i = 0; i < classes.length; i++ ) {
			if ( classes[ i ] && ( a.classList.contains( classes[ i ] ) || a.closest( '.' + classes[ i ] ) ) ) {
				return url;
			}
		}
		if ( ! cfg.linkGate ) {
			return null;
		}
		if ( sameOrigin( url ) && cfg.extensions.indexOf( extOf( url ) ) > -1 ) {
			return url;
		}
		return null;
	}

	function displayFor( a, url ) {
		var holder = a.closest( '[data-wnrcg-display]' );
		var mode = a.dataset.wnrcgDisplay || ( holder ? holder.getAttribute( 'data-wnrcg-display' ) : '' ) || cfg.display;
		if ( mode === 'page' && ! sameOrigin( url ) ) {
			mode = 'modal'; // The separate page only redirects to this site's files.
		}
		if ( mode === 'modal' && ! modal ) {
			mode = 'page';
		}
		return mode === 'page' ? 'page' : 'modal';
	}

	function formUrl( file, ret, postId ) {
		var u = new URL( cfg.formUrl, window.location.href );
		if ( file ) {
			u.searchParams.set( 'wnrcg_file', file );
		}
		if ( ret ) {
			u.searchParams.set( 'wnrcg_return', ret );
		}
		if ( postId ) {
			u.searchParams.set( 'wnrcg_post', String( postId ) );
		}
		return u.toString();
	}

	function post( path, body ) {
		return fetch( cfg.restUrl + path, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: path === 'track',
			headers: { 'X-WP-Nonce': nonce },
			body: body,
		} ).then( function ( res ) {
			return res
				.json()
				.catch( function () {
					return {};
				} )
				.then( function ( json ) {
					return { ok: res.ok, status: res.status, json: json };
				} );
		} );
	}

	function refreshNonce() {
		return fetch( cfg.restUrl + 'nonce', { credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				if ( j && j.nonce ) {
					nonce = j.nonce;
				}
			} );
	}

	/* ---------- repeat downloads ---------- */

	function track( url ) {
		var body = new FormData();
		body.append( 'file_url', url.toString() );
		body.append( 'page_url', window.location.href );
		body.append( '_wpnonce', nonce );
		post( 'track', body ).catch( function () {} );
	}

	/* ---------- modal ---------- */

	function focusables() {
		return Array.prototype.filter.call(
			dialog.querySelectorAll( 'a[href], button:not([disabled]), input:not([type="hidden"]):not([tabindex="-1"]), select, textarea, iframe, [tabindex]:not([tabindex="-1"])' ),
			function ( el ) {
				return el.offsetParent !== null || el === document.activeElement;
			}
		);
	}

	function onKeydown( e ) {
		if ( e.key === 'Escape' || e.key === 'Esc' ) {
			e.preventDefault();
			closeModal();
			return;
		}
		if ( e.key !== 'Tab' ) {
			return;
		}
		var items = focusables();
		if ( ! items.length ) {
			e.preventDefault();
			return;
		}
		var first = items[ 0 ];
		var last = items[ items.length - 1 ];
		if ( e.shiftKey && ( document.activeElement === first || ! dialog.contains( document.activeElement ) ) ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	}

	function openModal( link, postId, opener ) {
		activeLink = link || null;
		activePostId = postId || 0;
		returnFocus = opener || link || document.activeElement;
		resetForm( modalForm );
		modal.hidden = false;
		document.body.classList.add( 'wnrcg-modal-open' );
		document.addEventListener( 'keydown', onKeydown, true );
		renderTurnstile( modalForm );
		var first = modalForm.querySelector( 'input:not([type="hidden"]):not([tabindex="-1"]), textarea, select' );
		( first || dialog ).focus();
	}

	function closeModal() {
		if ( ! modal || modal.hidden ) {
			return;
		}
		modal.hidden = true;
		document.body.classList.remove( 'wnrcg-modal-open' );
		document.removeEventListener( 'keydown', onKeydown, true );
		if ( returnFocus && typeof returnFocus.focus === 'function' ) {
			returnFocus.focus();
		}
	}

	/* ---------- form ---------- */

	function resetForm( form ) {
		var errors = form.querySelector( '.wnrcg-form__errors' );
		errors.hidden = true;
		errors.innerHTML = '';
		form.querySelector( '.wnrcg-form__status' ).textContent = '';
		Array.prototype.forEach.call( form.querySelectorAll( '[aria-invalid]' ), function ( el ) {
			el.removeAttribute( 'aria-invalid' );
		} );
	}

	function showErrors( form, messages ) {
		var box = form.querySelector( '.wnrcg-form__errors' );
		var ul = document.createElement( 'ul' );
		messages.forEach( function ( m ) {
			var li = document.createElement( 'li' );
			li.textContent = m;
			ul.appendChild( li );
		} );
		box.innerHTML = '';
		box.appendChild( ul );
		box.hidden = false;
		box.setAttribute( 'tabindex', '-1' );
		box.focus();
	}

	function labelText( field ) {
		var label = field.form.querySelector( 'label[for="' + field.id + '"]' );
		if ( ! label ) {
			return field.name;
		}
		var clone = label.cloneNode( true );
		Array.prototype.forEach.call( clone.querySelectorAll( '.wnrcg-required, .screen-reader-text' ), function ( n ) {
			n.remove();
		} );
		return clone.textContent.trim();
	}

	function validate( form ) {
		var messages = [];
		var firstBad = null;
		Array.prototype.forEach.call( form.querySelectorAll( 'input, textarea, select' ), function ( el ) {
			if ( el.type === 'hidden' || el.type === 'checkbox' || el.closest( '.wnrcg-hp' ) ) {
				return;
			}
			var bad = false;
			if ( el.required && ! el.value.trim() ) {
				messages.push( cfg.i18n.required.replace( '%s', labelText( el ) ) );
				bad = true;
			} else if ( el.type === 'email' && el.value.trim() && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( el.value.trim() ) ) {
				messages.push( cfg.i18n.email );
				bad = true;
			}
			if ( bad ) {
				el.setAttribute( 'aria-invalid', 'true' );
				firstBad = firstBad || el;
			} else {
				el.removeAttribute( 'aria-invalid' );
			}
		} );
		if ( messages.length ) {
			showErrors( form, messages );
			if ( firstBad ) {
				firstBad.focus();
			}
			return false;
		}
		return true;
	}

	function submit( form, fileUrl, postId, attempt ) {
		var body = new FormData( form );
		body.append( 'file_url', fileUrl || '' );
		body.append( 'page_url', form.dataset.context === 'page' ? form.dataset.returnUrl || '' : window.location.href );
		body.append( 'post_id', String( postId || 0 ) );
		return post( 'submit', body ).then( function ( r ) {
			if ( ! r.ok && r.json && r.json.code === 'wnrcg_bad_nonce' && ! attempt ) {
				return refreshNonce().then( function () {
					return submit( form, fileUrl, postId, 1 );
				} );
			}
			return r;
		} );
	}

	function onSubmit( e ) {
		var form = e.target;
		if ( ! form.classList || ! form.classList.contains( 'wnrcg-form' ) ) {
			return;
		}
		e.preventDefault();
		resetForm( form );
		if ( ! validate( form ) ) {
			return;
		}

		var isModal = form.dataset.context === 'modal';
		var fileUrl = isModal ? ( activeLink ? parse( activeLink.getAttribute( 'href' ) ).toString() : '' ) : form.dataset.fileUrl || '';
		var postId = isModal ? activePostId : parseInt( form.dataset.postId || '0', 10 );
		var button = form.querySelector( 'button[type="submit"]' );
		var status = form.querySelector( '.wnrcg-form__status' );

		button.disabled = true;
		status.textContent = cfg.i18n.sending;

		submit( form, fileUrl, postId, 0 )
			.then( function ( r ) {
				button.disabled = false;
				if ( ! r.ok || ! r.json || ! r.json.success ) {
					status.textContent = '';
					var msgs = ( r.json && r.json.data && r.json.data.errors ) || [ ( r.json && r.json.message ) || cfg.i18n.generic ];
					showErrors( form, msgs );
					resetTurnstile( form );
					return;
				}
				status.textContent = r.json.message || '';
				onSuccess( form, isModal, fileUrl, postId );
			} )
			.catch( function () {
				button.disabled = false;
				status.textContent = '';
				showErrors( form, [ cfg.i18n.generic ] );
			} );
	}

	function onSuccess( form, isModal, fileUrl, postId ) {
		if ( isModal ) {
			var link = activeLink;
			closeModal();
			if ( link ) {
				// Re-trigger the original link so the browser's own download behaviour is unchanged.
				link.dataset.wnrcgPass = '1';
				link.click();
				window.setTimeout( function () {
					delete link.dataset.wnrcgPass;
				}, 0 );
			} else if ( postId ) {
				window.location.reload();
			}
			return;
		}

		// Separate page.
		var ret = form.dataset.returnUrl;
		if ( fileUrl ) {
			var wrap = form.parentNode;
			var p = document.createElement( 'p' );
			var a = document.createElement( 'a' );
			a.className = 'wnrcg-button';
			a.href = fileUrl;
			a.textContent = cfg.i18n.downloadNow;
			p.appendChild( a );
			if ( ret ) {
				var back = document.createElement( 'p' );
				var b = document.createElement( 'a' );
				b.href = ret;
				b.textContent = cfg.i18n.back;
				back.appendChild( b );
				wrap.appendChild( p );
				wrap.appendChild( back );
			} else {
				wrap.appendChild( p );
			}
			form.querySelector( '.wnrcg-form__submit' ).hidden = true;
			a.focus();
			window.location.assign( fileUrl );
		} else if ( ret ) {
			window.location.assign( ret );
		}
	}

	/* ---------- Turnstile (only when keys are set) ---------- */

	function loadTurnstile() {
		if ( window.turnstile ) {
			return Promise.resolve();
		}
		if ( ! turnstileLoading ) {
			turnstileLoading = new Promise( function ( resolve ) {
				var s = document.createElement( 'script' );
				s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
				s.async = true;
				s.onload = resolve;
				document.head.appendChild( s );
			} );
		}
		return turnstileLoading;
	}

	function renderTurnstile( form ) {
		var box = cfg.turnstile && form ? form.querySelector( '.wnrcg-turnstile' ) : null;
		if ( ! box || box.dataset.rendered ) {
			return;
		}
		loadTurnstile().then( function () {
			box.dataset.widgetId = window.turnstile.render( box, { sitekey: box.dataset.sitekey } );
			box.dataset.rendered = '1';
		} );
	}

	function resetTurnstile( form ) {
		var box = form.querySelector( '.wnrcg-turnstile' );
		if ( box && box.dataset.widgetId && window.turnstile ) {
			window.turnstile.reset( box.dataset.widgetId );
		}
	}

	/* ---------- wiring ---------- */

	function handleGatedLink( a, ev ) {
		var url = gatedUrl( a );
		if ( ! url ) {
			return false;
		}
		if ( isKnown() ) {
			track( url );
			if ( ev && ! ev.defaultPrevented ) {
				return true; // Let the browser follow the link.
			}
			// The early listener already called preventDefault — replay the click.
			a.dataset.wnrcgPass = '1';
			a.click();
			window.setTimeout( function () {
				delete a.dataset.wnrcgPass;
			}, 0 );
			return true;
		}
		if ( ev ) {
			ev.preventDefault();
		}
		if ( displayFor( a, url ) === 'page' ) {
			window.location.assign( formUrl( url.toString(), window.location.href, 0 ) );
			return true;
		}
		openModal( a, 0, a );
		return true;
	}

	function onClick( e ) {
		if ( e.type === 'auxclick' && e.button !== 1 ) {
			return;
		}

		var opener = e.target.closest && e.target.closest( '.wnrcg-open-gate' );
		if ( opener && modal ) {
			e.preventDefault();
			openModal( null, parseInt( opener.dataset.postId || '0', 10 ), opener );
			return;
		}

		if ( e.defaultPrevented ) {
			return;
		}

		var a = e.target.closest && e.target.closest( 'a[href]' );
		handleGatedLink( a, e );
	}

	function flushEarlyQueue() {
		var E = window.wnrcgEarly;
		if ( E ) {
			E.ready = true;
		}
		var queued = E && E.q ? E.q.splice( 0 ) : [];
		if ( ! queued.length ) {
			return;
		}
		handleGatedLink( queued[ queued.length - 1 ], null );
	}

	document.addEventListener( 'click', onClick, true );
	document.addEventListener( 'auxclick', onClick, true );
	document.addEventListener( 'submit', onSubmit, true );

	if ( modal ) {
		Array.prototype.forEach.call( modal.querySelectorAll( '[data-wnrcg-close]' ), function ( el ) {
			el.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				closeModal();
			} );
		} );
	}

	// Separate form page: render Turnstile straight away.
	Array.prototype.forEach.call( document.querySelectorAll( '.wnrcg-page-form .wnrcg-form' ), renderTurnstile );

	// Whole-page gate in modal mode: open the form on load.
	var auto = document.querySelector( '.wnrcg-open-gate[data-autoopen="1"]' );
	if ( auto && modal ) {
		openModal( null, parseInt( auto.dataset.postId || '0', 10 ), auto );
		if ( window.wnrcgEarly ) {
			window.wnrcgEarly.ready = true;
			window.wnrcgEarly.q = [];
		}
	} else {
		flushEarlyQueue();
	}
} )();
