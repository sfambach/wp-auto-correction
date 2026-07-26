<?php
/**
 * Cleanup on uninstall.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpac_settings' );
delete_option( 'wpac_semantic_patterns' );
delete_option( 'wpac_style_profile' );

// Pending reviews are post meta; remove them.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_wpac_pending_reviews'" );
