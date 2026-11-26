<?php
/**
 * Channel spec: Heureka.cz and Heureka.sk XML, research/platforms.md 5e.
 *
 * Structure <SHOP><SHOPITEM>, UTF-8, upper case element names. One SHOPITEM per variation with the parent ID in
 * ITEMGROUP_ID. Prices include VAT, in CZK for heureka.cz and in EUR for heureka.sk (the feed currency setting).
 * DELIVERY_DATE is the number of days to dispatch, 0 = in stock.
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$f = array( 'Alg_WC_PXF_Channels', 'field' );

return array(
	'id'              => 'heureka',
	'label'           => __( 'Heureka', 'product-xml-feeds-for-woocommerce' ),
	'group'           => __( 'Price comparison', 'product-xml-feeds-for-woocommerce' ),
	'countries'       => array( 'CZ', 'SK' ),
	'formats'         => array( 'xml' ),
	'encoding'        => 'UTF-8',
	'xml'             => array(
		'root'          => 'SHOP',
		'root_attrs'    => array(),
		'wrap'          => '',
		'item'          => 'SHOPITEM',
		'prefix'        => '',
		'head'          => array(),
		'head_position' => 'root',
	),
	'csv'             => array( 'separator' => ',' ),
	'variation_mode'  => 'all',
	'google_category' => false,
	'notes'           => __( 'XML file for Heureka.cz (prices in CZK) and Heureka.sk (prices in EUR). Prices include VAT.', 'product-xml-feeds-for-woocommerce' ),
	// Days until the order is sent: 0 = in stock. Change the days in the field mapping to your own dispatch times.
	// Out of stock and pre-order have no number: Heureka then shows "ask the shop" (pre-orders need a date, YYYY-MM-DD).
	'availability'    => array( 'in_stock' => '0', 'out_of_stock' => '', 'backorder' => '7', 'preorder' => '' ),
	// Heureka marks used and refurbished goods as "bazar"; new goods have no ITEM_TYPE.
	'condition'       => array( 'new' => '', 'refurbished' => 'bazar', 'used' => 'bazar' ),
	'gender'          => array(),
	'age_group'       => array(),
	'ai'              => array( 'title' => 'PRODUCTNAME', 'description' => 'DESCRIPTION', 'structured' => false ),
	'default_filters' => array( 'stock' => array( 'instock', 'onbackorder' ) ),
	'fields'          => array(
		'ITEM_ID'                         => call_user_func( $f, __( 'Product ID', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'id', array( 'max' => 36 ) ),
		'PRODUCTNAME'                     => call_user_func( $f, __( 'Title', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'title', array( 'max' => 200, 'role' => 'title' ) ),
		'PRODUCT'                         => call_user_func( $f, __( 'Title with extra details', 'product-xml-feeds-for-woocommerce' ), false, 'basic', 'title', array( 'max' => 200 ) ),
		'DESCRIPTION'                     => call_user_func( $f, __( 'Description', 'product-xml-feeds-for-woocommerce' ), false, 'basic', 'description', array( 'role' => 'description' ) ),
		'URL'                             => call_user_func( $f, __( 'Product page link', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'link', array( 'max' => 300 ) ),
		'IMGURL'                          => call_user_func( $f, __( 'Main image', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'image_link', array( 'max' => 255, 'role' => 'image' ) ),
		'IMGURL_ALTERNATIVE'              => call_user_func( $f, __( 'More images', 'product-xml-feeds-for-woocommerce' ), false, 'basic', 'additional_image_links', array( 'list' => true, 'list_max' => 10 ) ),
		'PRICE_VAT'                       => call_user_func( $f, __( 'Price with VAT', 'product-xml-feeds-for-woocommerce' ), true, 'price', 'active_price_incl_tax', array( 'unit' => 'decimal', 'role' => 'price' ) ),
		'VAT'                             => call_user_func( $f, __( 'VAT rate', 'product-xml-feeds-for-woocommerce' ), false, 'price', 'vat', array( 'unit' => 'percent' ) ),
		'ITEM_TYPE'                       => call_user_func( $f, __( 'Used or refurbished', 'product-xml-feeds-for-woocommerce' ), false, 'basic', 'condition', array( 'allowed' => array( 'bazar' ) ) ),
		'MANUFACTURER'                    => call_user_func( $f, __( 'Brand', 'product-xml-feeds-for-woocommerce' ), 'recommended', 'identifiers', 'brand', array( 'role' => 'brand' ) ),
		'CATEGORYTEXT'                    => call_user_func( $f, __( 'Category path', 'product-xml-feeds-for-woocommerce' ), true, 'category', 'product_type', array( 'max' => 255, 'path_sep' => ' | ' ) ),
		'EAN'                             => call_user_func( $f, __( 'EAN', 'product-xml-feeds-for-woocommerce' ), 'recommended', 'identifiers', 'gtin', array( 'role' => 'gtin', 'gtin_lengths' => array( 13 ) ) ),
		'ISBN'                            => call_user_func( $f, __( 'ISBN (books)', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'identifiers', '', array( 'when' => 'books' ) ),
		'PRODUCTNO'                       => call_user_func( $f, __( 'Manufacturer part number', 'product-xml-feeds-for-woocommerce' ), false, 'identifiers', 'mpn' ),
		'ITEMGROUP_ID'                    => call_user_func( $f, __( 'Variation group ID', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'variants', 'item_group_id', array( 'when' => 'variant', 'max' => 36 ) ),
		'PARAM'                           => call_user_func( $f, __( 'Parameters (attributes)', 'product-xml-feeds-for-woocommerce' ), false, 'variants', 'attribute_rows', array(
			'list'     => true,
			'children' => array(
				'PARAM_NAME' => call_user_func( $f, __( 'Name', 'product-xml-feeds-for-woocommerce' ), true, 'variants', 'name' ),
				'VAL'        => call_user_func( $f, __( 'Value', 'product-xml-feeds-for-woocommerce' ), true, 'variants', 'value' ),
			),
		) ),
		'DELIVERY_DATE'                   => call_user_func( $f, __( 'Days to dispatch', 'product-xml-feeds-for-woocommerce' ), true, 'price', 'availability' ),
		'DELIVERY'                        => call_user_func( $f, __( 'Delivery', 'product-xml-feeds-for-woocommerce' ), false, 'shipping', '', array(
			'children' => array(
				'DELIVERY_ID'        => call_user_func( $f, __( 'Carrier code', 'product-xml-feeds-for-woocommerce' ), true, 'shipping', '' ),
				'DELIVERY_PRICE'     => call_user_func( $f, __( 'Price paid in advance', 'product-xml-feeds-for-woocommerce' ), true, 'shipping', '', array( 'unit' => 'decimal' ) ),
				'DELIVERY_PRICE_COD' => call_user_func( $f, __( 'Price with cash on delivery', 'product-xml-feeds-for-woocommerce' ), false, 'shipping', '', array( 'unit' => 'decimal' ) ),
			),
		) ),
		'MANUFACTURER_POSTAL_ADDRESS'     => call_user_func( $f, __( 'Manufacturer postal address', 'product-xml-feeds-for-woocommerce' ), false, 'extra', '' ),
		'MANUFACTURER_ELECTRONIC_ADDRESS' => call_user_func( $f, __( 'Manufacturer email or website', 'product-xml-feeds-for-woocommerce' ), false, 'extra', '' ),
	),
);
