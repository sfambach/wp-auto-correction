<?php
/**
 * Maps HTML content to plain-text segments for safe correction.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Correction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Splits HTML into tags and text so only text nodes are corrected.
 */
final class HtmlTextMapper {

	/**
	 * Split HTML into alternating tag/text tokens.
	 *
	 * @param string $html HTML string.
	 * @return array<int, array{type:string,value:string}>
	 */
	public function tokenize( string $html ): array {
		if ( '' === $html ) {
			return array();
		}

		$parts = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return array(
				array(
					'type'  => 'text',
					'value' => $html,
				),
			);
		}

		$tokens = array();
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$is_tag   = str_starts_with( $part, '<' ) && str_ends_with( $part, '>' );
			$tokens[] = array(
				'type'  => $is_tag ? 'tag' : 'text',
				'value' => $part,
			);
		}

		return $tokens;
	}

	/**
	 * Build a plain-text buffer from HTML tokens plus an offset map.
	 *
	 * Text tokens are joined with a newline so LanguageTool does not merge
	 * words across HTML tags. The map converts plain offsets back to tokens.
	 *
	 * @param array<int, array{type:string,value:string}> $tokens Tokens.
	 * @return array{text:string,map:array<int, array{token:int,local:int}>}
	 */
	public function build_plain_with_map( array $tokens ): array {
		$plain      = '';
		$map        = array();
		$first_text = true;

		foreach ( $tokens as $token_index => $token ) {
			if ( 'text' !== $token['type'] ) {
				continue;
			}

			if ( ! $first_text ) {
				$sep_pos         = $this->length( $plain );
				$plain          .= "\n";
				$map[ $sep_pos ] = array(
					'token' => -1,
					'local' => -1,
				);
			}
			$first_text = false;

			$value  = $token['value'];
			$length = $this->length( $value );
			for ( $i = 0; $i < $length; $i++ ) {
				$map[ $this->length( $plain ) + $i ] = array(
					'token' => $token_index,
					'local' => $i,
				);
			}
			$plain .= $value;
		}

		return array(
			'text' => $plain,
			'map'  => $map,
		);
	}

	/**
	 * Apply Unicode-offset replacements to a string (end → start).
	 *
	 * @param string                           $text Text.
	 * @param array<int, array<string, mixed>> $replacements offset/length/value.
	 */
	public function apply_to_segment( string $text, array $replacements ): string {
		usort(
			$replacements,
			static fn( array $a, array $b ): int => ( (int) $b['offset'] ) <=> ( (int) $a['offset'] )
		);

		foreach ( $replacements as $item ) {
			$offset = (int) $item['offset'];
			$length = (int) $item['length'];
			$value  = (string) $item['value'];

			if ( $offset < 0 || $length < 0 || ( $offset + $length ) > $this->length( $text ) ) {
				continue;
			}

			$text = $this->slice( $text, 0, $offset )
				. $value
				. $this->slice( $text, $offset + $length, null );
		}

		return $text;
	}

	/**
	 * Rebuild HTML from tokens.
	 *
	 * @param array<int, array{type:string,value:string}> $tokens Tokens.
	 */
	public function rebuild( array $tokens ): string {
		$html = '';
		foreach ( $tokens as $token ) {
			$html .= $token['value'];
		}
		return $html;
	}

	/**
	 * Unicode length.
	 */
	public function length( string $text ): int {
		return function_exists( 'mb_strlen' )
			? (int) mb_strlen( $text, 'UTF-8' )
			: strlen( $text );
	}

	/**
	 * Unicode slice.
	 *
	 * @param string   $text Text.
	 * @param int      $start Start.
	 * @param int|null $length Length or null for rest.
	 */
	public function slice( string $text, int $start, ?int $length ): string {
		if ( function_exists( 'mb_substr' ) ) {
			if ( null === $length ) {
				return (string) mb_substr( $text, $start, null, 'UTF-8' );
			}
			return (string) mb_substr( $text, $start, $length, 'UTF-8' );
		}

		if ( null === $length ) {
			return (string) substr( $text, $start );
		}
		return (string) substr( $text, $start, $length );
	}
}
