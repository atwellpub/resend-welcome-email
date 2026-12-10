<?php
/**
 * PHPUnit bootstrap for the unit suite.
 *
 * The unit suite runs without WordPress: Brain Monkey stands in for the
 * WordPress functions each test needs, and the stubs below cover the rest.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Defines the core constants WordPress would.

$resend_welcome_email_root = dirname( __DIR__ );

require_once $resend_welcome_email_root . '/vendor/autoload.php';

define( 'ABSPATH', sys_get_temp_dir() . '/wordpress/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'Atwellpub\Resend_Welcome_Email\VERSION', '2.0.0' );
define( 'Atwellpub\Resend_Welcome_Email\PLUGIN_FILE', $resend_welcome_email_root . '/resend-welcome-email.php' );

require_once __DIR__ . '/stubs/class-wp-user.php';
require_once __DIR__ . '/stubs/class-wp-die-exception.php';
require_once __DIR__ . '/stubs/class-wp-rest.php';
require_once $resend_welcome_email_root . '/src/class-autoloader.php';

Atwellpub\Resend_Welcome_Email\Autoloader::register( 'Atwellpub\Resend_Welcome_Email', $resend_welcome_email_root . '/src' );

require_once __DIR__ . '/unit/class-test-case.php';
