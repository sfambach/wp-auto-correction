<?php
/**
 * Semantic clarity analyzer.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Semantic;

use WpAutoCorrection\Correction\Corrector;
use WpAutoCorrection\Correction\HtmlTextMapper;
use WpAutoCorrection\Profile\StyleProfile;
use WpAutoCorrection\Settings;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs semantic analysis and applies trivial / learned fixes.
 */
final class Analyzer {

	/**
	 * @var ProviderInterface
	 */
	private ProviderInterface $provider;

	/**
	 * @var PatternStore
	 */
	private PatternStore $patterns;

	/**
	 * @var HtmlTextMapper
	 */
	private HtmlTextMapper $mapper;

	/**
	 * Constructor.
	 */
	public function __construct(
		?ProviderInterface $provider = null,
		?PatternStore $patterns = null,
		?HtmlTextMapper $mapper = null
	) {
		$this->provider = $provider ?? ProviderFactory::make();
		$this->patterns = $patterns ?? new PatternStore();
		$this->mapper   = $mapper ?? new HtmlTextMapper();
	}

	/**
	 * Analyze and optionally auto-fix title/content.
	 *
	 * @param string                    $title Title.
	 * @param string                    $content HTML content.
	 * @param array<string, mixed>|null $settings Settings.
	 * @return array<string, mixed>|WP_Error
	 */
	public function analyze( string $title, string $content, ?array $settings = null ): array|WP_Error {
		$settings = $settings ?? Settings::all();
		$language = isset( $settings['language'] ) ? (string) $settings['language'] : 'de-DE';
		$mode     = isset( $settings['semantic_auto_mode'] ) ? (string) $settings['semantic_auto_mode'] : 'trivial';

		$plain_title   = wp_strip_all_tags( $title );
		$tokens        = $this->mapper->tokenize( $content );
		$built         = $this->mapper->build_plain_with_map( $tokens );
		$plain_content = $built['text'];

		$combined = trim( $plain_title . "\n\n" . $plain_content );
		if ( '' === $combined ) {
			return array(
				'title'        => $title,
				'content'      => $content,
				'auto_applied' => 0,
				'reviews'      => array(),
				'changed'      => false,
			);
		}

		$profile = new StyleProfile();
		$issues  = $this->provider->analyze(
			$combined,
			$language,
			array(
				'patterns' => $this->patterns->for_prompt(),
				'profile'  => $profile->for_prompt(),
			)
		);

		if ( is_wp_error( $issues ) ) {
			return $issues;
		}

		// Also merge heuristic trivialities when using an LLM (belt & suspenders).
		if ( ! $this->provider instanceof HeuristicProvider ) {
			$extra = ( new HeuristicProvider() )->analyze( $combined, $language );
			if ( ! is_wp_error( $extra ) ) {
				$issues = array_merge( $issues, $extra );
			}
		}

		$result_title   = $title;
		$result_content = $content;
		$auto_count     = 0;
		$reviews        = array();
		$learned_keys   = array_map(
			static fn( array $p ): string => (string) ( $p['pattern_key'] ?? '' ),
			$this->patterns->all()
		);
		$ignored_keys = array_map( 'strval', (array) ( $profile->extras()['ignored_pattern_keys'] ?? array() ) );

		foreach ( $issues as $issue ) {
			$original   = (string) ( $issue['original'] ?? '' );
			$suggestion = (string) ( $issue['suggestion'] ?? '' );
			if ( '' === $original || '' === $suggestion ) {
				continue;
			}

			$pattern = (string) ( $issue['pattern_key'] ?? '' );
			if ( '' !== $pattern && in_array( $pattern, $ignored_keys, true ) ) {
				continue;
			}

			// Ensure the snippet exists in title or content.
			$field = null;
			if ( str_contains( $result_title, $original ) ) {
				$field = 'title';
			} elseif ( str_contains( $result_content, $original ) ) {
				$field = 'content';
			} else {
				continue;
			}

			$severity   = (string) ( $issue['severity'] ?? 'moderate' );
			$confidence = (float) ( $issue['confidence'] ?? 0.5 );
			$pattern    = (string) ( $issue['pattern_key'] ?? '' );
			$known      = '' !== $pattern && in_array( $pattern, $learned_keys, true );

			$auto = $this->should_auto( $mode, $severity, $confidence, $known );
			if ( $auto ) {
				if ( 'title' === $field ) {
					$result_title = $this->replace_once( $result_title, $original, $suggestion );
				} else {
					$result_content = $this->replace_once( $result_content, $original, $suggestion );
				}
				++$auto_count;
				continue;
			}

			$reviews[] = array(
				'id'            => uniqid( 'wpac_sem_', true ),
				'type'          => 'semantic',
				'field'         => $field,
				'segment_index' => null,
				'offset'        => 0,
				'length'        => $this->mapper->length( $original ),
				'occurrence'    => 1,
				'original'      => $original,
				'suggestions'   => array( $suggestion ),
				'message'       => (string) ( $issue['explanation'] ?? '' ),
				'short_message' => (string) ( $issue['category'] ?? 'clarity' ),
				'context'       => mb_substr( $original, 0, 160 ),
				'rule_id'       => $pattern,
				'category'      => (string) ( $issue['category'] ?? 'clarity' ),
				'pattern_key'   => $pattern,
				'severity'      => $severity,
				'confidence'    => $confidence,
				'reason'        => $known ? 'learned_pattern_review' : 'semantic_uncertain',
				'status'        => 'pending',
			);
		}

		return array(
			'title'        => $result_title,
			'content'      => $result_content,
			'auto_applied' => $auto_count,
			'reviews'      => $reviews,
			'changed'      => ( $result_title !== $title ) || ( $result_content !== $content ),
			'provider'     => $this->provider->name(),
		);
	}

	/**
	 * Decide auto-apply for a semantic issue.
	 */
	private function should_auto( string $mode, string $severity, float $confidence, bool $known_pattern ): bool {
		if ( 'review_all' === $mode ) {
			return false;
		}

		// Learned patterns: apply when confidence is decent.
		if ( $known_pattern && $confidence >= 0.55 ) {
			return true;
		}

		if ( 'off' === $mode ) {
			return false;
		}

		if ( 'trivial' === $mode ) {
			return 'trivial' === $severity && $confidence >= 0.7;
		}

		// aggressive semantic auto
		if ( 'trivial' === $severity && $confidence >= 0.6 ) {
			return true;
		}
		if ( 'moderate' === $severity && $confidence >= 0.85 ) {
			return true;
		}

		return false;
	}

	/**
	 * Replace first occurrence.
	 */
	private function replace_once( string $haystack, string $needle, string $replace ): string {
		$corrector = new Corrector();
		return $corrector->apply_review_to_text(
			$haystack,
			array(
				'original'   => $needle,
				'chosen'     => $replace,
				'occurrence' => 1,
			)
		);
	}
}
