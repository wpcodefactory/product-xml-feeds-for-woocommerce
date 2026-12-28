<?php
/**
 * Product XML Feeds for WooCommerce - v2 admin view: settings for all feeds.
 *
 * @version 4.1.2
 * @since   4.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$s       = Alg_WC_PXF_Admin::settings();
$uploads = wp_upload_dir();
$dir     = trailingslashit( $uploads['basedir'] ) . 'product-feeds/';
$ok      = wp_is_writable( file_exists( $dir ) ? $dir : $uploads['basedir'] );
$cron    = ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );

Alg_WC_PXF_Admin_UI::page_head(
	esc_html__( 'Settings', 'product-xml-feeds-for-woocommerce' ),
	__( 'Settings for all feeds', 'product-xml-feeds-for-woocommerce' ),
	esc_html__( 'Most stores never change these.', 'product-xml-feeds-for-woocommerce' )
);
?>
<form class="stack" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'alg_wc_pxf_save_settings' ); ?>
	<input type="hidden" name="action" value="alg_wc_pxf_save_settings">
	<section class="card">
		<h2 class="section-label"><?php esc_html_e( 'Updates', 'product-xml-feeds-for-woocommerce' ); ?></h2>
		<?php
		Alg_WC_PXF_Admin_UI::setting( __( 'Products per batch', 'product-xml-feeds-for-woocommerce' ), esc_html__( 'Lower it if feeds stop on a slow server.', 'product-xml-feeds-for-woocommerce' ), '<input id="pxf-batch" class="input" type="number" min="10" max="500" step="10" name="settings[batch_size]" value="' . esc_attr( $s['batch_size'] ) . '">', 'pxf-batch' );
		Alg_WC_PXF_Admin_UI::setting( __( 'WordPress cron', 'product-xml-feeds-for-woocommerce' ), $cron ? esc_html__( 'Feeds update in the background with it. Nothing to set here.', 'product-xml-feeds-for-woocommerce' ) : esc_html__( 'It is turned off on this site, so feeds need a server cron job: ask your host to run wp-cron.php every 5 minutes.', 'product-xml-feeds-for-woocommerce' ), Alg_WC_PXF_Admin_UI::chip( $cron ? __( 'On', 'product-xml-feeds-for-woocommerce' ) : __( 'Off', 'product-xml-feeds-for-woocommerce' ), $cron ? 'ok' : 'warn' ) );
		Alg_WC_PXF_Admin_UI::setting( __( 'Feed files folder', 'product-xml-feeds-for-woocommerce' ), '<span class="code">' . esc_html( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $dir ) ) ) . '</span>', Alg_WC_PXF_Admin_UI::chip( $ok ? __( 'Writable', 'product-xml-feeds-for-woocommerce' ) : __( 'Not writable', 'product-xml-feeds-for-woocommerce' ), $ok ? 'ok' : 'bad' ) );
		?>
	</section>
	<?php
	/**
	 * More settings cards for all feeds (Pro modules). Fields named settings[...] are saved through the
	 * `alg_wc_pxf_admin_save_settings` filter.
	 *
	 * @param array $s Current settings.
	 */
	do_action( 'alg_wc_pxf_settings_rows', $s );
	?>
	<?php if ( Alg_WC_PXF_Admin_UI::show_pro_previews() ) : // Pro preview: disabled controls with no name, nothing is saved. ?>
	<section class="card">
		<h2 class="section-label"><?php esc_html_e( 'Email alerts', 'product-xml-feeds-for-woocommerce' ); ?></h2>
		<?php
		Alg_WC_PXF_Admin_UI::pro_setting(
			__( 'Email me when a feed has a problem', 'product-xml-feeds-for-woocommerce' ),
			esc_html__( 'When an update fails, when more products are left out because of errors, or when a feed has not been updated for more than twice its schedule. At most one email per feed and problem a day.', 'product-xml-feeds-for-woocommerce' ),
			Alg_WC_PXF_Admin_UI::pro_toggle( __( 'Email me when a feed has a problem', 'product-xml-feeds-for-woocommerce' ) )
		);
		Alg_WC_PXF_Admin_UI::pro_setting(
			__( 'Send the emails to', 'product-xml-feeds-for-woocommerce' ),
			esc_html__( 'One or more email addresses, separated by commas. Empty means the site admin email.', 'product-xml-feeds-for-woocommerce' ),
			'<input class="input" type="text" disabled aria-label="' . esc_attr__( 'Send the emails to', 'product-xml-feeds-for-woocommerce' ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '">'
		);
		?>
	</section>
	<?php endif; ?>
	<section class="card">
		<h2 class="section-label"><?php esc_html_e( 'Other screens', 'product-xml-feeds-for-woocommerce' ); ?></h2>
		<div class="row"><div><p class="row-title"><?php esc_html_e( 'Classic feeds', 'product-xml-feeds-for-woocommerce' ); ?></p><div class="row-meta"><?php esc_html_e( 'Feeds made with your own XML template before 4.0. They keep working as they are.', 'product-xml-feeds-for-woocommerce' ); ?></div></div><a class="btn btn-secondary btn-sm" href="<?php echo esc_url( Alg_WC_PXF_Admin::classic_url() ); ?>"><?php esc_html_e( 'Open classic feeds', 'product-xml-feeds-for-woocommerce' ); ?></a></div>
	</section>
	<section class="card danger">
		<h2 class="section-label"><?php esc_html_e( 'Careful here', 'product-xml-feeds-for-woocommerce' ); ?></h2>
		<?php Alg_WC_PXF_Admin_UI::setting( __( 'Remove feeds and files when the plugin is deleted', 'product-xml-feeds-for-woocommerce' ), esc_html__( 'Feed settings and files in product-feeds are deleted, and channels can no longer read those links. Nothing is deleted while the free or Pro version is still installed. Classic feeds are not touched.', 'product-xml-feeds-for-woocommerce' ), Alg_WC_PXF_Admin_UI::toggle( 'settings[remove_data]', ! empty( $s['remove_data'] ), __( 'Remove feeds and files when the plugin is deleted', 'product-xml-feeds-for-woocommerce' ) ) ); ?>
	</section>
	<div class="savebar"><button class="btn btn-primary" type="submit"><?php esc_html_e( 'Save changes', 'product-xml-feeds-for-woocommerce' ); ?></button></div>
</form>
