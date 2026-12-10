<?php
/**
 * Class autoloader.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email;

defined( 'ABSPATH' ) || exit;

/**
 * Maps namespaced classes to files named the WordPress way.
 *
 * Atwellpub\Resend_Welcome_Email\Admin\Resend_Action resolves to
 * src/admin/class-resend-action.php: each namespace segment becomes a
 * lowercase, hyphenated folder, and the class becomes class-{name}.php.
 * Keeping the plugin dependency-free means no vendor/ folder ships.
 *
 * @since 2.0.0
 */
final class Autoloader {

	/**
	 * Registers the autoloader for one namespace prefix.
	 *
	 * @param string $prefix   Namespace prefix, without a trailing backslash.
	 * @param string $base_dir Folder that holds the prefix's classes.
	 */
	public static function register( string $prefix, string $base_dir ): void {
		spl_autoload_register(
			static function ( string $class_name ) use ( $prefix, $base_dir ): void {
				$file = self::file_for( $class_name, $prefix, $base_dir );

				if ( null === $file || ! is_readable( $file ) ) {
					return;
				}

				require_once $file;
			}
		);
	}

	/**
	 * Returns the file a class lives in, or null when it is outside the prefix.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @param string $prefix     Namespace prefix, without a trailing backslash.
	 * @param string $base_dir   Folder that holds the prefix's classes.
	 *
	 * @return string|null Absolute file path, or null for a foreign class.
	 */
	public static function file_for( string $class_name, string $prefix, string $base_dir ): ?string {
		$prefix .= '\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return null;
		}

		$segments   = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$short_name = (string) array_pop( $segments );
		$path       = rtrim( $base_dir, '/\\' ) . '/';

		foreach ( $segments as $segment ) {
			$path .= self::slug( $segment ) . '/';
		}

		return $path . 'class-' . self::slug( $short_name ) . '.php';
	}

	/**
	 * Turns a class or namespace segment into its file-name form.
	 *
	 * @param string $segment Segment such as Resend_Action.
	 *
	 * @return string Slug such as resend-action.
	 */
	private static function slug( string $segment ): string {
		return strtolower( str_replace( '_', '-', $segment ) );
	}
}
