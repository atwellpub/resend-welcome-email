<?php
/**
 * Admin notices for the outcome of a resend.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Admin;

use Atwellpub\Resend_Welcome_Email\Messages;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the stored outcome of a row or bulk action once, then tidies the URL.
 *
 * @since 2.0.0
 */
final class Notices {

	/**
	 * Pending outcomes.
	 *
	 * @var Notice_Store
	 */
	private Notice_Store $store;

	/**
	 * Copy for each outcome.
	 *
	 * @var Messages
	 */
	private Messages $messages;

	/**
	 * Sets up the notices.
	 *
	 * @param Notice_Store $store    Pending notice store.
	 * @param Messages     $messages Copy for each outcome.
	 */
	public function __construct( Notice_Store $store, Messages $messages ) {
		$this->store    = $store;
		$this->messages = $messages;
	}

	/**
	 * Registers the notice hooks.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'network_admin_notices', array( $this, 'render' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
	}

	/**
	 * Prints the notice for the key in the URL, if it is the current user's.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: the key just looks up this user's own stored outcome, once.
		$key     = isset( $_GET[ Notice_Store::ARG ] ) && is_string( $_GET[ Notice_Store::ARG ] ) ? sanitize_key( $_GET[ Notice_Store::ARG ] ) : '';
		$results = $this->store->take( $key );

		if ( null === $results ) {
			return;
		}

		$notice = $this->compose( $results );

		if ( null === $notice ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notice['type'] ),
			esc_html( $notice['message'] )
		);
	}

	/**
	 * Turns an outcome into a notice type and one message.
	 *
	 * @param array<string, int[]> $results User IDs, keyed by Welcome_Email outcome.
	 *
	 * @return array{type: string, message: string}|null The notice, or null when no user is left to report.
	 */
	public function compose( array $results ): ?array {
		$sent      = $this->users( $results[ Welcome_Email::SENT ] ?? array() );
		$throttled = $this->users( $results[ Welcome_Email::THROTTLED ] ?? array() );
		$failed    = $this->users( $results[ Welcome_Email::FAILED ] ?? array() );
		$denied    = $this->users( $results[ Welcome_Email::DENIED ] ?? array() );
		$total     = count( $sent ) + count( $throttled ) + count( $failed ) + count( $denied );

		if ( 0 === $total ) {
			return null;
		}

		if ( 1 === $total ) {
			return $this->single( $sent, $throttled, $failed, $denied );
		}

		$parts = array();

		if ( $sent ) {
			$parts[] = $this->messages->sent_to_many( $sent );
		}

		if ( $throttled ) {
			$parts[] = $this->messages->throttled_many( $throttled );
		}

		if ( $failed ) {
			$parts[] = $this->messages->failed( $failed );
		}

		if ( $denied ) {
			$parts[] = $this->messages->denied( $denied );
		}

		return $this->notice( $this->bulk_type( count( $sent ), count( $throttled ), $total ), implode( ' ', $parts ) );
	}

	/**
	 * Has WordPress strip the notice key from the address bar after display.
	 *
	 * @param string[] $args Query arguments WordPress removes.
	 *
	 * @return string[] Query arguments WordPress removes.
	 */
	public function removable_query_args( array $args ): array {
		$args[] = Notice_Store::ARG;

		return $args;
	}

	/**
	 * The notice for one user: exactly one of the lists holds them.
	 *
	 * @param WP_User[] $sent      Sent.
	 * @param WP_User[] $throttled Skipped because they got one moments ago.
	 * @param WP_User[] $failed    WordPress could not send.
	 * @param WP_User[] $denied    The current user may not send to them.
	 *
	 * @return array{type: string, message: string} The notice.
	 */
	private function single( array $sent, array $throttled, array $failed, array $denied ): array {
		if ( $sent ) {
			return $this->notice( 'success', $this->messages->sent( $sent[0] ) );
		}

		if ( $throttled ) {
			return $this->notice( 'warning', $this->messages->throttled( $throttled[0] ) );
		}

		if ( $failed ) {
			return $this->notice( 'error', $this->messages->failed( $failed ) );
		}

		return $this->notice( 'error', $this->messages->denied( $denied ) );
	}

	/**
	 * The notice type for several users.
	 *
	 * @param int $sent      How many were sent.
	 * @param int $throttled How many were skipped as sent moments ago.
	 * @param int $total     How many were selected and still exist.
	 *
	 * @return string success when all were sent, error when none could be, warning otherwise.
	 */
	private function bulk_type( int $sent, int $throttled, int $total ): string {
		if ( $sent === $total ) {
			return 'success';
		}

		if ( 0 === $sent && 0 === $throttled ) {
			return 'error';
		}

		return 'warning';
	}

	/**
	 * Builds a notice.
	 *
	 * @param string $type    Notice type: success, warning or error.
	 * @param string $message Message.
	 *
	 * @return array{type: string, message: string} The notice.
	 */
	private function notice( string $type, string $message ): array {
		return array(
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Loads users by ID, dropping any that no longer exist.
	 *
	 * @param int[] $user_ids User IDs.
	 *
	 * @return WP_User[] Users.
	 */
	private function users( array $user_ids ): array {
		$users = array();

		foreach ( $user_ids as $user_id ) {
			$user = get_userdata( $user_id );

			if ( ! $user instanceof WP_User ) {
				continue;
			}

			$users[] = $user;
		}

		return $users;
	}
}
