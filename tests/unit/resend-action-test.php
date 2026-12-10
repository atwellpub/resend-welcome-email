<?php
/**
 * Tests for Resend_Action.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Admin\Resend_Action;
use Atwellpub\Resend_Welcome_Email\Tests\WP_Die_Exception;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use Brain\Monkey\Functions;
use WP_User;

/**
 * Covers the link, the request checks, and the redirect.
 *
 * The first three request tests replay the steps of the December 2026
 * CSRF report against 1.1.9: no nonce, an invalid nonce, and a user
 * without permission.
 */
final class Resend_Action_Test extends Test_Case {

	/**
	 * Action under test.
	 *
	 * @var Resend_Action
	 */
	private Resend_Action $action;

	/**
	 * Sets up two existing users, 2 and 3, and no recent sends.
	 */
	protected function set_up() {
		parent::set_up();

		Functions\when( 'get_userdata' )->alias(
			static function ( $user_id ) {
				return in_array( $user_id, array( 2, 3 ), true ) ? new WP_User( $user_id ) : false;
			}
		);
		Functions\when( 'get_site_transient' )->justReturn( false );
		Functions\when( 'set_site_transient' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );

		$this->action = new Resend_Action( new Welcome_Email() );
	}

	/**
	 * The handler is hooked to admin-post.php for logged-in users.
	 */
	public function test_register_hooks_the_admin_post_handler() {
		$this->action->register();

		$this->assertSame( 10, has_action( 'admin_post_resend_welcome_email', array( $this->action, 'handle' ) ) );
	}

	/**
	 * The link is bound to the user it sends to.
	 */
	public function test_url_points_at_admin_post_with_a_per_user_nonce() {
		$this->allow_editing( 2 );

		$this->assertSame(
			'https://example.test/wp-admin/admin-post.php?action=resend_welcome_email&user_id=2&_wpnonce=nonce-for-resend_welcome_email_2',
			$this->action->url( new WP_User( 2 ) )
		);
	}

	/**
	 * No link is offered for a user the current user cannot edit.
	 */
	public function test_url_is_null_when_the_current_user_cannot_edit_the_user() {
		$this->allow_editing( 3 );

		$this->assertNull( $this->action->url( new WP_User( 2 ) ) );
	}

	/**
	 * Report step 1: an administrator's request with no nonce is refused.
	 */
	public function test_request_without_a_nonce_is_refused() {
		$this->allow_editing( 2 );
		$this->request( array( 'user_id' => '2' ) );

		$this->assert_refused_without_sending();
	}

	/**
	 * Report step 2: an invalid nonce is refused, not ignored.
	 */
	public function test_request_with_an_invalid_nonce_is_refused() {
		$this->allow_editing( 2 );
		$this->request(
			array(
				'user_id'  => '2',
				'_wpnonce' => '0000000000',
			)
		);

		$this->assert_refused_without_sending();
	}

	/**
	 * Report step 3: a user without permission is refused, even with a valid nonce.
	 */
	public function test_user_without_permission_is_refused_even_with_a_valid_nonce() {
		$this->deny_everything();
		$this->request(
			array(
				'user_id'  => '2',
				'_wpnonce' => 'nonce-for-resend_welcome_email_2',
			)
		);

		$this->assert_refused_without_sending();
	}

	/**
	 * A nonce minted for one user cannot be replayed against another.
	 */
	public function test_nonce_for_one_user_cannot_be_replayed_against_another() {
		$this->allow_editing( 2, 3 );
		$this->request(
			array(
				'user_id'  => '3',
				'_wpnonce' => 'nonce-for-resend_welcome_email_2',
			)
		);

		$this->assert_refused_without_sending();
	}

	/**
	 * Holding edit_users is not enough without edit_user for the target.
	 */
	public function test_edit_users_alone_does_not_reach_a_protected_user() {
		$this->allow_editing( 3 );
		$this->request(
			array(
				'user_id'  => '2',
				'_wpnonce' => 'nonce-for-resend_welcome_email_2',
			)
		);

		$this->assert_refused_without_sending();
	}

	/**
	 * A user that does not exist is refused.
	 */
	public function test_unknown_user_is_refused() {
		$this->allow_editing( 9 );
		$this->request(
			array(
				'user_id'  => '9',
				'_wpnonce' => 'nonce-for-resend_welcome_email_9',
			)
		);

		$this->assert_refused_without_sending();
	}

	/**
	 * A request without a usable user ID is refused.
	 */
	public function test_request_without_a_user_id_is_refused() {
		$this->allow_editing( 2 );
		$this->request( array( '_wpnonce' => 'nonce-for-resend_welcome_email_0' ) );

		$this->assert_refused_without_sending();
	}

	/**
	 * A valid request sends to the user and the administrator.
	 */
	public function test_valid_request_sends_and_reports_sent() {
		$this->allow_editing( 2 );
		$this->request(
			array(
				'user_id'  => '2',
				'_wpnonce' => 'nonce-for-resend_welcome_email_2',
			)
		);

		Functions\expect( 'wp_new_user_notification' )->once()->with( 2, null, 'both' );

		$this->assertSame( Resend_Action::STATUS_SENT, $this->action->process() );
	}

	/**
	 * A repeat inside the throttle window is reported, not sent.
	 */
	public function test_repeat_inside_the_throttle_window_is_not_sent() {
		$this->allow_editing( 2 );
		$this->request(
			array(
				'user_id'  => '2',
				'_wpnonce' => 'nonce-for-resend_welcome_email_2',
			)
		);

		Functions\when( 'get_site_transient' )->justReturn( 1765000000 );
		Functions\expect( 'wp_new_user_notification' )->never();

		$this->assertSame( Resend_Action::STATUS_THROTTLED, $this->action->process() );
	}

	/**
	 * The redirect goes back to the screen the link was clicked on.
	 */
	public function test_redirect_returns_to_the_referring_screen() {
		Functions\when( 'wp_get_referer' )->justReturn( 'https://example.test/wp-admin/users.php?paged=2' );

		$this->assertSame(
			'https://example.test/wp-admin/users.php?paged=2&resend_welcome_email_status=sent',
			$this->action->redirect_url( Resend_Action::STATUS_SENT )
		);
	}

	/**
	 * Without a referer the redirect falls back to the Users list.
	 */
	public function test_redirect_falls_back_to_the_users_list() {
		Functions\when( 'wp_get_referer' )->justReturn( false );

		$this->assertSame(
			'https://example.test/wp-admin/users.php?resend_welcome_email_status=throttled',
			$this->action->redirect_url( Resend_Action::STATUS_THROTTLED )
		);
	}

	/**
	 * Asserts the current request ends in a 403 and sends nothing.
	 */
	private function assert_refused_without_sending(): void {
		Functions\expect( 'wp_new_user_notification' )->never();

		try {
			$this->action->process();
		} catch ( WP_Die_Exception $refusal ) {
			$this->assertSame( 403, $refusal->getCode() );
			return;
		}

		$this->fail( 'The request was not refused.' );
	}
}
