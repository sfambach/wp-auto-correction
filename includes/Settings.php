<?php
/**
 * Plugin settings storage.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes plugin options.
 */
final class Settings {

	public const OPTION_KEY = 'wpac_settings';

	/**
	 * Default option values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'language'            => 'de-DE',
			'post_types'          => array( 'post', 'page' ),
			'correct_title'       => true,
			'auto_apply_mode'     => 'safe',
			'enable_on_save'      => false,
			'provider'            => 'languagetool_free',
			'pro_api_key'         => '',
			'ignored_rule_ids'    => array(),
			'custom_dictionary'   => array(),
			// Stage 2 – semantic.
			'semantic_enabled'    => true,
			'semantic_provider'   => 'heuristic', // heuristic|ollama|openai|groq
			'semantic_auto_mode'  => 'trivial', // off|trivial|aggressive|review_all
			'semantic_api_key'    => '',
			'semantic_model'      => '',
			'ollama_endpoint'     => 'http://127.0.0.1:11434',
			'ollama_model'        => 'llama3.2',
			// Stage 3 – live assist.
			'live_assist_enabled' => false,
			'live_assist_delay'   => 1800,
			// Stage 4 – read aloud defaults (client-side).
			'read_aloud_enabled'  => true,
		);
	}

	/**
	 * Ensure options exist after activation.
	 */
	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::defaults() );
		}
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $fallback Fallback if missing.
	 * @return mixed
	 */
	public static function get( string $key, mixed $fallback = null ): mixed {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Persist settings.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 */
	public static function update( array $settings ): void {
		$clean = self::sanitize( $settings );
		update_option( self::OPTION_KEY, $clean );
	}

	/**
	 * Sanitize incoming settings.
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $settings ): array {
		$defaults = self::defaults();
		$out      = $defaults;

		if ( isset( $settings['language'] ) && is_string( $settings['language'] ) ) {
			$out['language'] = sanitize_text_field( $settings['language'] );
		}

		if ( isset( $settings['post_types'] ) && is_array( $settings['post_types'] ) ) {
			$out['post_types'] = array_values(
				array_filter(
					array_map( 'sanitize_key', $settings['post_types'] )
				)
			);
		}

		$out['correct_title']  = ! empty( $settings['correct_title'] );
		$out['enable_on_save'] = ! empty( $settings['enable_on_save'] );

		$mode = isset( $settings['auto_apply_mode'] ) ? (string) $settings['auto_apply_mode'] : 'safe';
		$out['auto_apply_mode'] = in_array( $mode, array( 'safe', 'aggressive', 'review_all' ), true )
			? $mode
			: 'safe';

		$provider = isset( $settings['provider'] ) ? (string) $settings['provider'] : 'languagetool_free';
		$out['provider'] = in_array( $provider, array( 'languagetool_free', 'languagetool_pro' ), true )
			? $provider
			: 'languagetool_free';

		if ( isset( $settings['pro_api_key'] ) && is_string( $settings['pro_api_key'] ) ) {
			$out['pro_api_key'] = sanitize_text_field( $settings['pro_api_key'] );
		}

		if ( isset( $settings['ignored_rule_ids'] ) && is_array( $settings['ignored_rule_ids'] ) ) {
			$out['ignored_rule_ids'] = array_values(
				array_filter(
					array_map( 'sanitize_text_field', $settings['ignored_rule_ids'] )
				)
			);
		}

		if ( isset( $settings['custom_dictionary'] ) ) {
			if ( is_string( $settings['custom_dictionary'] ) ) {
				$words = preg_split( '/[\r\n,]+/', $settings['custom_dictionary'] ) ?: array();
			} elseif ( is_array( $settings['custom_dictionary'] ) ) {
				$words = $settings['custom_dictionary'];
			} else {
				$words = array();
			}

			$out['custom_dictionary'] = array_values(
				array_unique(
					array_filter(
						array_map(
							static fn( $word ): string => sanitize_text_field( (string) $word ),
							$words
						)
					)
				)
			);
		}

		$out['semantic_enabled'] = ! empty( $settings['semantic_enabled'] );

		$sem_provider = isset( $settings['semantic_provider'] ) ? (string) $settings['semantic_provider'] : 'heuristic';
		$out['semantic_provider'] = in_array( $sem_provider, array( 'heuristic', 'ollama', 'openai', 'groq' ), true )
			? $sem_provider
			: 'heuristic';

		$sem_mode = isset( $settings['semantic_auto_mode'] ) ? (string) $settings['semantic_auto_mode'] : 'trivial';
		$out['semantic_auto_mode'] = in_array( $sem_mode, array( 'off', 'trivial', 'aggressive', 'review_all' ), true )
			? $sem_mode
			: 'trivial';

		if ( isset( $settings['semantic_api_key'] ) && is_string( $settings['semantic_api_key'] ) ) {
			$out['semantic_api_key'] = sanitize_text_field( $settings['semantic_api_key'] );
		}
		if ( isset( $settings['semantic_model'] ) && is_string( $settings['semantic_model'] ) ) {
			$out['semantic_model'] = sanitize_text_field( $settings['semantic_model'] );
		}
		if ( isset( $settings['ollama_endpoint'] ) && is_string( $settings['ollama_endpoint'] ) ) {
			$out['ollama_endpoint'] = esc_url_raw( $settings['ollama_endpoint'] );
		}
		if ( isset( $settings['ollama_model'] ) && is_string( $settings['ollama_model'] ) ) {
			$out['ollama_model'] = sanitize_text_field( $settings['ollama_model'] );
		}

		$out['live_assist_enabled'] = ! empty( $settings['live_assist_enabled'] );
		$out['read_aloud_enabled']  = ! isset( $settings['read_aloud_enabled'] ) || ! empty( $settings['read_aloud_enabled'] );

		$delay = isset( $settings['live_assist_delay'] ) ? (int) $settings['live_assist_delay'] : 1800;
		$out['live_assist_delay'] = max( 800, min( 10000, $delay ) );

		return $out;
	}
}
