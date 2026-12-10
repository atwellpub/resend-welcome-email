/**
 * Resend Welcome Email: Edit User and Profile screens.
 *
 * Moves the Welcome Email row under WordPress's own "Password Reset" row and
 * sends without leaving the page, so unsaved profile edits are kept. Without
 * this script the row stays in its own section and its button is a link.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */
( function ( wp, settings ) {
	'use strict';

	const row = document.getElementById( 'resend-welcome-email-row' );
	const button = document.getElementById( 'resend-welcome-email' );

	if ( ! row || ! button || ! wp || ! wp.apiFetch || ! settings ) {
		return;
	}

	const label = button.textContent;
	const cell = row.querySelector( 'td' );
	const lastSent = document.getElementById( 'resend-welcome-email-last-sent' );

	place();
	button.addEventListener( 'click', send );

	/**
	 * Moves the row into Account Management, under core's reset row when present.
	 */
	function place() {
		const sessions = document.querySelectorAll( 'tr.user-sessions-wrap' );
		const anchor =
			document.querySelector( 'tr.user-generate-reset-link-wrap' ) ||
			( sessions.length ? sessions[ sessions.length - 1 ] : null );
		const section = document.getElementById( 'resend-welcome-email-section' );

		if ( ! anchor ) {
			return;
		}

		anchor.parentNode.insertBefore( row, anchor.nextSibling );

		if ( section ) {
			section.parentNode.removeChild( section );
		}
	}

	/**
	 * Sends through the REST route and shows the outcome in place.
	 *
	 * @param {Event} event Click on the button.
	 */
	function send( event ) {
		event.preventDefault();

		if ( 'true' === button.getAttribute( 'aria-disabled' ) ) {
			return;
		}

		const spinner = document.createElement( 'span' );
		spinner.className = 'spinner is-active';
		spinner.style.float = 'none';
		button.parentNode.appendChild( spinner );
		setBusy( true, settings.sending );

		wp.apiFetch( {
			path: settings.route.replace( '%d', button.getAttribute( 'data-user-id' ) ),
			method: 'POST',
		} )
			.then( function ( response ) {
				notify( 'success', response.message );
				setBusy( false, label );

				if ( ! lastSent || ! response.last_sent ) {
					return;
				}

				lastSent.textContent = response.last_sent;
				lastSent.hidden = false;
			} )
			.catch( function ( error ) {
				const code = error && error.code ? error.code : '';
				const message = error && error.message ? error.message : settings.failed;

				if ( 'resend_welcome_email_throttled' === code ) {
					const wait = error.data && error.data.retry_after ? error.data.retry_after : 60;

					notify( 'warning', message );
					button.textContent = label;
					window.setTimeout( function () {
						setBusy( false, label );
					}, wait * 1000 );
					return;
				}

				notify( 'error', message );
				setBusy( false, label );
			} )
			.then( function () {
				spinner.parentNode.removeChild( spinner );
			} );
	}

	/**
	 * Marks the button busy or ready.
	 *
	 * @param {boolean} busy Whether a send is in progress or must wait.
	 * @param {string}  text Button text.
	 */
	function setBusy( busy, text ) {
		button.textContent = text;
		button.classList.toggle( 'disabled', busy );
		button.setAttribute( 'aria-disabled', busy ? 'true' : 'false' );
	}

	/**
	 * Shows an inline notice under the row's description and announces it.
	 *
	 * @param {string} type    Notice type: success, warning or error.
	 * @param {string} message Message, shown as text.
	 */
	function notify( type, message ) {
		const previous = cell.querySelector( '.resend-welcome-email-notice' );
		const notice = document.createElement( 'div' );
		const paragraph = document.createElement( 'p' );

		if ( previous ) {
			previous.parentNode.removeChild( previous );
		}

		notice.className = 'notice notice-' + type + ' inline resend-welcome-email-notice';
		paragraph.textContent = message;
		notice.appendChild( paragraph );
		cell.appendChild( notice );

		if ( wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak( message, 'error' === type ? 'assertive' : 'polite' );
		}
	}
}( window.wp, window.resendWelcomeEmail ) );
