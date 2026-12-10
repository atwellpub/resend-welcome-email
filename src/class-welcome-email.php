<?php
/**
 * Welcome email service.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Decides who may resend a welcome email, throttles it, and sends it.
 *
 * Holds no request state, so it can be reused outside the admin screens.
 * Callers that act on a request must verify its nonce first.
 *
 * @since 2.0.0
 */
final class Welcome_Email {

	/**
	 * Prefix of the site transient that marks a recent send to one user.
	 */
	private const THROTTLE_KEY_PREFIX = 'resend_welcome_email_sent_';

	/**
	 * Whether the current user may send a welcome email to a user.
	 *
	 * Needs edit_users, as 1.x did, plus edit_user for the target. The second
	 * check goes through map_meta_cap(), so on multisite a site administrator
	 * cannot reach a super admin's inbox.
	 *
	 * @param int $user_id Recipient's user ID.
	 */
	public function can_send( int $user_id ): bool {
		return $user_id > 0
			&& current_user_can( 'edit_users' )
			&& current_user_can( 'edit_user', $user_id );
	}

	/**
	 * Whether a welcome email went to this user within the throttle window.
	 *
	 * @param int $user_id Recipient's user ID.
	 */
	public function is_throttled( int $user_id ): bool {
		return $this->throttle_seconds() > 0
			&& false !== get_site_transient( self::THROTTLE_KEY_PREFIX . $user_id );
	}

	/**
	 * Sends the welcome email with a fresh password reset link.
	 *
	 * Sends to the user and the site administrator, as 1.x did, and starts the
	 * throttle window. Does not check permissions: call can_send() first.
	 *
	 * @param WP_User $user Recipient.
	 */
	public function send( WP_User $user ): void {
		$throttle = $this->throttle_seconds();

		if ( $throttle > 0 ) {
			set_site_transient( self::THROTTLE_KEY_PREFIX . $user->ID, time(), $throttle );
		}

		wp_new_user_notification( $user->ID, null, 'both' );

		/**
		 * Fires after a welcome email has been resent, for audit logging.
		 *
		 * @since 2.0.0
		 *
		 * @param WP_User $user      User the email was sent to.
		 * @param int     $sender_id ID of the user who sent it.
		 */
		do_action( 'resend_welcome_email_sent', $user, get_current_user_id() );
	}

	/**
	 * Seconds to wait before the same user can be sent another welcome email.
	 *
	 * Each send issues a new reset key and invalidates the last one, so a
	 * short pause stops double clicks from breaking the link just sent.
	 */
	private function throttle_seconds(): int {
		/**
		 * Filters how long to wait between welcome emails to the same user.
		 *
		 * @since 2.0.0
		 *
		 * @param int $seconds Seconds to wait. 0 turns the throttle off.
		 */
		return max( 0, (int) apply_filters( 'resend_welcome_email_throttle_seconds', MINUTE_IN_SECONDS ) );
	}
}
