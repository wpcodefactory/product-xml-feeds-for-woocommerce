<?php
/**
 * The audit fixes of 2026-12-28: new feeds get the corrections, feeds made before keep the old behaviour, severities on
 * the screens, settings that did nothing, the Rules and EU screen, the uninstall file.
 * Run: wp eval-file tests/v2/audit-fixes-test.php   (test only; not shipped)
 */
defined( 'ABSPATH' ) || exit;
wp_set_current_user( 1 );
foreach ( array( 'class-alg-wc-pxf-admin-ui.php', 'class-alg-wc-pxf-admin.php' ) as $pxf_file ) { // WP-CLI does not load the admin classes.
	require_once WP_PLUGIN_DIR . '/product-xml-feeds-for-woocommerce-pro/includes/v2/admin/' . $pxf_file;
}
$pass = 0;
$fail = 0;
$ok   = function ( $cond, $label, $got = null ) use ( &$pass, &$fail ) {
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( $cond || null === $got ? '' : ' | got ' . wp_json_encode( $got ) ) . "\n";
	$cond ? $pass++ : $fail++;
};
$made = array();
$feed = function ( array $config, $old = false ) use ( &$made ) {
	$id = Alg_WC_PXF_Feeds::create( array( 'name' => 'Audit test', 'channel' => isset( $config['channel'] ) ? $config['channel'] : 'google', 'country' => 'DE' ) );
	Alg_WC_PXF_Feeds::save_config( $id, $config );
	if ( $old ) {
		// As saved by 4.1.1: no 'corrected' key at all.
		$raw = get_post_meta( $id, '_alg_pxf_config', true );
		unset( $raw['corrected'] );
		update_post_meta( $id, '_alg_pxf_config', $raw );
	}
	$made[] = $id;
	return $id;
};
$ids = function ( $id ) {
	$args = Alg_WC_PXF_Engine::query_args( $id, Alg_WC_PXF_Feeds::get_config( $id ) );
	return array_map( 'intval', get_posts( array_merge( $args, array( 'posts_per_page' => -1 ) ) ) );
};
$put = function ( $id, array $config ) {
	return Alg_WC_PXF_Admin::rest( 'PUT', '/feeds/' . $id, array( 'config' => $config ) );
};

// Bug 3: sale filter with products left out by ID.
$a = new WC_Product_Simple();
$a->set_name( 'Audit sale A' );
$a->set_regular_price( '20' );
$a->set_sale_price( '10' );
$a->set_status( 'publish' );
$a_id = $a->save();
$b = new WC_Product_Simple();
$b->set_name( 'Audit sale B' );
$b->set_regular_price( '20' );
$b->set_sale_price( '10' );
$b->set_status( 'publish' );
$b_id = $b->save();
delete_transient( 'wc_products_onsale' );
$filters = array( 'on_sale' => 'yes', 'exclude_ids' => array( $a_id ) );
$new     = $feed( array( 'filters' => $filters ) );
$old     = $feed( array( 'filters' => $filters ), true );
$ok( 'new' === Alg_WC_PXF_Feeds::get_config( $new )['corrected'], 'new feed carries the corrections' );
$ok( '' === Alg_WC_PXF_Feeds::get_config( $old )['corrected'], 'feed saved by 4.1.1 does not' );
$ok( ! in_array( $a_id, $ids( $new ), true ) && in_array( $b_id, $ids( $new ), true ), 'new feed: left-out sale product is out, the other one is in' );
$ok( in_array( $a_id, $ids( $old ), true ), 'old feed: the query is the same as before' );
$put( $old, array( 'schedule' => 'manual' ) );
$ok( in_array( $a_id, $ids( $old ), true ), 'old feed: saving another setting changes nothing' );
$put( $old, array( 'corrected' => '1' ) );
$ok( 'yes' === Alg_WC_PXF_Feeds::get_config( $old )['corrected'] && ! in_array( $a_id, $ids( $old ), true ), 'old feed: the merchant can turn the corrections on' );
$put( $old, array( 'corrected' => '0' ) );
$ok( '' === Alg_WC_PXF_Feeds::get_config( $old )['corrected'] && in_array( $a_id, $ids( $old ), true ), 'old feed: and off again' );
$only = $feed( array( 'filters' => array( 'on_sale' => 'yes', 'exclude_ids' => array_map( 'intval', wc_get_product_ids_on_sale() ) ) ) );
$ok( array() === $ids( $only ), 'new feed: every sale product left out gives an empty query, not all products' );

