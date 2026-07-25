<?php
/**
 * Orchestrates content correction.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Correction;

use WpAutoCorrection\Settings;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs correction over title/content and returns applied + review items.
 */
final class Corrector {

	/**
	 * @var LanguageToolClient
	 */
	private LanguageToolClient $client;

	/**
	 * @var HtmlTextMapper
	 */
	private HtmlTextMapper $mapper;

	/**
	 * @var DecisionEngine
	 */
	private DecisionEngine $decisions;

	/**
	 * Constructor.
	 */
	public function __construct(
		?LanguageToolClient $client = null,
		?HtmlTextMapper $mapper = null,
		?DecisionEngine $decisions = null
	) {
		$this->client    = $client ?? new LanguageToolClient();
		$this->mapper    = $mapper ?? new HtmlTextMapper();
		$this->decisions = $decisions ?? new DecisionEngine();
	}

	/**
	 * Correct a post field set.
	 *
	 * @param string                    $title Post title.
	 * @param string                    $content Post content HTML.
	 * @param array<string, mixed>|null $settings Optional settings override.
	 * @return array<string, mixed>|WP_Error
	 */
	public function correct( string $title, string $content, ?array $settings = null ): array|WP_Error {
		$settings = $settings ?? Settings::all();
		$language = isset( $settings['language'] ) ? (string) $settings['language'] : 'de-DE';
		$mode     = isset( $settings['auto_apply_mode'] ) ? (string) $settings['auto_apply_mode'] : 'safe';
		$dict     = isset( $settings['custom_dictionary'] ) && is_array( $settings['custom_dictionary'] )
			? $settings['custom_dictionary']
			: array();
		$ignored_rules = isset( $settings['ignored_rule_ids'] ) && is_array( $settings['ignored_rule_ids'] )
			? $settings['ignored_rule_ids']
			: array();

		$options = array(
			'provider'       => isset( $settings['provider'] ) ? (string) $settings['provider'] : 'languagetool_free',
			'api_key'        => isset( $settings['pro_api_key'] ) ? (string) $settings['pro_api_key'] : '',
			'disabled_rules' => $ignored_rules,
		);

		$auto_count   = 0;
		$review_items = array();
		$result_title = $title;
		$result_body  = $content;

		if ( ! empty( $settings['correct_title'] ) && '' !== trim( wp_strip_all_tags( $title ) ) ) {
			$title_result = $this->correct_plain_field( $title, $language, $mode, $dict, $options, 'title' );
			if ( is_wp_error( $title_result ) ) {
				return $title_result;
			}
			$result_title = $title_result['text'];
			$auto_count  += (int) $title_result['auto_count'];
			$review_items = array_merge( $review_items, $title_result['reviews'] );
		}

		$body_result = $this->correct_html_field( $content, $language, $mode, $dict, $options, 'content' );
		if ( is_wp_error( $body_result ) ) {
			return $body_result;
		}

		$result_body  = $body_result['text'];
		$auto_count  += (int) $body_result['auto_count'];
		$review_items = array_merge( $review_items, $body_result['reviews'] );

		return array(
			'title'        => $result_title,
			'content'      => $result_body,
			'auto_applied' => $auto_count,
			'review_count' => count( $review_items ),
			'reviews'      => $review_items,
			'changed'      => ( $result_title !== $title ) || ( $result_body !== $content ),
		);
	}

	/**
	 * Apply a single accepted review replacement to HTML/title.
	 *
	 * Uses original + occurrence so offsets stay valid after auto-fixes.
	 *
	 * @param string               $text Current field text.
	 * @param array<string, mixed> $review Review item with original/chosen/occurrence.
	 */
	public function apply_review_to_text( string $text, array $review ): string {
		$value    = isset( $review['chosen'] ) ? (string) $review['chosen'] : '';
		$original = isset( $review['original'] ) ? (string) $review['original'] : '';
		$nth      = isset( $review['occurrence'] ) ? max( 1, (int) $review['occurrence'] ) : 1;

		if ( '' === $value || '' === $original ) {
			return $text;
		}

		$pos = $this->find_nth( $text, $original, $nth );
		if ( null === $pos ) {
			// Fallback: first remaining occurrence.
			$pos = $this->find_nth( $text, $original, 1 );
		}
		if ( null === $pos ) {
			return $text;
		}

		return $this->mapper->apply_to_segment(
			$text,
			array(
				array(
					'offset' => $pos,
					'length' => $this->mapper->length( $original ),
					'value'  => $value,
				),
			)
		);
	}

