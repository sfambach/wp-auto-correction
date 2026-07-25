<?php
/**
 * Decides whether a match can be auto-applied.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Correction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Confidence / decision logic for corrections.
 */
final class DecisionEngine {

	/**
	 * Categories that are typically safe typo fixes.
	 *
	 * @var list<string>
	 */
	private const SAFE_CATEGORIES = array(
		'TYPOS',
		'CASING',
		'CONFUSED_WORDS',
		'COMPOUNDING',
	);

	/**
	 * Issue types that are typically safe.
	 *
	 * @var list<string>
	 */
	private const SAFE_ISSUE_TYPES = array(
		'misspelling',
		'typographical',
	);

	/**
	 * Decide action for a match.
	 *
	 * @param array<string, mixed> $match Normalized match.
	 * @param string               $mode safe|aggressive|review_all.
	 * @param list<string>         $dictionary Custom words to ignore.
	 * @return array{action:string,replacement:?string,reason:string}
	 */
	public function decide( array $match, string $mode, array $dictionary = array() ): array {
		$original = '';
		if ( isset( $match['original'] ) ) {
			$original = (string) $match['original'];
		}

		if ( '' !== $original && $this->is_ignored_word( $original, $dictionary ) ) {
			return array(
				'action'       => 'skip',
				'replacement'  => null,
				'reason'       => 'dictionary',
			);
		}

		$replacements = isset( $match['replacements'] ) && is_array( $match['replacements'] )
			? array_values( array_filter( array_map( 'strval', $match['replacements'] ) ) )
			: array();

		if ( array() === $replacements ) {
			return array(
				'action'      => 'review',
				'replacement' => null,
				'reason'      => 'no_suggestion',
			);
		}

		if ( 'review_all' === $mode ) {
			return array(
				'action'      => 'review',
				'replacement' => $replacements[0],
				'reason'      => 'review_all_mode',
			);
		}

		$category   = isset( $match['category'] ) ? (string) $match['category'] : '';
		$issue_type = isset( $match['issue_type'] ) ? (string) $match['issue_type'] : '';
		$is_safe    = in_array( $category, self::SAFE_CATEGORIES, true )
			|| in_array( $issue_type, self::SAFE_ISSUE_TYPES, true );

		if ( 'safe' === $mode ) {
			if ( $is_safe && 1 === count( $replacements ) ) {
				return array(
					'action'      => 'auto',
					'replacement' => $replacements[0],
					'reason'      => 'single_safe_suggestion',
				);
			}

			return array(
				'action'      => 'review',
				'replacement' => $replacements[0],
				'reason'      => $is_safe ? 'multiple_suggestions' : 'uncertain_rule',
			);
		}

		// aggressive: auto if one suggestion, or first suggestion for safe categories.
		if ( 1 === count( $replacements ) ) {
			return array(
				'action'      => 'auto',
				'replacement' => $replacements[0],
				'reason'      => 'single_suggestion',
			);
		}

		if ( $is_safe ) {
			return array(
				'action'      => 'auto',
				'replacement' => $replacements[0],
				'reason'      => 'safe_category_first_choice',
			);
		}

		return array(
			'action'      => 'review',
			'replacement' => $replacements[0],
			'reason'      => 'ambiguous',
		);
	}

	/**
	 * Check custom dictionary (case-insensitive).
	 *
	 * @param string       $word Word.
	 * @param list<string> $dictionary Dictionary words.
	 */
	private function is_ignored_word( string $word, array $dictionary ): bool {
		$needle = mb_strtolower( trim( $word ) );
		foreach ( $dictionary as $entry ) {
			if ( mb_strtolower( trim( (string) $entry ) ) === $needle ) {
				return true;
			}
		}
		return false;
	}
}