// Bug 4: approved AI brand.
update_post_meta( $b_id, '_alg_pxf_ai_attrs', wp_json_encode( array( 'brand' => 'Northpeak', 'color' => 'Black' ) ) );
update_post_meta( $b_id, '_alg_pxf_ai_attrs_status', 'approved' );
$m_new = Alg_WC_PXF_Product_Data::model( wc_get_product( $b_id ), Alg_WC_PXF_Feeds::get_config( $new ) );
$m_old = Alg_WC_PXF_Product_Data::model( wc_get_product( $b_id ), Alg_WC_PXF_Feeds::get_config( $old ) );
$ok( 'Northpeak' === $m_new['brand'] && 'Black' === $m_new['color'], 'new feed: approved AI brand and color are used' );
$ok( '' === $m_old['brand'] && 'Black' === $m_old['color'], 'old feed: AI color as before, no AI brand' );
$map = Alg_WC_PXF_Feeds::get_config( $new );
$map['mapping'] = array( 'brand' => array( 'type' => 'static', 'key' => '', 'value' => 'House', 'prefix' => '', 'suffix' => '' ) );
$item = Alg_WC_PXF_Mapper::item( Alg_WC_PXF_Product_Data::model( wc_get_product( $b_id ), $map ), Alg_WC_PXF_Channels::get( 'google' ), $map );
$ok( 'House' === $item['brand'], 'new feed: the brand the merchant set on the Fields tab wins over AI', $item['brand'] );
update_post_meta( $b_id, '_alg_pxf_ai_attrs_status', 'suggested' );
$m_new = Alg_WC_PXF_Product_Data::model( wc_get_product( $b_id ), Alg_WC_PXF_Feeds::get_config( $new ) );
$ok( '' === $m_new['brand'], 'new feed: a brand that is not approved is not used' );

// Bug 5: severity_of() agrees with check() for every channel field.
$wrong = array();
foreach ( Alg_WC_PXF_Channels::all() as $ch => $spec ) {
	foreach ( Alg_WC_PXF_Validator::check( array(), array(), $spec ) as $issue ) {
		$code = sanitize_key( $issue['code'] );
		if ( Alg_WC_PXF_Validator::severity_of( $code, (array) $spec['fields'] ) !== $issue['severity'] ) {
			$wrong[] = "$ch:$code";
		}
	}
}
$ok( array() === $wrong, 'severity on the screens is the one check() gives, in every channel', $wrong );
$google = Alg_WC_PXF_Channels::get( 'google' );
$rec    = key( array_filter( $google['fields'], function ( $f ) { return isset( $f['required'] ) && 'recommended' === $f['required']; } ) );
$sum    = Alg_WC_PXF_Validator::summary( array( 'missing_' . $rec => 4, 'missing_title' => 1 ), 5, $google['fields'] );
$ok( 1 === $sum['errors'] && 4 === $sum['warnings'], "summary: a missing recommended field ($rec) is a warning, a required one an error", $sum['errors'] );
$ok( 'error' === Alg_WC_PXF_Validator::severity_of( 'price_zero' ) && 'warning' === Alg_WC_PXF_Validator::severity_of( 'too_long_title' ), 'other codes as before' );

// Bug 2: settings.
$option = get_option( 'alg_pxf_settings', '__none__' );
update_option( 'alg_pxf_settings', array( 'batch_size' => 100, 'server_cron' => true, 'remove_on_uninstall' => true ) );
$ok( empty( Alg_WC_PXF_Admin::settings()['remove_data'] ), 'a tick saved before 4.1.2, when it did nothing, does not delete anything now' );
$html = ( function () { // Own scope: the view sets variables such as $ok.
	ob_start();
	include WP_PLUGIN_DIR . '/product-xml-feeds-for-woocommerce-pro/includes/v2/admin/views/settings.php';
	return ob_get_clean();
} )();
$ok( false === strpos( $html, 'settings[server_cron]' ) && false !== strpos( $html, 'WordPress cron' ), 'settings screen: cron is a status line, no switch' );
$ok( false !== strpos( $html, 'settings[remove_data]' ) && false === strpos( $html, 'settings[remove_on_uninstall]' ), 'settings screen: the delete switch uses the new key' );

