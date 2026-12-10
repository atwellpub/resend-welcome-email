<?php
/**
 * Plugin Name: Resend Welcome Email E2E mail log
 * Description: Records wp_mail() calls in an option instead of sending them. Loaded only by the end-to-end environment.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\E2E;

defined( 'ABSPATH' ) || exit;

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, array $atts ) {
		$log   = get_option( 'resend_welcome_email_e2e_mail_log', array() );
		$log[] = array(
			'to'      => $atts['to'],
			'subject' => $atts['subject'],
			'reset'   => false !== strpos( (string) $atts['message'], 'action=rp' ),
		);

		update_option( 'resend_welcome_email_e2e_mail_log', $log, false );

		return true;
	},
	10,
	2
);
