/**
 * CB Disclaimer — frontend cookie + dialog logic
 *
 * Config is injected by PHP via wp_localize_script as window.cbpDisclaimer:
 *   cookieName     {string}  e.g. "cb_disclaimer_accepted"
 *   cookieDuration {number}  days until the cookie expires
 *   rejectUrl      {string}  URL to redirect to on decline (empty = history.back())
 *   cookieVersion  {number}  current version; cookies with a stale version are treated as not accepted
 */
( function () {
	'use strict';

	let pageScrollY = 0;

	// ── Helpers ────────────────────────────────────────────────────────────────

	/**
	 * Read a cookie by name. Returns null if not found.
	 *
	 * @param {string} name
	 * @returns {string|null}
	 */
	function getCookie( name ) {
		const match = document.cookie.match(
			new RegExp( '(?:^|;\\s*)' + name.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '=([^;]*)' )
		);
		return match ? decodeURIComponent( match[ 1 ] ) : null;
	}

	/**
	 * Set a cookie.
	 *
	 * @param {string} name
	 * @param {string} value
	 * @param {number} days
	 */
	function setCookie( name, value, days ) {
		const maxAge = days * 24 * 60 * 60;
		document.cookie =
			encodeURIComponent( name ) +
			'=' +
			encodeURIComponent( value ) +
			'; max-age=' + maxAge +
			'; path=/' +
			'; SameSite=Lax';
	}

	/**
	 * Lock/unlock page scroll while the modal is open.
	 * Uses fixed-body fallback so wheel scrolling cannot move the background.
	 *
	 * @param {boolean} shouldLock
	 */
	function lockPageScroll( shouldLock ) {
		if ( shouldLock ) {
			pageScrollY = window.scrollY || window.pageYOffset || 0;
			document.documentElement.classList.add( 'cbp-disclaimer-open' );
			document.body.classList.add( 'cbp-disclaimer-open' );
			document.body.style.position = 'fixed';
			document.body.style.top = '-' + pageScrollY + 'px';
			document.body.style.left = '0';
			document.body.style.right = '0';
			document.body.style.width = '100%';
			return;
		}

		document.documentElement.classList.remove( 'cbp-disclaimer-open' );
		document.body.classList.remove( 'cbp-disclaimer-open' );
		document.body.style.position = '';
		document.body.style.top = '';
		document.body.style.left = '';
		document.body.style.right = '';
		document.body.style.width = '';
		window.scrollTo( 0, pageScrollY );
	}

	// ── Init ───────────────────────────────────────────────────────────────────

	document.addEventListener( 'DOMContentLoaded', function () {
		const config   = window.cbpDisclaimer || {};
		const name     = config.cookieName     || 'cb_disclaimer_accepted';
		const duration = parseInt( config.cookieDuration, 10 ) || 365;
		const reject   = config.rejectUrl      || '';
		const version  = parseInt( config.cookieVersion, 10 ) || 1;

		const dialog  = document.getElementById( 'cbp-disclaimer-dialog' );
		const btnAccept  = document.getElementById( 'cbp-disclaimer-accept' );
		const btnDecline = document.getElementById( 'cbp-disclaimer-decline' );
			const content = dialog ? dialog.querySelector( '.cbp-disclaimer-content' ) : null;
		const optIn = document.getElementById( 'cbp-disclaimer-opt-in' );

		if ( ! dialog || ! btnAccept || ! btnDecline ) {
			return;
		}

		function hasReachedEnd( el ) {
			if ( ! el ) {
				return true;
			}
			const remaining = el.scrollHeight - el.scrollTop - el.clientHeight;
			return remaining <= 2;
		}

		function isOptInChecked() {
			return ! optIn || optIn.checked;
		}

		function updateAcceptState() {
			btnAccept.disabled = ! ( hasReachedEnd( content ) && isOptInChecked() );
		}

			if ( optIn ) {
				optIn.addEventListener( 'change', updateAcceptState );
			}

			function handleDialogWheel( event ) {
				if ( ! content || content.scrollHeight <= content.clientHeight ) {
					return;
				}

				const deltaMultiplier = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? content.clientHeight : 1;
				content.scrollTop += event.deltaY * deltaMultiplier;
				event.preventDefault();
				updateAcceptState();
			}

		// Check whether the cookie holds a valid accepted state for the current version.
		// Cookie format: "1|<version>" (new) or "1" (old, treated as version 1).
		function isAccepted() {
			const raw = getCookie( name );
			if ( raw === null ) {
				return false;
			}

			const parts = raw.split( '|' );
			if ( parts.length === 1 ) {
				// Legacy cookie (no version) — only valid if version is still 1.
				return parts[ 0 ] === '1' && version === 1;
			}

			return parts[ 0 ] === '1' && parseInt( parts[ 1 ], 10 ) === version;
		}

		if ( isAccepted() ) {
			return;
		}

		// Show the modal dialog. Because it's a native <dialog> opened with
		// showModal(), the browser-managed ::backdrop blocks all pointer events
		// behind it automatically — no extra JS required.
		dialog.showModal();
		lockPageScroll( true );
		updateAcceptState();

		if ( content ) {
			content.addEventListener( 'scroll', updateAcceptState, { passive: true } );
			window.addEventListener( 'resize', updateAcceptState, { passive: true } );
		}
			dialog.addEventListener( 'wheel', handleDialogWheel, { passive: false } );

		dialog.addEventListener( 'close', function () {
			lockPageScroll( false );
				dialog.removeEventListener( 'wheel', handleDialogWheel );
			if ( content ) {
				content.removeEventListener( 'scroll', updateAcceptState );
				window.removeEventListener( 'resize', updateAcceptState );
			}
		} );

		// Prevent Escape key from closing the dialog (forces explicit choice).
		dialog.addEventListener( 'cancel', function ( e ) {
			e.preventDefault();
		} );

		// ── Accept ──────────────────────────────────────────────────────────────
		btnAccept.addEventListener( 'click', function () {
			setCookie( name, '1|' + version, duration );
			dialog.close();
		} );

		// ── Decline ─────────────────────────────────────────────────────────────
		btnDecline.addEventListener( 'click', function () {
			lockPageScroll( false );
			if ( reject ) {
				window.location.href = reject;
			} else {
				history.back();
			}
		} );
	} );
} )();
