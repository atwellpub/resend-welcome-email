<?php
/**
 * Tests for User_Screens.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Admin\Resend_Action;
use Atwellpub\Resend_Welcome_Email\Admin\User_Screens;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use WP_User;

/**
 * Covers the Users list row action and the profile row.
 */
final class User_Screens_Test extends Test_Case {

	/**
	 * Screens under test.
	 *
	 * @var User_Screens
	 */
	private User_Screens $screens;

	/**
	 * Creates the screens.
	 */
	protected function set_up() {
		parent::set_up();

		$this->screens = new User_Screens( new Resend_Action( new Welcome_Email() ) );
	}

	/**
	 * The link is added to single-site and network Users lists and the profile.
	 */
	public function test_register_hooks_both_users_lists_and_the_profile() {
		$this->screens->register();

		$this->assertSame( 10, has_filter( 'user_row_actions', array( $this->screens, 'add_row_action' ) ) );
		$this->assertSame( 10, has_filter( 'ms_user_row_actions', array( $this->screens, 'add_row_action' ) ) );
		$this->assertSame( 10, has_action( 'personal_options', array( $this->screens, 'render_profile_row' ) ) );
	}

	/**
	 * The row action carries the nonced link and an accessible label.
	 */
	public function test_row_action_is_added_for_an_editable_user() {
		$this->allow_editing( 2 );

		$actions = $this->screens->add_row_action( array( 'edit' => '<a>Edit</a>' ), new WP_User( 2, 'Jane Doe' ) );

		$this->assertSame( '<a>Edit</a>', $actions['edit'] );
		$this->assertStringContainsString( 'admin-post.php?action=resend_welcome_email', $actions['resend_welcome_email'] );
		$this->assertStringContainsString( 'nonce-for-resend_welcome_email_2', $actions['resend_welcome_email'] );
		$this->assertStringContainsString( 'aria-label="Resend welcome email to Jane Doe"', $actions['resend_welcome_email'] );
		$this->assertStringContainsString( '>Resend Welcome Email</a>', $actions['resend_welcome_email'] );
	}

	/**
	 * A display name is escaped inside the label attribute.
	 */
	public function test_row_action_label_escapes_the_display_name() {
		$this->allow_editing( 2 );

		$actions = $this->screens->add_row_action( array(), new WP_User( 2, '"><script>x</script>' ) );

		$this->assertStringNotContainsString( '<script>', $actions['resend_welcome_email'] );
	}

	/**
	 * No row action for a user the current user cannot edit.
	 */
	public function test_row_action_is_not_added_for_a_protected_user() {
		$this->allow_editing( 3 );

		$actions = array( 'edit' => '<a>Edit</a>' );

		$this->assertSame( $actions, $this->screens->add_row_action( $actions, new WP_User( 2 ) ) );
	}

	/**
	 * The profile row prints the link for an editable user.
	 */
	public function test_profile_row_is_printed_for_an_editable_user() {
		$this->allow_editing( 2 );

		$this->expectOutputRegex( '#<tr class="user-resend-welcome-email-wrap">.*Welcome Email.*nonce-for-resend_welcome_email_2.*Send New</a></td></tr>#' );

		$this->screens->render_profile_row( new WP_User( 2 ) );
	}

	/**
	 * Nothing is printed for a user the current user cannot edit.
	 */
	public function test_profile_row_is_empty_for_a_protected_user() {
		$this->deny_everything();

		$this->expectOutputString( '' );

		$this->screens->render_profile_row( new WP_User( 2 ) );
	}
}
