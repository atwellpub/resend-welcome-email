<?php
/**
 * Tests for Messages.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Messages;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use Brain\Monkey\Filters;

/**
 * Covers the copy, which ships verbatim to every administrator.
 */
final class Messages_Test extends Test_Case {

	/**
	 * Messages under test.
	 *
	 * @var Messages
	 */
	private Messages $messages;

	/**
	 * Creates the messages.
	 */
	protected function set_up() {
		parent::set_up();
		$this->messages = new Messages( new Welcome_Email() );
	}

	/**
	 * The sent message names the recipient and says what happened to old links.
	 */
	public function test_sent_names_the_recipient_and_the_link_lifetime() {
		$this->assertSame(
			'Welcome email sent to Jane Cooper (jane@example.test). Its link to set a password works for 24 hours, and earlier links no longer work.',
			$this->messages->sent( $this->users[2] )
		);
	}

	/**
	 * A site that shortens reset links is described accurately.
	 */
	public function test_sent_follows_a_shorter_link_lifetime() {
		Filters\expectApplied( 'password_reset_expiration' )->andReturn( 7200 );

		$this->assertStringContainsString( 'works for 2 hours,', $this->messages->sent( $this->users[2] ) );
	}

	/**
	 * Several names are listed the way the site's language lists things.
	 */
	public function test_sent_to_many_lists_every_name() {
		$this->users[4] = new \WP_User( 4, 'Ana Lima' );

		$this->assertSame(
			'Welcome email sent to 3 users: Jane Cooper, Marcus Lee, and Ana Lima.',
			$this->messages->sent_to_many( array( $this->users[2], $this->users[3], $this->users[4] ) )
		);
	}

	/**
	 * The profile description names the user and warns about earlier links.
	 */
	public function test_description_names_the_user() {
		$this->assertSame(
			'Send Jane Cooper the welcome email again, with a new link to set their password. Any earlier link stops working.',
			$this->messages->description( $this->users[2] )
		);
	}

	/**
	 * On your own profile it speaks to you.
	 */
	public function test_description_on_your_own_profile_speaks_to_you() {
		$this->assertSame(
			'Send yourself the welcome email again, with a new link to set your password. Any earlier link stops working.',
			$this->messages->description( $this->users[1] )
		);
	}

	/**
	 * Nothing recorded means no "Last sent" line.
	 */
	public function test_last_sent_is_empty_without_a_record() {
		$this->assertSame( '', $this->messages->last_sent( 2 ) );
	}

	/**
	 * A send in the last minute reads "just now".
	 */
	public function test_last_sent_just_now() {
		$this->record_send( 2, 5 );

		$this->assertSame( 'Last sent just now by Sam Rivera.', $this->messages->last_sent( 2 ) );
	}

	/**
	 * An older send shows the date in the site's format.
	 */
	public function test_last_sent_shows_the_date_and_sender() {
		$this->record_send( 2, 3 * 86400, 3 );
		$date = gmdate( 'j F Y', time() - 3 * 86400 );

		$this->assertSame( "Last sent {$date} by Marcus Lee.", $this->messages->last_sent( 2 ) );
	}

	/**
	 * A sender who has since been deleted is described, not left blank.
	 */
	public function test_last_sent_by_a_deleted_user() {
		$this->record_send( 2, 5, 42 );

		$this->assertSame( 'Last sent just now by a former user.', $this->messages->last_sent( 2 ) );
	}

	/**
	 * Whole hours read as hours; anything else as WordPress words it.
	 */
	public function test_duration() {
		$this->assertSame( '1 hour', $this->messages->duration( 3600 ) );
		$this->assertSame( '24 hours', $this->messages->duration( 86400 ) );
		$this->assertSame( '20 seconds', $this->messages->duration( 20 ) );
		$this->assertSame( '90 mins', $this->messages->duration( 5400 ) );
	}
}
