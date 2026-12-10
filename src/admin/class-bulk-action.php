<?php
/**
 * The "Resend welcome email" bulk action on the Users screens.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Admin;

use Atwellpub\Resend_Welcome_Email\Welcome_Email;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the bulk action beside core's "Send password reset" and handles it.
 *
 * Each selected user is checked on its own: users the current user may not
 * edit are reported, users sent one moments ago are skipped, and the rest
 * are sent. Nothing is refused as a whole once the nonce is good.
 *
 * @since 2.0.0
 */
final class Bulk_Action {

	/**
	 * Value of the bulk action.
	 */
	public const ACTION = 'resend_welcome_email';

	/**
	 * Sends welcome emails and decides who may send them.
	 *
	 * @var Welcome_Email
	 */
	private Welcome_Email $welcome_email;

	/**
	 * Carries the outcome to the next screen.
	 *
	 * @var Notice_Store
	 */
	private Notice_Store $notices;

	/**
	 * Sets up the bulk action.
	 *
	 * @param Welcome_Email $welcome_email Welcome email service.
	 * @param Notice_Store  $notices       Pending notice store.
	 */
	public function __construct( Welcome_Email $welcome_email, Notice_Store $notices ) {
		$this->welcome_email = $welcome_email;
		$this->notices       = $notices;
	}

	/**
	 * Registers the bulk action on the site and network Users screens.
	 */
	public function register(): void {
		add_filter( 'bulk_actions-users', array( $this, 'add' ) );
		add_filter( 'bulk_actions-users-network', array( $this, 'add' ) );
		add_filter( 'handle_bulk_actions-users', array( $this, 'handle_site' ), 10, 3 );
		add_filter( 'handle_network_bulk_actions-users-network', array( $this, 'handle_network' ), 10, 3 );
	}

	/**
	 * Adds the action to the Bulk actions menu.
	 *
	 * @param array<string, string> $actions Bulk actions, keyed by value.
	 *
	 * @return array<string, string> Bulk actions.
	 */
	public function add( array $actions ): array {
		if ( current_user_can( 'edit_users' ) ) {
			$actions[ self::ACTION ] = __( 'Resend welcome email', 'resend-welcome-email' );
		}

		return $actions;
	}

	/**
	 * Handles the action on a site's Users screen.
	 *
	 * Core does not check the nonce before this filter on users.php, so it is
	 * checked here.
	 *
	 * @param string|false $sendback URL to return to.
	 * @param string       $action   Chosen bulk action.
	 * @param array<mixed> $user_ids Selected user IDs.
	 *
	 * @return string|false URL to return to.
	 */
	public function handle_site( $sendback, string $action, array $user_ids ) {
		if ( self::ACTION !== $action ) {
			return $sendback;
		}

		check_admin_referer( 'bulk-users' );

		return $this->process( $sendback, $user_ids );
	}

	/**
	 * Handles the action on the network Users screen.
	 *
	 * @param string|false $sendback URL to return to.
	 * @param string       $action   Chosen bulk action.
	 * @param array<mixed> $user_ids Selected user IDs.
	 *
	 * @return string|false URL to return to.
	 */
	public function handle_network( $sendback, string $action, array $user_ids ) {
		if ( self::ACTION !== $action ) {
			return $sendback;
		}

		check_admin_referer( 'bulk-users-network' );

		return $this->process( $sendback, $user_ids );
	}

	/**
	 * Sends to every selected user that may be sent to, and stores the outcome.
	 *
	 * @param string|false $sendback URL to return to.
	 * @param array<mixed> $user_ids Selected user IDs.
	 *
	 * @return string URL to return to, with the notice key.
	 */
	private function process( $sendback, array $user_ids ): string {
		$results = array();

		foreach ( array_unique( array_filter( array_map( 'absint', $user_ids ) ) ) as $user_id ) {
			$results[ $this->welcome_email->attempt( $user_id ) ][] = $user_id;
		}

		$base = is_string( $sendback ) && '' !== $sendback ? $sendback : self_admin_url( 'users.php' );

		return add_query_arg( array( Notice_Store::ARG => $this->notices->save( $results ) ), $base );
	}
}
