<?php
/**
 * Ollama local LLM provider (free, no API key).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Semantic;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calls a local Ollama instance.
 */
final class OllamaProvider implements ProviderInterface {

	/**
	 * @var string
	 */
	private string $endpoint;

	/**
	 * @var string
	 */
	private string $model;

	/**
	 * @param string $endpoint Base URL, e.g. http://127.0.0.1:11434.
	 * @param string $model Model name.
	 */
	public function __construct( string $endpoint = 'http://127.0.0.1:11434', string $model = 'llama3.2' ) {
		$this->endpoint = untrailingslashit( $endpoint );
		$this->model    = $model;
	}

	public function name(): string {
		return 'ollama';
	}

	public function label(): string {
		return __( 'Ollama (lokal, kostenlos)', 'wp-auto-correction' );
	}

	public function is_pro(): bool {
		return false;
	}

	/**
	 * {@inheritdoc}
	 */
	public function analyze( string $text, string $language, array $context = array() ): array|WP_Error {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}

		// Keep requests manageable for local models.
		if ( strlen( $text ) > 12000 ) {
			$text = substr( $text, 0, 12000 );
		}

		$patterns = isset( $context['patterns'] ) && is_array( $context['patterns'] ) ? $context['patterns'] : array();
		$profile  = isset( $context['profile'] ) && is_array( $context['profile'] ) ? $context['profile'] : array();
		$prompt   = PromptHelper::build( $text, $language, $patterns, $profile );

		$response = wp_remote_post(
			$this->endpoint . '/api/chat',
			array(
				'timeout' => 120,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'    => $this->model,
						'stream'   => false,
						'format'   => 'json',
						'messages' => array(
							array(
								'role'    => 'system',
								'content' => $prompt['system'],
							),
							array(
								'role'    => 'user',
								'content' => $prompt['user'],
							),
						),
						'options'  => array(
							'temperature' => 0.2,
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'wpac_ollama_unreachable',
				sprintf(
					/* translators: %s: error */
					__( 'Ollama nicht erreichbar (%s). Ist Ollama gestartet?', 'wp-auto-correction' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $code ) {
			return new WP_Error(
				'wpac_ollama_http',
				sprintf(
					/* translators: %d: HTTP status */
					__( 'Ollama meldete HTTP %d.', 'wp-auto-correction' ),
					$code
				)
			);
		}

		$data = json_decode( $body, true );
		$content = '';
		if ( is_array( $data ) && isset( $data['message']['content'] ) ) {
			$content = (string) $data['message']['content'];
		}

		return PromptHelper::parse_issues( $content );
	}
}
