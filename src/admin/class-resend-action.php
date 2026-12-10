<?php
/**
 * The "resend welcome email" admin action.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Admin;

use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the nonced link for the action and handles the request it makes.
 *
 * The link goes to admin-post.php, which fires admin_post_{action} for
 * logged-in users only. The handler verifies the per-user nonce before
 * anything else, then the capability, then the throttle, sends, and
 * redirects back with a status the Notices class turns into a message.
 *
 * @since 2.0.0
 */
final class Resend_Action {

	/**
	 * Value of the admin-post.php "action" parameter.
	 */
	public const ACTION = 'resend_welcome_email';

	/**
	 * Query argument that carries the outcome back to the referring screen.
	 */
	public const STATUS_ARG = 'resend_welcome_email_status';

	/**
	 * Status: the email was sent.
	 */
	public const STATUS_SENT = 'sent';

	/**
	 * Status: an email went to this user moments ago, so none was sent.
	 */
	public const STATUS_THROTTLED = 'throttled';

	/**
	 * Sends welcome emails and decides who may send them.
	 *
	 * @var Welcome_Email
	 */
	private Welcome_Email $welcome_email;

	/**
	 * Sets up the action.
	 *
	 * @param Welcome_Email $welcome_email Welcome email service.
	 */
	public function __construct( Welcome_Email $welcome_email ) {
		$this->welcome_email = $welcome_email;
	}

	/**
	 * Registers the request handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Returns the nonced action URL for a user.
	 *
	 * The URL is returned unescaped for its context: escape it with esc_url()
	 * where it is printed.
	 *
	 * @param WP_User $user Recipient.
	 *
	 * @return string|null The URL, or null when the current user may not send to this user.
	 */
	public function url( WP_User $user ): ?string {
		if ( ! $this->welcome_email->can_send( $user->ID ) ) {
			return null;
		}

		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::ACTION,
					'user_id' => $user->ID,
				),
				admin_url( 'admin-post.php' )
			),
			self::nonce_action( $user->ID )
		);
	}

	/**
	 * Handles admin-post.php?action=resend_welcome_email and redirects back.
	 */
	public function handle(): void {
		wp_safe_redirect( $this->redirect_url( $this->process() ) );
		exit;
	}

	/**
	 * Verifies and carries out the current request.
	 *
	 * Ends the request with a 403 through wp_die() when the nonce is missing,
	 * invalid or minted for another user, when the user does not exist, or
	 * when the current user may not send to them.
	 *
	 * @return string One of the STATUS_* constants.
	 */
	public function process(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is bound to this ID and verified on the next line.
		$user_id = isset( $_GET['user_id'] ) && is_string( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;

		check_admin_referer( self::nonce_action( $user_id ) );

		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		if ( ! $user instanceof WP_User || ! $this->welcome_email->can_send( $user->ID ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to send a welcome email to this user.', 'resend-welcome-email' ),
				'',
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		if ( $this->welcome_email->is_throttled( $user->ID ) ) {
			return self::STATUS_THROTTLED;
		}

		$this->welcome_email->send( $user );

		return self::STATUS_SENT;
	}

	/**
	 * Returns the screen to go back to, with the outcome attached.
	 *
	 * @param string $status One of the STATUS_* constants.
	 *
	 * @return string Same-site URL for wp_safe_redirect().
	 */
	public function redirect_url( string $status ): string {
		$referer = wp_get_referer();
		$base    = false !== $referer ? $referer : self_admin_url( 'users.php' );

		return add_query_arg( array( self::STATUS_ARG => $status ), $base );
	}

	/**
	 * Returns the nonce action for one recipient.
	 *
	 * Binding the nonce to the user ID means a link for one user cannot be
	 * replayed to send to another.
	 *
	 * @param int $user_id Recipient's user ID.
	 *
	 * @return string Nonce action.
	 */
	private static function nonce_action( int $user_id ): string {
		return self::ACTION . '_' . $user_id;
	}
}
