<?php
/**
 * Simple PSR-4 style autoloader for the plugin.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps class names to files under includes/.
 */
final class Autoloader {

	/**
	 * Register the autoloader.
	 *
	 * @param string $prefix Namespace prefix.
	 * @param string $base_dir Base directory for class files.
	 */
	public static function register( string $prefix, string $base_dir ): void {
		spl_autoload_register(
			static function ( string $class ) use ( $prefix, $base_dir ): void {
				if ( ! str_starts_with( $class, $prefix ) ) {
					return;
				}

				$relative = substr( $class, strlen( $prefix ) );
				$relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
				$file     = $base_dir . $relative . '.php';

				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		);
	}
}
