<?php
/**
 * Admin notices for the outcome of a resend.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the outcome Resend_Action redirected back with, then tidies the URL.
 *
 * @since 2.0.0
 */
final class Notices {

	/**
	 * Registers the notice hooks.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'network_admin_notices', array( $this, 'render' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
	}

	/**
	 * Prints the notice for the current status, if there is one.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: picks one of two fixed messages and changes nothing.
		$status = isset( $_GET[ Resend_Action::STATUS_ARG ] ) && is_string( $_GET[ Resend_Action::STATUS_ARG ] ) ? sanitize_key( $_GET[ Resend_Action::STATUS_ARG ] ) : '';

		switch ( $status ) {
			case Resend_Action::STATUS_SENT:
				$type    = 'success';
				$message = __( 'Welcome email sent!', 'resend-welcome-email' );
				break;

			case Resend_Action::STATUS_THROTTLED:
				$type    = 'warning';
				$message = __( 'A welcome email was sent to this user moments ago, so another one was not sent. Please wait a little before trying again.', 'resend-welcome-email' );
				break;

			default:
				return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Has WordPress strip the status from the address bar after display.
	 *
	 * Keeps a reload or a bookmark from showing the notice again.
	 *
	 * @param string[] $args Query arguments WordPress removes.
	 *
	 * @return string[] Query arguments WordPress removes.
	 */
	public function removable_query_args( array $args ): array {
		$args[] = Resend_Action::STATUS_ARG;

		return $args;
	}
}
