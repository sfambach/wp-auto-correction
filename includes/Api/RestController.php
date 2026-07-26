<?php
/**
 * REST API endpoints.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Api;

use WpAutoCorrection\Assist\LiveAssist;
use WpAutoCorrection\Correction\BulkCorrector;
use WpAutoCorrection\Correction\Corrector;
use WpAutoCorrection\Correction\Pipeline;
use WpAutoCorrection\Profile\StyleProfile;
use WpAutoCorrection\Semantic\PatternStore;
use WpAutoCorrection\Settings;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers REST routes for correction and review.
 */
final class RestController {

	public const NAMESPACE = 'wpac/v1';

	public const META_REVIEWS = '_wpac_pending_reviews';

	/**
	 * Hook registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/correct/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'correct_post' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview_correction' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/reviews/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_reviews' ),
					'permission_callback' => array( $this, 'can_edit_post' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resolve_reviews' ),
					'permission_callback' => array( $this, 'can_edit_post' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/live-hint',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'live_hint' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/bulk/correct',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk_correct' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/profile',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_profile' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Live writing hints (stage 3).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function live_hint( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! Settings::get( 'live_assist_enabled', false ) ) {
			return new WP_REST_Response(
				array(
					'hints'   => array(),
					'count'   => 0,
					'enabled' => false,
				),
				200
			);
		}

		$text     = (string) $request->get_param( 'text' );
		$language = (string) ( $request->get_param( 'language' ) ?: Settings::get( 'language', 'de-DE' ) );
		$result   = ( new LiveAssist() )->hint( $text, $language );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['enabled'] = true;
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Bulk-correct one post (stage 6).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function bulk_correct( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request->get_param( 'post_id' );
		$result  = ( new BulkCorrector() )->correct_one(
			$post_id,
			array(
				'include_semantic' => (bool) $request->get_param( 'include_semantic' ),
				'dry_run'          => (bool) $request->get_param( 'dry_run' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Style profile snapshot (stage 5).
	 */
	public function get_profile(): WP_REST_Response {
		return new WP_REST_Response( ( new StyleProfile() )->snapshot(), 200 );
	}

