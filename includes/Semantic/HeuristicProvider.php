<?php
/**
 * Free heuristic clarity checks (no API key).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Semantic;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds trivial clarity issues with local heuristics.
 */
final class HeuristicProvider implements ProviderInterface {

	public function name(): string {
		return 'heuristic';
	}

	public function label(): string {
		return __( 'Lokale Heuristik (kostenlos)', 'wp-auto-correction' );
	}

	public function is_pro(): bool {
		return false;
	}

	/**
	 * {@inheritdoc}
	 */
	public function analyze( string $text, string $language, array $context = array() ): array {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}

		$issues    = array();
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $text ) ?: array();

		foreach ( $sentences as $sentence ) {
			$sentence = trim( $sentence );
			if ( '' === $sentence ) {
				continue;
			}

			$word_count = count( preg_split( '/\s+/u', $sentence ) ?: array() );

			// Very long sentences → suggest splitting at first comma/semicolon if possible.
			if ( $word_count >= 35 ) {
				$suggestion = $this->split_long_sentence( $sentence );
				if ( null !== $suggestion && $suggestion !== $sentence ) {
					$issues[] = array(
						'original'   => $sentence,
						'suggestion' => $suggestion,
						'category'   => 'clarity',
						'severity'   => 'trivial',
						'confidence' => 0.72,
						'pattern_key'=> 'long_sentence_split',
						'explanation'=> __( 'Sehr langer Satz – leichter verständlich, wenn er geteilt wird.', 'wp-auto-correction' ),
					);
				}
			}

			// Repeated filler words (German).
			if ( preg_match( '/\b(eigentlich|sozusagen|irgendwie|quasi)\b.*\b\1\b/ui', $sentence ) ) {
				$cleaned = preg_replace( '/\b(eigentlich|sozusagen|irgendwie|quasi)\b\s*/ui', '', $sentence, 1 );
				if ( is_string( $cleaned ) && $cleaned !== $sentence ) {
					$issues[] = array(
						'original'   => $sentence,
						'suggestion' => trim( preg_replace( '/\s{2,}/u', ' ', $cleaned ) ?? $cleaned ),
						'category'   => 'redundancy',
						'severity'   => 'trivial',
						'confidence' => 0.8,
						'pattern_key'=> 'remove_filler_repeat',
						'explanation'=> __( 'Füllwort doppelt – eine Wiederholung entfernen.', 'wp-auto-correction' ),
					);
				}
			}

			// Triple character typos that slipped spelling: "deeeer" style inside words already partly handled by LT.
			if ( preg_match( '/\b(\w*[^\s])\1{2,}\b/u', $sentence ) ) {
				// Skip – spelling pass should cover; avoid noise.
			}
		}

		// "und und" / "die die" doubles.
		if ( preg_match_all( '/\b([A-Za-zÄÖÜäöüß]{2,})\s+\1\b/u', $text, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $index => $full ) {
				$word = $matches[1][ $index ][0];
				$issues[] = array(
					'original'   => $full[0],
					'suggestion' => $word,
					'category'   => 'redundancy',
					'severity'   => 'trivial',
					'confidence' => 0.9,
					'pattern_key'=> 'duplicate_word',
					'explanation'=> __( 'Doppeltes Wort entfernt.', 'wp-auto-correction' ),
				);
			}
		}

		return $this->unique_issues( $issues );
	}

	/**
	 * Split at a mid-sentence comma/semicolon when possible.
	 */
	private function split_long_sentence( string $sentence ): ?string {
		$len = mb_strlen( $sentence );
		$mid = (int) floor( $len / 2 );
		$best = null;
		$best_dist = PHP_INT_MAX;

		foreach ( array( ', ', '; ', ' – ', ' - ' ) as $sep ) {
			$pos = 0;
			while ( false !== ( $found = mb_strpos( $sentence, $sep, $pos ) ) ) {
				$dist = abs( $found - $mid );
				if ( $dist < $best_dist && $found > 20 && ( $len - $found ) > 20 ) {
					$best_dist = $dist;
					$best      = $found;
					$best_sep  = $sep;
				}
				$pos = $found + mb_strlen( $sep );
			}
		}

		if ( null === $best || ! isset( $best_sep ) ) {
			return null;
		}

		$left  = trim( mb_substr( $sentence, 0, $best ) );
		$right = trim( mb_substr( $sentence, $best + mb_strlen( $best_sep ) ) );
		if ( '' === $left || '' === $right ) {
			return null;
		}

		if ( ! preg_match( '/[.!?]$/u', $left ) ) {
			$left .= '.';
		}
		$right = mb_strtoupper( mb_substr( $right, 0, 1 ) ) . mb_substr( $right, 1 );

		return $left . ' ' . $right;
	}

	/**
	 * @param array<int, array<string, mixed>> $issues Issues.
	 * @return array<int, array<string, mixed>>
	 */
	private function unique_issues( array $issues ): array {
		$seen = array();
		$out  = array();
		foreach ( $issues as $issue ) {
			$key = md5( (string) ( $issue['original'] ?? '' ) . '|' . (string) ( $issue['suggestion'] ?? '' ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $issue;
		}
		return $out;
	}
}
