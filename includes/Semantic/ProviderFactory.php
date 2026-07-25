<?php
/**
 * Builds the configured semantic provider.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Semantic;

use WpAutoCorrection\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Factory for semantic providers.
 */
final class ProviderFactory {

	/**
	 * Create provider from settings.
	 *
	 * @param array<string, mixed>|null $settings Settings.
	 */
	public static function make( ?array $settings = null ): ProviderInterface {
		$settings = $settings ?? Settings::all();
		$provider = isset( $settings['semantic_provider'] ) ? (string) $settings['semantic_provider'] : 'heuristic';

		return match ( $provider ) {
			'ollama' => new OllamaProvider(
				isset( $settings['ollama_endpoint'] ) ? (string) $settings['ollama_endpoint'] : 'http://127.0.0.1:11434',
				isset( $settings['ollama_model'] ) ? (string) $settings['ollama_model'] : 'llama3.2'
			),
			'openai' => new OpenAiCompatibleProvider(
				'https://api.openai.com/v1/chat/completions',
				isset( $settings['semantic_api_key'] ) ? (string) $settings['semantic_api_key'] : '',
				isset( $settings['semantic_model'] ) && '' !== (string) $settings['semantic_model']
					? (string) $settings['semantic_model']
					: 'gpt-4o-mini',
				__( 'OpenAI (Pro)', 'wp-auto-correction' )
			),
			'groq' => new OpenAiCompatibleProvider(
				'https://api.groq.com/openai/v1/chat/completions',
				isset( $settings['semantic_api_key'] ) ? (string) $settings['semantic_api_key'] : '',
				isset( $settings['semantic_model'] ) && '' !== (string) $settings['semantic_model']
					? (string) $settings['semantic_model']
					: 'llama-3.3-70b-versatile',
				__( 'Groq (Pro)', 'wp-auto-correction' )
			),
			default => new HeuristicProvider(),
		};
	}
}
