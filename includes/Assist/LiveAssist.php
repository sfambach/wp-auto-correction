<?php
/**
 * Lightweight live writing assist (stage 3).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Assist;

use WpAutoCorrection\Profile\StyleProfile;
use WpAutoCorrection\Semantic\HeuristicProvider;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fast, non-destructive hints while typing.
 */
final class LiveAssist {

	/**
	 * Analyze a text snippet (typically last paragraphs).
	 *
	 * @param string $text Plain or lightly stripped text.
	 * @param string $language Language code.
	 * @return array<string, mixed>|WP_Error
	 */
	public function hint( string $text, string $language = 'de-DE' ): array|WP_Error {
		$text = trim( wp_strip_all_tags( $text ) );
		if ( '' === $text ) {
			return array(
				'hints' => array(),
				'count' => 0,
			);
		}

		// Only look at the tail to stay fast.
		if ( mb_strlen( $text ) > 2500 ) {
			$text = mb_substr( $text, -2500 );
		}

		$profile  = new StyleProfile();
		$extras   = $profile->extras();
		$ignored  = array_map( 'strval', (array) ( $extras['ignored_pattern_keys'] ?? array() ) );
		$max_words = (int) ( $extras['preferred_sentence_max_words'] ?? 28 );

		$provider = new HeuristicProvider();
		$issues   = $provider->analyze( $text, $language );
		if ( is_wp_error( $issues ) ) {
			return $issues;
		}

		$hints = array();
		foreach ( $issues as $issue ) {
			$key = (string) ( $issue['pattern_key'] ?? '' );
			if ( '' !== $key && in_array( $key, $ignored, true ) ) {
				continue;
			}

			// Soft hint: never auto-apply in live mode.
			$hints[] = array(
				'original'    => (string) ( $issue['original'] ?? '' ),
				'suggestion'  => (string) ( $issue['suggestion'] ?? '' ),
				'message'     => (string) ( $issue['explanation'] ?? '' ),
				'pattern_key' => $key,
				'severity'    => (string) ( $issue['severity'] ?? 'trivial' ),
			);
		}

		// Extra soft warning for long last sentence vs profile preference.
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $text ) ?: array();
		$last      = trim( (string) end( $sentences ) );
		$words     = count( preg_split( '/\s+/u', $last ) ?: array() );
		if ( $words > $max_words ) {
			$hints[] = array(
				'original'    => mb_substr( $last, 0, 120 ) . ( mb_strlen( $last ) > 120 ? '…' : '' ),
				'suggestion'  => '',
				'message'     => sprintf(
					/* translators: %d: preferred max words */
					__( 'Satz länger als dein Profilziel (%d Wörter). Vielleicht teilen?', 'wp-auto-correction' ),
					$max_words
				),
				'pattern_key' => 'profile_sentence_length',
				'severity'    => 'moderate',
			);
		}

		return array(
			'hints' => array_slice( $hints, 0, 8 ),
			'count' => min( 8, count( $hints ) ),
		);
	}
}
