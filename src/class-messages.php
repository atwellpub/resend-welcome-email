<?php
/**
 * Copy shown to administrators.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Builds every sentence the plugin shows, in one place.
 *
 * Returns plain text: callers escape it for where it is printed. The Users
 * screen notices, the profile row and the REST route share these, so the
 * same event always reads the same way.
 *
 * @since 2.0.0
 */
final class Messages {

	/**
	 * Source of last-send records, link lifetime and throttle state.
	 *
	 * @var Welcome_Email
	 */
	private Welcome_Email $welcome_email;

	/**
	 * Sets up the messages.
	 *
	 * @param Welcome_Email $welcome_email Welcome email service.
	 */
	public function __construct( Welcome_Email $welcome_email ) {
		$this->welcome_email = $welcome_email;
	}

	/**
	 * One user was sent the email.
	 *
	 * @param WP_User $user Recipient.
	 *
	 * @return string Message.
	 */
	public function sent( WP_User $user ): string {
		return sprintf(
			/* translators: 1: User's display name, 2: their email address, 3: how long the link works, such as "24 hours". */
			__( 'Welcome email sent to %1$s (%2$s). Its link to set a password works for %3$s, and earlier links no longer work.', 'resend-welcome-email' ),
			$user->display_name,
			$user->user_email,
			$this->duration( $this->welcome_email->link_lifetime() )
		);
	}

	/**
	 * Several users were sent the email.
	 *
	 * @param WP_User[] $users Recipients.
	 *
	 * @return string Message.
	 */
	public function sent_to_many( array $users ): string {
		$count = count( $users );

		return sprintf(
			/* translators: 1: Number of users, 2: their display names as a list. */
			_n( 'Welcome email sent to %1$s user: %2$s.', 'Welcome email sent to %1$s users: %2$s.', $count, 'resend-welcome-email' ),
			number_format_i18n( $count ),
			$this->names( $users )
		);
	}

	/**
	 * One user was skipped because an email went to them moments ago.
	 *
	 * @param WP_User $user Recipient.
	 *
	 * @return string Message.
	 */
	public function throttled( WP_User $user ): string {
		return sprintf(
			/* translators: 1: User's display name, 2: time to wait, such as "20 seconds". */
			__( '%1$s got a welcome email moments ago, so another was not sent. Try again in %2$s.', 'resend-welcome-email' ),
			$user->display_name,
			$this->duration( $this->welcome_email->seconds_until_allowed( $user->ID ) )
		);
	}

	/**
	 * Several users were skipped because emails went to them moments ago.
	 *
	 * @param WP_User[] $users Recipients.
	 *
	 * @return string Message.
	 */
	public function throttled_many( array $users ): string {
		return sprintf(
			/* translators: %s: Display names as a list. */
			_n( '%s got a welcome email moments ago, so that one was skipped.', '%s got welcome emails moments ago, so those were skipped.', count( $users ), 'resend-welcome-email' ),
			$this->names( $users )
		);
	}

	/**
	 * WordPress reported the email as failed.
	 *
	 * @param WP_User[] $users Recipients.
	 *
	 * @return string Message.
	 */
	public function failed( array $users ): string {
		return sprintf(
			/* translators: %s: Display names as a list. */
			__( 'The welcome email to %s could not be sent. Your site\'s mail settings may need attention.', 'resend-welcome-email' ),
			$this->names( $users )
		);
	}

	/**
	 * The current user may not send to these users.
	 *
	 * @param WP_User[] $users Recipients.
	 *
	 * @return string Message.
	 */
	public function denied( array $users ): string {
		return sprintf(
			/* translators: %s: Display names as a list. */
			__( 'You are not allowed to send a welcome email to %s.', 'resend-welcome-email' ),
			$this->names( $users )
		);
	}

	/**
	 * The "Last sent" line for the profile, or an empty string.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return string Message, or '' when no send is recorded.
	 */
	public function last_sent( int $user_id ): string {
		$record = $this->welcome_email->last_sent( $user_id );

		if ( null === $record ) {
			return '';
		}

		$sender = get_userdata( $record['by'] );
		$name   = $sender instanceof WP_User ? $sender->display_name : __( 'a former user', 'resend-welcome-email' );

		if ( time() - $record['time'] < MINUTE_IN_SECONDS ) {
			return sprintf(
				/* translators: %s: Display name of the person who sent it. */
				__( 'Last sent just now by %s.', 'resend-welcome-email' ),
				$name
			);
		}

		return sprintf(
			/* translators: 1: Date, 2: display name of the person who sent it. */
			__( 'Last sent %1$s by %2$s.', 'resend-welcome-email' ),
			wp_date( (string) get_option( 'date_format' ), $record['time'] ),
			$name
		);
	}

	/**
	 * The profile row's description, addressed to you on your own profile.
	 *
	 * @param WP_User $user Recipient.
	 *
	 * @return string Message.
	 */
	public function description( WP_User $user ): string {
		if ( get_current_user_id() === $user->ID ) {
			return __( 'Send yourself the welcome email again, with a new link to set your password. Any earlier link stops working.', 'resend-welcome-email' );
		}

		return sprintf(
			/* translators: %s: User's display name. */
			__( 'Send %s the welcome email again, with a new link to set their password. Any earlier link stops working.', 'resend-welcome-email' ),
			$user->display_name
		);
	}

	/**
	 * Formats a span of time: whole hours as hours, anything else as WordPress does.
	 *
	 * @param int $seconds Seconds.
	 *
	 * @return string Such as "24 hours" or "20 seconds".
	 */
	public function duration( int $seconds ): string {
		if ( $seconds >= HOUR_IN_SECONDS && 0 === $seconds % HOUR_IN_SECONDS ) {
			$hours = intdiv( $seconds, HOUR_IN_SECONDS );

			return sprintf(
				/* translators: %s: Number of hours. */
				_n( '%s hour', '%s hours', $hours, 'resend-welcome-email' ),
				number_format_i18n( $hours )
			);
		}

		return human_time_diff( 0, max( 1, $seconds ) );
	}

	/**
	 * Lists users' display names the way the site's language lists things.
	 *
	 * @param WP_User[] $users Users.
	 *
	 * @return string Such as "Jane Cooper and Marcus Lee".
	 */
	private function names( array $users ): string {
		$names = array();

		foreach ( $users as $user ) {
			$names[] = $user->display_name;
		}

		return wp_sprintf( '%l', $names );
	}
}