	/**
	 * Permission: user can edit the given post.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function can_edit_post( WP_REST_Request $request ): bool|WP_Error {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wpac_not_found', __( 'Beitrag nicht gefunden.', 'wp-auto-correction' ), array( 'status' => 404 ) );
		}
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Correct and optionally persist a post.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function correct_post( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wpac_not_found', __( 'Beitrag nicht gefunden.', 'wp-auto-correction' ), array( 'status' => 404 ) );
		}

		$settings   = Settings::all();
		$post_types = isset( $settings['post_types'] ) && is_array( $settings['post_types'] )
			? $settings['post_types']
			: array( 'post', 'page' );

		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return new WP_Error(
				'wpac_unsupported_type',
				__( 'Dieser Inhaltstyp ist für die Korrektur nicht freigeschaltet.', 'wp-auto-correction' ),
				array( 'status' => 400 )
			);
		}

		$title   = isset( $request['title'] ) ? (string) $request['title'] : $post->post_title;
		$content = isset( $request['content'] ) ? (string) $request['content'] : $post->post_content;
		$persist = ! isset( $request['persist'] ) || (bool) $request['persist'];

		$include_semantic = $request->has_param( 'include_semantic' )
			? (bool) $request['include_semantic']
			: ! empty( $settings['semantic_enabled'] );

		$result = ( new Pipeline() )->run(
			$title,
			$content,
			$settings,
			array( 'include_semantic' => $include_semantic )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_post_meta( $post_id, self::META_REVIEWS, $result['reviews'] );

		if ( $persist && ! empty( $result['changed'] ) ) {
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

		return new WP_REST_Response(
			array(
				'success'               => true,
				'title'                 => $result['title'],
				'content'               => $result['content'],
				'auto_applied'          => $result['auto_applied'],
				'spelling_auto_applied' => $result['spelling_auto_applied'] ?? 0,
				'semantic_auto_applied' => $result['semantic_auto_applied'] ?? 0,
				'review_count'          => $result['review_count'],
				'reviews'               => $result['reviews'],
				'changed'               => $result['changed'],
				'persisted'             => $persist && ! empty( $result['changed'] ),
				'semantic_ran'          => ! empty( $result['semantic_ran'] ),
				'semantic_provider'     => $result['semantic_provider'] ?? null,
				'semantic_error'        => $result['semantic_error'] ?? null,
			),
			200
		);
	}

	/**
	 * Preview correction without a saved post.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function preview_correction( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$title   = (string) $request->get_param( 'title' );
		$content = (string) $request->get_param( 'content' );

		$result = ( new Pipeline() )->run( $title, $content );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success'      => true,
				'title'        => $result['title'],
				'content'      => $result['content'],
				'auto_applied' => $result['auto_applied'],
				'review_count' => $result['review_count'],
				'reviews'      => $result['reviews'],
				'changed'      => $result['changed'],
			),
			200
		);
	}

	/**
	 * Get pending reviews for a post.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_reviews( WP_REST_Request $request ): WP_REST_Response {
		$post_id = (int) $request['id'];
		$reviews = get_post_meta( $post_id, self::META_REVIEWS, true );
		if ( ! is_array( $reviews ) ) {
			$reviews = array();
		}

		return new WP_REST_Response(
			array(
				'reviews' => $reviews,
				'count'   => count( $reviews ),
			),
			200
		);
	}

	/**
	 * Accept/reject review items and apply accepted ones.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function resolve_reviews( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wpac_not_found', __( 'Beitrag nicht gefunden.', 'wp-auto-correction' ), array( 'status' => 404 ) );
		}

		$decisions = $request->get_param( 'decisions' );
		if ( ! is_array( $decisions ) ) {
			return new WP_Error( 'wpac_invalid', __( 'Keine Entscheidungen übermittelt.', 'wp-auto-correction' ), array( 'status' => 400 ) );
		}

		$stored = get_post_meta( $post_id, self::META_REVIEWS, true );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$by_id = array();
		foreach ( $stored as $item ) {
			if ( isset( $item['id'] ) ) {
				$by_id[ (string) $item['id'] ] = $item;
			}
		}

		$title   = $post->post_title;
		$content = $post->post_content;
		$corrector = new Corrector();
		$applied   = 0;
		$remaining = array();

		$accepted      = array();
		$pattern_store = new PatternStore();
		$similar_keys  = array();

		foreach ( $decisions as $decision ) {
			if ( ! is_array( $decision ) || empty( $decision['id'] ) ) {
				continue;
			}
			$id     = (string) $decision['id'];
			$action = isset( $decision['action'] ) ? (string) $decision['action'] : 'skip';
			if ( ! isset( $by_id[ $id ] ) ) {
				continue;
			}

			$item = $by_id[ $id ];
			if ( 'accept' === $action ) {
				$chosen = isset( $decision['chosen'] ) ? (string) $decision['chosen'] : '';
				if ( '' === $chosen && ! empty( $item['suggestions'][0] ) ) {
					$chosen = (string) $item['suggestions'][0];
				}
				$item['chosen'] = $chosen;
				$accepted[]     = $item;
				++$applied;

				if ( ! empty( $decision['apply_similar'] ) ) {
					$pattern_store->remember_from_review( $item, $chosen );
					$key = isset( $item['pattern_key'] ) ? (string) $item['pattern_key'] : '';
					if ( '' !== $key ) {
						$similar_keys[ $key ] = true;
					}
				}
			} elseif ( 'pending' === $action ) {
				$remaining[] = $item;
			} else {
				// skip: optionally learn to ignore this pattern type.
				if ( ! empty( $decision['ignore_pattern'] ) && ! empty( $item['pattern_key'] ) ) {
					( new StyleProfile() )->ignore_pattern_key( (string) $item['pattern_key'] );
				}
			}
			unset( $by_id[ $id ] );
		}

		// Apply same pattern to other pending reviews in this document.
		if ( array() !== $similar_keys ) {
			foreach ( $by_id as $id => $item ) {
				$key = isset( $item['pattern_key'] ) ? (string) $item['pattern_key'] : '';
				if ( '' === $key || ! isset( $similar_keys[ $key ] ) ) {
					continue;
				}
				$chosen = ! empty( $item['suggestions'][0] ) ? (string) $item['suggestions'][0] : '';
				if ( '' === $chosen ) {
					continue;
				}
				$item['chosen'] = $chosen;
				$accepted[]     = $item;
				++$applied;
				unset( $by_id[ $id ] );
			}
		}

		foreach ( $by_id as $item ) {
			$remaining[] = $item;
		}

		// Bind accepted items to live positions in current text, then apply end→start.
		$by_field = array(
			'title'   => $title,
			'content' => $content,
		);

		foreach ( array( 'title', 'content' ) as $field ) {
			$field_items = array_values(
				array_filter(
					$accepted,
					static fn( array $item ): bool => ( $item['field'] ?? 'content' ) === $field
				)
			);

			if ( array() === $field_items ) {
				continue;
			}

			// Group by original word and assign live occurrences in document order.
			$groups = array();
			foreach ( $field_items as $item ) {
				$original = (string) ( $item['original'] ?? '' );
				if ( ! isset( $groups[ $original ] ) ) {
					$groups[ $original ] = array();
				}
				$groups[ $original ][] = $item;
			}

			$planned = array();
			foreach ( $groups as $original => $items ) {
				if ( '' === $original ) {
					continue;
				}
				$cursor = 0;
				$text   = $by_field[ $field ];
				$len    = function_exists( 'mb_strlen' ) ? mb_strlen( $original, 'UTF-8' ) : strlen( $original );
				$index  = 0;
				$text_len = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );

				while ( $index < count( $items ) && $cursor <= $text_len - $len ) {
					$slice = function_exists( 'mb_substr' )
						? mb_substr( $text, $cursor, $len, 'UTF-8' )
						: substr( $text, $cursor, $len );
					if ( $slice === $original ) {
						$items[ $index ]['live_offset'] = $cursor;
						$planned[] = $items[ $index ];
						++$index;
						$cursor += $len;
						continue;
					}
					++$cursor;
				}
			}

			usort(
				$planned,
				static fn( array $a, array $b ): int => ( (int) ( $b['live_offset'] ?? 0 ) ) <=> ( (int) ( $a['live_offset'] ?? 0 ) )
			);

			foreach ( $planned as $item ) {
				$item['occurrence'] = 1;
				// Prefer exact live offset when available.
				if ( isset( $item['live_offset'] ) ) {
					$offset = (int) $item['live_offset'];
					$orig   = (string) $item['original'];
					$chosen = (string) $item['chosen'];
					$prefix = function_exists( 'mb_substr' )
						? mb_substr( $by_field[ $field ], 0, $offset, 'UTF-8' )
						: substr( $by_field[ $field ], 0, $offset );
					$suffix = function_exists( 'mb_substr' )
						? mb_substr( $by_field[ $field ], $offset + ( function_exists( 'mb_strlen' ) ? mb_strlen( $orig, 'UTF-8' ) : strlen( $orig ) ), null, 'UTF-8' )
						: substr( $by_field[ $field ], $offset + strlen( $orig ) );
					$by_field[ $field ] = $prefix . $chosen . $suffix;
				} else {
					$by_field[ $field ] = $corrector->apply_review_to_text( $by_field[ $field ], $item );
				}
			}
		}

		$title   = $by_field['title'];
		$content = $by_field['content'];

		$update = array(
			'ID'           => $post_id,
			'post_title'   => $title,
			'post_content' => $content,
		);
		$saved = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		update_post_meta( $post_id, self::META_REVIEWS, array_values( $remaining ) );

		return new WP_REST_Response(
			array(
				'success'   => true,
				'applied'   => $applied,
				'remaining' => count( $remaining ),
				'reviews'   => array_values( $remaining ),
				'title'     => $title,
				'content'   => $content,
			),
			200
		);
	}
}
