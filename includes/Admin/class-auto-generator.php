<?php
/**
 * Auto-Generate Links
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Auto_Generator {
	public function __construct() {
		add_action( 'save_post', array( $this, 'auto_generate_shortlink' ), 10, 3 );
	}
	public function auto_generate_shortlink( $post_id, $post, $update ) {
		// Prevent infinite loops or generating during autosave
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$settings           = get_option( 'nexura_settings', array() );
		$enabled_post_types = isset( $settings['auto_create_types'] ) && is_array( $settings['auto_create_types'] ) ? $settings['auto_create_types'] : array();
		if ( ! empty( $settings['auto_create_posts'] ) && ! in_array( 'post', $enabled_post_types, true ) ) {
			$enabled_post_types[] = 'post';
		}
		if ( ! empty( $settings['auto_create_pages'] ) && ! in_array( 'page', $enabled_post_types, true ) ) {
			$enabled_post_types[] = 'page';
		}
		if ( empty( $enabled_post_types ) || ! in_array( $post->post_type, $enabled_post_types, true ) ) {
			return;
		}
		// Check if already generated
		$existing_link_id = get_post_meta( $post_id, '_nexura_short_link_id', true );
		if ( $existing_link_id ) {
			return;
		}
		// Only generate if post is published
		if ( 'publish' !== $post->post_status ) {
			return;
		}
		global $wpdb;
		$target_url = get_permalink( $post_id );
		// Get length setting, default to 6
		$length = isset( $settings['slug_length'] ) ? absint( $settings['slug_length'] ) : 6;
		if ( $length < 4 ) {
			$length = 4;
		}
		$prefix = isset( $settings['link_prefix'] ) ? trim( sanitize_text_field( $settings['link_prefix'] ), '/' ) : '';
		do {
			$random_slug = wp_generate_password( $length, false, false );
			$slug        = $prefix ? $prefix . '/' . $random_slug : $random_slug;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}nexura_links WHERE slug = %s LIMIT 1", $slug ) );
		} while ( $exists );

		$default_type   = isset( $settings['default_type'] ) && in_array( $settings['default_type'], array( '301', '302', '307', 'cloak', 'meta' ), true ) ? $settings['default_type'] : '307';
		$is_nofollow    = ! empty( $settings['nofollow'] ) ? 1 : 0;
		$is_sponsored   = ! empty( $settings['sponsored'] ) ? 1 : 0;
		$forward_params = ! empty( $settings['parameter_forwarding'] ) ? 1 : 0;
		$is_tracking    = isset( $settings['tracking'] ) ? ( ! empty( $settings['tracking'] ) ? 1 : 0 ) : 1;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'nexura_links',
			array(
				'slug'           => $slug,
				'target_url'     => $target_url,
				'title'          => $post->post_title,
				'type'           => $default_type,
				'is_nofollow'    => $is_nofollow,
				'is_sponsored'   => $is_sponsored,
				'forward_params' => $forward_params,
				'is_tracking'    => $is_tracking,
				'user_id'        => get_current_user_id(),
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s' )
		);
		$insert_id = $wpdb->insert_id;
		if ( $insert_id ) {
			update_post_meta( $post_id, '_nexura_short_link_id', $insert_id );
		}
	}
}
new Nexura_Short_Links_Auto_Generator();
