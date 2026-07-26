<?php
/**
 * Main plugin bootstrap.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection;

use WpAutoCorrection\Admin\BulkPage;
use WpAutoCorrection\Admin\EditorUi;
use WpAutoCorrection\Admin\SettingsPage;
use WpAutoCorrection\Api\RestController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates plugin services.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Boot hooks.
	 */
	public function boot(): void {
		load_plugin_textdomain(
			'wp-auto-correction',
			false,
			dirname( WPAC_PLUGIN_BASENAME ) . '/languages'
		);

		( new SettingsPage() )->register();
		( new BulkPage() )->register();
		( new RestController() )->register();
		( new EditorUi() )->register();
	}
}