// Bug 1: rules and EU settings through the screen.
$channel = Alg_WC_PXF_Channels::get( 'google' );
$rid     = $feed( array( 'mapping' => array() ) );
$put( $rid, array( 'rules' => array( '_form' => '1', '0' => array(
	'enabled' => '1',
	'match'   => 'all',
	'if'      => array( '0' => array( 'field' => 'model.price', 'op' => 'lt', 'value' => '25' ) ),
	'then'    => array( '1000' => array( 'action' => 'append', 'field' => 'title', 'find' => '', 'value' => ' - Deal' ), '1001' => array( 'action' => 'set', 'field' => 'custom_label_0', 'value' => '<b>low</b>' ) ),
	'stop'    => '0',
) ) ) );
$saved = Alg_WC_PXF_Feeds::get_config( $rid )['rules'];
$ok( 1 === count( $saved ) && ' - Deal' === $saved[0]['then'][0]['value'], 'rules from the screen are saved, spaces kept', $saved );
$ok( 'low' === $saved[0]['then'][1]['value'], 'rules: HTML is removed', $saved[0]['then'][1]['value'] );
$prev = Alg_WC_PXF_Admin::rest( 'GET', '/feeds/' . $rid . '/preview', array( 'product' => $a_id ) );
$ok( 'Audit sale A - Deal' === $prev['item']['title'], 'rules: the preview shows the changed title', $prev['item']['title'] );
$put( $rid, array( 'rules' => array( '_form' => '1', '5' => array( 'enabled' => '1', 'if' => array(), 'then' => array( array( 'action' => 'exclude' ) ) ) ) ) );
$prev = Alg_WC_PXF_Admin::rest( 'GET', '/feeds/' . $rid . '/preview', array( 'product' => $a_id ) );
$ok( ! isset( $prev['item']['_exclude'] ) && 'left_out_by_rule' === $prev['issues'][0]['code'], 'rules: the preview says that a rule leaves the product out' );
$put( $rid, array( 'rules' => array( '_form' => '1', '5' => array( 'enabled' => '0', 'if' => array(), 'then' => array( array( 'action' => 'exclude' ) ) ) ) ) );
$prev = Alg_WC_PXF_Admin::rest( 'GET', '/feeds/' . $rid . '/preview', array( 'product' => $a_id ) );
$ok( 'left_out_by_rule' !== ( $prev['issues'][0]['code'] ?? '' ), 'rules: a rule that is switched off does nothing' );
$put( $rid, array( 'rules' => array( '_form' => '1' ) ) );
$ok( array() === Alg_WC_PXF_Feeds::get_config( $rid )['rules'], 'rules: deleting the last rule saves an empty list' );

$odd = array( 7 => array( 'if' => array( array( 'field' => 'shipping.price', 'op' => 'gt', 'value' => ' 5 ' ) ), 'then' => array( array( 'action' => 'clear', 'field' => 'shipping' ) ), 'note' => 'kept' ) );
$raw = get_post_meta( $rid, '_alg_pxf_config', true );
$raw['rules'] = $odd;
$raw['eu']    = array( 'unit_pricing' => 'yes' );
update_post_meta( $rid, '_alg_pxf_config', $raw );
$put( $rid, array( 'rules' => array( '_form' => '0', '0' => array( 'enabled' => '1' ) ), 'eu' => array( '_form' => '1', 'omnibus' => '0', 'omnibus_drop_sale' => '1', 'omnibus_was_price' => '0', 'unit_pricing' => '1', 'unit_base' => 'small', 'energy_label' => '0' ) ) );
$raw = get_post_meta( $rid, '_alg_pxf_config', true );
$ok( $odd === $raw['rules'], 'rules not changed on the screen stay exactly as saved', $raw['rules'] );
$ok( array( 'unit_pricing' => 'yes' ) === $raw['eu'], 'EU settings not changed on the screen stay exactly as saved', $raw['eu'] );
ob_start();
Alg_WC_PXF_Pro_Rules::pane( $rid, Alg_WC_PXF_Feeds::get_config( $rid ) );
$html = ob_get_clean();
$ok( false !== strpos( $html, '<option value="shipping.price" selected>' ), 'rules: a field the list does not know stays selected' );
$put( $rid, array( 'eu' => array( '_form' => '1', 'omnibus' => '0', 'omnibus_drop_sale' => '1', 'unit_pricing' => '1', 'unit_base' => 'large', 'energy_label' => '1', 'junk' => 'x' ) ) );
$eu = Alg_WC_PXF_Feeds::get_config( $rid )['eu'];
$ok( true === $eu['unit_pricing'] && 'large' === $eu['unit_base'] && true === $eu['energy_label'] && ! isset( $eu['junk'] ) && ! isset( $eu['_form'] ), 'EU settings from the screen are saved', $eu );
update_post_meta( $a_id, 'unit', '500 g' );
update_post_meta( $a_id, '_alg_pxf_eprel', '123456' );
$prev = Alg_WC_PXF_Admin::rest( 'GET', '/feeds/' . $rid . '/preview', array( 'product' => $a_id ) );
$ok( ! empty( $prev['item']['unit_pricing_measure'] ) && ! empty( $prev['item']['certification'] ), 'EU: unit price and energy label are in the preview', $prev['item'] );

