<?php
/**
 * Tests for the 4.1 channels BestPrice (GR), Heureka (CZ, SK) and Ceneo (PL): REST list, specs, mapper values,
 * validator rules, the XML writers, sample files and a full run of each through REST.
 *
 * Run on a test site: wp eval-file wp-content/plugins/product-xml-feeds-for-woocommerce-pro/tests/v2/channels-4.1-test.php
 * Prints one PASS or FAIL line per check and a total. Every change it makes to products is undone at the end, and the
 * feeds it creates are deleted.
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$pxf_pass = 0;
$pxf_fail = 0;
$pxf_t    = function ( $name, $ok, $detail = '' ) use ( &$pxf_pass, &$pxf_fail ) {
	if ( $ok ) {
		$pxf_pass++;
		echo 'PASS ' . $name . "\n";
	} else {
		$pxf_fail++;
		echo 'FAIL ' . $name . ( '' !== $detail ? ' :: ' . ( is_string( $detail ) ? $detail : wp_json_encode( $detail, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n";
	}
};

if ( ! class_exists( 'Alg_WC_PXF_Channels' ) || ! class_exists( 'Alg_WC_PXF_Engine' ) || ! class_exists( 'Alg_WC_PXF_Validator' ) ) {
	echo "FAIL modules channels, engine or validator not loaded\n";
	return;
}

$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin ? $admin->ID : 1 );

$pxf_req = function ( $method, $route, $params = array() ) {
	$r = new WP_REST_Request( $method, '/alg-pxf/v1' . $route );
	foreach ( $params as $k => $v ) {
		$r->set_param( $k, $v );
	}
	$res = rest_do_request( $r );
	return array( $res->get_status(), $res->get_data() );
};
$pxf_id = function ( $sku ) {
	return (int) wc_get_product_id_by_sku( $sku );
};
$pxf_model = function ( $id, $config = array() ) {
	return Alg_WC_PXF_Product_Data::model( wc_get_product( $id ), $config );
};
$pxf_codes = function ( $issues ) {
	return wp_list_pluck( $issues, 'code' );
};

$new = array(
	'bestprice' => array( 'country' => 'GR', 'countries' => array( 'GR' ), 'root' => 'store', 'item' => 'product', 'encoding' => 'ISO-8859-7', 'id' => 'productId', 'title' => 'title', 'link' => 'productURL', 'price' => 'price', 'avail' => 'availability', 'gtin' => 'EAN' ),
	'heureka'   => array( 'country' => 'CZ', 'countries' => array( 'CZ', 'SK' ), 'root' => 'SHOP', 'item' => 'SHOPITEM', 'encoding' => 'UTF-8', 'id' => 'ITEM_ID', 'title' => 'PRODUCTNAME', 'link' => 'URL', 'price' => 'PRICE_VAT', 'avail' => 'DELIVERY_DATE', 'gtin' => 'EAN' ),
	'ceneo'     => array( 'country' => 'PL', 'countries' => array( 'PL' ), 'root' => 'offers', 'item' => 'o', 'encoding' => 'UTF-8', 'id' => 'id', 'title' => 'name', 'link' => 'url', 'price' => 'price', 'avail' => 'avail', 'gtin' => 'ean' ),
);

// 1. Registry, REST list and the "Where do you sell?" suggestions.
$ids = array_keys( Alg_WC_PXF_Channels::all() );
$pxf_t( 'all() has bestprice, heureka, ceneo after skroutz and before custom', array( 'skroutz', 'bestprice', 'heureka', 'ceneo', 'custom' ) === array_slice( $ids, array_search( 'skroutz', $ids, true ), 5 ), $ids );
list( $status, $list ) = $pxf_req( 'GET', '/channels' );
$listed = array();
foreach ( (array) $list as $row ) {
	if ( is_array( $row ) && isset( $row['id'] ) ) {
		$listed[ $row['id'] ] = $row;
	}
}
$pxf_t( 'GET /channels answers 200', 200 === $status, $status );
foreach ( $new as $cid => $exp ) {
	$row = isset( $listed[ $cid ] ) ? $listed[ $cid ] : array();
	$pxf_t( "GET /channels lists $cid with label, group, notes", ! empty( $row['label'] ) && ! empty( $row['group'] ) && ! empty( $row['notes'] ), $row );
	$pxf_t( "GET /channels $cid formats xml, countries " . implode( ' ', $exp['countries'] ), isset( $row['formats'], $row['countries'] ) && array( 'xml' ) === $row['formats'] && $exp['countries'] === $row['countries'], $row );
}
// new.php suggests every channel whose countries hold the store country (then caps the list at three with Google and Meta first).
foreach ( array( 'GR' => 'bestprice', 'CZ' => 'heureka', 'SK' => 'heureka', 'PL' => 'ceneo' ) as $country => $cid ) {
	$found = array();
	foreach ( Alg_WC_PXF_Channels::all() as $id => $c ) {
		if ( ! empty( $c['countries'] ) && in_array( $country, (array) $c['countries'], true ) ) {
			$found[] = $id;
		}
	}
	$pxf_t( "store country $country is suggested $cid", in_array( $cid, $found, true ), $found );
}
foreach ( $new as $cid => $exp ) {
	$spec = Alg_WC_PXF_Channels::get( $cid );
	$pxf_t( "$cid spec: encoding {$exp['encoding']}, root {$exp['root']}, item {$exp['item']}", $exp['encoding'] === $spec['encoding'] && $exp['root'] === $spec['xml']['root'] && $exp['item'] === $spec['xml']['item'] );
	$bad = array();
	foreach ( $spec['fields'] as $field => $def ) {
		foreach ( array( 'label' ) as $k ) {
			if ( empty( $def[ $k ] ) ) {
				$bad[] = $field;
			}
		}
	}
	$pxf_t( "$cid every field has a label", empty( $bad ), $bad );
	$writer = Alg_WC_PXF_Writer::open( 'xml', $spec, Alg_WC_PXF_Feeds::dir() . '/pxf41-probe.xml' );
	$want   = ( 'ceneo' === $cid ? 'Alg_WC_PXF_Writer_XML_Shaped' : 'Alg_WC_PXF_Writer_XML' );
	$pxf_t( "$cid writer class $want", is_object( $writer ) && $want === get_class( $writer ), is_object( $writer ) ? get_class( $writer ) : 'error' );
}

// 2. Test data: a brand, a GTIN, a gallery image and a two-level category on woo-beanie (all undone at the end).
$normal_id = $pxf_id( 'woo-beanie' );
$var_id    = $pxf_id( 'EDGE-VAR' );
$hoodie_id = $pxf_id( 'woo-hoodie' );
if ( ! $normal_id || ! $var_id ) {
	echo "FAIL QA store products woo-beanie and EDGE-VAR not found\n";
	return;
}
$brand     = term_exists( 'Northwind Test Brand', 'product_brand' );
$new_brand = false;
if ( ! $brand ) {
	$brand     = wp_insert_term( 'Northwind Test Brand', 'product_brand' );
	$new_brand = true;
}
$brand_id = (int) ( is_array( $brand ) ? $brand['term_id'] : $brand );
wp_set_object_terms( $normal_id, array( $brand_id ), 'product_brand', true );

$normal       = wc_get_product( $normal_id );
$old_gtin     = $normal->get_global_unique_id( 'edit' );
$old_gallery  = $normal->get_gallery_image_ids( 'edit' );
$test_gtin    = '4006381333979'; // Valid EAN-13 check digit.
update_post_meta( $normal_id, '_global_unique_id', $test_gtin );
$gallery_from = $hoodie_id ? (int) get_post_thumbnail_id( $hoodie_id ) : 0;
if ( $gallery_from ) {
	update_post_meta( $normal_id, '_product_image_gallery', (string) $gallery_from );
}
$outer = wp_insert_term( 'PXF41 Outer', 'product_cat' );
$outer = is_wp_error( $outer ) ? (int) $outer->get_error_data() : (int) $outer['term_id'];
$inner = wp_insert_term( 'PXF41 Inner', 'product_cat', array( 'parent' => $outer ) );
$inner = is_wp_error( $inner ) ? (int) $inner->get_error_data() : (int) $inner['term_id'];
wp_set_object_terms( $normal_id, array( $inner ), 'product_cat', true );
wc_delete_product_transients( $normal_id );
clean_post_cache( $normal_id );

// 3. Every new channel: required fields filled for a normal product, allowed values, max lengths.
foreach ( $new as $cid => $exp ) {
	$spec    = Alg_WC_PXF_Channels::get( $cid );
	$config  = array( 'channel' => $cid, 'country' => $exp['country'] );
	$m       = $pxf_model( $normal_id, $config );
	$items   = Alg_WC_PXF_Mapper::items( $m, $spec, $config );
	$item    = $items[0];
	$missing = array_diff( Alg_WC_PXF_Channels::required_fields( $spec ), array_keys( $item ) );
	$pxf_t( "$cid has every required field for a normal product", 1 === count( $items ) && empty( $missing ), $missing );
	$bad = array();
	foreach ( $item as $field => $value ) {
		if ( isset( $spec['fields'][ $field ]['allowed'] ) && is_string( $value ) && ! in_array( $value, $spec['fields'][ $field ]['allowed'], true ) ) {
			$bad[ $field ] = $value;
		}
	}
	$pxf_t( "$cid values are in its allowed lists", empty( $bad ), $bad );
	$long = array();
	foreach ( $item as $field => $value ) {
		if ( isset( $spec['fields'][ $field ]['max'] ) && is_string( $value ) && mb_strlen( $value ) > $spec['fields'][ $field ]['max'] ) {
			$long[] = $field;
		}
	}
	$pxf_t( "$cid values within max lengths", empty( $long ), $long );
	$errors = array();
	foreach ( Alg_WC_PXF_Validator::check( $item, $m, $spec ) as $issue ) {
		if ( 'error' === $issue['severity'] ) {
			$errors[] = $issue['code'];
		}
	}
	$pxf_t( "$cid normal product has no validator errors", empty( $errors ), $errors );
	$pxf_t( "$cid price is a decimal with a dot and 2 decimals", isset( $item[ $exp['price'] ] ) && (bool) preg_match( '/^\d+\.\d{2}$/', $item[ $exp['price'] ] ), isset( $item[ $exp['price'] ] ) ? $item[ $exp['price'] ] : '' );
	$pxf_t( "$cid EAN is the product GTIN", isset( $item[ $exp['gtin'] ] ) && $test_gtin === $item[ $exp['gtin'] ], isset( $item[ $exp['gtin'] ] ) ? $item[ $exp['gtin'] ] : '' );
	$sale = Alg_WC_PXF_Mapper::items( $pxf_model( $pxf_id( 'EDGE-SALE' ), $config ), $spec, $config );
	$pxf_t( "$cid price is the sale price with VAT (29.50)", isset( $sale[0][ $exp['price'] ] ) && '29.50' === $sale[0][ $exp['price'] ], isset( $sale[0][ $exp['price'] ] ) ? $sale[0][ $exp['price'] ] : '' );
}

// 4. Values per channel.
$bp     = Alg_WC_PXF_Channels::get( 'bestprice' );
$he     = Alg_WC_PXF_Channels::get( 'heureka' );
$ce     = Alg_WC_PXF_Channels::get( 'ceneo' );
$base   = $pxf_model( $normal_id );
$expect = array(
	'bestprice' => array( 'in_stock' => 'Σε απόθεμα', 'out_of_stock' => 'Εξαντλήθηκε', 'backorder' => 'Κατόπιν παραγγελίας', 'preorder' => 'Προπαραγγελία' ),
	'heureka'   => array( 'in_stock' => '0', 'out_of_stock' => null, 'backorder' => '7', 'preorder' => null ),
	'ceneo'     => array( 'in_stock' => '1', 'out_of_stock' => '99', 'backorder' => '7', 'preorder' => '110' ),
);
foreach ( $expect as $cid => $words ) {
	$spec  = Alg_WC_PXF_Channels::get( $cid );
	$field = $new[ $cid ]['avail'];
	$got   = array();
	foreach ( $words as $canonical => $word ) {
		$item              = Alg_WC_PXF_Mapper::item( array_merge( $base, array( 'availability' => $canonical ) ), $spec, array() );
		$got[ $canonical ] = isset( $item[ $field ] ) ? $item[ $field ] : null;
	}
	$pxf_t( "$cid availability words for in stock, out of stock, backorder, pre-order", $words === $got, $got );
}
$yn = array();
foreach ( array( 'in_stock', 'out_of_stock', 'backorder' ) as $canonical ) {
	$item              = Alg_WC_PXF_Mapper::item( array_merge( $base, array( 'availability' => $canonical ) ), $bp, array() );
	$yn[ $canonical ] = isset( $item['stock'] ) ? $item['stock'] : '';
}
$pxf_t( 'bestprice stock Y in stock, N out of stock, left out on backorder', array( 'in_stock' => 'Y', 'out_of_stock' => 'N', 'backorder' => '' ) === $yn, $yn );

$bi = Alg_WC_PXF_Mapper::item( $base, $bp, array() );
$hi = Alg_WC_PXF_Mapper::item( $base, $he, array() );
$ci = Alg_WC_PXF_Mapper::item( $base, $ce, array() );
$pxf_t( 'category path: bestprice "A->B"', 'PXF41 Outer->PXF41 Inner' === $bi['category_path'], $bi['category_path'] );
$pxf_t( 'category path: heureka "A | B"', 'PXF41 Outer | PXF41 Inner' === $hi['CATEGORYTEXT'], $hi['CATEGORYTEXT'] );
$pxf_t( 'category path: ceneo "A/B"', 'PXF41 Outer/PXF41 Inner' === $ci['cat'], $ci['cat'] );
if ( $gallery_from ) {
	$pxf_t( 'bestprice imagesURL is img1 (main), img2 (gallery)', isset( $bi['imagesURL'] ) && array( 'img1', 'img2' ) === array_keys( $bi['imagesURL'] ) && $base['image_link'] === $bi['imagesURL']['img1'], isset( $bi['imagesURL'] ) ? $bi['imagesURL'] : '' );
	$pxf_t( 'heureka IMGURL_ALTERNATIVE and ceneo i list the gallery image', isset( $hi['IMGURL_ALTERNATIVE'], $ci['i'] ) && array( $base['additional_image_links'][0] ) === $hi['IMGURL_ALTERNATIVE'] && $hi['IMGURL_ALTERNATIVE'] === $ci['i'] );
}
$single = Alg_WC_PXF_Mapper::item( array_merge( $base, array( 'additional_image_links' => array() ) ), $bp, array() );
$pxf_t( 'bestprice leaves imagesURL out when there is only the main image', ! isset( $single['imagesURL'] ) && isset( $single['imageURL'] ) );
$pxf_t( 'heureka VAT is a percent ("21%") when set', ! isset( $hi['VAT'] ) || (bool) preg_match( '/^\d+(\.\d+)?%$/', $hi['VAT'] ), isset( $hi['VAT'] ) ? $hi['VAT'] : '' );
$vat = Alg_WC_PXF_Mapper::item( array_merge( $base, array( 'vat' => '21.00' ) ), $he, array() );
$pxf_t( 'heureka VAT 21.00 is written "21%"', '21%' === $vat['VAT'], $vat['VAT'] );
$used = Alg_WC_PXF_Mapper::item( array_merge( $base, array( 'condition' => 'used' ) ), $he, array() );
$pxf_t( 'heureka ITEM_TYPE bazar for used goods, left out for new', 'bazar' === $used['ITEM_TYPE'] && ! isset( $hi['ITEM_TYPE'] ) );
$pxf_t( 'heureka PARAM rows are PARAM_NAME and VAL', ! empty( $hi['PARAM'] ) && isset( $hi['PARAM'][0]['PARAM_NAME'], $hi['PARAM'][0]['VAL'] ) && 2 === count( $hi['PARAM'][0] ), isset( $hi['PARAM'] ) ? $hi['PARAM'] : '' );
$pxf_t( 'heureka simple product has no ITEMGROUP_ID', ! isset( $hi['ITEMGROUP_ID'] ) );
$pxf_t( 'ceneo weight in kg with a dot', ! isset( $ci['weight'] ) || (bool) preg_match( '/^\d+(\.\d{1,3})?$/', $ci['weight'] ), isset( $ci['weight'] ) ? $ci['weight'] : '' );
$kg = Alg_WC_PXF_Mapper::item( array_merge( $base, array( 'weight' => '1500 g' ) ), $ce, array() );
$pxf_t( 'ceneo weight 1500 g is written 1.5', '1.5' === $kg['weight'], $kg['weight'] );
$delivery = Alg_WC_PXF_Mapper::item(
	$base,
	$he,
	array(
		'mapping' => array(
			'DELIVERY' => array(
				'children' => array(
					'DELIVERY_ID'        => array( 'type' => 'static', 'value' => 'CESKA_POSTA' ),
					'DELIVERY_PRICE'     => array( 'type' => 'static', 'value' => '99' ),
					'DELIVERY_PRICE_COD' => array( 'type' => 'static', 'value' => '120' ),
				),
			),
		),
	)
);
$pxf_t( 'heureka DELIVERY from the mapping, prices with 2 decimals', isset( $delivery['DELIVERY'] ) && array( 'DELIVERY_ID' => 'CESKA_POSTA', 'DELIVERY_PRICE' => '99.00', 'DELIVERY_PRICE_COD' => '120.00' ) === $delivery['DELIVERY'], isset( $delivery['DELIVERY'] ) ? $delivery['DELIVERY'] : '' );

// Variations.
$children = wc_get_product( $var_id )->get_children();
$bitems   = Alg_WC_PXF_Mapper::items( $pxf_model( $var_id ), $bp, array() );
$colors   = array();
$ok       = 3 === count( $bitems );
$links    = array();
foreach ( $bitems as $it ) {
	$colors[] = isset( $it['color'] ) ? $it['color'] : '';
	$links[]  = isset( $it['productURL'] ) ? $it['productURL'] : '';
	if ( 0 !== strpos( $it['productId'], $var_id . '-' ) || isset( $it['variations'] ) || false === strpos( $it['title'], $it['color'] ) ) {
		$ok = false;
	}
}
$pxf_t( 'bestprice: EDGE-VAR becomes 3 color products (id parent-color, color in the title)', $ok && array( 'Navy', 'Olive', 'Sand' ) === $colors, array( count( $bitems ), $colors ) );
$pxf_t( 'bestprice: every color product has its own productURL', 3 === count( array_unique( array_filter( $links ) ) ), $links );
$pxf_t( 'bestprice: sizes as a comma list "S,M,L,XL"', isset( $bitems[0]['size'] ) && 'S,M,L,XL' === $bitems[0]['size'], isset( $bitems[0]['size'] ) ? $bitems[0]['size'] : '' );
$hv = Alg_WC_PXF_Mapper::item( $pxf_model( $children[0] ), $he, array() );
$pxf_t( 'heureka variation: ITEMGROUP_ID is the parent ID', isset( $hv['ITEMGROUP_ID'] ) && (string) $var_id === $hv['ITEMGROUP_ID'] && (string) $children[0] === $hv['ITEM_ID'], $hv );
$names = isset( $hv['PARAM'] ) ? wp_list_pluck( $hv['PARAM'], 'VAL', 'PARAM_NAME' ) : array();
$pxf_t( 'heureka variation: PARAM has its size and color', isset( $names['Size'], $names['Color'] ) && 'S' === $names['Size'] && 'Navy' === $names['Color'], $names );
$cv = Alg_WC_PXF_Mapper::items( $pxf_model( $children[0] ), $ce, array() );
$pxf_t( 'ceneo variation: its own offer with the variation ID, no grouping', 1 === count( $cv ) && (string) $children[0] === $cv[0]['id'] && ! isset( $cv[0]['ITEMGROUP_ID'] ) && ! isset( $cv[0]['item_group_id'] ), $cv );

// AI title goes into each channel's title field.
update_post_meta( $normal_id, '_alg_pxf_ai_title', 'Soft Knit Beanie in Warm Wool' );
update_post_meta( $normal_id, '_alg_pxf_ai_title_status', 'approved' );
$ai = $pxf_model( $normal_id );
$on = array( 'use_ai_titles' => true );
$pxf_t( 'AI title used as bestprice title, heureka PRODUCTNAME, ceneo name', 'Soft Knit Beanie in Warm Wool' === Alg_WC_PXF_Mapper::item( $ai, $bp, $on )['title'] && 'Soft Knit Beanie in Warm Wool' === Alg_WC_PXF_Mapper::item( $ai, $he, $on )['PRODUCTNAME'] && 'Soft Knit Beanie in Warm Wool' === Alg_WC_PXF_Mapper::item( $ai, $ce, $on )['name'] );
delete_post_meta( $normal_id, '_alg_pxf_ai_title' );
delete_post_meta( $normal_id, '_alg_pxf_ai_title_status' );

// Mapping saved through the feed config: field names are stored lower case (sanitize_key) and still apply.
$feed = Alg_WC_PXF_Feeds::create( array( 'name' => 'PXF 4.1 test mapping', 'channel' => 'heureka', 'country' => 'CZ' ) );
Alg_WC_PXF_Feeds::save_config( $feed, array_merge( Alg_WC_PXF_Feeds::get_config( $feed ), array( 'mapping' => array( 'PRODUCTNAME' => array( 'type' => 'static', 'value' => 'Fixed name' ), 'DELIVERY_DATE' => array( 'type' => 'static', 'value' => '3' ) ) ) ) );
$saved = Alg_WC_PXF_Feeds::get_config( $feed );
$mi    = Alg_WC_PXF_Mapper::item( $pxf_model( $normal_id, $saved ), $he, $saved );
$pxf_t( 'saved mapping keys are lower case and still apply to PRODUCTNAME and DELIVERY_DATE', isset( $saved['mapping']['productname'] ) && 'Fixed name' === $mi['PRODUCTNAME'] && '3' === $mi['DELIVERY_DATE'], array( array_keys( $saved['mapping'] ), $mi['PRODUCTNAME'], $mi['DELIVERY_DATE'] ) );
Alg_WC_PXF_Feeds::delete( $feed );

// 5. Validator rules of the new channels.
$hissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( array_merge( $base, array( 'gtin' => '036000291452' ) ), $he, array() ), array_merge( $base, array( 'gtin' => '036000291452' ) ), $he );
$pxf_t( 'heureka: a 12-digit UPC is a gtin_length error on EAN (13 digits only)', in_array( 'gtin_length', $pxf_codes( $hissues ), true ) && 'EAN' === $hissues[ array_search( 'gtin_length', $pxf_codes( $hissues ), true ) ]['field'], $pxf_codes( $hissues ) );
$pxf_t( 'heureka: a 13-digit EAN has no gtin_length issue', ! in_array( 'gtin_length', $pxf_codes( Alg_WC_PXF_Validator::check( $hi, $base, $he ) ), true ) );
$cm      = array_merge( $base, array( 'gtin' => '96385074' ) );
$cissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $cm, $ce, array() ), $cm, $ce );
$pxf_t( 'ceneo: an 8-digit EAN is accepted', ! in_array( 'gtin_length', $pxf_codes( $cissues ), true ) && ! in_array( 'gtin_invalid', $pxf_codes( $cissues ), true ), $pxf_codes( $cissues ) );
$cm      = array_merge( $base, array( 'gtin' => '036000291452' ) );
$cissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $cm, $ce, array() ), $cm, $ce );
$pxf_t( 'ceneo: a 12-digit UPC is a gtin_length error', in_array( 'gtin_length', $pxf_codes( $cissues ), true ), $pxf_codes( $cissues ) );
$pm      = array_merge( $base, array( 'price' => '', 'sale_price' => '' ) );
$pissues = Alg_WC_PXF_Validator::check( array_diff_key( $hi, array( 'PRICE_VAT' => 1 ) ), $pm, $he );
$pxf_t( 'heureka: no price is reported on PRICE_VAT', in_array( 'missing_PRICE_VAT', $pxf_codes( $pissues ), true ), $pxf_codes( $pissues ) );
$zm      = array_merge( $base, array( 'price' => '0.00', 'sale_price' => '' ) );
$zissues = Alg_WC_PXF_Validator::check( array_merge( $hi, array( 'PRICE_VAT' => '0.00' ) ), $zm, $he );
$pxf_t( 'heureka: price 0 is price_zero on PRICE_VAT', in_array( 'price_zero', $pxf_codes( $zissues ), true ) && 'PRICE_VAT' === $zissues[ array_search( 'price_zero', $pxf_codes( $zissues ), true ) ]['field'], $pxf_codes( $zissues ) );
$tm      = array_merge( $base, array( 'title' => 'Beanie on sale free shipping' ) );
$tissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $tm, $he, array() ), $tm, $he );
$promo   = array_search( 'title_promo', $pxf_codes( $tissues ), true );
$pxf_t( 'heureka: promo words in PRODUCTNAME, fix with an AI title', false !== $promo && 'PRODUCTNAME' === $tissues[ $promo ]['field'] && 'ai_title' === $tissues[ $promo ]['fix'], $tissues );
$placeholder = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'full' ) : '';
$im          = array_merge( $base, array( 'image_link' => $placeholder ) );
$iissues     = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $im, $ce, array() ), $im, $ce );
$pxf_t( 'ceneo: placeholder image reported on main', in_array( 'placeholder_image', $pxf_codes( $iissues ), true ), $pxf_codes( $iissues ) );
$bm      = array_merge( $base, array( 'brand' => '', 'gtin' => '', 'mpn' => '' ) );
$bissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $bm, $bp, array() ), $bm, $bp );
$pxf_t( 'bestprice: no brand is an error; no EAN and no MPN asks for the MPN', in_array( 'missing_brand', $pxf_codes( $bissues ), true ) && in_array( 'missing_MPN', $pxf_codes( $bissues ), true ), $pxf_codes( $bissues ) );
$om      = array_merge( $base, array( 'availability' => 'out_of_stock' ) );
$oissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $om, $he, array() ), $om, $he );
$pxf_t( 'heureka: out of stock has no delivery days, reported as missing DELIVERY_DATE', in_array( 'missing_DELIVERY_DATE', $pxf_codes( $oissues ), true ), $pxf_codes( $oissues ) );
$aissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $base, $ce, array( 'mapping' => array( 'avail' => array( 'type' => 'static', 'value' => '5' ) ) ) ), $base, $ce );
$pxf_t( 'ceneo: avail 5 is not an accepted code', in_array( 'invalid_avail', $pxf_codes( $aissues ), true ), $pxf_codes( $aissues ) );
$cnoid   = array_merge( $base, array( 'gtin' => '', 'brand' => '' ) );
$nissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $cnoid, $ce, array() ), $cnoid, $ce );
$pxf_t( 'ceneo: no EAN and no brand with code is a missing_identifiers warning', in_array( 'missing_identifiers', $pxf_codes( $nissues ), true ), $pxf_codes( $nissues ) );
$sum = Alg_WC_PXF_Validator::summary( array( 'gtin_length' => 3 ) );
$pxf_t( 'summary: gtin_length has a plain reason and is an error', 3 === $sum['errors'] && false !== strpos( $sum['top'][0]['reason'], 'EAN' ), $sum['top'] );
$gm      = $pxf_model( $pxf_id( 'woo-hoodie' ) );
$gissues = Alg_WC_PXF_Validator::check( Alg_WC_PXF_Mapper::item( $gm, Alg_WC_PXF_Channels::get( 'google' ), array() ), $gm, Alg_WC_PXF_Channels::get( 'google' ) );
$pxf_t( 'google issues unchanged in kind (no gtin_length without gtin_lengths)', ! in_array( 'gtin_length', $pxf_codes( $gissues ), true ) );

// 6. Sample files through the real writers (same products as channels-test.php).
$samples_dir = __DIR__ . '/samples';
wp_mkdir_p( $samples_dir );
$sample_ids = array( $normal_id, $pxf_id( 'EDGE-AMP' ), $pxf_id( 'EDGE-SALE' ), $pxf_id( 'EDGE-RTL' ), $pxf_id( 'EDGE-OOS' ), $var_id, $hoodie_id );
foreach ( $new as $cid => $exp ) {
	$spec   = Alg_WC_PXF_Channels::get( $cid );
	$config = array( 'channel' => $cid, 'country' => $exp['country'] );
	$path   = $samples_dir . '/' . $cid . '.xml';
	$writer = Alg_WC_PXF_Writer::open( 'xml', $spec, $path );
	$writer->begin();
	$count = 0;
	foreach ( array_filter( $sample_ids ) as $sid ) {
		$product = wc_get_product( $sid );
		$list    = array( $product );
		if ( $product->is_type( 'variable' ) && 'all' === $spec['variation_mode'] ) {
			$list = array_slice( array_map( 'wc_get_product', $product->get_children() ), 0, 3 );
		}
		foreach ( $list as $p ) {
			foreach ( Alg_WC_PXF_Mapper::items( Alg_WC_PXF_Product_Data::model( $p, $config ), $spec, $config ) as $it ) {
				$writer->item( $it );
				$count++;
			}
		}
	}
	$ended = $writer->end();
	$body  = file_exists( $path ) ? file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	libxml_use_internal_errors( true );
	$dom = new DOMDocument();
	$ok  = '' !== $body && $dom->loadXML( $body );
	$err = libxml_get_errors();
	libxml_clear_errors();
	$pxf_t( "sample $cid.xml is well-formed XML ($count items)", $ended && $ok && empty( $err ), empty( $err ) ? '' : trim( $err[0]->message ) . ' line ' . $err[0]->line );
	if ( ! $ok ) {
		continue;
	}
	$xp = new DOMXPath( $dom );
	$pxf_t( "sample $cid.xml has $count {$exp['item']} items under {$exp['root']}", $count === $xp->query( '/' . $exp['root'] . ( 'bestprice' === $cid ? '/products' : '' ) . '/' . $exp['item'] )->length && $count > 0 );
	$pxf_t( "sample $cid.xml declares {$exp['encoding']}", 0 === strpos( $body, '<?xml version="1.0" encoding="' . $exp['encoding'] . '"?>' ) && strtoupper( $exp['encoding'] ) === strtoupper( (string) $dom->xmlEncoding ) );
	if ( 'bestprice' === $cid ) {
		$pxf_t( 'sample bestprice.xml: date head, Greek availability decodes back from ISO-8859-7', 1 === $xp->query( '/store/date' )->length && 'Σε απόθεμα' === $xp->evaluate( 'string(/store/products/product[1]/availability)' ), $xp->evaluate( 'string(/store/products/product[1]/availability)' ) );
		$pxf_t( 'sample bestprice.xml: Hebrew title kept as character references', 'מגבת חוף כחולה' === $xp->evaluate( 'string(/store/products/product[productId="' . $pxf_id( 'EDGE-RTL' ) . '"]/title)' ) );
		$pxf_t( 'sample bestprice.xml: imagesURL has img1 and img2', ! $gallery_from || 1 === $xp->query( '/store/products/product[1]/imagesURL/img2' )->length );
	} elseif ( 'heureka' === $cid ) {
		$pxf_t( 'sample heureka.xml: PARAM elements with PARAM_NAME and VAL', $xp->query( '//SHOPITEM/PARAM[PARAM_NAME and VAL]' )->length > 0 && 0 === $xp->query( '//SHOPITEM/PARAM[not(PARAM_NAME) or not(VAL)]' )->length );
		$pxf_t( 'sample heureka.xml: variations carry ITEMGROUP_ID', $xp->query( '//SHOPITEM[ITEMGROUP_ID="' . $var_id . '"]' )->length > 0 );
		$pxf_t( 'sample heureka.xml: DELIVERY_DATE 0 for the in-stock beanie', '0' === $xp->evaluate( 'string(//SHOPITEM[ITEM_ID="' . $normal_id . '"]/DELIVERY_DATE)' ) );
	} else {
		$o = '//o[@id="' . $normal_id . '"]';
		$pxf_t( 'sample ceneo.xml: o has id, url, price, avail attributes', 1 === $xp->query( $o . '[@url and @price and @avail]' )->length && (bool) preg_match( '/^\d+\.\d{2}$/', $xp->evaluate( 'string(' . $o . '/@price)' ) ) && '1' === $xp->evaluate( 'string(' . $o . '/@avail)' ) );
		$pxf_t( 'sample ceneo.xml: cat, name, imgs/main@url, desc in that order', 'cat name imgs desc attrs' === implode( ' ', array_map( function ( $n ) { return $n->nodeName; }, iterator_to_array( $xp->query( $o . '/*' ) ) ) ) && '' !== $xp->evaluate( 'string(' . $o . '/imgs/main/@url)' ) );
		$pxf_t( 'sample ceneo.xml: attrs a name Marka and EAN', 'Northwind Test Brand' === $xp->evaluate( 'string(' . $o . '/attrs/a[@name="Marka"])' ) && $test_gtin === $xp->evaluate( 'string(' . $o . '/attrs/a[@name="EAN"])' ) );
		$pxf_t( 'sample ceneo.xml: gallery image as imgs/i@url', ! $gallery_from || 1 === $xp->query( $o . '/imgs/i[@url]' )->length );
		$pxf_t( 'sample ceneo.xml: no flat id, url or main elements', 0 === $xp->query( '//o/id | //o/url | //o/price | //o/main | //o/marka' )->length );
	}
}

// 7. Full runs through REST, as the admin screens do them: create, run, engine ticks until done, read the file.
foreach ( $new as $cid => $exp ) {
	list( $s, $feed ) = $pxf_req( 'POST', '/feeds', array( 'name' => 'PXF 4.1 test ' . $cid, 'channel' => $cid, 'country' => $exp['country'] ) );
	$id = isset( $feed['id'] ) ? (int) $feed['id'] : 0;
	$pxf_t( "REST POST /feeds $cid (id $id)", in_array( $s, array( 200, 201 ), true ) && $id > 0, $feed );
	if ( ! $id ) {
		continue;
	}
	$config = Alg_WC_PXF_Feeds::get_config( $id );
	$pxf_t( "$cid new feed keeps country {$exp['country']} and the channel's stock filter", $exp['country'] === $config['country'] && array( 'instock', 'onbackorder' ) === $config['filters']['stock'], array( $config['country'], $config['filters']['stock'] ) );
	list( $s ) = $pxf_req( 'POST', "/feeds/$id/run" );
	$state = array();
	for ( $i = 0; $i < 200; $i++ ) {
		$state = Alg_WC_PXF_Engine::tick( $id );
		if ( ! in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
			break;
		}
	}
	list( $s, $st ) = $pxf_req( 'GET', "/feeds/$id/status" );
	$pxf_t( "$cid run finished (status done, " . (int) $state['written'] . ' written)', 'done' === $state['status'] && (int) $state['written'] > 0 && 200 === $s, array( $state['status'], $state['error'] ) );
	$path = Alg_WC_PXF_Feeds::file_path( $id );
	$body = file_exists( $path ) ? file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	libxml_use_internal_errors( true );
	$dom = new DOMDocument();
	$ok  = '' !== $body && $dom->loadXML( $body );
	$err = libxml_get_errors();
	libxml_clear_errors();
	$pxf_t( "$cid file " . basename( $path ) . ' is well-formed XML (' . strlen( $body ) . ' bytes)', $ok && empty( $err ), empty( $err ) ? '' : trim( $err[0]->message ) . ' line ' . $err[0]->line );
	if ( $ok ) {
		$xp    = new DOMXPath( $dom );
		$items = $xp->query( '//' . $exp['item'] );
		$pxf_t( "$cid file has {$items->length} items, as many as the run wrote", $items->length > 0 && $items->length === (int) $state['written'], array( $items->length, $state['written'] ) );
		$bad_req   = 0;
		$bad_price = array();
		$no_price  = 0;
		$bad_avail = array();
		$bad_ean   = array();
		$allowed   = isset( Alg_WC_PXF_Channels::get( $cid )['fields'][ $exp['avail'] ]['allowed'] ) ? Alg_WC_PXF_Channels::get( $cid )['fields'][ $exp['avail'] ]['allowed'] : array();
		foreach ( $items as $node ) {
			$get = function ( $name ) use ( $xp, $node, $cid ) {
				if ( 'ceneo' === $cid && in_array( $name, array( 'id', 'url', 'price', 'avail' ), true ) ) {
					return $node->getAttribute( $name );
				}
				if ( 'ceneo' === $cid && 'ean' === $name ) {
					return $xp->evaluate( 'string(attrs/a[@name="EAN"])', $node );
				}
				return $xp->evaluate( 'string(' . $name . ')', $node );
			};
			foreach ( array( 'id', 'title', 'link' ) as $role ) {
				if ( '' === trim( $get( $exp[ $role ] ) ) ) {
					$bad_req++;
				}
			}
			$price = $get( $exp['price'] );
			if ( '' === $price ) {
				$no_price++;
			} elseif ( ! preg_match( '/^\d+\.\d{2}$/', $price ) ) {
				$bad_price[] = $price;
			}
			$avail = $get( $exp['avail'] );
			if ( ( $allowed && ! in_array( $avail, $allowed, true ) ) || ( 'heureka' === $cid && ! preg_match( '/^\d{1,3}$/', $avail ) ) ) {
				$bad_avail[] = $avail;
			}
			$ean = $get( $exp['gtin'] );
			if ( '' !== $ean && ! preg_match( 'heureka' === $cid ? '/^\d{13}$/' : '/^\d{8,14}$/', $ean ) ) {
				$bad_ean[] = $ean;
			}
		}
		$pxf_t( "$cid every item has its ID, title and link", 0 === $bad_req, $bad_req );
		$pxf_t( "$cid every price is a decimal with a dot ($no_price items without a price)", empty( $bad_price ) && $no_price <= max( 3, (int) ( $items->length / 20 ) ), array_slice( $bad_price, 0, 5 ) );
		$pxf_t( "$cid every availability value is one the channel accepts", empty( $bad_avail ), array_slice( array_unique( $bad_avail ), 0, 5 ) );
		$pxf_t( "$cid every EAN present is digits only of an accepted length", empty( $bad_ean ), array_slice( $bad_ean, 0, 5 ) );
		if ( 'bestprice' === $cid ) {
			$pxf_t( 'bestprice file is ISO-8859-7 with a date element', 'ISO-8859-7' === strtoupper( (string) $dom->xmlEncoding ) && 1 === $xp->query( '/store/date' )->length );
		} elseif ( 'ceneo' === $cid ) {
			$pxf_t( 'ceneo file root offers version 1', 'offers' === $dom->documentElement->nodeName && '1' === $dom->documentElement->getAttribute( 'version' ) );
		} else {
			$pxf_t( 'heureka file root SHOP, items directly in it', 'SHOP' === $dom->documentElement->nodeName && $items->length === $xp->query( '/SHOP/SHOPITEM' )->length );
		}
	}
	list( $s, $issues ) = $pxf_req( 'GET', "/feeds/$id/issues" );
	$pxf_t( "$cid issues summary answers 200 with no product errors", 200 === $s && false === strpos( wp_json_encode( $issues ), 'product_error' ), substr( wp_json_encode( $issues ), 0, 200 ) );
	list( $s, $pv ) = $pxf_req( 'GET', "/feeds/$id/preview", array( 'product' => $normal_id ) );
	$pxf_t( "$cid preview of woo-beanie answers 200", 200 === $s && ! empty( $pv ) );
	$slug = $config['file_slug'];
	$pxf_req( 'DELETE', "/feeds/$id" );
	foreach ( (array) glob( Alg_WC_PXF_Feeds::dir() . '/' . $slug . '.xml*' ) as $file ) {
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
}

// Undo every change.
if ( '' === (string) $old_gtin ) {
	delete_post_meta( $normal_id, '_global_unique_id' );
} else {
	update_post_meta( $normal_id, '_global_unique_id', $old_gtin );
}
update_post_meta( $normal_id, '_product_image_gallery', implode( ',', (array) $old_gallery ) );
wp_remove_object_terms( $normal_id, array( $brand_id ), 'product_brand' );
if ( $new_brand ) {
	wp_delete_term( $brand_id, 'product_brand' );
}
wp_remove_object_terms( $normal_id, array( $inner ), 'product_cat' );
wp_delete_term( $inner, 'product_cat' );
wp_delete_term( $outer, 'product_cat' );
wc_delete_product_transients( $normal_id );
clean_post_cache( $normal_id );
if ( file_exists( Alg_WC_PXF_Feeds::dir() . '/pxf41-probe.xml.tmp' ) ) {
	wp_delete_file( Alg_WC_PXF_Feeds::dir() . '/pxf41-probe.xml.tmp' );
}

echo "\n" . ( 0 === $pxf_fail ? 'ALL PASS' : 'FAILURES' ) . ": $pxf_pass passed, $pxf_fail failed\n";
