<?php
/**
 * User writing style profile (stage 5).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Profile;

use WpAutoCorrection\Semantic\PatternStore;
use WpAutoCorrection\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aggregates dictionary, patterns and ignored keys into one profile.
 */
final class StyleProfile {

	public const OPTION_KEY = 'wpac_style_profile';

	/**
	 * @var PatternStore
	 */
	private PatternStore $patterns;

	/**
	 * Constructor.
	 */
	public function __construct( ?PatternStore $patterns = null ) {
		$this->patterns = $patterns ?? new PatternStore();
	}

	/**
	 * Default profile extras.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return array(
			'ignored_pattern_keys' => array(),
			'notes'                => '',
			'preferred_sentence_max_words' => 28,
		);
	}

	/**
	 * Stored extras (beyond settings dictionary / pattern store).
	 *
	 * @return array<string, mixed>
	 */
	public function extras(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( $this->defaults(), $stored );
	}

	/**
	 * Update extras.
	 *
	 * @param array<string, mixed> $data Raw data.
	 */
	public function update_extras( array $data ): void {
		$out = $this->defaults();

		if ( isset( $data['ignored_pattern_keys'] ) ) {
			if ( is_string( $data['ignored_pattern_keys'] ) ) {
				$keys = preg_split( '/[\r\n,]+/', $data['ignored_pattern_keys'] ) ?: array();
			} elseif ( is_array( $data['ignored_pattern_keys'] ) ) {
				$keys = $data['ignored_pattern_keys'];
			} else {
				$keys = array();
			}
			$out['ignored_pattern_keys'] = array_values(
				array_unique(
					array_filter(
						array_map( 'sanitize_key', $keys )
					)
				)
			);
		}

		if ( isset( $data['notes'] ) && is_string( $data['notes'] ) ) {
			$out['notes'] = sanitize_textarea_field( $data['notes'] );
		}

		$max = isset( $data['preferred_sentence_max_words'] )
			? (int) $data['preferred_sentence_max_words']
			: 28;
		$out['preferred_sentence_max_words'] = max( 10, min( 80, $max ) );

		update_option( self::OPTION_KEY, $out, false );
	}

	/**
	 * Full profile snapshot for UI / prompts.
	 *
	 * @return array<string, mixed>
	 */
	public function snapshot(): array {
		$settings = Settings::all();
		$extras   = $this->extras();

		return array(
			'dictionary'                   => $settings['custom_dictionary'] ?? array(),
			'patterns'                     => $this->patterns->all(),
			'ignored_pattern_keys'         => $extras['ignored_pattern_keys'],
			'notes'                        => $extras['notes'],
			'preferred_sentence_max_words' => $extras['preferred_sentence_max_words'],
			'pattern_count'                => count( $this->patterns->all() ),
			'dictionary_count'             => count( (array) ( $settings['custom_dictionary'] ?? array() ) ),
		);
	}

	/**
	 * Compact context for semantic prompts.
	 *
	 * @return array<string, mixed>
	 */
	public function for_prompt(): array {
		$snap = $this->snapshot();
		return array(
			'dictionary'                   => array_slice( (array) $snap['dictionary'], 0, 40 ),
			'patterns'                     => $this->patterns->for_prompt(),
			'ignored_pattern_keys'         => $snap['ignored_pattern_keys'],
			'notes'                        => $snap['notes'],
			'preferred_sentence_max_words' => $snap['preferred_sentence_max_words'],
		);
	}

	/**
	 * Remember an ignored pattern key (user skipped a semantic type).
	 */
	public function ignore_pattern_key( string $key ): void {
		$key = sanitize_key( $key );
		if ( '' === $key ) {
			return;
		}
		$extras = $this->extras();
		$extras['ignored_pattern_keys'][] = $key;
		$extras['ignored_pattern_keys']   = array_values( array_unique( $extras['ignored_pattern_keys'] ) );
		update_option( self::OPTION_KEY, $extras, false );
	}
}
