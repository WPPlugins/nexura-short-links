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
		$slug = wp_generate_password( $length, false, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'nexura_links',
			array(
				'slug'       => $slug,
				'target_url' => $target_url,
				'title'      => $post->post_title,
				'type'       => '307', // default
				'user_id'    => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s' )
		);
		$insert_id = $wpdb->insert_id;
		if ( $insert_id ) {
			update_post_meta( $post_id, '_nexura_short_link_id', $insert_id );
		}
	}
}
new Nexura_Short_Links_Auto_Generator();