	/**
	 * Find the n-th Unicode occurrence of a needle (1-based).
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle Needle.
	 * @param int    $nth Occurrence.
	 */
	private function find_nth( string $haystack, string $needle, int $nth ): ?int {
		if ( '' === $needle || $nth < 1 ) {
			return null;
		}

		$offset = 0;
		$found  = 0;
		$len    = $this->mapper->length( $needle );

		while ( $offset <= $this->mapper->length( $haystack ) - $len ) {
			$slice = $this->mapper->slice( $haystack, $offset, $len );
			if ( $slice === $needle ) {
				++$found;
				if ( $found === $nth ) {
					return $offset;
				}
			}
			++$offset;
		}

		return null;
	}

	/**
	 * Correct a plain text field (title).
	 *
	 * @param string               $text Text.
	 * @param string               $language Language.
	 * @param string               $mode Mode.
	 * @param list<string>         $dict Dictionary.
	 * @param array<string, mixed> $options API options.
	 * @param string               $field Field name.
	 * @return array<string, mixed>|WP_Error
	 */
	private function correct_plain_field(
		string $text,
		string $language,
		string $mode,
		array $dict,
		array $options,
		string $field
	): array|WP_Error {
		$matches = $this->client->check( $text, $language, $options );
		if ( is_wp_error( $matches ) ) {
			return $matches;
		}

		return $this->apply_matches_to_plain( $text, $matches, $mode, $dict, $field );
	}

	/**
	 * Correct HTML with a single API call over mapped plain text.
	 *
	 * @param string               $html HTML.
	 * @param string               $language Language.
	 * @param string               $mode Mode.
	 * @param list<string>         $dict Dictionary.
	 * @param array<string, mixed> $options API options.
	 * @param string               $field Field name.
	 * @return array<string, mixed>|WP_Error
	 */
	private function correct_html_field(
		string $html,
		string $language,
		string $mode,
		array $dict,
		array $options,
		string $field
	): array|WP_Error {
		$tokens = $this->mapper->tokenize( $html );
		$built  = $this->mapper->build_plain_with_map( $tokens );
		$plain  = $built['text'];
		$map    = $built['map'];

		if ( '' === trim( $plain ) ) {
			return array(
				'text'       => $html,
				'auto_count' => 0,
				'reviews'    => array(),
			);
		}

		$matches = $this->client->check( $plain, $language, $options );
		if ( is_wp_error( $matches ) ) {
			return $matches;
		}

		// Group auto-replacements per token (local offsets).
		$per_token_autos = array();
		$reviews         = array();
		$auto_count      = 0;
		$occurrence_at   = array();

		usort(
			$matches,
			static fn( array $a, array $b ): int => ( (int) $b['offset'] ) <=> ( (int) $a['offset'] )
		);

		// Count occurrences left-to-right first for stable review keys.
		$ordered = $matches;
		usort(
			$ordered,
			static fn( array $a, array $b ): int => ( (int) $a['offset'] ) <=> ( (int) $b['offset'] )
		);
		$occurrence_map = array();
		foreach ( $ordered as $match ) {
			$tmp_original = $this->mapper->slice( $plain, (int) $match['offset'], (int) $match['length'] );
			$key          = $field . '|' . $tmp_original;
			if ( ! isset( $occurrence_map[ $key ] ) ) {
				$occurrence_map[ $key ] = 0;
			}
			++$occurrence_map[ $key ];
			$occurrence_at[ (int) $match['offset'] . ':' . (int) $match['length'] ] = $occurrence_map[ $key ];
		}

		foreach ( $matches as $match ) {
			$offset = (int) $match['offset'];
			$length = (int) $match['length'];
			if ( $length <= 0 ) {
				continue;
			}

			$mapped = $this->map_span_to_token( $map, $offset, $length );
			if ( null === $mapped ) {
				continue;
			}

			$original          = $this->mapper->slice( $plain, $offset, $length );
			$match['original'] = $original;
			$decision          = $this->decisions->decide( $match, $mode, $dict );

			if ( 'skip' === $decision['action'] ) {
				continue;
			}

			$token_index  = $mapped['token'];
			$local_offset = $mapped['local'];

			if ( 'auto' === $decision['action'] && null !== $decision['replacement'] ) {
				if ( ! isset( $per_token_autos[ $token_index ] ) ) {
					$per_token_autos[ $token_index ] = array();
				}
				$per_token_autos[ $token_index ][] = array(
					'offset' => $local_offset,
					'length' => $length,
					'value'  => (string) $decision['replacement'],
				);
				++$auto_count;
				continue;
			}

			$occ_key = $offset . ':' . $length;
			$reviews[] = array(
				'id'            => uniqid( 'wpac_', true ),
				'type'          => 'spelling',
				'field'         => $field,
				'segment_index' => $token_index,
				'offset'        => $local_offset,
				'length'        => $length,
				'occurrence'    => $occurrence_at[ $occ_key ] ?? 1,
				'original'      => $original,
				'suggestions'   => $match['replacements'],
				'message'       => $match['message'],
				'short_message' => $match['short_message'],
				'context'       => $match['context'],
				'rule_id'       => $match['rule_id'],
				'category'      => $match['category'],
				'reason'        => $decision['reason'],
				'status'        => 'pending',
			);
		}

		foreach ( $per_token_autos as $token_index => $replacements ) {
			$tokens[ $token_index ]['value'] = $this->mapper->apply_to_segment(
				$tokens[ $token_index ]['value'],
				$replacements
			);
		}

		return array(
			'text'       => $this->mapper->rebuild( $tokens ),
			'auto_count' => $auto_count,
			'reviews'    => array_reverse( $reviews ),
		);
	}

