<?php
/**
 * GB_Plugin_Updater
 *
 * Drop-in private updater for a single plugin.
 * - Checks your server for info.json
 * - Injects update into WP core updater
 * - Handles “View details” modal
 *
 * Requirements:
 * - info.json hosted at one of:
 *   1) https://dev.gbogdanov.com/wp-admin/admin-ajax.php?action=getUpdateInfo&plugin_name={slug}
 *   2) https://dev.gbogdanov.com/wp-content/uploads/plugin_metadata/{slug}/info.json
 *
 * Optional (future): your info.json "download_url" can point to a guarded endpoint.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'GB_Plugin_Updater' ) ) {

	class GB_Plugin_Updater {

		/** @var string Full plugin file path, e.g., __FILE__ in main plugin file */
		protected $plugin_file;

		/** @var string Plugin basename, e.g., my-plugin/my-plugin.php */
		protected $plugin_basename;

		/** @var string Plugin slug/folder, e.g., my-plugin */
		protected $slug;

		/** @var string[] Ordered endpoints to try for info.json */
		protected $endpoints = [];

		/** @var string Transient key for caching info.json */
		protected $cache_key;

		/** @var int Cache TTL (seconds) */
		protected $cache_ttl = 1800; // 30 minutes

		/**
		 * @param string $plugin_file  Absolute path to main plugin file (use __FILE__)
		 * @param array  $args {
		 *   @type string   slug       Plugin folder/slug (dirname of plugin_basename). If omitted, inferred.
		 *   @type string[] endpoints  Custom list of info.json endpoints to try (overrides defaults).
		 *   @type int      cache_ttl  Cache ttl in seconds (default 1800).
		 * }
		 */
		public function __construct( $plugin_file, array $args = [] ) {
			$this->plugin_file     = $plugin_file;
			$this->plugin_basename = plugin_basename( $plugin_file );
			$this->slug            = ! empty( $args['slug'] ) ? sanitize_title( $args['slug'] ) : dirname( $this->plugin_basename );
			$this->cache_key       = 'gb_upd_' . md5( $this->slug );
			if ( isset( $args['cache_ttl'] ) ) {
				$this->cache_ttl = max( 60, (int) $args['cache_ttl'] );
			}

			$default_endpoints = [
				add_query_arg( [
					'action'      => 'getUpdateInfo',
					'plugin_name' => rawurlencode( $this->slug ),
				], 'https://dev.gbogdanov.com/wp-admin/admin-ajax.php' ),
				'https://dev.gbogdanov.com/wp-content/uploads/plugin_metadata/' . rawurlencode( $this->slug ) . '/info.json',
			];

			$this->endpoints = ! empty( $args['endpoints'] ) && is_array( $args['endpoints'] )
				? array_values( array_filter( $args['endpoints'] ) )
				: $default_endpoints;

			// Hooks
			add_filter( 'pre_set_site_transient_update_plugins', [ $this, 'check_for_update' ] );
			add_filter( 'plugins_api', [ $this, 'plugins_api' ], 10, 3 );

			// Clear cache when user presses "Check again"
			add_action( 'upgrader_process_complete', [ $this, 'flush_cache' ], 10, 0 );
			add_action( 'load-update-core.php', [ $this, 'maybe_flush_on_check' ] );
		}

		/** Flush cached info when user requests a manual check. */
		public function maybe_flush_on_check() {
			if ( isset( $_GET['force-check'] ) ) {
				$this->flush_cache();
			}
		}

		/** Remove transient cache. */
		public function flush_cache() {
			delete_site_transient( $this->cache_key );
		}

		/** Get current installed version. */
		protected function get_local_version() {
			$data = get_file_data( WP_PLUGIN_DIR . '/' . $this->plugin_basename, [ 'Version' => 'Version' ], 'plugin' );
			return isset( $data['Version'] ) ? $data['Version'] : '';
		}

		/** Try fetching info.json from endpoints (with caching). */
		protected function get_remote_info() {
			$cached = get_site_transient( $this->cache_key );
			if ( is_array( $cached ) && isset( $cached['version'] ) ) {
				return $cached;
			}

			foreach ( $this->endpoints as $url ) {
				$resp = wp_remote_get( $url, [ 'timeout' => 12, 'redirection' => 3 ] );
				if ( is_wp_error( $resp ) ) { continue; }
				$code = wp_remote_retrieve_response_code( $resp );
				if ( $code < 200 || $code >= 300 ) { continue; }
				$body = wp_remote_retrieve_body( $resp );
				$data = json_decode( $body, true );
				if ( is_array( $data ) && ! empty( $data['version'] ) ) {
					set_site_transient( $this->cache_key, $data, $this->cache_ttl );
					return $data;
				}
			}
			return null;
		}

		/** Inject update info into WP core updater. */
		public function check_for_update( $transient ) {
			if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
				return $transient;
			}

			$local = $this->get_local_version();
			if ( ! $local ) { return $transient; }

			$info = $this->get_remote_info();
			if ( ! is_array( $info ) ) { return $transient; }

			if ( version_compare( $info['version'], $local, '>' ) ) {
				$obj = (object) [
					'slug'        => $this->slug,
					'plugin'      => $this->plugin_basename,
					'new_version' => $info['version'],
					'package'     => isset( $info['download_url'] ) ? esc_url_raw( $this->augment_download_url( $info['download_url'], $local, $info['version'] ) ) : '',
					'url'         => isset( $info['homepage'] ) ? esc_url_raw( $info['homepage'] ) : '',
					'tested'      => isset( $info['tested'] ) ? $info['tested'] : '',
					'requires'    => isset( $info['requires'] ) ? $info['requires'] : '',
				];

				$transient->response[ $this->plugin_basename ] = $obj;
			}
			return $transient;
		}

		/**
		 * Populate the "View details" modal from info.json
		 */
		public function plugins_api( $result, $action, $args ) {
			if ( 'plugin_information' !== $action || empty( $args->slug ) || $args->slug !== $this->slug ) {
				return $result;
			}

			$info = $this->get_remote_info();
			if ( ! is_array( $info ) ) { return $result; }

			$obj = new stdClass();
			$obj->name          = isset( $info['name'] ) ? $info['name'] : $this->slug;
			$obj->slug          = $this->slug;
			$obj->version       = $info['version'];
			$obj->author        = isset( $info['author'] ) ? $info['author'] : '';
			$obj->homepage      = isset( $info['homepage'] ) ? $info['homepage'] : '';
			$obj->requires      = isset( $info['requires'] ) ? $info['requires'] : '';
			$obj->tested        = isset( $info['tested'] ) ? $info['tested'] : '';
			$obj->sections      = isset( $info['sections'] ) && is_array( $info['sections'] ) ? $info['sections'] : [ 'description' => '' ];
			$obj->download_link = isset( $info['download_url'] ) ? esc_url_raw( $this->augment_download_url( $info['download_url'], $this->get_local_version(), $info['version'] ) ) : '';

			return $obj;
		}

		/**
		 * Optionally append context (domain/versions) to your download URL for future licensing.
		 * If the URL already has a query string, we append; otherwise we add one.
		 */
		protected function augment_download_url( $url, $old_version, $new_version ) {
			$domain = parse_url( home_url(), PHP_URL_HOST );
			$args   = [
				'domain'      => $domain,
				'plugin_name' => $this->slug,
				'old_version' => $old_version,
				'new_version' => $new_version,
			];
			$has_query = ( false !== strpos( $url, '?' ) );
			return $has_query ? add_query_arg( $args, $url ) : $url . '?' . http_build_query( $args );
		}
	}
}
