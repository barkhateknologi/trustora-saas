<?php
/**
 * Trustora WA News Booster — Cloud Sync Module
 *
 * Integrates the WordPress plugin with the Trustora SaaS platform:
 *   - Validates license via cloud API (heartbeat)
 *   - Pushes usage stats hourly to cloud
 *   - Fetches and executes remote commands
 *   - Checks for plugin updates
 *
 * Add to wp-config.php:
 *   define('TWANB_CLOUD_API', 'https://trustora.io/api/v2');
 *
 * @package Trustora\WANewsBooster
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class TWANB_CloudSync {

	const OPTION_LICENSE  = 'twanb_license_data';
	const OPTION_HRTBEAT  = 'twanb_last_heartbeat';
	const HEARTBEAT_TTL   = DAY_IN_SECONDS;
	const STATS_INTERVAL  = HOUR_IN_SECONDS;
	const CLOUD_API       = TWANB_CLOUD_API; // from wp-config.php or plugin constant

	// ── Hooks ────────────────────────────────────────────────

	public static function register(): void {
		// Heartbeat: daily license check
		add_action( 'twanb_license_heartbeat', [ self::class, 'do_heartbeat' ] );
		if ( ! wp_next_scheduled( 'twanb_license_heartbeat' ) ) {
			wp_schedule_event( time(), 'daily', 'twanb_license_heartbeat' );
		}

		// Stats push: hourly
		add_action( 'twanb_push_analytics', [ self::class, 'push_usage_stats' ] );
		if ( ! wp_next_scheduled( 'twanb_push_analytics' ) ) {
			wp_schedule_event( time(), 'hourly', 'twanb_push_analytics' );
		}

		// Remote commands: check on every admin page load (lightweight)
		if ( is_admin() ) {
			add_action( 'admin_init', [ self::class, 'check_remote_commands' ] );
		}
	}

	// ── License Activation (called from License settings page) ───

	public static function activate( string $license_key ): array {
		$domain    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$timestamp = (string) time();
		$body      = wp_json_encode( [
			'license_key' => sanitize_text_field( $license_key ),
			'domain'      => $domain,
			'plugin_ver'  => TWANB_VERSION,
		] );

		$response = self::signed_request( '/license/activate', $body, $timestamp );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'message' => $response->get_error_message() ];
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$code = wp_remote_retrieve_response_code( $response );

		if ( $code !== 200 || empty( $data['success'] ) ) {
			return [
				'success' => false,
				'message' => $data['message'] ?? __( 'Aktivasi gagal. Periksa license key Anda.', 'trustora-wanb' ),
			];
		}

		// Store license data locally
		update_option( self::OPTION_LICENSE, [
			'key'        => $license_key,
			'status'     => $data['status']     ?? 'active',
			'plan'       => $data['plan']       ?? 'pro',
			'expires_at' => $data['expires_at'] ?? '',
			'days_left'  => $data['days_left']  ?? 365,
			'limits'     => $data['limits']     ?? [],
			'cached_at'  => time(),
		], false );

		update_option( self::OPTION_HRTBEAT, time(), false );

		return [
			'success' => true,
			'message' => __( 'Lisensi berhasil diaktifkan!', 'trustora-wanb' ),
			'data'    => $data,
		];
	}

	// ── Deactivate ───────────────────────────────────────────

	public static function deactivate(): array {
		$cached = (array) get_option( self::OPTION_LICENSE, [] );
		if ( empty( $cached['key'] ) ) {
			return [ 'success' => false, 'message' => 'Tidak ada lisensi aktif.' ];
		}

		$domain    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$timestamp = (string) time();
		$body      = wp_json_encode( [ 'license_key' => $cached['key'], 'domain' => $domain ] );

		self::signed_request( '/license/deactivate', $body, $timestamp );

		delete_option( self::OPTION_LICENSE );
		delete_option( self::OPTION_HRTBEAT );

		return [ 'success' => true, 'message' => 'Lisensi berhasil dideaktivasi.' ];
	}

	// ── Heartbeat (daily validation) ─────────────────────────

	public static function do_heartbeat(): void {
		$cached = (array) get_option( self::OPTION_LICENSE, [] );
		if ( empty( $cached['key'] ) ) return;

		$timestamp = (string) time();
		$body      = wp_json_encode( [
			'license_key' => $cached['key'],
			'domain'      => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'plugin_ver'  => TWANB_VERSION,
		] );

		$response = self::signed_request( '/license/validate', $body, $timestamp );
		if ( is_wp_error( $response ) ) return;

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['status'] ) ) return;

		// Update cached license data
		$cached['status']     = $data['status'];
		$cached['plan']       = $data['plan']       ?? $cached['plan'];
		$cached['expires_at'] = $data['expires_at'] ?? $cached['expires_at'];
		$cached['days_left']  = $data['days_left']  ?? $cached['days_left'];
		$cached['limits']     = $data['limits']      ?? $cached['limits'];
		$cached['cached_at']  = time();
		update_option( self::OPTION_LICENSE, $cached, false );
		update_option( self::OPTION_HRTBEAT, time(), false );

		// Process remote commands if any
		if ( ! empty( $data['commands'] ) ) {
			self::execute_commands( $data['commands'] );
		}
	}

	// ── Push usage stats ─────────────────────────────────────

	public static function push_usage_stats(): void {
		$cached = (array) get_option( self::OPTION_LICENSE, [] );
		if ( empty( $cached['key'] ) ) return;

		global $wpdb;
		$sent_today = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}twab_queue WHERE status='completed' AND DATE(processed_at) = %s",
			current_time( 'Y-m-d' )
		) );

		$domain    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$timestamp = (string) time();
		$body      = wp_json_encode( [
			'license_key' => $cached['key'],
			'domain'      => $domain,
			'subscribers' => TWANB_Subscriber::count( 'active' ),
			'sent'        => $sent_today,
			'failed'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}twab_queue WHERE status='failed' AND DATE(scheduled_at)=CURDATE()" ),
			'clicks'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}twab_clicks WHERE DATE(clicked_at)=CURDATE()" ),
			'plugin_ver'  => TWANB_VERSION,
			'wp_ver'      => get_bloginfo( 'version' ),
			'php_ver'     => PHP_VERSION,
		] );

		self::signed_request( '/license/usage', $body, $timestamp );
	}

	// ── Remote commands handler ───────────────────────────────

	public static function check_remote_commands(): void {
		// Only check once per hour
		$last_check = (int) get_transient( 'twanb_remote_cmd_check' );
		if ( $last_check && ( time() - $last_check ) < HOUR_IN_SECONDS ) return;

		$cached = (array) get_option( self::OPTION_LICENSE, [] );
		if ( empty( $cached['key'] ) ) return;

		$domain   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$response = wp_remote_get( self::CLOUD_API . '/license/remote-commands', [
			'timeout' => 8,
			'headers' => [
				'X-Domain'         => $domain,
				'X-Plugin-Version' => TWANB_VERSION,
			],
		] );

		set_transient( 'twanb_remote_cmd_check', time(), HOUR_IN_SECONDS );

		if ( is_wp_error( $response ) ) return;

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! empty( $data['commands'] ) ) {
			self::execute_commands( $data['commands'] );
		}
	}

	// ── Execute remote commands ───────────────────────────────

	private static function execute_commands( array $commands ): void {
		foreach ( $commands as $cmd ) {
			$command = sanitize_key( $cmd['command'] ?? '' );
			$payload = $cmd['payload'] ?? [];

			switch ( $command ) {
				case 'suspend':
					update_option( 'twanb_suspended', true );
					// Disable queue processing
					add_filter( 'twanb_queue_can_process', '__return_false' );
					break;

				case 'disable_features':
					$features = (array) ( $payload['features'] ?? [] );
					update_option( 'twanb_disabled_features', array_map( 'sanitize_key', $features ) );
					break;

				case 'push_config':
					foreach ( (array) $payload as $key => $value ) {
						$safe_key = 'twanb_' . sanitize_key( $key );
						// Only allow known config keys
						if ( in_array( $safe_key, [ 'twanb_auto_share_enabled', 'twanb_widget_enabled', 'twanb_ai_default_mode', 'twanb_default_gateway' ], true ) ) {
							update_option( $safe_key, $value );
						}
					}
					break;

				case 'announce':
					$message = sanitize_textarea_field( $payload['message'] ?? '' );
					if ( $message ) {
						update_option( 'twanb_admin_announcement', [
							'message'    => $message,
							'type'       => sanitize_key( $payload['type'] ?? 'info' ),
							'expires_at' => sanitize_text_field( $payload['expires_at'] ?? '' ),
						]);
					}
					break;

				case 'force_update':
					// Schedule plugin update via WP auto-updater
					delete_transient( 'twanb_update_info' );
					wp_schedule_single_event( time() + 60, 'wp_update_plugins' );
					break;
			}
		}
	}

	// ── Signed HTTP request ───────────────────────────────────

	private static function signed_request( string $endpoint, string $body_json, string $timestamp ): \WP_Error|array {
		$cached    = (array) get_option( self::OPTION_LICENSE, [] );
		$secret    = $cached['api_secret'] ?? get_option( 'twanb_api_secret', '' );
		$signature = hash_hmac( 'sha256', $timestamp . $body_json, $secret );
		$domain    = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		return wp_remote_post( self::CLOUD_API . $endpoint, [
			'timeout'     => 15,
			'headers'     => [
				'Content-Type'       => 'application/json',
				'X-Timestamp'        => $timestamp,
				'X-Signature'        => $signature,
				'X-Domain'           => $domain,
				'X-Plugin-Version'   => TWANB_VERSION,
			],
			'body'        => $body_json,
		] );
	}

	// ── License state helpers (used by plugin) ────────────────

	public static function is_valid(): bool {
		$cached = (array) get_option( self::OPTION_LICENSE, [] );
		if ( empty( $cached['key'] ) || empty( $cached['status'] ) ) return false;

		// Re-validate if cache is stale
		$cached_at = (int) ( $cached['cached_at'] ?? 0 );
		if ( ( time() - $cached_at ) > self::HEARTBEAT_TTL ) {
			self::do_heartbeat();
			$cached = (array) get_option( self::OPTION_LICENSE, [] );
		}

		$status  = $cached['status'] ?? '';
		$expires = $cached['expires_at'] ?? '';
		$expired = $expires && strtotime( $expires ) < time();

		return $status === 'active' && ! $expired;
	}

	public static function plan(): string {
		return strtolower( (string) ( get_option( self::OPTION_LICENSE, [] )['plan'] ?? 'starter' ) );
	}

	public static function limit( string $key ): int {
		$limits = (array) ( get_option( self::OPTION_LICENSE, [] )['limits'] ?? [] );
		$val    = $limits[ $key ] ?? 0;
		return is_numeric( $val ) ? (int) $val : 0;
	}

	public static function can( string $feature ): bool {
		$limits = (array) ( get_option( self::OPTION_LICENSE, [] )['limits'] ?? [] );
		return ! empty( $limits[ $feature ] );
	}

	public static function days_left(): int {
		$cached = (array) get_option( self::OPTION_LICENSE, [] );
		if ( empty( $cached['expires_at'] ) ) return 9999;
		return max( 0, (int) ceil( ( strtotime( $cached['expires_at'] ) - time() ) / DAY_IN_SECONDS ) );
	}
}