// Custom template screen: the first Save must never empty a feed that runs on the built-in template.
$cid  = $feed( array( 'channel' => 'custom' ) );
$raw  = get_post_meta( $cid, '_alg_pxf_config', true );
$ok( array() === $raw['custom_template'], 'custom template feed starts on the built-in template' );
$html = ( function () use ( $cid ) {
	$_GET = array( 'page' => 'alg-pxf', 'view' => 'edit', 'feed' => $cid );
	ob_start();
	include WP_PLUGIN_DIR . '/product-xml-feeds-for-woocommerce-pro/includes/v2/admin/views/edit.php';
	return ob_get_clean();
} )();
$built = Alg_WC_PXF_Mapper::custom_template( 'item', array() );
$ok( '' !== $built && false !== strpos( $html, esc_textarea( $built ) ), 'custom template screen shows the template in use' );
$lf   = function ( $part ) {
	return str_replace( "\r\n", "\n", Alg_WC_PXF_Mapper::custom_template( $part, array() ) );
};
$put( $cid, array( 'custom_template' => array( 'header' => $lf( 'header' ), 'item' => $lf( 'item' ), 'footer' => $lf( 'footer' ) ) ) );
$ok( array() === Alg_WC_PXF_Feeds::get_config( $cid )['custom_template'], 'saving it unchanged keeps the feed on the built-in template' );
$put( $cid, array( 'custom_template' => array( 'item' => "\r\n<a>[alg_product_id]</a>\r\n" ) ) );
$put( $cid, array( 'custom_template' => array( 'item' => "\n<a>[alg_product_id]</a>\n" ) ) );
$ok( "\r\n<a>[alg_product_id]</a>\r\n" === Alg_WC_PXF_Feeds::get_config( $cid )['custom_template']['item'], 'own template: other line ends from the browser change nothing' );
$put( $cid, array( 'custom_template' => array( 'item' => '<b>[alg_product_id]</b>' ) ) );
$ok( '<b>[alg_product_id]</b>' === Alg_WC_PXF_Feeds::get_config( $cid )['custom_template']['item'], 'own template: a real change is saved' );

// The uninstall file.
$count = function () {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'alg_pxf_feed'" ); // phpcs:ignore
};
$classic = function () {
	global $wpdb;
	return md5( wp_json_encode( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'alg\\_product%' ORDER BY option_name", ARRAY_A ) ) ); // phpcs:ignore
};
$dir = Alg_WC_PXF_Feeds::dir();
Alg_WC_PXF_Feeds::ensure_dir();
$file = Alg_WC_PXF_Feeds::file_path( $rid );
file_put_contents( $file, '<x/>' );
file_put_contents( $dir . '/someone-else.xml', '<x/>' );
$twin = Alg_WC_PXF_Feeds::file_path( $new );
file_put_contents( $twin, '<classic/>' );
update_option( 'alg_products_xml_file_path_9', 'wp-content/uploads/product-feeds/' . basename( $twin ) );
defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'product-xml-feeds-for-woocommerce-pro/product-xml-feeds-for-woocommerce-pro.php' );
$had = $count();
$c   = $classic();
require WP_PLUGIN_DIR . '/product-xml-feeds-for-woocommerce-pro/uninstall.php';
$ok( $had === $count() && file_exists( $file ), 'uninstall: nothing is deleted without the new switch, also with the old tick saved' );
if ( getenv( 'PXF_UNINSTALL' ) ) { // Deletes every new feed on the site: only on a site that is restored afterwards.
	update_option( 'alg_pxf_settings', array( 'remove_data' => true ) );
	alg_wc_pxf_uninstall_site();
	$ok( 0 === $count() && ! file_exists( $file ), 'uninstall: with the switch on, feeds and their files are deleted' );
	$ok( file_exists( $dir . '/someone-else.xml' ) && file_exists( $twin ), 'uninstall: other files, also one a classic feed writes, stay' );
	$ok( $c === $classic(), 'uninstall: classic settings are untouched' );
	$ok( false === get_option( 'alg_pxf_settings' ), 'uninstall: the settings are deleted' );
}

// Clean up.
delete_option( 'alg_products_xml_file_path_9' );
wp_delete_file( $dir . '/someone-else.xml' );
wp_delete_file( $twin );
foreach ( $made as $id ) {
	Alg_WC_PXF_Feeds::delete( $id );
}
foreach ( glob( $dir . '/*.deleted' ) as $f ) {
	wp_delete_file( $f );
}
wp_delete_post( $a_id, true );
wp_delete_post( $b_id, true );
delete_transient( 'wc_products_onsale' );
'__none__' === $option ? delete_option( 'alg_pxf_settings' ) : update_option( 'alg_pxf_settings', $option );
echo "TOTAL pass=$pass fail=$fail\n";
