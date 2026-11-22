<?php
/**
 * Frontend Shortcodes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Shortcodes {
	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( 'nexura_shorten_link', array( $this, 'render_shorten_link_form' ) );
		add_shortcode( 'nexura_user_dashboard', array( $this, 'render_user_dashboard' ) );
		add_action( 'init', array( $this, 'handle_frontend_form_submission' ) );
		add_filter( 'the_content', array( $this, 'append_short_link_to_content' ) );
		add_filter( 'the_excerpt', array( $this, 'append_short_link_to_excerpt' ) );
	}
	/**
	 * Display short link box on singular posts/pages if enabled in Settings -> Display.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_short_link_to_content( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$settings  = get_option( 'nexura_settings', array() );
		$post_type = get_post_type();
		$show_top  = ( 'post' === $post_type && ! empty( $settings['display_top_posts'] ) ) || ( 'page' === $post_type && ! empty( $settings['display_top_pages'] ) );
		$show_bot  = ( 'post' === $post_type && ! empty( $settings['display_bottom_posts'] ) ) || ( 'page' === $post_type && ! empty( $settings['display_bottom_pages'] ) );
		if ( ! $show_top && ! $show_bot ) {
			return $content;
		}
		$box = $this->get_post_short_link_html( get_the_ID(), $settings );
		if ( empty( $box ) ) {
			return $content;
		}
		if ( $show_top ) {
			$content = $box . $content;
		}
		if ( $show_bot ) {
			$content = $content . $box;
		}
		return $content;
	}
	/**
	 * Display short link box on excerpts if enabled in Settings -> Display.
	 *
	 * @param string $excerpt Post excerpt.
	 * @return string
	 */
	public function append_short_link_to_excerpt( $excerpt ) {
		if ( ! in_the_loop() || ! is_main_query() ) {
			return $excerpt;
		}
		$settings = get_option( 'nexura_settings', array() );
		$show_top = ! empty( $settings['display_top_excerpt'] );
		$show_bot = ! empty( $settings['display_bottom_excerpt'] );
		if ( ! $show_top && ! $show_bot ) {
			return $excerpt;
		}
		$box = $this->get_post_short_link_html( get_the_ID(), $settings );
		if ( empty( $box ) ) {
			return $excerpt;
		}
		if ( $show_top ) {
			$excerpt = $box . $excerpt;
		}
		if ( $show_bot ) {
			$excerpt = $excerpt . $box;
		}
		return $excerpt;
	}
	/**
	 * Get (or auto-create if enabled) the short link HTML badge for a post.
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	private function get_post_short_link_html( $post_id, $settings ) {
		global $wpdb;
		$link_id = (int) get_post_meta( $post_id, '_nexura_short_link_id', true );
		$slug    = '';
		if ( $link_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$slug = $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$wpdb->prefix}nexura_links WHERE id = %d AND status = 'active' LIMIT 1", $link_id ) );
		}
		if ( empty( $slug ) && ! empty( $settings['auto_create_short_link'] ) && 'publish' === get_post_status( $post_id ) ) {
			$length = isset( $settings['slug_length'] ) ? max( 4, absint( $settings['slug_length'] ) ) : 6;
			$prefix = isset( $settings['link_prefix'] ) ? trim( sanitize_text_field( $settings['link_prefix'] ), '/' ) : '';
			do {
				$rand = wp_generate_password( $length, false, false );
				$slug = $prefix ? $prefix . '/' . $rand : $rand;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}nexura_links WHERE slug = %s LIMIT 1", $slug ) );
			} while ( $exists );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$wpdb->prefix . 'nexura_links',
				array(
					'slug'       => $slug,
					'target_url' => get_permalink( $post_id ),
					'title'      => get_the_title( $post_id ),
					'type'       => isset( $settings['default_type'] ) ? $settings['default_type'] : '307',
					'user_id'    => (int) get_post_field( 'post_author', $post_id ),
					'created_at' => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s' )
			);
			if ( $wpdb->insert_id ) {
				update_post_meta( $post_id, '_nexura_short_link_id', $wpdb->insert_id );
			}
		}
		if ( empty( $slug ) ) {
			return '';
		}
		$short_url = home_url( '/' . $slug );
		return '<div class="nexura-post-short-link" style="margin:12px 0;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;"><strong>' . esc_html__( 'Short Link:', 'nexura-short-links' ) . '</strong> <a href="' . esc_url( $short_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $short_url ) . '</a></div>';
	}
	/**
	 * Render the shorten link form on frontend.
	 */
	public function render_shorten_link_form( $atts ) {
		ob_start();
		?>
		<div class="nexura-frontend-generator" style="max-width: 600px; margin: 0 auto; background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;">
			<h3 style="margin-top: 0; text-align: center; color: #1e293b;"><?php
 esc_html_e( 'Shorten Your Link', 'nexura-short-links' ); ?></h3>
			
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			if ( isset( $_GET['nexura_success'] ) && isset( $_GET['link'] ) ) : 
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$short_link_slug = sanitize_text_field( wp_unslash( $_GET['link'] ) );
			?>
				<div style="background: #dcfce7; color: #166534; padding: 15px; border-radius: 6px; margin-bottom: 20px; text-align: center;">
					<strong><?php esc_html_e( 'Success!', 'nexura-short-links' ); ?></strong><br>
					<?php esc_html_e( 'Your short link is:', 'nexura-short-links' ); ?> 
					<a href="<?php echo esc_url( home_url( '/' . $short_link_slug ) ); ?>" target="_blank" style="font-weight: bold; color: #166534;">
						<?php echo esc_url( home_url( '/' . $short_link_slug ) ); ?>
					</a>
				</div>
			<?php endif; ?>
			<form method="post">
				<?php
 wp_nonce_field( 'nexura_frontend_add_link_nonce' ); ?>
				<input type="hidden" name="nexura_frontend_action" value="add_link">
				
				<div style="margin-bottom: 15px;">
					<input type="url" name="target_url" required placeholder="Paste your long URL here..." style="width: 100%; padding: 12px 15px; border: 2px solid #cbd5e1; border-radius: 8px; font-size: 16px;">
				</div>
				
				<?php
 if ( is_user_logged_in() ) : ?>
					<div style="margin-bottom: 15px;">
						<input type="text" name="slug" placeholder="Custom Alias (Optional)" style="width: 100%; padding: 12px 15px; border: 2px solid #cbd5e1; border-radius: 8px; font-size: 16px;">
						<small style="color: #64748b;"><?php
 esc_html_e( 'Only logged in users can use custom aliases.', 'nexura-short-links' ); ?></small>
					</div>
				<?php
 endif; ?>
				
				<button type="submit" style="width: 100%; padding: 12px 15px; background: #3b82f6; color: #fff; border: none; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer;">
					<?php
 esc_html_e( 'Shorten URL', 'nexura-short-links' ); ?>
				</button>
			</form>
			
			<?php
 if ( ! is_user_logged_in() ) : ?>
				<p style="text-align: center; margin-top: 15px; font-size: 14px; color: #64748b;">
					<?php
 esc_html_e( 'Want to manage your links or use custom aliases?', 'nexura-short-links' ); ?> 
					<a href="<?php
 echo esc_url( wp_login_url( get_permalink() ) ); ?>" style="color: #3b82f6; text-decoration: none; font-weight: 500;"><?php
 esc_html_e( 'Login or Register', 'nexura-short-links' ); ?></a>
				</p>
			<?php
 endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
	/**
	 * Handle frontend form submission.
	 */
	public function handle_frontend_form_submission() {
		if ( ! isset( $_POST['nexura_frontend_action'] ) || 'add_link' !== sanitize_text_field( wp_unslash( $_POST['nexura_frontend_action'] ) ) ) {
			return;
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'nexura_frontend_add_link_nonce' ) ) {
			return;
		}
		global $wpdb;
		$target_url = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( $_POST['target_url'] ) ) : '';
		$slug       = ( is_user_logged_in() && isset( $_POST['slug'] ) ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		if ( empty( $target_url ) ) {
			return;
		}
		if ( empty( $slug ) ) {
			do {
				$slug = wp_generate_password( 6, false, false );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}nexura_links WHERE slug = %s LIMIT 1", $slug ) );
			} while ( $exists );
		} else {
			$base_slug = $slug;
			$suffix    = 1;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}nexura_links WHERE slug = %s LIMIT 1", $slug ) ) ) {
				$slug = $base_slug . '-' . $suffix;
				++$suffix;
			}
		}
		$user_id = is_user_logged_in() ? get_current_user_id() : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'nexura_links',
			array(
				'slug'       => $slug,
				'target_url' => $target_url,
				'title'      => '',
				'type'       => '301',
				'user_id'    => $user_id,
			),
			array( '%s', '%s', '%s', '%s', '%d' )
		);
		$referer      = wp_get_referer();
		$redirect_url = add_query_arg(
			array(
				'nexura_success' => '1',
				'link'           => $slug,
			),
			$referer ? $referer : home_url( '/' )
		);
		wp_safe_redirect( $redirect_url );
		exit;
	}
	/**
	 * Render the user dashboard on frontend.
	 */
	public function render_user_dashboard( $atts ) {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Please login to view your dashboard.', 'nexura-short-links' ) . '</p>';
		}
		global $wpdb;
		$user_id = get_current_user_id();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$links   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links WHERE user_id = %d ORDER BY created_at DESC", $user_id ) );
		ob_start();
		?>
		<div class="nexura-user-dashboard">
			<h3><?php
 esc_html_e( 'Your Short Links', 'nexura-short-links' ); ?></h3>
			<?php
 if ( empty( $links ) ) : ?>
				<p><?php
 esc_html_e( 'You have not created any links yet.', 'nexura-short-links' ); ?></p>
			<?php
 else : ?>
				<table style="width: 100%; border-collapse: collapse; text-align: left;">
					<thead>
						<tr style="border-bottom: 2px solid #e2e8f0;">
							<th style="padding: 10px;"><?php
 esc_html_e( 'Short Link', 'nexura-short-links' ); ?></th>
							<th style="padding: 10px;"><?php
 esc_html_e( 'Destination', 'nexura-short-links' ); ?></th>
							<th style="padding: 10px;"><?php
 esc_html_e( 'Clicks', 'nexura-short-links' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
 foreach ( $links as $link ) : ?>
							<tr style="border-bottom: 1px solid #e2e8f0;">
								<td style="padding: 10px;">
									<a href="<?php
 echo esc_url( home_url( '/' . $link->slug ) ); ?>" target="_blank">
										<?php
 echo esc_html( $link->slug ); ?>
									</a>
								</td>
								<td style="padding: 10px;"><?php
 echo esc_url( $link->target_url ); ?></td>
								<td style="padding: 10px;"><?php
 echo absint( $link->clicks ); ?></td>
							</tr>
						<?php
 endforeach; ?>
					</tbody>
				</table>
			<?php
 endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
new Nexura_Short_Links_Shortcodes();
