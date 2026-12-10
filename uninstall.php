<?php
/**
 * Removes what the plugin stored, when it is deleted from the Plugins screen.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// One call clears every user, and user meta is shared by all sites on multisite.
delete_metadata( 'user', 0, 'resend_welcome_email_last_sent', '', true );
