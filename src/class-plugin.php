<?php
/**
 * Composition root.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email;

use Atwellpub\Resend_Welcome_Email\Admin\Notices;
use Atwellpub\Resend_Welcome_Email\Admin\Resend_Action;
use Atwellpub\Resend_Welcome_Email\Admin\User_Screens;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the plugin's objects and registers their hooks.
 *
 * Nothing here runs on construction: register() is the single place that
 * touches WordPress, and the admin services are only wired up for admin
 * requests, so REST, cron, WP-CLI and front-end requests pay nothing.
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

		if ( ! is_admin() ) {
			return;
		}

		$resend_action = new Resend_Action( $this->welcome_email );

		$resend_action->register();
		( new User_Screens( $resend_action ) )->register();
		( new Notices() )->register();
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
