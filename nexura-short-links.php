<?php
/**
 * Plugin Name:       Nexura Short Links – URL Shortener, Redirects, QR Codes & Link Analytics
 * Plugin URI:        https://wordpress.org/plugins/nexura-short-links/
 * Description:       100% Free URL Shortener & Link Management. Create short links, custom domains, QR codes, UTM parameters, and track advanced analytics.
 * Version:           1.0.1
 * Author:            Nexura Security
 * Author URI:        https://nexurasecurity.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nexura-short-links
 * Domain Path:       /languages
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
// Define Plugin Constants
define( 'NEXURA_SHORT_LINKS_VERSION', '1.0.1' );
define( 'NEXURA_SHORT_LINKS_FILE', __FILE__ );
define( 'NEXURA_SHORT_LINKS_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEXURA_SHORT_LINKS_URL', plugin_dir_url( __FILE__ ) );
/**
 * Main Plugin Class
 */
final class Nexura_Short_Links {
	/**
	 * Instance of this class.
	 */
	private static $instance = null;
	/**
	 * Return an instance of this class.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->includes();
		$this->init_hooks();
	}
	/**
	 * Include required files.
	 */
	private function includes() {
		// Database Schema
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Database/class-db-schema.php';
		// Admin
		if ( is_admin() ) {
			require_once NEXURA_SHORT_LINKS_DIR . 'includes/Admin/class-admin-menu.php';
			require_once NEXURA_SHORT_LINKS_DIR . 'includes/Admin/class-auto-generator.php';
		}
		// Email Digest (must also load on WP-Cron, where is_admin() is false)
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Admin/class-email-digest.php';
		// Frontend (Redirection Engine & Shortcodes)
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Frontend/class-redirect-engine.php';
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Frontend/class-shortcodes.php';
		// Analytics
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Analytics/class-click-tracker.php';
	}
	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		register_activation_hook( __FILE__, array( $this, 'activate' ) );
		add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );
	}
	/**
	 * Run database schema upgrade only when the plugin version changes.
	 */
	public function maybe_upgrade() {
		$installed_version = get_option( 'nexura_db_version', '0' );
		if ( version_compare( $installed_version, NEXURA_SHORT_LINKS_VERSION, '<' ) ) {
			Nexura_Short_Links_DB_Schema::install();
			update_option( 'nexura_db_version', NEXURA_SHORT_LINKS_VERSION );
		}
	}
	/**
	 * Plugin activation hook.
	 */
	public function activate() {
		Nexura_Short_Links_DB_Schema::install();
		update_option( 'nexura_db_version', NEXURA_SHORT_LINKS_VERSION );
	}
}
/**
 * Initialize the plugin.
 */
function nexura_short_links() {
	return Nexura_Short_Links::get_instance();
}
// Kick off the plugin
nexura_short_links();
