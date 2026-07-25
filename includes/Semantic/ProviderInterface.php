<?php
/**
 * Contract for semantic text providers.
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
 * Analyzes plain text for clarity / understanding issues.
 */
interface ProviderInterface {

	/**
	 * Provider machine name.
	 */
	public function name(): string;

	/**
	 * Human label.
	 */
	public function label(): string;

	/**
	 * Whether this provider needs a paid/pro API key.
	 */
	public function is_pro(): bool;

	/**
	 * Analyze text and return structured issues.
	 *
	 * @param string               $text Plain text.
	 * @param string               $language Language code.
	 * @param array<string, mixed> $context Extra context (patterns, mode).
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function analyze( string $text, string $language, array $context = array() ): array|WP_Error;
}
