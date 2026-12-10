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
 * Decides who may resend a welcome email, throttles it, sends it, and
 * remembers when it was last sent.
 *
 * Holds no request state, so the row action, the bulk action and the REST
 * route all share it. Callers that act on a request verify its nonce first.
 *
 * @since 2.0.0
 */
final class Welcome_Email {

	/**
	 * User meta key holding the last send: array{time: int, by: int}.
	 */
	public const META_KEY = 'resend_welcome_email_last_sent';

	/**
	 * Outcome: the email was sent.
	 */
	public const SENT = 'sent';

	/**
	 * Outcome: an email went to this user moments ago, so none was sent.
	 */
	public const THROTTLED = 'throttled';

	/**
	 * Outcome: WordPress could not send the email.
	 */
	public const FAILED = 'failed';

	/**
	 * Outcome: the user does not exist, or the current user may not send to them.
	 */
	public const DENIED = 'denied';

	/**
	 * Whether the current user may send a welcome email to a user.
	 *
	 * Needs edit_users plus edit_user for the target. The second check goes
	 * through map_meta_cap(), so on multisite a site administrator cannot
	 * reach a super admin's inbox. A user whose password may not be reset
	 * cannot be sent one either: the email's link would not be created.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return bool Whether the current user may send.
	 */
	public function can_send( int $user_id ): bool {
		return $user_id > 0
			&& current_user_can( 'edit_users' )
			&& current_user_can( 'edit_user', $user_id )
			&& $this->reset_allowed( $user_id );
	}

	/**
	 * Sends to one user if allowed and not throttled.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return string One of the outcome constants.
	 */
	public function attempt( int $user_id ): string {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		if ( ! $user instanceof WP_User || ! $this->can_send( $user->ID ) ) {
			return self::DENIED;
		}

		if ( $this->is_throttled( $user->ID ) ) {
			return self::THROTTLED;
		}

		return $this->send( $user ) ? self::SENT : self::FAILED;
	}

	/**
	 * Sends the welcome email with a fresh link to set a password.
	 *
	 * Goes to the user only, unless the resend_welcome_email_notify filter
	 * asks for the administrator's copy too. Does not check permissions or the
	 * throttle: use attempt() for that.
	 *
	 * @param WP_User $user Recipient.
	 *
	 * @return bool False when WordPress reported the email as failed.
	 */
	public function send( WP_User $user ): bool {
		$sender_id = get_current_user_id();
		$previous  = get_user_meta( $user->ID, self::META_KEY, true );
		$failed    = false;
		$listener  = static function () use ( &$failed ): void {
			$failed = true;
		};

		// Recorded before mailing, so a second click that arrives while the
		// mail server is still answering already finds the throttle in place.
		update_user_meta(
			$user->ID,
			self::META_KEY,
			array(
				'time' => time(),
				'by'   => $sender_id,
			)
		);

		add_action( 'wp_mail_failed', $listener );
		wp_new_user_notification( $user->ID, null, $this->recipients() );
		remove_action( 'wp_mail_failed', $listener );

		if ( $failed ) {
			$this->restore_record( $user->ID, $previous );

			return false;
		}

		/**
		 * Fires after a welcome email has been resent, for audit logging.
		 *
		 * @since 2.0.0
		 *
		 * @param WP_User $user      User the email was sent to.
		 * @param int     $sender_id ID of the user who sent it.
		 */
		do_action( 'resend_welcome_email_sent', $user, $sender_id );

		return true;
	}

	/**
	 * Returns the last send to a user, if one is recorded.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return array{time: int, by: int}|null Unix time and sender ID, or null.
	 */
	public function last_sent( int $user_id ): ?array {
		$record = get_user_meta( $user_id, self::META_KEY, true );

		if ( ! is_array( $record ) || ! isset( $record['time'], $record['by'] ) ) {
			return null;
		}

		return array(
			'time' => (int) $record['time'],
			'by'   => (int) $record['by'],
		);
	}

	/**
	 * Seconds until another welcome email may go to this user.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return int Seconds to wait; 0 when a send is allowed now.
	 */
	public function seconds_until_allowed( int $user_id ): int {
		$throttle = $this->throttle_seconds();
		$record   = $this->last_sent( $user_id );

		if ( 0 === $throttle || null === $record ) {
			return 0;
		}

		return max( 0, $record['time'] + $throttle - time() );
	}

	/**
	 * Whether a welcome email went to this user within the throttle window.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return bool Whether a send must wait.
	 */
	public function is_throttled( int $user_id ): bool {
		return $this->seconds_until_allowed( $user_id ) > 0;
	}

	/**
	 * How long the email's link to set a password keeps working.
	 *
	 * @return int Seconds.
	 */
	public function link_lifetime(): int {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, read to describe the link accurately.
		return (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS );
	}

	/**
	 * Puts back the record that was there before a failed send.
	 *
	 * @param int   $user_id  Recipient's user ID.
	 * @param mixed $previous The meta value read before the send.
	 */
	private function restore_record( int $user_id, $previous ): void {
		if ( $user_id < 1 ) {
			return;
		}

		if ( ! is_array( $previous ) ) {
			delete_user_meta( $user_id, self::META_KEY );

			return;
		}

		update_user_meta( $user_id, self::META_KEY, $previous );
	}

	/**
	 * Whether WordPress allows a password reset for the user.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return bool Whether a reset link can be made.
	 */
	private function reset_allowed( int $user_id ): bool {
		return ! function_exists( 'wp_is_password_reset_allowed_for_user' )
			|| true === wp_is_password_reset_allowed_for_user( $user_id );
	}

	/**
	 * Who receives the email: the user, or the user and the administrator.
	 *
	 * @return string 'user' or 'both', as wp_new_user_notification() expects.
	 * @phpstan-return 'user'|'both'
	 */
	private function recipients(): string {
		/**
		 * Filters who receives a resent welcome email.
		 *
		 * WordPress's own "New User Registration" message to the administrator
		 * reads oddly for an existing user, so it is off by default.
		 *
		 * @since 2.0.0
		 *
		 * @param string $notify 'user' (default) or 'both' to copy the administrator.
		 */
		return 'both' === apply_filters( 'resend_welcome_email_notify', 'user' ) ? 'both' : 'user';
	}

	/**
	 * Seconds to wait before the same user can be sent another welcome email.
	 *
	 * Each send issues a new link and invalidates the last one, so a short
	 * pause stops a double click from breaking the link just sent.
	 *
	 * @return int Seconds.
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
