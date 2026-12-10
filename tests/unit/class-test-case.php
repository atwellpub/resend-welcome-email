<?php
/**
 * Base class for the unit suite.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Tests\WP_Die_Exception;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use WP_User;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Sets up Brain Monkey and the WordPress behaviour every suite relies on.
 *
 * Nonces are modelled as "nonce-for-{action}": check_admin_referer() accepts
 * exactly that value in the request field it is given ('_wpnonce' unless
 * told otherwise) and, like WordPress, ends the request with a 403 otherwise. wp_die() throws WP_Die_Exception so a test
 * can assert the status and that nothing ran after it.
 *
 * User meta and site transients live in memory, so a test can read back
 * what the code stored. The current user is Sam Rivera (1); Jane Cooper (2)
 * and Marcus Lee (3) exist too.
 */
abstract class Test_Case extends TestCase {

	use MockeryPHPUnitIntegration;

	/**
	 * Fixed one-time key that wp_generate_uuid4() returns.
	 */
	protected const UUID = '3f2c9a4e-1b7d-4c2a-9e51-7a0d6b8c4f21';

	/**
	 * Users get_userdata() knows, keyed by ID.
	 *
	 * @var array<int, WP_User>
	 */
	protected array $users = array();

	/**
	 * User meta, keyed by user ID and then key.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected array $meta = array();

	/**
	 * Site transients, keyed by name.
	 *
	 * @var array<string, mixed>
	 */
	protected array $site_transients = array();

	/**
	 * Starts Brain Monkey and installs the shared stubs.
	 */
	protected function set_up() {
		parent::set_up();
		Monkey\setUp();

		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();

		Functions\when( 'absint' )->alias(
			static function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'sanitize_key' )->alias(
			static function ( $key ) {
				return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
			}
		);
		Functions\when( 'admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'self_admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( array $args, $url ) {
				return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
			}
		);
		Functions\when( 'wp_nonce_url' )->alias(
			static function ( $url, $action ) {
				return $url . '&_wpnonce=nonce-for-' . $action;
			}
		);
		Functions\when( 'check_admin_referer' )->alias(
			static function ( $action, $query_arg = '_wpnonce' ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is the nonce check.
				if ( ! isset( $_REQUEST[ $query_arg ] ) || 'nonce-for-' . $action !== $_REQUEST[ $query_arg ] ) {
					throw new WP_Die_Exception( 'The link you followed has expired.', 403 );
				}

				return 1;
			}
		);
		Functions\when( 'wp_die' )->alias(
			static function ( $message = '', $title = '', $args = array() ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test double; the message is never printed.
				throw new WP_Die_Exception( (string) $message, (int) ( $args['response'] ?? 500 ) );
			}
		);

		$this->install_store_stubs();
		$this->install_formatting_stubs();
	}

	/**
	 * Stubs users, user meta and site transients with in-memory stores.
	 */
	private function install_store_stubs(): void {
		$this->users = array(
			1 => new WP_User( 1, 'Sam Rivera', 'sam@example.test' ),
			2 => new WP_User( 2, 'Jane Cooper', 'jane@example.test' ),
			3 => new WP_User( 3, 'Marcus Lee', 'marcus@example.test' ),
		);

		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'wp_is_password_reset_allowed_for_user' )->justReturn( true );
		Functions\when( 'wp_generate_uuid4' )->justReturn( self::UUID );
		Functions\when( 'get_userdata' )->alias(
			function ( $user_id ) {
				return $this->users[ $user_id ] ?? false;
			}
		);
		Functions\when( 'get_user_meta' )->alias(
			function ( $user_id, $key = '' ) {
				return $this->meta[ $user_id ][ $key ] ?? '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			function ( $user_id, $key, $value ) {
				$this->meta[ $user_id ][ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			function ( $user_id, $key ) {
				unset( $this->meta[ $user_id ][ $key ] );
				return true;
			}
		);
		Functions\when( 'get_site_transient' )->alias(
			function ( $name ) {
				return $this->site_transients[ $name ] ?? false;
			}
		);
		Functions\when( 'set_site_transient' )->alias(
			function ( $name, $value ) {
				$this->site_transients[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_site_transient' )->alias(
			function ( $name ) {
				unset( $this->site_transients[ $name ] );
				return true;
			}
		);
	}

	/**
	 * Stubs the number, date and list formatting functions with English output.
	 */
	private function install_formatting_stubs(): void {
		Functions\when( 'number_format_i18n' )->alias(
			static function ( $number ) {
				return (string) $number;
			}
		);
		Functions\when( 'wp_sprintf' )->alias(
			static function ( $pattern, $items ) {
				$items = array_values( $items );

				if ( count( $items ) < 3 ) {
					return implode( ' and ', $items );
				}

				return implode( ', ', array_slice( $items, 0, -1 ) ) . ', and ' . end( $items );
			}
		);
		Functions\when( 'human_time_diff' )->alias(
			static function ( $from, $to ) {
				$seconds = abs( $to - $from );

				return $seconds < 60 ? $seconds . ' seconds' : intdiv( $seconds, 60 ) . ' mins';
			}
		);
		Functions\when( 'wp_date' )->alias(
			static function ( $format, $timestamp ) {
				return gmdate( $format, $timestamp );
			}
		);
		Functions\when( 'get_option' )->alias(
			static function ( $name, $fallback = false ) {
				return 'date_format' === $name ? 'j F Y' : $fallback;
			}
		);
	}

	/**
	 * Records a send to a user, as Welcome_Email stores it.
	 *
	 * @param int $user_id     Recipient.
	 * @param int $seconds_ago How long ago it was sent.
	 * @param int $by          Sender.
	 */
	protected function record_send( int $user_id, int $seconds_ago, int $by = 1 ): void {
		$this->meta[ $user_id ]['resend_welcome_email_last_sent'] = array(
			'time' => time() - $seconds_ago,
			'by'   => $by,
		);
	}

	/**
	 * Stops Brain Monkey and clears the request superglobals.
	 */
	protected function tear_down() {
		$_GET     = array();
		$_REQUEST = array();

		Monkey\tearDown();
		parent::tear_down();
	}

	/**
	 * Simulates a GET request with the given query arguments.
	 *
	 * @param array<string, string> $query Query arguments.
	 */
	protected function request( array $query ): void {
		$_GET     = $query;
		$_REQUEST = $query;
	}

	/**
	 * Grants the current user edit_users, and edit_user for the given users.
	 *
	 * @param int ...$user_ids Users the current user may edit.
	 */
	protected function allow_editing( int ...$user_ids ): void {
		Functions\when( 'current_user_can' )->alias(
			static function ( $capability, ...$args ) use ( $user_ids ) {
				if ( 'edit_users' === $capability ) {
					return true;
				}

				return 'edit_user' === $capability && in_array( (int) ( $args[0] ?? 0 ), $user_ids, true );
			}
		);
	}

	/**
	 * Denies the current user every capability.
	 */
	protected function deny_everything(): void {
		Functions\when( 'current_user_can' )->justReturn( false );
	}
}
