<?php
/**
 * Tests for Plugin and Autoloader.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Autoloader;
use Atwellpub\Resend_Welcome_Email\Plugin;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

/**
 * Covers hook registration by context, translations, and class loading.
 */
final class Plugin_Test extends Test_Case {

	/**
	 * Outside the admin, only the text domain loader and the REST route are registered.
	 */
	public function test_register_outside_the_admin_adds_only_the_text_domain_loader() {
		Functions\when( 'is_admin' )->justReturn( false );

		$plugin = new Plugin();

		Actions\expectAdded( 'init' )->once()->with( array( $plugin, 'load_textdomain' ) );
		Actions\expectAdded( 'admin_post_resend_welcome_email' )->never();
		Filters\expectAdded( 'user_row_actions' )->never();
		Actions\expectAdded( 'admin_notices' )->never();

		$plugin->register();
	}

	/**
	 * In the admin, the actions, the screens and the notices are registered.
	 */
	public function test_register_in_the_admin_adds_the_admin_services() {
		Functions\when( 'is_admin' )->justReturn( true );

		Actions\expectAdded( 'init' )->once();
		Actions\expectAdded( 'rest_api_init' )->once();
		Actions\expectAdded( 'admin_post_resend_welcome_email' )->once();
		Filters\expectAdded( 'bulk_actions-users' )->once();
		Filters\expectAdded( 'bulk_actions-users-network' )->once();
		Filters\expectAdded( 'handle_bulk_actions-users' )->once();
		Filters\expectAdded( 'handle_network_bulk_actions-users-network' )->once();
		Filters\expectAdded( 'user_row_actions' )->once();
		Filters\expectAdded( 'ms_user_row_actions' )->once();
		Actions\expectAdded( 'edit_user_profile' )->once();
		Actions\expectAdded( 'show_user_profile' )->once();
		Actions\expectAdded( 'admin_enqueue_scripts' )->once();
		Actions\expectAdded( 'personal_options' )->never();
		Actions\expectAdded( 'admin_notices' )->once();
		Actions\expectAdded( 'network_admin_notices' )->once();
		Filters\expectAdded( 'removable_query_args' )->once();

		( new Plugin() )->register();
	}

	/**
	 * Bundled translations load from the plugin's languages folder.
	 */
	public function test_load_textdomain_points_at_the_languages_folder() {
		Functions\when( 'plugin_basename' )->justReturn( 'resend-welcome-email/resend-welcome-email.php' );
		Functions\expect( 'load_plugin_textdomain' )
			->once()
			->with( 'resend-welcome-email', false, 'resend-welcome-email/languages' );

		( new Plugin() )->load_textdomain();
	}

	/**
	 * Namespaced classes map to WordPress-style file names.
	 */
	public function test_autoloader_maps_classes_to_wordpress_file_names() {
		$prefix = 'Atwellpub\Resend_Welcome_Email';

		$this->assertSame( '/base/class-welcome-email.php', Autoloader::file_for( $prefix . '\Welcome_Email', $prefix, '/base' ) );
		$this->assertSame( '/base/admin/class-resend-action.php', Autoloader::file_for( $prefix . '\Admin\Resend_Action', $prefix, '/base/' ) );
		$this->assertNull( Autoloader::file_for( 'Other\Welcome_Email', $prefix, '/base' ) );
		$this->assertNull( Autoloader::file_for( $prefix . '_Extra\Welcome_Email', $prefix, '/base' ) );
	}

	/**
	 * Every class in src/ can be loaded through the autoloader.
	 */
	public function test_every_class_loads() {
		$classes = array(
			'Atwellpub\Resend_Welcome_Email\Plugin',
			'Atwellpub\Resend_Welcome_Email\Welcome_Email',
			'Atwellpub\Resend_Welcome_Email\Messages',
			'Atwellpub\Resend_Welcome_Email\Rest_Controller',
			'Atwellpub\Resend_Welcome_Email\Admin\Resend_Action',
			'Atwellpub\Resend_Welcome_Email\Admin\Bulk_Action',
			'Atwellpub\Resend_Welcome_Email\Admin\Notice_Store',
			'Atwellpub\Resend_Welcome_Email\Admin\User_Screens',
			'Atwellpub\Resend_Welcome_Email\Admin\Notices',
		);

		foreach ( $classes as $class ) {
			$this->assertTrue( class_exists( $class ), $class );
		}
	}
}
