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

/**
 * Covers who may send, the throttle, the send, and the last-send record.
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
	 * A user whose password may not be reset cannot be sent a working link.
	 */
	public function test_can_send_is_false_when_password_reset_is_not_allowed() {
		$this->allow_editing( 2 );
		Functions\when( 'wp_is_password_reset_allowed_for_user' )->justReturn( false );

		$this->assertFalse( $this->email->can_send( 2 ) );
	}

	/**
	 * By default only the user gets the email, and the send is recorded and announced.
	 */
	public function test_send_mails_the_user_only_records_the_send_and_fires_the_audit_hook() {
		$user = $this->users[2];

		Functions\expect( 'wp_new_user_notification' )->once()->with( 2, null, 'user' );
		Actions\expectDone( 'resend_welcome_email_sent' )->once()->with( $user, 1 );

		$this->assertTrue( $this->email->send( $user ) );
		$this->assertSame( 1, $this->meta[2]['resend_welcome_email_last_sent']['by'] );
		$this->assertEqualsWithDelta( time(), $this->meta[2]['resend_welcome_email_last_sent']['time'], 2 );
	}

	/**
	 * The send is recorded before mailing, so a second click finds the throttle.
	 */
	public function test_send_records_the_send_before_mailing() {
		Functions\expect( 'wp_new_user_notification' )->once()->andReturnUsing(
			function () {
				$this->assertTrue( $this->email->is_throttled( 2 ) );
			}
		);

		$this->email->send( $this->users[2] );
	}

	/**
	 * The filter brings back the administrator's copy.
	 */
	public function test_notify_filter_can_copy_the_administrator() {
		Filters\expectApplied( 'resend_welcome_email_notify' )->once()->with( 'user' )->andReturn( 'both' );
		Functions\expect( 'wp_new_user_notification' )->once()->with( 2, null, 'both' );

		$this->email->send( $this->users[2] );
	}

	/**
	 * Any other filter value falls back to the user only.
	 */
	public function test_notify_filter_ignores_unknown_values() {
		Filters\expectApplied( 'resend_welcome_email_notify' )->andReturn( 'admin' );
		Functions\expect( 'wp_new_user_notification' )->once()->with( 2, null, 'user' );

		$this->email->send( $this->users[2] );
	}

	/**
	 * A failed mail restores the previous record and reports failure.
	 */
	public function test_failed_mail_restores_the_previous_record() {
		$this->record_send( 2, 3600, 3 );
		$previous = $this->meta[2]['resend_welcome_email_last_sent'];
		$this->fail_mail();

		Actions\expectDone( 'resend_welcome_email_sent' )->never();

		$this->assertFalse( $this->email->send( $this->users[2] ) );
		$this->assertSame( $previous, $this->meta[2]['resend_welcome_email_last_sent'] );
	}

	/**
	 * A failed first mail leaves no record behind.
	 */
	public function test_failed_first_mail_leaves_no_record() {
		$this->fail_mail();

		$this->assertFalse( $this->email->send( $this->users[2] ) );
		$this->assertArrayNotHasKey( 'resend_welcome_email_last_sent', $this->meta[2] ?? array() );
		$this->assertFalse( $this->email->is_throttled( 2 ) );
	}

	/**
	 * Attempting to send to an unknown user or a protected user is denied.
	 */
	public function test_attempt_denies_unknown_and_protected_users() {
		$this->allow_editing( 3, 9 );
		Functions\expect( 'wp_new_user_notification' )->never();

		$this->assertSame( Welcome_Email::DENIED, $this->email->attempt( 9 ) );
		$this->assertSame( Welcome_Email::DENIED, $this->email->attempt( 2 ) );
		$this->assertSame( Welcome_Email::DENIED, $this->email->attempt( 0 ) );
	}

	/**
	 * A recent send to the same user is throttled.
	 */
	public function test_attempt_inside_the_window_is_throttled() {
		$this->allow_editing( 2 );
		$this->record_send( 2, 20 );
		Functions\expect( 'wp_new_user_notification' )->never();

		$this->assertSame( Welcome_Email::THROTTLED, $this->email->attempt( 2 ) );
		$this->assertEqualsWithDelta( 40, $this->email->seconds_until_allowed( 2 ), 2 );
	}

	/**
	 * Once the window has passed, the next attempt sends.
	 */
	public function test_attempt_after_the_window_sends() {
		$this->allow_editing( 2 );
		$this->record_send( 2, 61 );
		Functions\expect( 'wp_new_user_notification' )->once();

		$this->assertSame( Welcome_Email::SENT, $this->email->attempt( 2 ) );
	}

	/**
	 * A failed mail is reported as such.
	 */
	public function test_attempt_reports_a_failed_mail() {
		$this->allow_editing( 2 );
		$this->fail_mail();

		$this->assertSame( Welcome_Email::FAILED, $this->email->attempt( 2 ) );
	}

	/**
	 * The filter can turn the throttle off.
	 */
	public function test_throttle_filter_set_to_zero_turns_the_throttle_off() {
		Filters\expectApplied( 'resend_welcome_email_throttle_seconds' )->andReturn( 0 );
		$this->record_send( 2, 1 );

		$this->assertFalse( $this->email->is_throttled( 2 ) );
		$this->assertSame( 0, $this->email->seconds_until_allowed( 2 ) );
	}

	/**
	 * A malformed record counts as no record.
	 */
	public function test_last_sent_ignores_a_malformed_record() {
		$this->meta[2]['resend_welcome_email_last_sent'] = 'yesterday';
		$this->meta[3]['resend_welcome_email_last_sent'] = array( 'time' => 5 );

		$this->assertNull( $this->email->last_sent( 2 ) );
		$this->assertNull( $this->email->last_sent( 3 ) );
		$this->assertNull( $this->email->last_sent( 1 ) );
	}

	/**
	 * The link lifetime follows core's password_reset_expiration filter.
	 */
	public function test_link_lifetime_follows_the_core_filter() {
		$this->assertSame( 86400, $this->email->link_lifetime() );

		Filters\expectApplied( 'password_reset_expiration' )->andReturn( 7200 );

		$this->assertSame( 7200, $this->email->link_lifetime() );
	}

	/**
	 * Makes the next notification fire wp_mail_failed, as a failed wp_mail() does.
	 */
	private function fail_mail(): void {
		$listener = null;

		Actions\expectAdded( 'wp_mail_failed' )->whenHappen(
			static function ( $callback ) use ( &$listener ) {
				$listener = $callback;
			}
		);
		Functions\when( 'wp_new_user_notification' )->alias(
			static function () use ( &$listener ) {
				$listener();
			}
		);
	}
}
