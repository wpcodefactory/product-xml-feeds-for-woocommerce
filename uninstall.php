<?php
/**
 * Product XML Feeds for WooCommerce - runs when the plugin is deleted on the Plugins screen.
 *
 * Does nothing unless "Remove feeds and files when the plugin is deleted" was turned on in Product Feeds > Settings, and
 * nothing while the other edition (free or Pro) is still installed: both use the same feeds. Classic feeds (their
 * settings and files) are never touched.
 *
 * @version 4.1.2
 * @since   4.1.2
 *
 * @author  WPFactory
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! function_exists( 'alg_wc_pxf_uninstall_site' ) ) {
	/**
	 * alg_wc_pxf_uninstall_site: removes the feeds, their files and the settings of one site.
	 *
	 * @version 4.1.2
	 * @since   4.1.2
	 */
	function alg_wc_pxf_uninstall_site() {
		global $wpdb;

		$settings = get_option( 'alg_pxf_settings', array() );
		if ( ! is_array( $settings ) || empty( $settings['remove_data'] ) ) {
			return;
		}

		$uploads = wp_upload_dir( null, false );
		$dir     = untrailingslashit( wp_normalize_path( $uploads['basedir'] ) ) . '/product-feeds';

		// Files a classic feed writes, in case one was pointed at this folder.
		$classic = array();
		$paths   = $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'alg\_products\_xml\_file\_path\_%' OR option_name LIKE 'alg\_products\_xml\_text\_file\_path\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $paths as $path ) {
			$classic[] = basename( wp_normalize_path( (string) $path ) );
		}

		$feeds = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'alg_pxf_feed'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array_map( 'intval', $feeds ) as $feed_id ) {
			$config = get_post_meta( $feed_id, '_alg_pxf_config', true );
			$slug   = is_array( $config ) && isset( $config['file_slug'] ) ? sanitize_title( (string) $config['file_slug'] ) : '';
			if ( '' !== $slug ) {
				foreach ( array( 'xml', 'csv', 'tsv', 'txt', 'jsonl' ) as $format ) {
					foreach ( array( '', '.gz' ) as $gz ) {
						foreach ( array( '', '.tmp', '.deleted' ) as $end ) {
							$name = $slug . '.' . $format . $gz . $end;
							if ( ! in_array( $name, $classic, true ) && is_file( $dir . '/' . $name ) ) {
								wp_delete_file( $dir . '/' . $name );
							}
						}
					}
				}
			}
			delete_transient( 'alg_pxf_issues_' . $feed_id );
			delete_transient( 'alg_pxf_issues_run_' . $feed_id );
			wp_delete_post( $feed_id, true );
		}

		// The folder goes only when nothing but its own index.php is left in it.
		$left = is_dir( $dir ) ? array_diff( (array) scandir( $dir ), array( '.', '..', 'index.php' ) ) : array( 'none' );
		if ( ! $left ) {
			wp_delete_file( $dir . '/index.php' );
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty folder in uploads.
		}

		foreach ( array( 'alg_wc_pxf_batch', 'alg_wc_pxf_scheduled', 'alg_wc_pxf_upload', 'alg_wc_pxf_ai_batch', 'alg_wc_pxf_alerts_check' ) as $hook ) {
			wp_unschedule_hook( $hook );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook );
			}
		}
		delete_option( 'alg_pxf_settings' );
		delete_option( 'alg_pxf_schedules_checked' );
		delete_option( 'alg_pxf_price_history_on' );
	}
}

$alg_wc_pxf_other_edition = false;
foreach ( array( 'product-xml-feeds-for-woocommerce', 'product-xml-feeds-for-woocommerce-pro' ) as $alg_wc_pxf_slug ) {
	$alg_wc_pxf_file = $alg_wc_pxf_slug . '/' . $alg_wc_pxf_slug . '.php';
	if ( WP_UNINSTALL_PLUGIN !== $alg_wc_pxf_file && file_exists( WP_PLUGIN_DIR . '/' . $alg_wc_pxf_file ) ) {
		$alg_wc_pxf_other_edition = true;
	}
}

if ( ! $alg_wc_pxf_other_edition ) {
	if ( is_multisite() ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $alg_wc_pxf_site ) {
			switch_to_blog( $alg_wc_pxf_site );
			alg_wc_pxf_uninstall_site();
			restore_current_blog();
		}
	} else {
		alg_wc_pxf_uninstall_site();
	}
}
