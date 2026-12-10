<?php
/**
 * Composition root.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email;

use Atwellpub\Resend_Welcome_Email\Admin\Bulk_Action;
use Atwellpub\Resend_Welcome_Email\Admin\Notice_Store;
use Atwellpub\Resend_Welcome_Email\Admin\Notices;
use Atwellpub\Resend_Welcome_Email\Admin\Resend_Action;
use Atwellpub\Resend_Welcome_Email\Admin\User_Screens;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the plugin's objects and registers their hooks.
 *
 * Nothing here runs on construction: register() is the single place that
 * touches WordPress. The REST route registers only when the REST API starts,
 * and the admin services are only wired up for admin requests, so cron,
 * WP-CLI and front-end requests pay next to nothing.
 *
 * @since 2.0.0
 */
final class Plugin {

	/**
	 * Text domain for every translatable string in the plugin.
	 */
	public const TEXT_DOMAIN = 'resend-welcome-email';

	/**
	 * Sends welcome emails and decides who may send them.
	 *
	 * @var Welcome_Email
	 */
	private Welcome_Email $welcome_email;

	/**
	 * Sets up the shared services.
	 *
	 * @param Welcome_Email|null $welcome_email Optional replacement, for tests.
	 */
	public function __construct( ?Welcome_Email $welcome_email = null ) {
		$this->welcome_email = $welcome_email ?? new Welcome_Email();
	}

	/**
	 * Registers the plugin's hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		$messages = new Messages( $this->welcome_email );

		( new Rest_Controller( $this->welcome_email, $messages ) )->register();

		if ( ! is_admin() ) {
			return;
		}

		$notice_store  = new Notice_Store();
		$resend_action = new Resend_Action( $this->welcome_email, $notice_store );

		$resend_action->register();
		( new Bulk_Action( $this->welcome_email, $notice_store ) )->register();
		( new User_Screens( $resend_action, $messages ) )->register();
		( new Notices( $notice_store, $messages ) )->register();
	}

	/**
	 * Loads the translations bundled in /languages.
	 *
	 * Runs on init, not earlier, because WordPress 6.7 and later warn when a
	 * text domain is loaded before the current user and locale are known.
	 * Language packs from translate.wordpress.org load on their own.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			self::TEXT_DOMAIN,
			false,
			dirname( plugin_basename( PLUGIN_FILE ) ) . '/languages'
		);
	}
}
