<?php
/**
 * Shared JSON extraction helpers for LLM responses.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Semantic;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prompt + parse helpers.
 */
final class PromptHelper {

	/**
	 * Build system/user prompt pair.
	 *
	 * @param string                            $text Text.
	 * @param string                            $language Language.
	 * @param array<int, array<string, string>> $patterns Learned patterns.
	 * @param array<string, mixed>              $profile Style profile.
	 * @return array{system:string,user:string}
	 */
	public static function build( string $text, string $language, array $patterns = array(), array $profile = array() ): array {
		$pattern_json = wp_json_encode( $patterns, JSON_UNESCAPED_UNICODE );
		$profile_json = wp_json_encode( $profile, JSON_UNESCAPED_UNICODE );
		$system       = 'Du hilfst Autorinnen mit Legasthenie. Prüfe Verständlichkeit, nicht Rechtschreibung. '
			. 'Antworte NUR mit gültigem JSON: {"issues":[{"original":"...","suggestion":"...","category":"clarity|redundancy|structure|tone","severity":"trivial|moderate|major","confidence":0.0,"pattern_key":"snake_case","explanation":"..."}]}. '
			. 'original muss ein exakter Ausschnitt aus dem Text sein. '
			. 'trivial = kleine Klarstellung ohne Bedeutungsänderung; moderate/major = stärkerer Eingriff. '
			. 'Wenn gelernte Muster passen, verwende dieselbe pattern_key. '
			. 'Ignoriere pattern_keys aus Stilprofil.ignored_pattern_keys. '
			. 'Bevorzuge Sätze nahe preferred_sentence_max_words. '
			. 'Keine erfundenen Fakten. Sprache der Ausgabe: wie der Text.';

		$user = "Sprache: {$language}\nGelernte Muster: {$pattern_json}\nStilprofil: {$profile_json}\n\nText:\n{$text}";

		return array(
			'system' => $system,
			'user'   => $user,
		);
	}

	/**
	 * Parse model output into issues list.
	 *
	 * @param string $raw Raw model text.
	 * @return array<int, array<string, mixed>>
	 */
	public static function parse_issues( string $raw ): array {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return array();
		}

		// Strip markdown fences if present.
		if ( preg_match( '/```(?:json)?\s*(\{.*\})\s*```/s', $raw, $m ) ) {
			$raw = $m[1];
		} elseif ( preg_match( '/\{.*\}/s', $raw, $m ) ) {
			$raw = $m[0];
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || ! isset( $data['issues'] ) || ! is_array( $data['issues'] ) ) {
			return array();
		}

		$issues = array();
		foreach ( $data['issues'] as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}
			$original   = isset( $issue['original'] ) ? trim( (string) $issue['original'] ) : '';
			$suggestion = isset( $issue['suggestion'] ) ? trim( (string) $issue['suggestion'] ) : '';
			if ( '' === $original || '' === $suggestion || $original === $suggestion ) {
				continue;
			}

			$severity = isset( $issue['severity'] ) ? (string) $issue['severity'] : 'moderate';
			if ( ! in_array( $severity, array( 'trivial', 'moderate', 'major' ), true ) ) {
				$severity = 'moderate';
			}

			$category = isset( $issue['category'] ) ? sanitize_key( (string) $issue['category'] ) : 'clarity';
			$pattern  = isset( $issue['pattern_key'] ) ? sanitize_key( (string) $issue['pattern_key'] ) : $category;

			$issues[] = array(
				'original'    => $original,
				'suggestion'  => $suggestion,
				'category'    => $category,
				'severity'    => $severity,
				'confidence'  => isset( $issue['confidence'] ) ? (float) $issue['confidence'] : 0.5,
				'pattern_key' => $pattern,
				'explanation' => isset( $issue['explanation'] ) ? sanitize_text_field( (string) $issue['explanation'] ) : '',
			);
		}

		return $issues;
	}
}
