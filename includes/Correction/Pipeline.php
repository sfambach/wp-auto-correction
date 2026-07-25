<?php
/**
 * Runs spelling then optional semantic passes.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Correction;

use WpAutoCorrection\Semantic\Analyzer as SemanticAnalyzer;
use WpAutoCorrection\Settings;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Full correction pipeline.
 */
final class Pipeline {

	/**
	 * Run spelling (+ optional semantic) correction.
	 *
	 * @param string                    $title Title.
	 * @param string                    $content Content HTML.
	 * @param array<string, mixed>|null $settings Settings.
	 * @param array<string, mixed>      $options Runtime options (include_semantic).
	 * @return array<string, mixed>|WP_Error
	 */
	public function run(
		string $title,
		string $content,
		?array $settings = null,
		array $options = array()
	): array|WP_Error {
		$settings = $settings ?? Settings::all();

		$spelling = ( new Corrector() )->correct( $title, $content, $settings );
		if ( is_wp_error( $spelling ) ) {
			return $spelling;
		}

		$include_semantic = array_key_exists( 'include_semantic', $options )
			? (bool) $options['include_semantic']
			: ! empty( $settings['semantic_enabled'] );

		$result = array(
			'title'                 => $spelling['title'],
			'content'               => $spelling['content'],
			'auto_applied'          => (int) $spelling['auto_applied'],
			'spelling_auto_applied' => (int) $spelling['auto_applied'],
			'semantic_auto_applied' => 0,
			'review_count'          => (int) $spelling['review_count'],
			'reviews'               => $spelling['reviews'],
			'changed'               => (bool) $spelling['changed'],
			'semantic_ran'          => false,
			'semantic_provider'     => null,
		);

		if ( ! $include_semantic ) {
			return $result;
		}

		$semantic = ( new SemanticAnalyzer() )->analyze(
			(string) $result['title'],
			(string) $result['content'],
			$settings
		);

		if ( is_wp_error( $semantic ) ) {
			// Soft-fail semantic: keep spelling results, attach warning.
			$result['semantic_error'] = $semantic->get_error_message();
			return $result;
		}

		$result['title']                 = $semantic['title'];
		$result['content']               = $semantic['content'];
		$result['semantic_auto_applied'] = (int) $semantic['auto_applied'];
		$result['auto_applied']          = (int) $result['spelling_auto_applied'] + (int) $result['semantic_auto_applied'];
		$result['reviews']               = array_merge( $result['reviews'], $semantic['reviews'] );
		$result['review_count']          = count( $result['reviews'] );
		$result['changed']               = $result['changed'] || ! empty( $semantic['changed'] );
		$result['semantic_ran']          = true;
		$result['semantic_provider']     = $semantic['provider'] ?? null;

		return $result;
	}
}
