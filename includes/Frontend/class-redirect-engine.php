<?php
/**
 * Redirect Engine
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Redirect_Engine {
	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'process_redirect' ), 1 );
	}
	/**
	 * Process the redirect if a short link matches.
	 */
	public function process_redirect() {
		if ( is_admin() ) {
			return;
		}
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$parsed_url  = wp_parse_url( $request_uri );
		$home_path    = wp_parse_url( home_url(), PHP_URL_PATH );
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( $home_path && strpos( $request_path, $home_path ) === 0 ) {
			$request_path = substr( $request_path, strlen( $home_path ) );
		}
		$slug = trim( $request_path, '/' );
		if ( empty( $slug ) ) {
			return;
		}
		global $wpdb;
		$table_name = $wpdb->prefix . 'nexura_links';
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		// Query for the slug and custom domain
		// First try exact match on custom domain, then fallback to empty custom domain
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$link = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links WHERE slug = %s AND custom_domain = %s AND status = 'active' LIMIT 1", $slug, $host ) );
		if ( ! $link ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$link = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links WHERE slug = %s AND (custom_domain = '' OR custom_domain IS NULL) AND status = 'active' LIMIT 1", $slug ) );
		}
		$settings   = get_option( 'nexura_settings', array() );
		$ip_address = $this->get_request_ip( $settings );
		// Check Blocked IPs
		$blocked_ips_str = isset( $settings['blocked_ips'] ) ? $settings['blocked_ips'] : '';
		if ( ! empty( $blocked_ips_str ) ) {
			// Handle comma or newline separated
			$blocked_ips_str = str_replace( ',', "\n", $blocked_ips_str );
			$blocked_ips     = array_map( 'trim', explode( "\n", str_replace( "\r", '', $blocked_ips_str ) ) );
			if ( in_array( $ip_address, $blocked_ips, true ) ) {
				wp_die( esc_html__( 'Access Denied', 'nexura-short-links' ), esc_html__( 'Access Denied', 'nexura-short-links' ), array( 'response' => 403 ) );
			}
		}
		if ( ! $link ) {
			return; // No active link found, let WordPress handle the 404 or routing normally
		}
		// Check Expiration
		if ( ! empty( $link->expire_at ) && current_time( 'Y-m-d H:i:s' ) > $link->expire_at ) {
			wp_die( esc_html__( 'This link has expired.', 'nexura-short-links' ), esc_html__( 'Link Expired', 'nexura-short-links' ), array( 'response' => 410 ) );
		}
		// Check Password Protection
		if ( ! empty( $link->password ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST['nexura_password'] ) && sanitize_text_field( wp_unslash( $_POST['nexura_password'] ) ) === $link->password ) {
				// Password correct, proceed
			} else {
				$this->render_password_form( $link );
				exit;
			}
		}
		// -------------------------------------------------------
		// Detect visitor device & country FIRST (needed for both
		// traffic routing AND click logging).
		// -------------------------------------------------------
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// Bot detection — skip routing & logging entirely for bots.
		if ( preg_match( '/bot|crawl|slurp|spider|mediapartners/i', $user_agent ) ) {
			// Still perform the redirect, just don't log.
			$this->do_redirect( $link, $parsed_url, $settings );
			return;
		}

		// Device detection.
		$device = 'Desktop';
		if ( preg_match( '/(Mobile|Android|iPhone|iPod|BlackBerry|Windows Phone)/i', $user_agent ) ) {
			$device = 'Mobile';
		} elseif ( preg_match( '/(Tablet|iPad|Playbook)/i', $user_agent ) ) {
			$device = 'Tablet';
		}

		// Country detection — skip external geo API if anonymise_all is active and no country routing rule exists.
		$anonymise          = isset( $settings['anonymise_clicks'] ) ? $settings['anonymise_clicks'] : 'do_not_anonymise';
		$needs_country_rule = false;
		if ( ! empty( $link->routing_rules ) ) {
			$parsed_rules = json_decode( $link->routing_rules, true );
			if ( is_array( $parsed_rules ) ) {
				foreach ( $parsed_rules as $r ) {
					if ( isset( $r['type'] ) && 'country' === $r['type'] ) {
						$needs_country_rule = true;
						break;
					}
				}
			}
		}
		if ( 'anonymise_all' === $anonymise && ! $needs_country_rule ) {
			$country = 'Anonymous';
		} else {
			$country = $this->get_visitor_country( $ip_address );
		}

		// Log the click
		if ( $link->is_tracking ) {
			$this->log_click( $link, $ip_address, $user_agent, $device, $country, $settings );
		}

		// Handle Traffic Routing
		$target_url = $link->target_url;
		if ( ! empty( $link->routing_rules ) ) {
			$rules = json_decode( $link->routing_rules, true );
			if ( is_array( $rules ) ) {
				foreach ( $rules as $rule ) {
					if ( 'country' === $rule['type'] && strtoupper( $country ) === strtoupper( $rule['value'] ) ) {
						$target_url = $rule['url'];
						break;
					} elseif ( 'device' === $rule['type'] && strtolower( $device ) === strtolower( $rule['value'] ) ) {
						$target_url = $rule['url'];
						break;
					}
				}
			}
		}
		// Forward URL parameters if enabled
		if ( $link->forward_params && ! empty( $parsed_url['query'] ) ) {
			$separator   = ( wp_parse_url( $target_url, PHP_URL_QUERY ) == null ) ? '?' : '&';
			$target_url .= $separator . $parsed_url['query'];
		}
		// UTM Presets
		$utms = array();
		if ( ! empty( $link->utm_source ) ) {
			$utms['utm_source'] = $link->utm_source;
		}
		if ( ! empty( $link->utm_medium ) ) {
			$utms['utm_medium'] = $link->utm_medium;
		}
		if ( ! empty( $link->utm_campaign ) ) {
			$utms['utm_campaign'] = $link->utm_campaign;
		}
		if ( ! empty( $link->utm_term ) ) {
			$utms['utm_term'] = $link->utm_term;
		}
		if ( ! empty( $link->utm_content ) ) {
			$utms['utm_content'] = $link->utm_content;
		}
		if ( ! empty( $utms ) ) {
			$separator   = ( wp_parse_url( $target_url, PHP_URL_QUERY ) == null ) ? '?' : '&';
			$target_url .= $separator . http_build_query( $utms );
		}
		if ( 'cloak' === $link->type ) {
			$this->render_cloak_page( $target_url, $link->title, $link->is_nofollow, $settings );
			exit;
		} elseif ( 'meta' === $link->type ) {
			$this->render_meta_page( $target_url, $link->title, $link->is_nofollow, $settings );
			exit;
		}
		$status_code = in_array( $link->type, array( '301', '302', '307' ), true ) ? (int) $link->type : 307;
		if ( $link->is_nofollow ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Short links intentionally redirect to external destinations.
		wp_redirect( $target_url, $status_code );
		exit;
	}
	/**
	 * Helper: perform the plain redirect for bots (no logging/routing).
	 *
	 * @param object $link        Link row object.
	 * @param array  $parsed_url  Parsed request URL.
	 * @param array  $settings    Plugin settings.
	 */
	private function do_redirect( $link, $parsed_url, $settings ) {
		$target_url = $link->target_url;
		if ( $link->forward_params && ! empty( $parsed_url['query'] ) ) {
			$separator   = ( wp_parse_url( $target_url, PHP_URL_QUERY ) == null ) ? '?' : '&';
			$target_url .= $separator . $parsed_url['query'];
		}
		if ( 'cloak' === $link->type ) {
			$this->render_cloak_page( $target_url, $link->title, $link->is_nofollow, $settings );
			exit;
		} elseif ( 'meta' === $link->type ) {
			$this->render_meta_page( $target_url, $link->title, $link->is_nofollow, $settings );
			exit;
		}
		$status_code = in_array( $link->type, array( '301', '302', '307' ), true ) ? (int) $link->type : 307;
		if ( $link->is_nofollow ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Short links intentionally redirect to external destinations.
		wp_redirect( $target_url, $status_code );
		exit;
	}
	/**
	 * Detect the visitor's country code (ISO 3166-1 alpha-2).
	 *
	 * Priority:
	 *  1. Cloudflare CF-IPCountry header (zero latency).
	 *  2. X-Country-Code header (some proxies / CDNs).
	 *  3. ip-api.com free JSON API with a 24-hour transient cache per IP.
	 *  4. Fallback: 'Unknown'.
	 *
	 * External service used: ip-api.com (https://ip-api.com)
	 * Data sent: visitor IP address. No API key required.
	 * Caching: result cached in WordPress transients for 24 hours per IP.
	 *
	 * @param string $ip_address Visitor IP address.
	 * @return string Two-letter country code or 'Unknown'.
	 */
	private function get_visitor_country( $ip_address ) {
		// 1. Cloudflare header — instant, no API call needed.
		if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			$cf_country = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) );
			if ( 'XX' !== $cf_country && 2 === strlen( $cf_country ) ) {
				return $cf_country;
			}
		}
		// 2. Generic header some load-balancers/CDNs set.
		if ( ! empty( $_SERVER['HTTP_X_COUNTRY_CODE'] ) ) {
			$hdr_country = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_COUNTRY_CODE'] ) ) );
			if ( 2 === strlen( $hdr_country ) ) {
				return $hdr_country;
			}
		}
		// Skip API for local / reserved IPs.
		if ( $this->is_local_ip( $ip_address ) ) {
			return 'Unknown';
		}
		// 3. ip-api.com — cached per IP for 24 hours.
		$transient_key = 'nexura_geo_' . md5( $ip_address );
		$cached        = get_transient( $transient_key );
		if ( false !== $cached ) {
			return $cached;
		}
		$response = wp_remote_get(
			'http://ip-api.com/json/' . rawurlencode( $ip_address ) . '?fields=countryCode',
			array(
				'timeout'    => 3,
				'user-agent' => 'nexura-short-links/' . NEXURA_SHORT_LINKS_VERSION,
			)
		);
		$country = 'Unknown';
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! empty( $body['countryCode'] ) && 2 === strlen( $body['countryCode'] ) ) {
				$country = strtoupper( $body['countryCode'] );
			}
		}
		// Cache for 24 hours — IP country rarely changes.
		set_transient( $transient_key, $country, DAY_IN_SECONDS );
		return $country;
	}
	/**
	 * Check whether an IP is a local / private / reserved address.
	 * We skip the geo API for these since they are not routable on the internet.
	 *
	 * @param string $ip IP address string.
	 * @return bool
	 */
	private function is_local_ip( $ip ) {
		return in_array(
			filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ),
			array( false, null ),
			true
		);
	}
	/**
	 * Render Password Form.
	 */
	private function render_password_form( $link ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$error = isset( $_POST['nexura_password'] ) ? '<p style="color:red; margin-bottom: 15px;">' . esc_html__( 'Incorrect password.', 'nexura-short-links' ) . '</p>' : '';
		$title = $link->title ? esc_html( $link->title ) : esc_html__( 'Protected Link', 'nexura-short-links' );
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html style="height: 100%;">
		<head>
			<title><?php echo esc_html( $title ); ?></title>
			<meta name="viewport" content="width=device-width, initial-scale=1">
		</head>
		<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif; background: #f1f5f9; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0;">
			<div class="nsl-box" style="background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); text-align: center; max-width: 400px; width: 90%;">
				<h2 style="margin-top:0; color: #1e293b;"><?php esc_html_e( 'Enter Password', 'nexura-short-links' ); ?></h2>
				<p style="color: #64748b; margin-bottom: 25px;"><?php esc_html_e( 'This link is password protected.', 'nexura-short-links' ); ?></p>
				<?php echo wp_kses_post( $error ); ?>
				<form method="post">
					<input type="password" name="nexura_password" placeholder="<?php esc_attr_e( 'Password', 'nexura-short-links' ); ?>" required style="width: 100%; padding: 12px; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 15px; box-sizing: border-box;">
					<button type="submit" style="background: #5b5cff; color: #fff; border: none; padding: 12px; border-radius: 6px; width: 100%; cursor: pointer; font-size: 16px; font-weight: 500;"><?php esc_html_e( 'Access Link', 'nexura-short-links' ); ?></button>
				</form>
			</div>
		</body>
		</html>
		<?php
	}
	/**
	 * Render Cloak Page (Iframe).
	 */
	private function render_cloak_page( $target_url, $title, $is_nofollow, $settings ) {
		$title = $title ? esc_html( $title ) : esc_html__( 'Loading...', 'nexura-short-links' );
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html>
		<head>
			<title><?php echo esc_html( $title ); ?></title>
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php if ( $is_nofollow ) : ?>
				<meta name="robots" content="noindex, nofollow">
			<?php endif; ?>
			<?php $this->render_tracking_pixels( $settings ); ?>
		</head>
		<body style="margin: 0; padding: 0; height: 100vh; overflow: hidden;">
			<iframe src="<?php echo esc_url( $target_url ); ?>" sandbox="allow-scripts allow-same-origin allow-forms allow-popups" style="width: 100%; height: 100%; border: none;"></iframe>
		</body>
		</html>
		<?php
	}
	/**
	 * Render Meta Refresh Page.
	 */
	private function render_meta_page( $target_url, $title, $is_nofollow, $settings ) {
		$title = $title ? esc_html( $title ) : esc_html__( 'Redirecting...', 'nexura-short-links' );
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html>
		<head>
			<title><?php echo esc_html( $title ); ?></title>
			<meta http-equiv="refresh" content="0;url=<?php echo esc_attr( $target_url ); ?>">
			<?php if ( $is_nofollow ) : ?>
				<meta name="robots" content="noindex, nofollow">
			<?php endif; ?>
			<?php $this->render_tracking_pixels( $settings ); ?>
		</head>
		<body>
			<p>If you are not redirected automatically, follow this <a href="<?php echo esc_url( $target_url ); ?>">link</a>.</p>
		</body>
		</html>
		<?php
	}
	/**
	 * Output tracking pixels (FB/GA) if configured.
	 */
	private function render_tracking_pixels( $settings ) {
		if ( ! empty( $settings['fb_pixel'] ) ) {
			$fb_id = esc_js( $settings['fb_pixel'] );
			?>
			<!-- Meta Pixel Code -->
			<?php echo '<scr' . 'ipt>'; ?>
			!function(f,b,e,v,n,t,s)
			{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
			n.callMethod.apply(n,arguments):n.queue.push(arguments)};
			if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
			n.queue=[];t=b.createElement(e);t.async=!0;
			t.src=v;s=b.getElementsByTagName(e)[0];
			s.parentNode.insertBefore(t,s)}(window, document,'script',
			'https://connect.facebook.net/en_US/fbevents.js');
			fbq('init', '<?php echo esc_js( $fb_id ); ?>');
			fbq('track', 'PageView');
			<?php echo '</scr' . 'ipt>'; ?>
			<noscript><img height='1' width='1' style='display:none' src='https://www.facebook.com/tr?id=<?php echo esc_attr( $fb_id ); ?>&ev=PageView&noscript=1'/></noscript>
			<!-- End Meta Pixel Code -->
			<?php
		}
		if ( ! empty( $settings['ga_id'] ) ) {
			$ga_id = esc_js( $settings['ga_id'] );
			?>
			<!-- Google Analytics -->
			<?php echo '<scr' . 'ipt async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $ga_id ) . '"></scr' . 'ipt>'; ?>
			<?php echo '<scr' . 'ipt>'; ?>
				window.dataLayer = window.dataLayer || [];
				function gtag(){dataLayer.push(arguments);}
				gtag('js', new Date());
				gtag('config', '<?php echo esc_js( $ga_id ); ?>');
			<?php echo '</scr' . 'ipt>'; ?>
			<!-- End Google Analytics -->
			<?php
		}
	}
	/**
	 * Helper to get Request IP Address based on settings.
	 */
	private function get_request_ip( $settings = array() ) {
		$ip_method = isset( $settings['get_ips_method'] ) ? $settings['get_ips_method'] : 'remote_addr';
		$ip_address = '';
		if ( 'recommended' === $ip_method ) {
			$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			if ( ! empty( $remote_addr ) && ! $this->is_local_ip( $remote_addr ) ) {
				$ip_address = $remote_addr;
			} elseif ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
				$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			} elseif ( ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
				$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) );
			} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
				$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			} else {
				$ip_address = $remote_addr;
			}
		} elseif ( 'x_forwarded' === $ip_method && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
		} elseif ( 'cloudflare' === $ip_method && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( 'x_real_ip' === $ip_method && ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) );
		} else {
			$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}
		// In some cases, HTTP_X_FORWARDED_FOR returns multiple IPs (comma separated). Get the first one.
		$ips = explode( ',', $ip_address );
		return trim( $ips[0] );
	}
	/**
	 * Log the click in the database.
	 *
	 * @param object $link       Link row object.
	 * @param string $ip_address Visitor IP address.
	 * @param string $user_agent Visitor user-agent string.
	 * @param string $device     Detected device type.
	 * @param string $country    Detected country code.
	 * @param array  $settings   Plugin settings.
	 */
	private function log_click( $link, $ip_address, $user_agent, $device, $country, $settings ) {
		global $wpdb;
		// Check IP Anonymisation before unique-click check & insert.
		$anonymise = isset( $settings['anonymise_clicks'] ) ? $settings['anonymise_clicks'] : 'do_not_anonymise';
		$is_unique = false;
		if ( 'do_not_anonymise' === $anonymise && ! empty( $ip_address ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$already_clicked = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}nexura_clicks WHERE link_id = %d AND ip_address = %s LIMIT 1", $link->id, $ip_address ) );
			$is_unique       = empty( $already_clicked );
		}
		// Update total (and unique) clicks
		if ( $is_unique ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}nexura_links SET clicks = clicks + 1, unique_clicks = unique_clicks + 1 WHERE id = %d", $link->id ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}nexura_links SET clicks = clicks + 1 WHERE id = %d", $link->id ) );
		}
		// Insert click log
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$host     = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$uri      = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// Parse browser & platform from user agent.
		// Order matters: more specific strings must be checked before generic ones.
		$browser  = 'Unknown';
		$platform = 'Unknown';
		if ( preg_match( '/MSIE|Trident/i', $user_agent ) ) {
			$browser = 'Internet Explorer';
		} elseif ( preg_match( '/Edg\//i', $user_agent ) ) {
			// Modern Chromium-based Edge sends "Edg/" (no trailing 'e').
			$browser = 'Edge';
		} elseif ( preg_match( '/Edge/i', $user_agent ) ) {
			// Legacy EdgeHTML.
			$browser = 'Edge';
		} elseif ( preg_match( '/OPR\//i', $user_agent ) ) {
			// Modern Opera (Chromium-based) sends "OPR/".
			$browser = 'Opera';
		} elseif ( preg_match( '/Opera/i', $user_agent ) ) {
			$browser = 'Opera';
		} elseif ( preg_match( '/Firefox/i', $user_agent ) ) {
			$browser = 'Firefox';
		} elseif ( preg_match( '/Chrome/i', $user_agent ) ) {
			// Must come after Edge and Opera checks.
			$browser = 'Chrome';
		} elseif ( preg_match( '/Safari/i', $user_agent ) ) {
			// Must come after Chrome check.
			$browser = 'Safari';
		}
		if ( preg_match( '/windows|win32/i', $user_agent ) ) {
			$platform = 'Windows';
		} elseif ( preg_match( '/macintosh|mac os x/i', $user_agent ) ) {
			$platform = 'Mac';
		} elseif ( preg_match( '/linux/i', $user_agent ) ) {
			$platform = 'Linux';
		} elseif ( preg_match( '/android/i', $user_agent ) ) {
			$platform = 'Android';
		} elseif ( preg_match( '/iphone|ipad|ipod/i', $user_agent ) ) {
			$platform = 'iOS';
		}
		// Apply IP / Personal Data Anonymisation
		if ( 'anonymise_all' === $anonymise ) {
			$ip_address = 'Anonymous';
			$referrer   = 'Anonymous';
			$user_agent = 'Anonymous';
			$country    = 'Anonymous';
			$browser    = 'Anonymous';
			$device     = 'Anonymous';
			$platform   = 'Anonymous';
		} elseif ( 'anonymise_ip' === $anonymise ) {
			$ip_address = 'Anonymous';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'nexura_clicks',
			array(
				'link_id'    => $link->id,
				'ip_address' => $ip_address,
				'country'    => $country,
				'browser'    => $browser,
				'device'     => $device,
				'platform'   => $platform,
				'host'       => $host,
				'uri'        => $uri,
				'referrer'   => $referrer,
				'user_agent' => $user_agent,
				'is_bot'     => 0,
			),
			array(
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
			)
		);
	}
}
new Nexura_Short_Links_Redirect_Engine();