	/**
	 * Map a plain-text span onto a single token. Spans across tokens are skipped.
	 *
	 * @param array<int, array{token:int,local:int}> $map Offset map.
	 * @param int                                    $offset Start.
	 * @param int                                    $length Length.
	 * @return array{token:int,local:int}|null
	 */
	private function map_span_to_token( array $map, int $offset, int $length ): ?array {
		if ( ! isset( $map[ $offset ] ) ) {
			return null;
		}

		$start = $map[ $offset ];
		if ( $start['token'] < 0 || $start['local'] < 0 ) {
			return null;
		}

		$token = $start['token'];
		for ( $i = 0; $i < $length; $i++ ) {
			$pos = $offset + $i;
			if ( ! isset( $map[ $pos ] ) ) {
				return null;
			}
			if ( $map[ $pos ]['token'] !== $token ) {
				return null;
			}
		}

		return array(
			'token' => $token,
			'local' => $start['local'],
		);
	}

	/**
	 * Apply matches to a plain string field.
	 *
	 * @param string                           $text Text.
	 * @param array<int, array<string, mixed>> $matches Matches.
	 * @param string                           $mode Mode.
	 * @param list<string>                     $dict Dictionary.
	 * @param string                           $field Field.
	 * @return array<string, mixed>
	 */
	private function apply_matches_to_plain(
		string $text,
		array $matches,
		string $mode,
		array $dict,
		string $field
	): array {
		if ( array() === $matches ) {
			return array(
				'text'       => $text,
				'auto_count' => 0,
				'reviews'    => array(),
			);
		}

		usort(
			$matches,
			static fn( array $a, array $b ): int => ( (int) $b['offset'] ) <=> ( (int) $a['offset'] )
		);

		$auto_replacements = array();
		$reviews           = array();
		$auto_count        = 0;
		$occurrence_map    = array();

		$ordered = $matches;
		usort(
			$ordered,
			static fn( array $a, array $b ): int => ( (int) $a['offset'] ) <=> ( (int) $b['offset'] )
		);
		$occurrence_at = array();
		foreach ( $ordered as $match ) {
			$tmp_original = $this->mapper->slice( $text, (int) $match['offset'], (int) $match['length'] );
			$key          = $field . '|' . $tmp_original;
			if ( ! isset( $occurrence_map[ $key ] ) ) {
				$occurrence_map[ $key ] = 0;
			}
			++$occurrence_map[ $key ];
			$occurrence_at[ (int) $match['offset'] . ':' . (int) $match['length'] ] = $occurrence_map[ $key ];
		}

		foreach ( $matches as $match ) {
			$offset = (int) $match['offset'];
			$length = (int) $match['length'];
			if ( $length <= 0 || $offset < 0 || ( $offset + $length ) > $this->mapper->length( $text ) ) {
				continue;
			}

			$original          = $this->mapper->slice( $text, $offset, $length );
			$match['original'] = $original;
			$decision          = $this->decisions->decide( $match, $mode, $dict );

			if ( 'skip' === $decision['action'] ) {
				continue;
			}

			if ( 'auto' === $decision['action'] && null !== $decision['replacement'] ) {
				$auto_replacements[] = array(
					'offset' => $offset,
					'length' => $length,
					'value'  => (string) $decision['replacement'],
				);
				++$auto_count;
				continue;
			}

			$occ_key   = $offset . ':' . $length;
			$reviews[] = array(
				'id'            => uniqid( 'wpac_', true ),
				'type'          => 'spelling',
				'field'         => $field,
				'segment_index' => null,
				'offset'        => $offset,
				'length'        => $length,
				'occurrence'    => $occurrence_at[ $occ_key ] ?? 1,
				'original'      => $original,
				'suggestions'   => $match['replacements'],
				'message'       => $match['message'],
				'short_message' => $match['short_message'],
				'context'       => $match['context'],
				'rule_id'       => $match['rule_id'],
				'category'      => $match['category'],
				'reason'        => $decision['reason'],
				'status'        => 'pending',
			);
		}

		return array(
			'text'       => $this->mapper->apply_to_segment( $text, $auto_replacements ),
			'auto_count' => $auto_count,
			'reviews'    => array_reverse( $reviews ),
		);
	}
}
