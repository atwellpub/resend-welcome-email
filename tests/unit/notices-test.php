<?php
/**
 * Tests for Notices and Notice_Store.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Admin\Notice_Store;
use Atwellpub\Resend_Welcome_Email\Admin\Notices;
use Atwellpub\Resend_Welcome_Email\Messages;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use Brain\Monkey\Functions;

/**
 * Covers the one-time outcome store, the notice copy and the URL clean-up.
 */
final class Notices_Test extends Test_Case {

	/**
	 * Notices under test.
	 *
	 * @var Notices
	 */
	private Notices $notices;

	/**
	 * Store the notices read from.
	 *
	 * @var Notice_Store
	 */
	private Notice_Store $store;

	/**
	 * Creates the notices.
	 */
	protected function set_up() {
		parent::set_up();

		$this->store   = new Notice_Store();
		$this->notices = new Notices( $this->store, new Messages( new Welcome_Email() ) );
	}

	/**
	 * Notices show on site and network screens, and the URL is tidied.
	 */
	public function test_register_hooks_both_notice_screens_and_the_url_clean_up() {
		$this->notices->register();

		$this->assertSame( 10, has_action( 'admin_notices', array( $this->notices, 'render' ) ) );
		$this->assertSame( 10, has_action( 'network_admin_notices', array( $this->notices, 'render' ) ) );
		$this->assertSame( 10, has_filter( 'removable_query_args', array( $this->notices, 'removable_query_args' ) ) );
	}

	/**
	 * A stored outcome is shown once, then forgotten.
	 */
	public function test_stored_outcome_is_shown_once() {
		$key = $this->store->save( array( Welcome_Email::SENT => array( 2 ) ) );
		$this->request( array( Notice_Store::ARG => $key ) );

		ob_start();
		$this->notices->render();
		$first = (string) ob_get_clean();

		ob_start();
		$this->notices->render();
		$second = (string) ob_get_clean();

		$this->assertStringContainsString( 'notice-success', $first );
		$this->assertStringContainsString( 'Welcome email sent to Jane Cooper (jane@example.test).', $first );
		$this->assertSame( '', $second );
	}

	/**
	 * A crafted or stale key shows nothing and keeps the real outcome.
	 */
	public function test_wrong_key_shows_nothing() {
		$this->store->save( array( Welcome_Email::SENT => array( 2 ) ) );
		$this->request( array( Notice_Store::ARG => 'sent' ) );

		$this->expectOutputString( '' );
		$this->notices->render();

		$this->assertNotNull( $this->store->take( self::UUID ) );
	}

	/**
	 * Another administrator's outcome is not shown to the current user.
	 */
	public function test_outcome_belongs_to_the_administrator_who_sent() {
		$this->store->save( array( Welcome_Email::SENT => array( 2 ) ) );
		Functions\when( 'get_current_user_id' )->justReturn( 5 );

		$this->assertNull( $this->store->take( self::UUID ) );
	}

	/**
	 * The display name is escaped in the notice.
	 */
	public function test_notice_escapes_the_display_name() {
		$this->users[2]->display_name = '<script>x</script>';
		$this->request( array( Notice_Store::ARG => $this->store->save( array( Welcome_Email::SENT => array( 2 ) ) ) ) );

		ob_start();
		$this->notices->render();
		$this->assertStringNotContainsString( '<script>', (string) ob_get_clean() );
	}

	/**
	 * One user, throttled.
	 */
	public function test_single_throttled_user_gets_a_warning() {
		$this->record_send( 2, 40 );

		$this->assertSame(
			array(
				'type'    => 'warning',
				'message' => 'Jane Cooper got a welcome email moments ago, so another was not sent. Try again in 20 seconds.',
			),
			$this->notices->compose( array( Welcome_Email::THROTTLED => array( 2 ) ) )
		);
	}

	/**
	 * One user, failed.
	 */
	public function test_single_failed_user_gets_an_error() {
		$notice = $this->notices->compose( array( Welcome_Email::FAILED => array( 2 ) ) );

		$this->assertSame( 'error', $notice['type'] ?? '' );
		$this->assertStringContainsString( 'could not be sent', $notice['message'] ?? '' );
	}

	/**
	 * Several users, all sent.
	 */
	public function test_bulk_all_sent_is_a_success() {
		$this->assertSame(
			array(
				'type'    => 'success',
				'message' => 'Welcome email sent to 2 users: Jane Cooper and Marcus Lee.',
			),
			$this->notices->compose( array( Welcome_Email::SENT => array( 2, 3 ) ) )
		);
	}

	/**
	 * Several users, one skipped: one warning that says both.
	 */
	public function test_bulk_with_one_skipped_is_a_warning() {
		$this->assertSame(
			array(
				'type'    => 'warning',
				'message' => 'Welcome email sent to 1 user: Marcus Lee. Jane Cooper got a welcome email moments ago, so that one was skipped.',
			),
			$this->notices->compose(
				array(
					Welcome_Email::SENT      => array( 3 ),
					Welcome_Email::THROTTLED => array( 2 ),
				)
			)
		);
	}

	/**
	 * Several users, none allowed: an error.
	 */
	public function test_bulk_with_nobody_allowed_is_an_error() {
		$this->assertSame(
			array(
				'type'    => 'error',
				'message' => 'You are not allowed to send a welcome email to Jane Cooper and Marcus Lee.',
			),
			$this->notices->compose( array( Welcome_Email::DENIED => array( 2, 3 ) ) )
		);
	}

	/**
	 * Users deleted since the send are dropped; nothing left means no notice.
	 */
	public function test_deleted_users_are_dropped() {
		$this->assertNull( $this->notices->compose( array( Welcome_Email::SENT => array( 9 ) ) ) );
	}

	/**
	 * The notice key is added to the arguments WordPress strips.
	 */
	public function test_notice_key_is_removable() {
		$this->assertSame( array( 'message', 'resend_welcome_email_notice' ), $this->notices->removable_query_args( array( 'message' ) ) );
	}
}
