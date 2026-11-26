<?php
/**
 * Channel spec: BestPrice.gr XML, research/platforms.md 5b.
 *
 * Structure <store><date/><products><product>. The official BestPrice specification sits behind the merchant login;
 * the field names, the Greek availability words and ISO-8859-7 follow the published merchant guides listed in
 * research/platforms.md (checked against two other feed plugins). Each color of a variable product is its own
 * product with its sizes as a comma list, like Skroutz (Alg_WC_PXF_Mapper::items()).
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$f = array( 'Alg_WC_PXF_Channels', 'field' );

return array(
	'id'              => 'bestprice',
	'label'           => __( 'BestPrice', 'product-xml-feeds-for-woocommerce' ),
	'group'           => __( 'Price comparison', 'product-xml-feeds-for-woocommerce' ),
	'countries'       => array( 'GR' ),
	'formats'         => array( 'xml' ),
	'encoding'        => 'ISO-8859-7',
	'xml'             => array(
		'root'          => 'store',
		'root_attrs'    => array(),
		'wrap'          => 'products',
		'item'          => 'product',
		'prefix'        => '',
		'head'          => array( 'date' => '{datetime}' ),
		'head_position' => 'root',
	),
	'csv'             => array( 'separator' => ',' ),
	'variation_mode'  => 'parent',
	'split'           => array( 'by' => 'color', 'nest' => 'size' ),
	'google_category' => false,
	'notes'           => __( 'XML file for BestPrice.gr. Each color is its own product with its sizes listed; prices include VAT.', 'product-xml-feeds-for-woocommerce' ),
	// BestPrice delivery words (Greek, as the channel shows them). Change them in the field mapping to your own dispatch times.
	'availability'    => array( 'in_stock' => 'Σε απόθεμα', 'out_of_stock' => 'Εξαντλήθηκε', 'backorder' => 'Κατόπιν παραγγελίας', 'preorder' => 'Προπαραγγελία' ),
	'condition'       => array(),
	'gender'          => array(),
	'age_group'       => array(),
	'ai'              => array( 'title' => 'title', 'description' => '', 'structured' => false ),
	'default_filters' => array( 'stock' => array( 'instock', 'onbackorder' ) ),
	'fields'          => array(
		'productId'         => call_user_func( $f, __( 'Product ID', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'id' ),
		'title'             => call_user_func( $f, __( 'Title', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'title' ),
		'productURL'        => call_user_func( $f, __( 'Product page link', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'link' ),
		'imageURL'          => call_user_func( $f, __( 'Main image', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'image_link', array( 'role' => 'image' ) ),
		'imagesURL'         => call_user_func( $f, __( 'All images', 'product-xml-feeds-for-woocommerce' ), false, 'basic', 'images_numbered' ),
		'price'             => call_user_func( $f, __( 'Price with VAT', 'product-xml-feeds-for-woocommerce' ), true, 'price', 'active_price_incl_tax', array( 'unit' => 'decimal' ) ),
		'category_path'     => call_user_func( $f, __( 'Category path', 'product-xml-feeds-for-woocommerce' ), true, 'category', 'product_type', array( 'path_sep' => '->' ) ),
		'availability'      => call_user_func( $f, __( 'Delivery time', 'product-xml-feeds-for-woocommerce' ), true, 'price', 'availability', array( 'allowed' => array( 'Σε απόθεμα', 'Παράδοση σε 1-3 ημέρες', 'Παράδοση σε 4-7 ημέρες', 'Παράδοση σε 4-10 ημέρες', 'Παράδοση σε 8-14 ημέρες', 'Κατόπιν παραγγελίας', 'Προπαραγγελία', 'Εξαντλήθηκε' ) ) ),
		'stock'             => call_user_func( $f, __( 'In stock (Y or N)', 'product-xml-feeds-for-woocommerce' ), false, 'price', 'in_stock_yn', array( 'allowed' => array( 'Y', 'N' ) ) ),
		'brand'             => call_user_func( $f, __( 'Brand', 'product-xml-feeds-for-woocommerce' ), true, 'identifiers', 'brand' ),
		'EAN'               => call_user_func( $f, __( 'EAN', 'product-xml-feeds-for-woocommerce' ), 'recommended', 'identifiers', 'gtin', array( 'role' => 'gtin' ) ),
		'MPN'               => call_user_func( $f, __( 'Manufacturer part number (MPN)', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'identifiers', 'mpn', array( 'when' => 'no_gtin', 'role' => 'mpn' ) ),
		'ISBN'              => call_user_func( $f, __( 'ISBN (books)', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'identifiers', '', array( 'when' => 'books' ) ),
		'size'              => call_user_func( $f, __( 'Sizes', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'variants', 'size', array( 'when' => 'apparel', 'unit' => 'comma_list' ) ),
		'color'             => call_user_func( $f, __( 'Color', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'variants', 'color', array( 'when' => 'apparel' ) ),
		'weight'            => call_user_func( $f, __( 'Weight', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'shipping', 'weight', array( 'when' => 'weight_shipping' ) ),
		'shipping'          => call_user_func( $f, __( 'Shipping cost', 'product-xml-feeds-for-woocommerce' ), false, 'shipping', '', array( 'unit' => 'decimal' ) ),
		'warranty_provider' => call_user_func( $f, __( 'Warranty by', 'product-xml-feeds-for-woocommerce' ), false, 'extra', '', array( 'allowed' => array( 'GR', 'EU', 'STORE' ) ) ),
		'warranty_duration' => call_user_func( $f, __( 'Warranty months', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'extra', '', array( 'when' => 'warranty', 'unit' => 'integer' ) ),
	),
);
