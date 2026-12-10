<?php
/**
 * Minimal WP_User for the unit suite.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Stands in for the core class of this name.

/**
 * Carries only the properties the plugin reads.
 */
class WP_User {

	/**
	 * User ID.
	 *
	 * @var int
	 */
	public $ID = 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase -- Core's property name.

	/**
	 * Display name.
	 *
	 * @var string
	 */
	public $display_name = '';

	/**
	 * Creates a user.
	 *
	 * @param int    $id           User ID.
	 * @param string $display_name Display name.
	 */
	public function __construct( int $id = 0, string $display_name = '' ) {
		$this->ID           = $id; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core's property name.
		$this->display_name = $display_name;
	}
}
