<?php
/**
 * Product XML Feeds for WooCommerce - v2 admin view: Pro features (free only; Pro options also show as disabled
 * previews where they live).
 *
 * @version 4.1.1
 * @since   4.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

Alg_WC_PXF_Admin_UI::page_head(
	esc_html__( 'Pro features', 'product-xml-feeds-for-woocommerce' ),
	__( 'More from your feeds with Pro', 'product-xml-feeds-for-woocommerce' ),
	esc_html__( 'Every channel, feed and field is free. Pro adds speed and control for busy stores.', 'product-xml-feeds-for-woocommerce' )
);
$items = array(
	array( __( 'Updates every hour or every 15 minutes', 'product-xml-feeds-for-woocommerce' ), __( 'Prices and stock reach the channel faster.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'Update when a product changes', 'product-xml-feeds-for-woocommerce' ), __( 'A sale or a sold-out product shows in the feed within minutes.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'Leave out products with errors', 'product-xml-feeds-for-woocommerce' ), __( 'The channel never rejects the whole feed for one bad product.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'List of products with problems', 'product-xml-feeds-for-woocommerce' ), __( 'See every product and the exact fix, not only the counts.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'Email alerts', 'product-xml-feeds-for-woocommerce' ), __( 'An email when a feed fails, leaves out products for errors, or stops updating.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'Feeds in other currencies', 'product-xml-feeds-for-woocommerce' ), __( 'Exchange rates from WPML WooCommerce Multilingual, CURCY or Aelia, or a fixed rate.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'Polylang: one feed per language', 'product-xml-feeds-for-woocommerce' ), __( 'Translated titles, descriptions and links in each language feed.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'Upload the file to your server', 'product-xml-feeds-for-woocommerce' ), __( 'A copy of each new file goes to your own server by FTP, FTPS or SFTP.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'Rules', 'product-xml-feeds-for-woocommerce' ), __( 'If a field is empty use another, change values, price and date math.', 'product-xml-feeds-for-woocommerce' ) ),
	array( __( 'EU pack', 'product-xml-feeds-for-woocommerce' ), __( 'Lowest price of the last 30 days for sale prices, unit prices, energy labels.', 'product-xml-feeds-for-woocommerce' ) ),
);
?>
<section class="card">
	<ul class="pro-list">
		<?php foreach ( $items as $i ) : ?>
			<li><p class="row-title"><?php echo esc_html( $i[0] ); ?></p><div class="row-meta"><?php echo esc_html( $i[1] ); ?></div></li>
		<?php endforeach; ?>
	</ul>
	<div class="card-foot"><span class="small muted"><?php esc_html_e( 'Everything you set up now keeps working with or without Pro.', 'product-xml-feeds-for-woocommerce' ); ?></span><a class="btn btn-primary" href="<?php echo esc_url( Alg_WC_PXF_Admin::pro_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro features', 'product-xml-feeds-for-woocommerce' ); ?></a></div>
</section>
