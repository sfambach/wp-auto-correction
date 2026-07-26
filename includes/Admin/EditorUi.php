<?php
/**
 * Editor UI (Block Editor sidebar + classic meta box).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Admin;

use WpAutoCorrection\Api\RestController;
use WpAutoCorrection\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues editor assets and classic meta box.
 */
final class EditorUi {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic' ) );
	}

	/**
	 * Whether the current post type is enabled.
	 *
	 * @param string|null $post_type Post type.
	 */
	private function is_supported( ?string $post_type ): bool {
		if ( null === $post_type || '' === $post_type ) {
			return false;
		}
		$types = Settings::get( 'post_types', array( 'post', 'page' ) );
		return is_array( $types ) && in_array( $post_type, $types, true );
	}

	/**
	 * Block editor assets.
	 */
	public function enqueue_block_editor(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! $this->is_supported( $screen->post_type ) ) {
			return;
		}

		wp_enqueue_style(
			'wpac-editor',
			WPAC_PLUGIN_URL . 'assets/css/editor.css',
			array( 'wp-components' ),
			WPAC_VERSION
		);

		wp_enqueue_script(
			'wpac-editor',
			WPAC_PLUGIN_URL . 'assets/js/editor.js',
			array(
				'wp-plugins',
				'wp-edit-post',
				'wp-editor',
				'wp-element',
				'wp-components',
				'wp-data',
				'wp-i18n',
				'wp-api-fetch',
				'wp-blocks',
				'wp-block-editor',
			),
			WPAC_VERSION,
			true
		);

		$this->localize( 'wpac-editor' );
	}

	/**
	 * Classic editor meta box.
	 */
	public function register_meta_box(): void {
		$types = Settings::get( 'post_types', array( 'post', 'page' ) );
		if ( ! is_array( $types ) ) {
			return;
		}
		foreach ( $types as $type ) {
			add_meta_box(
				'wpac_correction_box',
				__( 'Auto Correction', 'wp-auto-correction' ),
				array( $this, 'render_meta_box' ),
				$type,
				'side',
				'high'
			);
		}
	}

	/**
	 * Classic editor scripts.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueue_classic( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! $this->is_supported( $screen->post_type ) ) {
			return;
		}

		// Block editor already has assets.
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}

		wp_enqueue_style(
			'wpac-editor',
			WPAC_PLUGIN_URL . 'assets/css/editor.css',
			array(),
			WPAC_VERSION
		);

		wp_enqueue_script(
			'wpac-classic',
			WPAC_PLUGIN_URL . 'assets/js/classic.js',
			array( 'jquery', 'wp-api-fetch' ),
			WPAC_VERSION,
			true
		);

		$this->localize( 'wpac-classic' );
	}

	/**
	 * Shared JS config.
	 *
	 * @param string $handle Script handle.
	 */
	private function localize( string $handle ): void {
		$post_id = get_the_ID();
		$reviews = array();
		if ( $post_id ) {
			$stored = get_post_meta( (int) $post_id, RestController::META_REVIEWS, true );
			if ( is_array( $stored ) ) {
				$reviews = $stored;
			}
		}

		wp_localize_script(
			$handle,
			'wpacEditor',
			array(
				'restUrl'   => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'postId'    => (int) $post_id,
				'reviews'   => $reviews,
				'settings'  => array(
					'language'           => Settings::get( 'language', 'de-DE' ),
					'mode'               => Settings::get( 'auto_apply_mode', 'safe' ),
					'semanticEnabled'    => (bool) Settings::get( 'semantic_enabled', true ),
					'liveAssistEnabled'  => (bool) Settings::get( 'live_assist_enabled', false ),
					'liveAssistDelay'    => (int) Settings::get( 'live_assist_delay', 1800 ),
					'readAloudEnabled'   => (bool) Settings::get( 'read_aloud_enabled', true ),
				),
				'i18n'      => array(
					'title'           => __( 'Auto Correction', 'wp-auto-correction' ),
					'correct'         => __( 'Text korrigieren', 'wp-auto-correction' ),
					'correcting'      => __( 'Korrigiere …', 'wp-auto-correction' ),
					'done'            => __( 'Fertig', 'wp-auto-correction' ),
					'autoApplied'     => __( 'Automatisch korrigiert', 'wp-auto-correction' ),
					'reviewNeeded'    => __( 'Rückfragen', 'wp-auto-correction' ),
					'noIssues'        => __( 'Keine Korrekturen nötig.', 'wp-auto-correction' ),
					'accept'          => __( 'Übernehmen', 'wp-auto-correction' ),
					'skip'            => __( 'Ignorieren', 'wp-auto-correction' ),
					'applySelected'   => __( 'Auswahl anwenden', 'wp-auto-correction' ),
					'error'           => __( 'Korrektur fehlgeschlagen.', 'wp-auto-correction' ),
					'saveFirst'       => __( 'Bitte den Beitrag zuerst speichern.', 'wp-auto-correction' ),
					'reloadHint'      => __( 'Der Editor wurde aktualisiert. Bitte kurz prüfen und speichern.', 'wp-auto-correction' ),
					'suggestion'      => __( 'Vorschlag', 'wp-auto-correction' ),
					'includeSemantic' => __( 'Auch Verständlichkeit prüfen', 'wp-auto-correction' ),
					'applySimilar'    => __( 'Ähnliche Probleme genauso beheben', 'wp-auto-correction' ),
					'typeSpelling'    => __( 'Tippfehler', 'wp-auto-correction' ),
					'typeSemantic'    => __( 'Verständlichkeit', 'wp-auto-correction' ),
					'liveHints'       => __( 'Hinweise beim Tippen', 'wp-auto-correction' ),
					'readAloud'       => __( 'Text vorlesen', 'wp-auto-correction' ),
					'readReviews'     => __( 'Rückfragen vorlesen', 'wp-auto-correction' ),
					'stopReading'     => __( 'Stopp', 'wp-auto-correction' ),
					'ignorePattern'   => __( 'Diesen Fehlertyp künftig ignorieren', 'wp-auto-correction' ),
				),
			)
		);
	}

	/**
	 * Classic meta box markup.
	 */
	public function render_meta_box(): void {
		echo '<div id="wpac-classic-root" class="wpac-panel">';
		echo '<p class="description">' . esc_html__( 'Tippfehler und optional Verständlichkeit prüfen. Unklare Fälle erscheinen darunter.', 'wp-auto-correction' ) . '</p>';
		echo '<p><label><input type="checkbox" id="wpac-include-semantic" checked /> ' . esc_html__( 'Auch Verständlichkeit prüfen', 'wp-auto-correction' ) . '</label></p>';
		echo '<p><button type="button" class="button button-primary" id="wpac-correct-btn">' . esc_html__( 'Text korrigieren', 'wp-auto-correction' ) . '</button></p>';
		echo '<div id="wpac-classic-status" class="wpac-status" hidden></div>';
		echo '<div id="wpac-classic-reviews" class="wpac-reviews"></div>';
		echo '</div>';
	}
}
