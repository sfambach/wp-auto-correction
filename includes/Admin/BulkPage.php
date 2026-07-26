<?php
/**
 * Bulk cleanup admin UI (stage 6).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Admin;

use WpAutoCorrection\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tools submenu for bulk correction.
 */
final class BulkPage {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add Tools page.
	 */
	public function add_menu(): void {
		add_management_page(
			__( 'Auto Correction Bulk', 'wp-auto-correction' ),
			__( 'Auto Correction Bulk', 'wp-auto-correction' ),
			'edit_posts',
			'wpac-bulk',
			array( $this, 'render' )
		);
	}

	/**
	 * Assets on bulk page only.
	 *
	 * @param string $hook Hook.
	 */
	public function enqueue( string $hook ): void {
		if ( 'tools_page_wpac-bulk' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wpac-bulk',
			WPAC_PLUGIN_URL . 'assets/css/editor.css',
			array(),
			WPAC_VERSION
		);

		wp_enqueue_script(
			'wpac-bulk',
			WPAC_PLUGIN_URL . 'assets/js/bulk.js',
			array( 'wp-api-fetch' ),
			WPAC_VERSION,
			true
		);

		$types = Settings::get( 'post_types', array( 'post', 'page' ) );
		if ( ! is_array( $types ) ) {
			$types = array( 'post', 'page' );
		}

		$query = new \WP_Query(
			array(
				'post_type'      => $types,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);

		$items = array();
		foreach ( $query->posts as $post_id ) {
			$items[] = array(
				'id'    => (int) $post_id,
				'title' => get_the_title( (int) $post_id ),
				'type'  => get_post_type( (int) $post_id ),
				'link'  => get_edit_post_link( (int) $post_id, 'raw' ),
			);
		}

		wp_localize_script(
			'wpac-bulk',
			'wpacBulk',
			array(
				'nonce'            => wp_create_nonce( 'wp_rest' ),
				'items'            => $items,
				'semanticEnabled'  => (bool) Settings::get( 'semantic_enabled', true ),
				'i18n'             => array(
					'run'        => __( 'Ausgewählte korrigieren', 'wp-auto-correction' ),
					'dryRun'     => __( 'Nur prüfen (Dry-Run)', 'wp-auto-correction' ),
					'running'    => __( 'Läuft …', 'wp-auto-correction' ),
					'done'       => __( 'Fertig', 'wp-auto-correction' ),
					'selectAll'  => __( 'Alle', 'wp-auto-correction' ),
					'selectNone' => __( 'Keine', 'wp-auto-correction' ),
					'changed'    => __( 'geändert', 'wp-auto-correction' ),
					'reviews'    => __( 'Rückfragen', 'wp-auto-correction' ),
					'error'      => __( 'Fehler', 'wp-auto-correction' ),
					'none'       => __( 'Bitte mindestens einen Beitrag wählen.', 'wp-auto-correction' ),
				),
			)
		);
	}

	/**
	 * Render page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		?>
		<div class="wrap wpac-bulk">
			<h1><?php esc_html_e( 'Auto Correction – Alte Beiträge aufräumen', 'wp-auto-correction' ); ?></h1>
			<p><?php esc_html_e( 'Prüft ausgewählte Beiträge nacheinander. Offene Rückfragen findest du danach im jeweiligen Editor.', 'wp-auto-correction' ); ?></p>

			<p>
				<button type="button" class="button" id="wpac-bulk-all"><?php esc_html_e( 'Alle', 'wp-auto-correction' ); ?></button>
				<button type="button" class="button" id="wpac-bulk-none"><?php esc_html_e( 'Keine', 'wp-auto-correction' ); ?></button>
			</p>
			<p>
				<label>
					<input type="checkbox" id="wpac-bulk-semantic" <?php checked( (bool) Settings::get( 'semantic_enabled', true ) ); ?> />
					<?php esc_html_e( 'Auch Verständlichkeit prüfen', 'wp-auto-correction' ); ?>
				</label>
			</p>
			<p>
				<button type="button" class="button button-primary" id="wpac-bulk-run"><?php esc_html_e( 'Ausgewählte korrigieren', 'wp-auto-correction' ); ?></button>
				<button type="button" class="button" id="wpac-bulk-dry"><?php esc_html_e( 'Nur prüfen (Dry-Run)', 'wp-auto-correction' ); ?></button>
			</p>
			<div id="wpac-bulk-status" class="wpac-status" hidden></div>
			<table class="widefat striped" id="wpac-bulk-table">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="wpac-bulk-check-all" /></td>
						<th><?php esc_html_e( 'Titel', 'wp-auto-correction' ); ?></th>
						<th><?php esc_html_e( 'Typ', 'wp-auto-correction' ); ?></th>
						<th><?php esc_html_e( 'Ergebnis', 'wp-auto-correction' ); ?></th>
					</tr>
				</thead>
				<tbody id="wpac-bulk-body"></tbody>
			</table>
		</div>
		<?php
	}
}
