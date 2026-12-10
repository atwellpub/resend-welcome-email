<?php
/**
 * Tests for Welcome_Email.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use WP_User;

/**
 * Covers who may send, the throttle, and the send itself.
 */
final class Welcome_Email_Test extends Test_Case {

	/**
	 * Service under test.
	 *
	 * @var Welcome_Email
	 */
	private Welcome_Email $email;

	/**
	 * Creates the service.
	 */
	protected function set_up() {
		parent::set_up();

		$this->email = new Welcome_Email();
	}

	/**
	 * Sending needs edit_users and edit_user for that recipient.
	 */
	public function test_can_send_needs_edit_users_and_edit_user_for_the_recipient() {
		$this->allow_editing( 2 );

		$this->assertTrue( $this->email->can_send( 2 ) );
		$this->assertFalse( $this->email->can_send( 3 ) );
		$this->assertFalse( $this->email->can_send( 0 ) );
	}

	/**
	 * Editing a single user is not enough without edit_users.
	 */
	public function test_can_send_is_false_without_edit_users() {
		Functions\when( 'current_user_can' )->alias(
			static function ( $capability ) {
				return 'edit_user' === $capability;
			}
		);

		$this->assertFalse( $this->email->can_send( 2 ) );
	}

	/**
	 * A send notifies user and admin, starts the throttle, and fires the audit hook.
	 */
	public function test_send_notifies_user_and_admin_starts_the_throttle_and_fires_the_audit_hook() {
		$user = new WP_User( 7 );

		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\expect( 'set_site_transient' )
			->once()
			->with( 'resend_welcome_email_sent_7', Mockery::type( 'int' ), 60 );
		Functions\expect( 'wp_new_user_notification' )->once()->with( 7, null, 'both' );
		Actions\expectDone( 'resend_welcome_email_sent' )->once()->with( $user, 1 );

		$this->email->send( $user );
	}

	/**
	 * A recent send to the same user is throttled.
	 */
	public function test_is_throttled_after_a_recent_send() {
		Functions\expect( 'get_site_transient' )
			->once()
			->with( 'resend_welcome_email_sent_7' )
			->andReturn( 1765000000 );

		$this->assertTrue( $this->email->is_throttled( 7 ) );
	}

	/**
	 * No recent send means no throttle.
	 */
	public function test_is_not_throttled_without_a_recent_send() {
		Functions\when( 'get_site_transient' )->justReturn( false );

		$this->assertFalse( $this->email->is_throttled( 7 ) );
	}

	/**
	 * The filter can turn the throttle off.
	 */
	public function test_throttle_filter_set_to_zero_turns_the_throttle_off() {
		Filters\expectApplied( 'resend_welcome_email_throttle_seconds' )->andReturn( 0 );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\expect( 'set_site_transient' )->never();
		Functions\expect( 'get_site_transient' )->never();
		Functions\expect( 'wp_new_user_notification' )->once();

		$this->email->send( new WP_User( 7 ) );

		$this->assertFalse( $this->email->is_throttled( 7 ) );
	}
}
