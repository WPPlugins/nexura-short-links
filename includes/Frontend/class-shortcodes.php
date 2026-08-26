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
			$slug = wp_generate_password( 6, false, false );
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
		$redirect_url = add_query_arg(
			array(
				'nexura_success' => '1',
				'link'        => $slug,
			),
			wp_get_referer()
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
