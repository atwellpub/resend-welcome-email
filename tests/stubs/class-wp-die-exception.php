<?php
/**
 * Exception the unit suite throws where WordPress would call wp_die().
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests;

/**
 * Carries the HTTP status wp_die() would have sent, as the exception code.
 */
final class WP_Die_Exception extends \RuntimeException {
}
