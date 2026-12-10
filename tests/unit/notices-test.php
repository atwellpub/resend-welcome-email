<?php
/**
 * Tests for Notices.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Admin\Notices;
use Atwellpub\Resend_Welcome_Email\Admin\Resend_Action;

/**
 * Covers the outcome notices and the URL clean-up.
 */
final class Notices_Test extends Test_Case {

	/**
	 * Notices under test.
	 *
	 * @var Notices
	 */
	private Notices $notices;

	/**
	 * Creates the notices.
	 */
	protected function set_up() {
		parent::set_up();

		$this->notices = new Notices();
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
	 * A sent status shows the success notice.
	 */
	public function test_sent_status_shows_a_success_notice() {
		$this->request( array( Resend_Action::STATUS_ARG => Resend_Action::STATUS_SENT ) );

		$this->expectOutputString( '<div class="notice notice-success is-dismissible"><p>Welcome email sent!</p></div>' );

		$this->notices->render();
	}

	/**
	 * A throttled status shows a warning.
	 */
	public function test_throttled_status_shows_a_warning() {
		$this->request( array( Resend_Action::STATUS_ARG => Resend_Action::STATUS_THROTTLED ) );

		$this->expectOutputRegex( '#^<div class="notice notice-warning is-dismissible"><p>A welcome email was sent to this user moments ago#' );

		$this->notices->render();
	}

	/**
	 * Any other value shows nothing.
	 */
	public function test_unknown_status_shows_nothing() {
		$this->request( array( Resend_Action::STATUS_ARG => '<b>sent</b>' ) );

		$this->expectOutputString( '' );

		$this->notices->render();
	}

	/**
	 * No status shows nothing.
	 */
	public function test_no_status_shows_nothing() {
		$this->expectOutputString( '' );

		$this->notices->render();
	}

	/**
	 * The status argument is added to the list WordPress strips.
	 */
	public function test_status_argument_is_removable() {
		$this->assertSame(
			array( 'updated', Resend_Action::STATUS_ARG ),
			$this->notices->removable_query_args( array( 'updated' ) )
		);
	}
}
