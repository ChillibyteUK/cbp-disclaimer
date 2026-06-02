/**
 * CB Disclaimer — frontend cookie + dialog logic
 *
 * Config is injected by PHP via wp_localize_script as window.cbpDisclaimer:
 *   cookieName     {string}  e.g. "cb_disclaimer_accepted"
 *   cookieDuration {number}  days until the cookie expires
 *   rejectUrl      {string}  URL to redirect to on decline (empty = history.back())
 */
( function () {
	'use strict';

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

	// ── Init ───────────────────────────────────────────────────────────────────

	document.addEventListener( 'DOMContentLoaded', function () {
		const config   = window.cbpDisclaimer || {};
		const name     = config.cookieName     || 'cb_disclaimer_accepted';
		const duration = parseInt( config.cookieDuration, 10 ) || 365;
		const reject   = config.rejectUrl      || '';

		const dialog  = document.getElementById( 'cbp-disclaimer-dialog' );
		const btnAccept  = document.getElementById( 'cbp-disclaimer-accept' );
		const btnDecline = document.getElementById( 'cbp-disclaimer-decline' );

		if ( ! dialog || ! btnAccept || ! btnDecline ) {
			return;
		}

		// Already accepted — do nothing.
		if ( getCookie( name ) === '1' ) {
			return;
		}

		// Show the modal dialog. Because it's a native <dialog> opened with
		// showModal(), the browser-managed ::backdrop blocks all pointer events
		// behind it automatically — no extra JS required.
		dialog.showModal();

		// Prevent Escape key from closing the dialog (forces explicit choice).
		dialog.addEventListener( 'cancel', function ( e ) {
			e.preventDefault();
		} );

		// ── Accept ──────────────────────────────────────────────────────────────
		btnAccept.addEventListener( 'click', function () {
			setCookie( name, '1', duration );
			dialog.close();
		} );

		// ── Decline ─────────────────────────────────────────────────────────────
		btnDecline.addEventListener( 'click', function () {
			if ( reject ) {
				window.location.href = reject;
			} else {
				history.back();
			}
		} );
	} );
} )();
