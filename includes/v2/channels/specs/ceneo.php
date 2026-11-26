<?php
/**
 * Channel spec: Ceneo XML (www.ceneo.pl/poradniki/Instrukcja-tworzenia-pliku-XML), research/platforms.md 5f.
 *
 * Structure <offers version="1"><o id url price avail ...><cat/><name/><imgs><main url/><i url/></imgs><desc/>
 * <attrs><a name="Marka"/>...</attrs></o>. The o attributes, imgs and attrs are written by Alg_WC_PXF_Writer_XML_Shaped
 * from the fields' xml_attr and xml_path. Ceneo has no variant grouping: each variation is its own offer.
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$f = array( 'Alg_WC_PXF_Channels', 'field' );

return array(
	'id'              => 'ceneo',
	'label'           => __( 'Ceneo', 'product-xml-feeds-for-woocommerce' ),
	'group'           => __( 'Price comparison', 'product-xml-feeds-for-woocommerce' ),
	'countries'       => array( 'PL' ),
	'formats'         => array( 'xml' ),
	'encoding'        => 'UTF-8',
	'xml'             => array(
		'root'          => 'offers',
		'root_attrs'    => array( 'xmlns:xsi' => 'http://www.w3.org/2001/XMLSchema-instance', 'version' => '1' ),
		'wrap'          => '',
		'item'          => 'o',
		'prefix'        => '',
		'head'          => array(),
		'head_position' => 'root',
	),
	'csv'             => array( 'separator' => ',' ),
	'variation_mode'  => 'all',
	'google_category' => false,
	'notes'           => __( 'XML file for Ceneo.pl. Each variation is its own offer; prices include VAT.', 'product-xml-feeds-for-woocommerce' ),
	// Ceneo delivery codes: 1 = sent within 24 hours, 3, 7, 14 = within that many days, 90 = made to order,
	// 99 = ask the shop, 110 = pre-order. Change them in the field mapping to your own dispatch times.
	'availability'    => array( 'in_stock' => '1', 'out_of_stock' => '99', 'backorder' => '7', 'preorder' => '110' ),
	'condition'       => array(),
	'gender'          => array(),
	'age_group'       => array(),
	'ai'              => array( 'title' => 'name', 'description' => 'desc', 'structured' => false ),
	'default_filters' => array( 'stock' => array( 'instock', 'onbackorder' ) ),
	'fields'          => array(
		'id'                  => call_user_func( $f, __( 'Product ID', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'id', array( 'max' => 100, 'xml_attr' => true ) ),
		'url'                 => call_user_func( $f, __( 'Product page link', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'link', array( 'max' => 1000, 'xml_attr' => true ) ),
		'price'               => call_user_func( $f, __( 'Price with VAT', 'product-xml-feeds-for-woocommerce' ), true, 'price', 'active_price_incl_tax', array( 'unit' => 'decimal', 'xml_attr' => true ) ),
		'avail'               => call_user_func( $f, __( 'Delivery time', 'product-xml-feeds-for-woocommerce' ), true, 'price', 'availability', array( 'allowed' => array( '1', '3', '7', '14', '90', '99', '110' ), 'xml_attr' => true ) ),
		'weight'              => call_user_func( $f, __( 'Weight (kg)', 'product-xml-feeds-for-woocommerce' ), false, 'shipping', 'weight_kg', array( 'xml_attr' => true ) ),
		'stock'               => call_user_func( $f, __( 'Quantity', 'product-xml-feeds-for-woocommerce' ), false, 'price', 'quantity', array( 'unit' => 'integer', 'xml_attr' => true ) ),
		'basket'              => call_user_func( $f, __( 'Buy on Ceneo (1 or 0)', 'product-xml-feeds-for-woocommerce' ), false, 'extra', '', array( 'allowed' => array( '1', '0' ), 'xml_attr' => true ) ),
		'cat'                 => call_user_func( $f, __( 'Category path', 'product-xml-feeds-for-woocommerce' ), true, 'category', 'product_type', array( 'max' => 255, 'path_sep' => '/' ) ),
		'name'                => call_user_func( $f, __( 'Title', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'title', array( 'max' => 150 ) ),
		'main'                => call_user_func( $f, __( 'Main image', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'image_link', array( 'max' => 2048, 'role' => 'image', 'xml_path' => 'imgs/main@url' ) ),
		'i'                   => call_user_func( $f, __( 'More images', 'product-xml-feeds-for-woocommerce' ), false, 'basic', 'additional_image_links', array( 'list' => true, 'list_max' => 19, 'xml_path' => 'imgs/i@url' ) ),
		'desc'                => call_user_func( $f, __( 'Description', 'product-xml-feeds-for-woocommerce' ), true, 'basic', 'description', array( 'max' => 100000, 'role' => 'description' ) ),
		'marka'               => call_user_func( $f, __( 'Brand', 'product-xml-feeds-for-woocommerce' ), 'recommended', 'identifiers', 'brand', array( 'role' => 'brand', 'xml_path' => 'attrs/a[name=Marka]' ) ),
		'kod_producenta'      => call_user_func( $f, __( 'Manufacturer code', 'product-xml-feeds-for-woocommerce' ), false, 'identifiers', 'mpn', array( 'role' => 'mpn', 'xml_path' => 'attrs/a[name=Kod producenta]' ) ),
		'ean'                 => call_user_func( $f, __( 'EAN', 'product-xml-feeds-for-woocommerce' ), 'recommended', 'identifiers', 'gtin', array( 'gtin_lengths' => array( 8, 13 ), 'xml_path' => 'attrs/a[name=EAN]' ) ),
		'kod_isbn'            => call_user_func( $f, __( 'ISBN (books)', 'product-xml-feeds-for-woocommerce' ), 'conditional', 'identifiers', '', array( 'when' => 'books', 'xml_path' => 'attrs/a[name=Kod ISBN]' ) ),
		'wyprodukowane_przez' => call_user_func( $f, __( 'Made by (manufacturer)', 'product-xml-feeds-for-woocommerce' ), false, 'identifiers', '', array( 'xml_path' => 'attrs/a[name=Wyprodukowane przez]' ) ),
	),
);
