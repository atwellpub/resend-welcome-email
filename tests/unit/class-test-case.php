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
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Sets up Brain Monkey and the WordPress behaviour every suite relies on.
 *
 * Nonces are modelled as "nonce-for-{action}": check_admin_referer() accepts
 * exactly that value in $_REQUEST['_wpnonce'] and, like WordPress, ends the
 * request with a 403 otherwise. wp_die() throws WP_Die_Exception so a test
 * can assert the status and that nothing ran after it.
 */
abstract class Test_Case extends TestCase {

	use MockeryPHPUnitIntegration;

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
			static function ( $action ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is the nonce check.
				if ( ! isset( $_REQUEST['_wpnonce'] ) || 'nonce-for-' . $action !== $_REQUEST['_wpnonce'] ) {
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
