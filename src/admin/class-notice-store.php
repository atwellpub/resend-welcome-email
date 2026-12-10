<?php
/**
 * Hands the outcome of a send from the request that made it to the next screen.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps one pending outcome per administrator, behind a one-time key.
 *
 * The redirect carries only the key. The outcome itself stays on the server,
 * so a crafted URL cannot make the screen claim that an email was sent. A
 * site transient is used because the network Users screen and the site that
 * handles admin-post.php can differ on multisite.
 *
 * @since 2.0.0
 */
final class Notice_Store {

	/**
	 * Query argument that carries the one-time key.
	 */
	public const ARG = 'resend_welcome_email_notice';

	/**
	 * How long an outcome waits to be shown.
	 */
	private const LIFETIME = 300;

	/**
	 * Stores an outcome for the current user.
	 *
	 * @param array<string, int[]> $results User IDs, keyed by Welcome_Email outcome.
	 *
	 * @return string One-time key for the redirect.
	 */
	public function save( array $results ): string {
		$key = wp_generate_uuid4();

		set_site_transient(
			$this->transient(),
			array(
				'key'     => $key,
				'results' => $results,
			),
			self::LIFETIME
		);

		return $key;
	}

	/**
	 * Returns and forgets the current user's outcome, if the key matches.
	 *
	 * @param string $key One-time key from the redirect.
	 *
	 * @return array<string, int[]>|null User IDs keyed by outcome, or null.
	 */
	public function take( string $key ): ?array {
		$stored = get_site_transient( $this->transient() );

		if ( '' === $key || ! is_array( $stored ) || ! isset( $stored['key'], $stored['results'] ) || $key !== $stored['key'] || ! is_array( $stored['results'] ) ) {
			return null;
		}

		delete_site_transient( $this->transient() );

		$results = array();

		foreach ( $stored['results'] as $outcome => $user_ids ) {
			$results[ (string) $outcome ] = array_map( 'absint', (array) $user_ids );
		}

		return $results;
	}

	/**
	 * Transient name for the current user.
	 *
	 * @return string Name.
	 */
	private function transient(): string {
		return 'resend_welcome_email_notice_' . get_current_user_id();
	}
}
