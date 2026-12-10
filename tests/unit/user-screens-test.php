<?php
/**
 * Tests for User_Screens.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Admin\Notice_Store;
use Atwellpub\Resend_Welcome_Email\Admin\Resend_Action;
use Atwellpub\Resend_Welcome_Email\Admin\User_Screens;
use Atwellpub\Resend_Welcome_Email\Messages;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use Brain\Monkey\Functions;
use WP_User;

/**
 * Covers the Users list row action, the profile row and its script.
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

		$email         = new Welcome_Email();
		$this->screens = new User_Screens( new Resend_Action( $email, new Notice_Store() ), new Messages( $email ) );
	}

	/**
	 * The link is added to both Users lists, both profile screens, and the script loads.
	 */
	public function test_register_hooks_the_lists_the_profile_screens_and_the_script() {
		$this->screens->register();

		$this->assertSame( 10, has_filter( 'user_row_actions', array( $this->screens, 'add_row_action' ) ) );
		$this->assertSame( 10, has_filter( 'ms_user_row_actions', array( $this->screens, 'add_row_action' ) ) );
		$this->assertSame( 10, has_action( 'edit_user_profile', array( $this->screens, 'render_profile_section' ) ) );
		$this->assertSame( 10, has_action( 'show_user_profile', array( $this->screens, 'render_profile_section' ) ) );
		$this->assertSame( 10, has_action( 'admin_enqueue_scripts', array( $this->screens, 'enqueue_profile_script' ) ) );
	}

	/**
	 * The row action carries the nonced link, an accessible label and a sentence-case label.
	 */
	public function test_row_action_is_added_for_an_editable_user() {
		$this->allow_editing( 2 );

		$actions = $this->screens->add_row_action( array( 'edit' => '<a>Edit</a>' ), $this->users[2] );

		$this->assertSame( '<a>Edit</a>', $actions['edit'] );
		$this->assertStringContainsString( 'admin-post.php?action=resend_welcome_email', $actions['resend_welcome_email'] );
		$this->assertStringContainsString( 'nonce-for-resend_welcome_email_2', $actions['resend_welcome_email'] );
		$this->assertStringContainsString( 'aria-label="Resend welcome email to Jane Cooper"', $actions['resend_welcome_email'] );
		$this->assertStringContainsString( '>Resend welcome email</a>', $actions['resend_welcome_email'] );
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

		$this->assertSame( $actions, $this->screens->add_row_action( $actions, $this->users[2] ) );
	}

	/**
	 * The profile row has the button, the description, and a hidden last-sent line.
	 */
	public function test_profile_section_for_a_user_never_sent_to() {
		$this->allow_editing( 2 );

		$html = $this->render_section( 2 );

		$this->assertStringContainsString( 'id="resend-welcome-email-row"', $html );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*nonce-for-resend_welcome_email_2" class="button button-secondary" id="resend-welcome-email" data-user-id="2"#', $html );
		$this->assertStringContainsString( '>Resend Welcome Email</a>', $html );
		$this->assertStringContainsString( 'Send Jane Cooper the welcome email again', $html );
		$this->assertStringContainsString( 'id="resend-welcome-email-last-sent" hidden></p>', $html );
	}

	/**
	 * A recorded send shows on the profile.
	 */
	public function test_profile_section_shows_the_last_send() {
		$this->allow_editing( 2 );
		$this->record_send( 2, 5 );

		$this->assertStringContainsString( 'id="resend-welcome-email-last-sent">Last sent just now by Sam Rivera.</p>', $this->render_section( 2 ) );
	}

	/**
	 * Nothing is printed for a user the current user cannot edit.
	 */
	public function test_profile_section_is_empty_for_a_protected_user() {
		$this->deny_everything();

		$this->assertSame( '', $this->render_section( 2 ) );
	}

	/**
	 * The script loads on the two profile screens only, with its settings.
	 */
	public function test_script_loads_on_profile_screens_only() {
		$this->allow_editing();
		Functions\when( 'plugins_url' )->alias(
			static function ( $path ) {
				return 'https://example.test/wp-content/plugins/resend-welcome-email/' . $path;
			}
		);
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\expect( 'wp_enqueue_script' )
			->twice()
			->with( 'resend-welcome-email-profile', 'https://example.test/wp-content/plugins/resend-welcome-email/assets/js/profile.js', array( 'wp-api-fetch', 'wp-a11y' ), '2.0.0', true );
		Functions\expect( 'wp_add_inline_script' )
			->twice()
			->with( 'resend-welcome-email-profile', \Mockery::pattern( '#^window\.resendWelcomeEmail = \{"route":"\\\\/resend-welcome-email\\\\/v1\\\\/users\\\\/%d\\\\/send"#' ), 'before' );

		$this->screens->enqueue_profile_script( 'users.php' );
		$this->screens->enqueue_profile_script( 'user-edit.php' );
		$this->screens->enqueue_profile_script( 'profile.php' );
		$this->screens->enqueue_profile_script( 'index.php' );
	}

	/**
	 * People who cannot edit users never load it.
	 */
	public function test_script_is_skipped_for_people_who_cannot_edit_users() {
		$this->deny_everything();
		Functions\expect( 'wp_enqueue_script' )->never();

		$this->screens->enqueue_profile_script( 'profile.php' );
	}

	/**
	 * Captures the profile section for a user.
	 *
	 * @param int $user_id User whose profile is shown.
	 *
	 * @return string Printed HTML.
	 */
	private function render_section( int $user_id ): string {
		ob_start();
		$this->screens->render_profile_section( $this->users[ $user_id ] );

		return (string) ob_get_clean();
	}
}
