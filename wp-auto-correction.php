<?php
/**
 * Plugin Name:       WP Auto Correction
 * Plugin URI:        https://github.com/stefan/wp-auto-correction
 * Description:       Korrigiert Tipp- und Schreibfehler in Beiträgen und Seiten automatisch – mit Rückfragen nur bei unklaren Fällen.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Stefan
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-auto-correction
 * Domain Path:       /languages
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPAC_VERSION', '1.1.0' );
define( 'WPAC_PLUGIN_FILE', __FILE__ );
define( 'WPAC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPAC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPAC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once WPAC_PLUGIN_DIR . 'includes/Autoloader.php';

Autoloader::register( 'WpAutoCorrection\\', WPAC_PLUGIN_DIR . 'includes/' );

add_action(
	'plugins_loaded',
	static function (): void {
		Plugin::instance()->boot();
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		Settings::ensure_defaults();
	}
);
