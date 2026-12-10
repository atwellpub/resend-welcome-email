<?php
/**
 * Tests for Bulk_Action.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Admin\Bulk_Action;
use Atwellpub\Resend_Welcome_Email\Admin\Notice_Store;
use Atwellpub\Resend_Welcome_Email\Tests\WP_Die_Exception;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use Brain\Monkey\Functions;

/**
 * Covers the menu entry, the nonce checks and the per-user outcome.
 */
final class Bulk_Action_Test extends Test_Case {

	/**
	 * Bulk action under test.
	 *
	 * @var Bulk_Action
	 */
	private Bulk_Action $bulk;

	/**
	 * Store the bulk action writes to.
	 *
	 * @var Notice_Store
	 */
	private Notice_Store $store;

	/**
	 * Creates the bulk action.
	 */
	protected function set_up() {
		parent::set_up();

		$this->store = new Notice_Store();
		$this->bulk  = new Bulk_Action( new Welcome_Email(), $this->store );
	}

	/**
	 * The action is offered on site and network Users screens and handled on both.
	 */
	public function test_register_hooks_both_users_screens() {
		$this->bulk->register();

		$this->assertSame( 10, has_filter( 'bulk_actions-users', array( $this->bulk, 'add' ) ) );
		$this->assertSame( 10, has_filter( 'bulk_actions-users-network', array( $this->bulk, 'add' ) ) );
		$this->assertSame( 10, has_action( 'restrict_manage_users', array( $this->bulk, 'print_nonce' ) ) );
		$this->assertSame( 10, has_filter( 'handle_bulk_actions-users', array( $this->bulk, 'handle_site' ) ) );
		$this->assertSame( 10, has_filter( 'handle_network_bulk_actions-users-network', array( $this->bulk, 'handle_network' ) ) );
	}

	/**
	 * The menu entry sits beside core's actions for people who can edit users.
	 */
	public function test_menu_entry_is_added_for_people_who_can_edit_users() {
		$this->allow_editing();

		$this->assertSame(
			array(
				'resetpassword'        => 'Send password reset',
				'resend_welcome_email' => 'Resend welcome email',
			),
			$this->bulk->add( array( 'resetpassword' => 'Send password reset' ) )
		);
	}

	/**
	 * Nobody else sees it.
	 */
	public function test_menu_entry_is_hidden_from_everyone_else() {
		$this->deny_everything();

		$this->assertSame( array(), $this->bulk->add( array() ) );
	}

	/**
	 * The Users list form carries the plugin's nonce once, above the table.
	 */
	public function test_nonce_is_printed_once_in_the_users_form() {
		$this->allow_editing();

		Functions\expect( 'wp_nonce_field' )->once()->with( 'resend_welcome_email_bulk', 'resend_welcome_email_bulk_nonce', false );

		$this->bulk->print_nonce( 'top' );
		$this->bulk->print_nonce( 'bottom' );
	}

	/**
	 * People who cannot use the action get no nonce for it.
	 */
	public function test_nonce_is_not_printed_for_everyone_else() {
		$this->deny_everything();

		Functions\expect( 'wp_nonce_field' )->never();

		$this->bulk->print_nonce( 'top' );
	}

	/**
	 * Other bulk actions pass through untouched, with no nonce check.
	 */
	public function test_other_actions_pass_through() {
		Functions\expect( 'check_admin_referer' )->never();

		$this->assertSame( 'https://example.test/back', $this->bulk->handle_site( 'https://example.test/back', 'delete', array( '2' ) ) );
		$this->assertFalse( $this->bulk->handle_network( false, 'spam', array( '2' ) ) );
	}

	/**
	 * By the time the filter fires, users.php has redirected without its own
	 * nonce, so the plugin's nonce is the one checked.
	 */
	public function test_site_request_without_the_plugin_nonce_is_refused() {
		$this->allow_editing( 2 );
		$this->request( array() );

		$this->assert_refused( 'handle_site' );
	}

	/**
	 * Core's bulk-users nonce does not stand in for the plugin's.
	 */
	public function test_site_request_with_only_the_core_nonce_is_refused() {
		$this->allow_editing( 2 );
		$this->request( array( '_wpnonce' => 'nonce-for-bulk-users' ) );

		$this->assert_refused( 'handle_site' );
	}

	/**
	 * A nonce issued for another action is refused.
	 */
	public function test_site_request_with_a_nonce_for_another_action_is_refused() {
		$this->allow_editing( 2 );
		$this->request( array( 'resend_welcome_email_bulk_nonce' => 'nonce-for-bulk-users' ) );

		$this->assert_refused( 'handle_site' );
	}

	/**
	 * The network screen checks its own nonce.
	 */
	public function test_network_request_without_the_network_nonce_is_refused() {
		$this->allow_editing( 2 );
		$this->request( array( '_wpnonce' => 'nonce-for-bulk-users' ) );

		$this->assert_refused( 'handle_network' );
	}

	/**
	 * Each user gets their own outcome: sent, skipped or not allowed.
	 */
	public function test_each_user_is_sent_skipped_or_reported() {
		$this->allow_editing( 2, 3, 9 );
		$this->users[4] = new \WP_User( 4, 'Ana Lima', 'ana@example.test' );
		$this->record_send( 3, 30 );
		$this->request( array( 'resend_welcome_email_bulk_nonce' => 'nonce-for-resend_welcome_email_bulk' ) );

		Functions\expect( 'wp_new_user_notification' )->once()->with( 2, null, 'user' );

		$sendback = $this->bulk->handle_site( 'https://example.test/wp-admin/users.php', 'resend_welcome_email', array( '2', '3', '4', '2', '0', 'x' ) );

		$this->assertSame( 'https://example.test/wp-admin/users.php?resend_welcome_email_notice=' . self::UUID, $sendback );
		$this->assertSame(
			array(
				Welcome_Email::SENT      => array( 2 ),
				Welcome_Email::THROTTLED => array( 3 ),
				Welcome_Email::DENIED    => array( 4 ),
			),
			$this->store->take( self::UUID )
		);
	}

	/**
	 * Without a referer the redirect falls back to the Users list.
	 */
	public function test_network_redirect_falls_back_to_the_users_list() {
		$this->allow_editing( 2 );
		$this->request( array( '_wpnonce' => 'nonce-for-bulk-users-network' ) );
		Functions\when( 'wp_new_user_notification' )->justReturn( null );

		$this->assertSame(
			'https://example.test/wp-admin/users.php?resend_welcome_email_notice=' . self::UUID,
			$this->bulk->handle_network( false, 'resend_welcome_email', array( 2 ) )
		);
	}

	/**
	 * Asserts a handler ends the request with a 403 and sends nothing.
	 *
	 * @param string $handler Handler method name.
	 */
	private function assert_refused( string $handler ): void {
		Functions\expect( 'wp_new_user_notification' )->never();

		try {
			$this->bulk->$handler( 'https://example.test/back', 'resend_welcome_email', array( '2' ) );
		} catch ( WP_Die_Exception $refusal ) {
			$this->assertSame( 403, $refusal->getCode() );
			$this->assertSame( array(), $this->site_transients );
			return;
		}

		$this->fail( 'The request was not refused.' );
	}
}
