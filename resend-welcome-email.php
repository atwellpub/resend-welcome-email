<?php
/**
 * Plugin Name:       Resend Welcome Email
 * Plugin URI:        https://github.com/atwellpub/resend-welcome-email
 * Description:       Resend a user's welcome email, with a fresh link to set their password, from the Users screen or their profile.
 * Version:           2.0.0
 * Requires at least: 5.3
 * Requires PHP:      7.4
 * Author:            Hudson Atwell
 * Author URI:        https://codeable.io/developers/hudson-atwell/?ref=99TG1
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       resend-welcome-email
 * Domain Path:       /languages
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin version, kept in step with the header above and readme.txt.
 */
const VERSION = '2.0.0';

/**
 * Absolute path to this file, for plugin_basename() and friends.
 */
const PLUGIN_FILE = __FILE__;

require_once __DIR__ . '/src/class-autoloader.php';

Autoloader::register( __NAMESPACE__, __DIR__ . '/src' );

/**
 * Builds the plugin and registers its hooks once every plugin has loaded.
 *
 * A named function rather than a closure, so a site can unhook it with
 * remove_action( 'plugins_loaded', 'Atwellpub\Resend_Welcome_Email\bootstrap' ).
 *
 * @since 2.0.0
 */
function bootstrap(): void {
	( new Plugin() )->register();
}

add_action( 'plugins_loaded', __NAMESPACE__ . '\\bootstrap' );
