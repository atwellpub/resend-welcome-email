<?php
/**
 * Links on the Users list and the user profile screen.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Admin;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Puts the "resend welcome email" link where administrators look for it.
 *
 * Presentation only: whether a link appears, and where it points, is
 * decided by Resend_Action.
 *
 * @since 2.0.0
 */
final class User_Screens {

	/**
	 * Builds the action links.
	 *
	 * @var Resend_Action
	 */
	private Resend_Action $resend_action;

	/**
	 * Sets up the screens.
	 *
	 * @param Resend_Action $resend_action Action that builds the links.
	 */
	public function __construct( Resend_Action $resend_action ) {
		$this->resend_action = $resend_action;
	}

	/**
	 * Registers the screen hooks.
	 */
	public function register(): void {
		add_filter( 'user_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_filter( 'ms_user_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_action( 'personal_options', array( $this, 'render_profile_row' ) );
	}

	/**
	 * Adds the link to a user's row actions on the Users list.
	 *
	 * @param array<string, string> $actions Row action links, keyed by action.
	 * @param WP_User               $user    User the row is for.
	 *
	 * @return array<string, string> Row action links.
	 */
	public function add_row_action( array $actions, WP_User $user ): array {
		$url = $this->resend_action->url( $user );

		if ( null === $url ) {
			return $actions;
		}

		$actions['resend_welcome_email'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr(
				sprintf(
					/* translators: %s: User's display name. */
					__( 'Resend welcome email to %s', 'resend-welcome-email' ),
					$user->display_name
				)
			),
			esc_html__( 'Resend Welcome Email', 'resend-welcome-email' )
		);

		return $actions;
	}

	/**
	 * Prints the "Welcome Email" row in the profile's Personal Options table.
	 *
	 * @param WP_User $user User whose profile is being edited.
	 */
	public function render_profile_row( WP_User $user ): void {
		$url = $this->resend_action->url( $user );

		if ( null === $url ) {
			return;
		}

		printf(
			'<tr class="user-resend-welcome-email-wrap"><th scope="row">%1$s</th><td><a href="%2$s">%3$s</a></td></tr>',
			esc_html__( 'Welcome Email', 'resend-welcome-email' ),
			esc_url( $url ),
			esc_html__( 'Send New', 'resend-welcome-email' )
		);
	}
}
