<?php
/**
 * Stores learned “fix similar problems the same way” patterns.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Semantic;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persists semantic fix patterns in options.
 */
final class PatternStore {

	public const OPTION_KEY = 'wpac_semantic_patterns';

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Find a pattern by key.
	 *
	 * @param string $key Pattern key.
	 * @return array<string, mixed>|null
	 */
	public function find( string $key ): ?array {
		foreach ( $this->all() as $pattern ) {
			if ( isset( $pattern['pattern_key'] ) && (string) $pattern['pattern_key'] === $key ) {
				return $pattern;
			}
		}
		return null;
	}

	/**
	 * Remember or update a pattern from an accepted review.
	 *
	 * @param array<string, mixed> $item Review item.
	 * @param string               $chosen Chosen replacement.
	 */
	public function remember_from_review( array $item, string $chosen ): void {
		$key = isset( $item['pattern_key'] ) ? sanitize_key( (string) $item['pattern_key'] ) : '';
		if ( '' === $key ) {
			$key = 'custom_' . substr( md5( (string) ( $item['original'] ?? '' ) . '|' . $chosen ), 0, 10 );
		}

		$patterns = $this->all();
		$found    = false;
		foreach ( $patterns as $index => $pattern ) {
			if ( (string) ( $pattern['pattern_key'] ?? '' ) === $key ) {
				$patterns[ $index ]['example_from'] = (string) ( $item['original'] ?? '' );
				$patterns[ $index ]['example_to']   = $chosen;
				$patterns[ $index ]['instruction']  = (string) ( $item['message'] ?? $pattern['instruction'] ?? '' );
				$patterns[ $index ]['category']     = (string) ( $item['category'] ?? $pattern['category'] ?? 'clarity' );
				$patterns[ $index ]['hits']         = (int) ( $pattern['hits'] ?? 0 ) + 1;
				$patterns[ $index ]['updated']      = time();
				$found = true;
				break;
			}
		}

		if ( ! $found ) {
			$patterns[] = array(
				'pattern_key'  => $key,
				'example_from' => (string) ( $item['original'] ?? '' ),
				'example_to'   => $chosen,
				'instruction'  => (string) ( $item['message'] ?? '' ),
				'category'     => (string) ( $item['category'] ?? 'clarity' ),
				'hits'         => 1,
				'created'      => time(),
				'updated'      => time(),
			);
		}

		update_option( self::OPTION_KEY, array_values( $patterns ), false );
	}

	/**
	 * Delete all patterns.
	 */
	public function clear(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * Compact list for LLM prompts.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function for_prompt(): array {
		$out = array();
		foreach ( $this->all() as $pattern ) {
			$out[] = array(
				'pattern_key'  => (string) ( $pattern['pattern_key'] ?? '' ),
				'instruction'  => (string) ( $pattern['instruction'] ?? '' ),
				'example_from' => (string) ( $pattern['example_from'] ?? '' ),
				'example_to'   => (string) ( $pattern['example_to'] ?? '' ),
			);
		}
		return $out;
	}
}
