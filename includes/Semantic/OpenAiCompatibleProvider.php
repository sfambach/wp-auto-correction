<?php
/**
 * OpenAI-compatible chat provider (Pro).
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
 * Works with OpenAI, Groq, Gemini OpenAI-compat, etc.
 */
final class OpenAiCompatibleProvider implements ProviderInterface {

	/**
	 * @var string
	 */
	private string $endpoint;

	/**
	 * @var string
	 */
	private string $api_key;

	/**
	 * @var string
	 */
	private string $model;

	/**
	 * @var string
	 */
	private string $label_text;

	/**
	 * @param string $endpoint Chat completions URL.
	 * @param string $api_key API key.
	 * @param string $model Model id.
	 * @param string $label Human label.
	 */
	public function __construct(
		string $endpoint,
		string $api_key,
		string $model,
		string $label = ''
	) {
		$this->endpoint   = $endpoint;
		$this->api_key    = $api_key;
		$this->model      = $model;
		$this->label_text = '' !== $label ? $label : __( 'KI-API (Pro)', 'wp-auto-correction' );
	}

	public function name(): string {
		return 'openai_compatible';
	}

	public function label(): string {
		return $this->label_text;
	}

	public function is_pro(): bool {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function analyze( string $text, string $language, array $context = array() ): array|WP_Error {
		if ( '' === trim( $this->api_key ) ) {
			return new WP_Error(
				'wpac_missing_api_key',
				__( 'Für die semantische Pro-KI fehlt der API-Key.', 'wp-auto-correction' )
			);
		}

		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}
		if ( strlen( $text ) > 20000 ) {
			$text = substr( $text, 0, 20000 );
		}

		$patterns = isset( $context['patterns'] ) && is_array( $context['patterns'] ) ? $context['patterns'] : array();
		$profile  = isset( $context['profile'] ) && is_array( $context['profile'] ) ? $context['profile'] : array();
		$prompt   = PromptHelper::build( $text, $language, $patterns, $profile );

		$response = wp_remote_post(
			$this->endpoint,
			array(
				'timeout' => 90,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $this->api_key,
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'           => $this->model,
						'temperature'     => 0.2,
						'response_format' => array( 'type' => 'json_object' ),
						'messages'        => array(
							array(
								'role'    => 'system',
								'content' => $prompt['system'],
							),
							array(
								'role'    => 'user',
								'content' => $prompt['user'],
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'wpac_llm_http',
				sprintf(
					/* translators: %s: error */
					__( 'KI-Dienst nicht erreichbar: %s', 'wp-auto-correction' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'wpac_llm_status',
				sprintf(
					/* translators: %d: HTTP status */
					__( 'KI-API meldete HTTP %d.', 'wp-auto-correction' ),
					$code
				)
			);
		}

		$data = json_decode( $body, true );
		$content = '';
		if ( is_array( $data ) && isset( $data['choices'][0]['message']['content'] ) ) {
			$content = (string) $data['choices'][0]['message']['content'];
		}

		return PromptHelper::parse_issues( $content );
	}
}
