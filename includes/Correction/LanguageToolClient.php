<?php
/**
 * LanguageTool HTTP client (free + optional Pro).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Correction;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to the LanguageTool check API.
 */
final class LanguageToolClient {

	private const FREE_ENDPOINT = 'https://api.languagetool.org/v2/check';
	private const PRO_ENDPOINT  = 'https://api.languagetoolplus.com/v2/check';

	/**
	 * Check plain text for issues.
	 *
	 * @param string               $text Text to check.
	 * @param string               $language BCP-47 language tag.
	 * @param array<string, mixed> $options Extra options (provider, api_key, disabled_rules).
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function check( string $text, string $language, array $options = array() ): array|WP_Error {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}

		// Free public API soft limit: keep chunks reasonable.
		if ( strlen( $text ) > 20000 ) {
			return new WP_Error(
				'wpac_text_too_long',
				__( 'Der Text ist zu lang für einen Durchlauf. Bitte kürzer prüfen oder in Abschnitten speichern.', 'wp-auto-correction' )
			);
		}

		$provider = isset( $options['provider'] ) ? (string) $options['provider'] : 'languagetool_free';
		$api_key  = isset( $options['api_key'] ) ? (string) $options['api_key'] : '';
		$endpoint = ( 'languagetool_pro' === $provider && '' !== $api_key )
			? self::PRO_ENDPOINT
			: self::FREE_ENDPOINT;

		$body = array(
			'text'     => $text,
			'language' => $language,
			'enabledOnly' => 'false',
		);

		if ( 'languagetool_pro' === $provider && '' !== $api_key ) {
			$body['username'] = isset( $options['username'] ) ? (string) $options['username'] : '';
			$body['apiKey']   = $api_key;
		}

		if ( ! empty( $options['disabled_rules'] ) && is_array( $options['disabled_rules'] ) ) {
			$body['disabledRules'] = implode( ',', array_map( 'strval', $options['disabled_rules'] ) );
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 45,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'WP-Auto-Correction/' . WPAC_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'wpac_http_error',
				sprintf(
					/* translators: %s: error message */
					__( 'Korrektur-Dienst nicht erreichbar: %s', 'wp-auto-correction' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );

		if ( 200 !== $code ) {
			return new WP_Error(
				'wpac_api_error',
				sprintf(
					/* translators: %d: HTTP status */
					__( 'Korrektur-API meldete Fehler (HTTP %d). Bei der kostenlosen API kann ein Limit greifen – bitte kurz warten und erneut versuchen.', 'wp-auto-correction' ),
					$code
				),
				array(
					'status' => $code,
					'body'   => $raw,
				)
			);
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || ! isset( $data['matches'] ) || ! is_array( $data['matches'] ) ) {
			return new WP_Error(
				'wpac_invalid_response',
				__( 'Ungültige Antwort vom Korrektur-Dienst.', 'wp-auto-correction' )
			);
		}

		$matches = array();
		foreach ( $data['matches'] as $match ) {
			if ( ! is_array( $match ) ) {
				continue;
			}
			$matches[] = $this->normalize_match( $match );
		}

		return $matches;
	}

	/**
	 * Normalize a LanguageTool match into a stable structure.
	 *
	 * @param array<string, mixed> $match Raw match.
	 * @return array<string, mixed>
	 */
	private function normalize_match( array $match ): array {
		$replacements = array();
		if ( isset( $match['replacements'] ) && is_array( $match['replacements'] ) ) {
			foreach ( $match['replacements'] as $replacement ) {
				if ( is_array( $replacement ) && isset( $replacement['value'] ) ) {
					$replacements[] = (string) $replacement['value'];
				} elseif ( is_string( $replacement ) ) {
					$replacements[] = $replacement;
				}
			}
		}

		$rule_id   = '';
		$category  = '';
		$issue_type = '';
		if ( isset( $match['rule'] ) && is_array( $match['rule'] ) ) {
			$rule_id = isset( $match['rule']['id'] ) ? (string) $match['rule']['id'] : '';
			if ( isset( $match['rule']['category']['id'] ) ) {
				$category = (string) $match['rule']['category']['id'];
			}
			if ( isset( $match['rule']['issueType'] ) ) {
				$issue_type = (string) $match['rule']['issueType'];
			}
		}

		return array(
			'offset'        => isset( $match['offset'] ) ? (int) $match['offset'] : 0,
			'length'        => isset( $match['length'] ) ? (int) $match['length'] : 0,
			'message'       => isset( $match['message'] ) ? (string) $match['message'] : '',
			'short_message' => isset( $match['shortMessage'] ) ? (string) $match['shortMessage'] : '',
			'context'       => isset( $match['context']['text'] ) ? (string) $match['context']['text'] : '',
			'replacements'  => array_values( array_unique( $replacements ) ),
			'rule_id'       => $rule_id,
			'category'      => $category,
			'issue_type'    => $issue_type,
		);
	}
}
