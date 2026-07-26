<?php
/**
 * Bulk correction for existing posts (stage 6).
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Correction;

use WpAutoCorrection\Api\RestController;
use WpAutoCorrection\Settings;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Corrects one post for bulk runs.
 */
final class BulkCorrector {

	/**
	 * Correct a single post by ID.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $options Options (include_semantic, dry_run).
	 * @return array<string, mixed>|WP_Error
	 */
	public function correct_one( int $post_id, array $options = array() ): array|WP_Error {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wpac_not_found', __( 'Beitrag nicht gefunden.', 'wp-auto-correction' ) );
		}

		$settings   = Settings::all();
		$post_types = isset( $settings['post_types'] ) && is_array( $settings['post_types'] )
			? $settings['post_types']
			: array( 'post', 'page' );

		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return new WP_Error( 'wpac_unsupported_type', __( 'Inhaltstyp nicht freigeschaltet.', 'wp-auto-correction' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'wpac_forbidden', __( 'Keine Berechtigung.', 'wp-auto-correction' ), array( 'status' => 403 ) );
		}

		$include_semantic = array_key_exists( 'include_semantic', $options )
			? (bool) $options['include_semantic']
			: ! empty( $settings['semantic_enabled'] );
		$dry_run = ! empty( $options['dry_run'] );

		$result = ( new Pipeline() )->run(
			$post->post_title,
			$post->post_content,
			$settings,
			array( 'include_semantic' => $include_semantic )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! $dry_run ) {
			update_post_meta( $post_id, RestController::META_REVIEWS, $result['reviews'] );

			if ( ! empty( $result['changed'] ) ) {
				$update = array(
					'ID'           => $post_id,
					'post_content' => $result['content'],
				);
				if ( ! empty( $settings['correct_title'] ) ) {
					$update['post_title'] = $result['title'];
				}
				$saved = wp_update_post( wp_slash( $update ), true );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}
		}

		return array(
			'post_id'       => $post_id,
			'title'         => get_the_title( $post_id ),
			'edit_link'     => get_edit_post_link( $post_id, 'raw' ),
			'changed'       => ! empty( $result['changed'] ),
			'auto_applied'  => (int) ( $result['auto_applied'] ?? 0 ),
			'review_count'  => (int) ( $result['review_count'] ?? 0 ),
			'dry_run'       => $dry_run,
			'semantic_error'=> $result['semantic_error'] ?? null,
		);
	}
}
