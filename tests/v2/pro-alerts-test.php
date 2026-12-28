<?php
/**
 * Product XML Feeds for WooCommerce - Pro tests for email alerts (feed failed, products left out, feed not updated).
 *
 * Run on a test site with the Pro plugin active:
 *     wp eval-file wp-content/plugins/product-xml-feeds-for-woocommerce-pro/tests/v2/pro-alerts-test.php
 * Prints one PASS or FAIL line per check and a summary. No email leaves the site: every wp_mail call is caught with the
 * pre_wp_mail filter. Creates a feed named "PXF alerts test feed" and deletes it at the end; the settings option is
 * put back as it was.
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$GLOBALS['alg_pxf_at']   = array( 'pass' => 0, 'fail' => 0 );
$GLOBALS['alg_pxf_mail'] = array();

// Never send a real email: every wp_mail call stops here and is kept for the checks.
add_filter(
	'pre_wp_mail',
	function ( $pre, $atts ) {
		$GLOBALS['alg_pxf_mail'][] = $atts;
		return true;
	},
	PHP_INT_MAX,
	2
);

/**
 * alg_pxf_at: one check.
 *
 * @param   string $name   Check name.
 * @param   bool   $ok     Result.
 * @param   mixed  $detail Shown on failure.
 */
function alg_pxf_at( $name, $ok, $detail = '' ) {
	if ( $ok ) {
		$GLOBALS['alg_pxf_at']['pass']++;
		echo 'PASS ' . $name . "\n";
	} else {
		$GLOBALS['alg_pxf_at']['fail']++;
		echo 'FAIL ' . $name . ( '' !== $detail ? ' :: ' . ( is_scalar( $detail ) ? $detail : wp_json_encode( $detail ) ) : '' ) . "\n";
	}
}

/**
 * alg_pxf_mails: caught emails about the test feed since the last reset.
 *
 * @return  array
 */
function alg_pxf_mails() {
	return array_values(
		array_filter(
			$GLOBALS['alg_pxf_mail'],
			function ( $m ) {
				return isset( $m['subject'] ) && false !== strpos( $m['subject'], 'PXF alerts test feed' );
			}
		)
	);
}

/**
 * alg_pxf_mail_reset.
 */
function alg_pxf_mail_reset() {
	$GLOBALS['alg_pxf_mail'] = array();
}

/**
 * alg_pxf_settings_set: alert settings in alg_pxf_settings.
 *
 * @param   bool   $enabled Alerts on.
 * @param   string $to      Recipients.
 */
function alg_pxf_settings_set( $enabled, $to = 'alerts@example.test' ) {
	$s                      = get_option( 'alg_pxf_settings', array() );
	$s                      = is_array( $s ) ? $s : array();
	$s['alerts_enabled']    = (bool) $enabled;
	$s['alerts_recipients'] = $to;
	update_option( 'alg_pxf_settings', $s, false );
}

/**
 * alg_pxf_state: a finished run state.
 *
 * @param   array $more Keys.
 * @return  array
 */
function alg_pxf_state( array $more ) {
	return array_merge( Alg_WC_PXF_Feeds::default_state(), array( 'status' => 'done', 'finished' => time(), 'last_good' => time() ), $more );
}

/**
 * alg_pxf_age_log: moves the sent time of one problem type back.
 *
 * @param   int    $feed_id Feed id.
 * @param   string $type    Type.
 * @param   int    $ago     Seconds.
 */
function alg_pxf_age_log( $feed_id, $type, $ago ) {
	$log                  = Alg_WC_PXF_Pro_Alerts::get_log( $feed_id );
	$log['sent'][ $type ] = time() - $ago;
	Alg_WC_PXF_Pro_Alerts::save_log( $feed_id, $log );
}

/**
 * alg_pxf_settings_html: the Product Feeds > Settings screen as printed.
 *
 * @return  string
 */
function alg_pxf_settings_html() {
	ob_start();
	include Alg_WC_PXF::dir() . 'admin/views/settings.php';
	return (string) ob_get_clean();
}

// ---------------------------------------------------------------------------------------------------------------
// Set-up.
// ---------------------------------------------------------------------------------------------------------------

$a = 'Alg_WC_PXF_Pro_Alerts';
alg_pxf_at( 'alerts class loaded', class_exists( $a ) );
alg_pxf_at( 'is_pro', class_exists( 'Alg_WC_PXF' ) && Alg_WC_PXF::is_pro() );
if ( ! class_exists( $a ) || ! class_exists( 'Alg_WC_PXF_Feeds' ) || ! class_exists( 'Alg_WC_PXF_Engine' ) ) {
	echo "\nstopped: classes missing\n";
	return;
}
alg_pxf_at( 'hooked on alg_wc_pxf_run_failed', false !== has_action( 'alg_wc_pxf_run_failed', array( $a, 'run_failed' ) ) );
alg_pxf_at( 'hooked on alg_wc_pxf_run_done', false !== has_action( 'alg_wc_pxf_run_done', array( $a, 'run_done' ) ) );
alg_pxf_at( 'hooked on the daily check', false !== has_action( 'alg_wc_pxf_alerts_check', array( $a, 'daily_check' ) ) );
alg_pxf_at( 'hooked on alg_wc_pxf_settings_rows', false !== has_action( 'alg_wc_pxf_settings_rows', array( $a, 'settings_rows' ) ) );
alg_pxf_at( 'hooked on alg_wc_pxf_admin_save_settings', false !== has_filter( 'alg_wc_pxf_admin_save_settings', array( $a, 'save_settings' ) ) );
alg_pxf_at( 'hooked on alg_wc_pxf_admin_settings_defaults', false !== has_filter( 'alg_wc_pxf_admin_settings_defaults', array( $a, 'settings_defaults' ) ) );

if ( ! class_exists( 'Alg_WC_PXF_Admin' ) ) { // The admin module loads in wp-admin only.
	require_once Alg_WC_PXF::dir() . 'admin/class-alg-wc-pxf-admin-ui.php';
	require_once Alg_WC_PXF::dir() . 'admin/class-alg-wc-pxf-admin.php';
}

$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin ? $admin->ID : 1 );
$saved_option = get_option( 'alg_pxf_settings', null );
$admin_email  = (string) get_option( 'admin_email' );

foreach ( Alg_WC_PXF_Feeds::all() as $old ) {
	if ( 0 === strpos( (string) get_post_field( 'post_title', $old, 'raw' ), 'PXF alerts test feed' ) ) {
		Alg_WC_PXF_Feeds::delete( $old );
	}
}
$feed = Alg_WC_PXF_Feeds::create( array( 'name' => 'PXF alerts test feed', 'channel' => 'google' ) );
alg_pxf_at( 'test feed created', is_int( $feed ) && $feed > 0, $feed );
if ( ! is_int( $feed ) || $feed <= 0 ) {
	echo "\nstopped: no test feed\n";
	return;
}
Alg_WC_PXF_Feeds::save_config( $feed, array( 'schedule' => 'daily', 'leave_out_errors' => true ) );
$edit_url     = Alg_WC_PXF_Admin::url( 'edit', array( 'feed' => $feed ) );
$products_url = Alg_WC_PXF_Admin::url( 'products', array( 'feed' => $feed ) );

// ---------------------------------------------------------------------------------------------------------------
// Defaults: off, site admin email.
// ---------------------------------------------------------------------------------------------------------------

delete_option( 'alg_pxf_settings' );
$s = Alg_WC_PXF_Admin::settings();
alg_pxf_at( 'defaults: alerts off', isset( $s['alerts_enabled'] ) && false === $s['alerts_enabled'], $s );
alg_pxf_at( 'defaults: recipients = site admin email', isset( $s['alerts_recipients'] ) && $admin_email === $s['alerts_recipients'], $s );
alg_pxf_at( 'defaults: core settings kept', 100 === $s['batch_size'] && false === $s['server_cron'] && false === $s['remove_on_uninstall'], $s );
alg_pxf_at( 'defaults: not enabled', false === $a::enabled() );

// ---------------------------------------------------------------------------------------------------------------
// Toggle off: nothing is sent.
// ---------------------------------------------------------------------------------------------------------------

alg_pxf_mail_reset();
$state = Alg_WC_PXF_Engine::run( $feed, 'test', true );
alg_pxf_at( 'off: run queued', is_array( $state ) && ! empty( $state['run_id'] ), is_wp_error( $state ) ? $state->get_error_message() : $state );
Alg_WC_PXF_Engine::fail( $feed, $state['run_id'], 'Test error while off.' );
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 9, 'issues' => array( 'missing_brand' => 9 ) ) ), '' );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => time() - 10 * DAY_IN_SECONDS ) ) );
$a::daily_check();
alg_pxf_at( 'off: failed run, left out products and late feed send nothing', 0 === count( $GLOBALS['alg_pxf_mail'] ), $GLOBALS['alg_pxf_mail'] );
alg_pxf_at( 'off: nothing logged', array() === $a::get_log( $feed )['sent'], $a::get_log( $feed ) );

// ---------------------------------------------------------------------------------------------------------------
// Failed run: one email with the error and the link.
// ---------------------------------------------------------------------------------------------------------------

alg_pxf_settings_set( true );
delete_post_meta( $feed, '_alg_pxf_alerts' );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array() ) );
alg_pxf_mail_reset();
$state = Alg_WC_PXF_Engine::run( $feed, 'test', true );
Alg_WC_PXF_Engine::fail( $feed, $state['run_id'], 'The folder uploads/product-feeds is not writable.' );
$mails = alg_pxf_mails();
alg_pxf_at( 'failed: exactly one email', 1 === count( $mails ), count( $mails ) );
$m = $mails ? $mails[0] : array( 'to' => array(), 'subject' => '', 'message' => '', 'headers' => array() );
alg_pxf_at( 'failed: sent to the recipients', array( 'alerts@example.test' ) === (array) $m['to'], $m['to'] );
alg_pxf_at( 'failed: subject names the feed', false !== strpos( $m['subject'], 'Feed not updated: PXF alerts test feed' ), $m['subject'] );
alg_pxf_at( 'failed: body has the plain error', false !== strpos( $m['message'], 'The folder uploads/product-feeds is not writable.' ), $m['message'] );
alg_pxf_at( 'failed: body links to the feed edit screen', false !== strpos( $m['message'], $edit_url ), $m['message'] );
alg_pxf_at( 'failed: body links to the alert settings', false !== strpos( $m['message'], Alg_WC_PXF_Admin::url( 'settings' ) ), $m['message'] );
alg_pxf_at( 'failed: plain text (header, no tags)', in_array( 'Content-Type: text/plain; charset=UTF-8', (array) $m['headers'], true ) && wp_strip_all_tags( $m['message'] ) === trim( $m['message'] ), $m['headers'] );
alg_pxf_at( 'failed: no em or en dashes', ! preg_match( '/[\x{2013}\x{2014}]/u', $m['subject'] . $m['message'] ) );

// 24 hour limit.
alg_pxf_mail_reset();
$state = Alg_WC_PXF_Engine::run( $feed, 'test', true );
Alg_WC_PXF_Engine::fail( $feed, $state['run_id'], 'Second failure.' );
alg_pxf_at( '24h: a second failure the same day sends nothing', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );
alg_pxf_age_log( $feed, 'failed', DAY_IN_SECONDS - 120 );
$state = Alg_WC_PXF_Engine::run( $feed, 'test', true );
Alg_WC_PXF_Engine::fail( $feed, $state['run_id'], 'Third failure.' );
alg_pxf_at( '24h: still nothing after 23 h 58 min', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );
alg_pxf_age_log( $feed, 'failed', DAY_IN_SECONDS + 60 );
$state = Alg_WC_PXF_Engine::run( $feed, 'test', true );
Alg_WC_PXF_Engine::fail( $feed, $state['run_id'], 'Fourth failure.' );
$mails = alg_pxf_mails();
alg_pxf_at( '24h: one email again after 24 hours', 1 === count( $mails ) && false !== strpos( $mails[0]['message'], 'Fourth failure.' ), $mails );
alg_pxf_at( '24h: other problem types are not blocked by it', $a::can_send( $a::get_log( $feed ), 'left_out' ) && $a::can_send( $a::get_log( $feed ), 'stale' ) );

// ---------------------------------------------------------------------------------------------------------------
// Products left out because of errors.
// ---------------------------------------------------------------------------------------------------------------

update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array() ) );
delete_post_meta( $feed, '_alg_pxf_alerts' );
alg_pxf_mail_reset();
$issues = array(
	'missing_title'  => 6,
	'missing_brand'  => 8, // Recommended on Google, so a warning: it never leaves a product out either.
	'price_zero'     => 2,
	'missing_image'  => 4,
	'missing_gtin'   => 1,
	'title_all_caps' => 9, // A warning: never a reason to leave a product out.
);
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 7, 'excluded' => 2, 'issues' => $issues ) ), '' );
$mails = alg_pxf_mails();
alg_pxf_at( 'left out: one email', 1 === count( $mails ), count( $mails ) );
$m = $mails ? $mails[0] : array( 'subject' => '', 'message' => '' );
alg_pxf_at( 'left out: subject', false !== strpos( $m['subject'], 'Products left out of PXF alerts test feed' ), $m['subject'] );
alg_pxf_at( 'left out: count without rule exclusions (7 - 2 = 5)', false !== strpos( $m['message'], 'left out 5 products because they have errors' ), $m['message'] );
$reasons = array_values( array_filter( explode( "\n", $m['message'] ), function ( $l ) { return 0 === strpos( $l, '- ' ); } ) );
alg_pxf_at( 'left out: a missing recommended field is not given as a reason', false === strpos( $m['message'], '8 products' ), $m['message'] );
alg_pxf_at( 'left out: top 3 reasons, most frequent first', 3 === count( $reasons ) && false !== strpos( $reasons[0], '6 products' ) && false !== strpos( $reasons[1], '4 products' ) && false !== strpos( $reasons[2], '2 products' ), $reasons );
alg_pxf_at( 'left out: warnings are not reasons', false === strpos( $m['message'], 'capital letters' ), $m['message'] );
alg_pxf_at( 'left out: link to Product check', false !== strpos( $m['message'], $products_url ), $m['message'] );
alg_pxf_at( 'left out: start point saved', 5 === $a::get_log( $feed )['left_out_base'], $a::get_log( $feed ) );

alg_pxf_age_log( $feed, 'left_out', DAY_IN_SECONDS + 60 );
alg_pxf_mail_reset();
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 7, 'excluded' => 2, 'issues' => $issues ) ), '' );
alg_pxf_at( 'left out: same count sends nothing (even after 24 hours)', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );

do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 10, 'excluded' => 2, 'issues' => $issues ) ), '' );
$mails = alg_pxf_mails();
alg_pxf_at( 'left out: count up (5 to 8) sends', 1 === count( $mails ) && false !== strpos( $mails[0]['message'], 'left out 8 products' ) && false !== strpos( $mails[0]['message'], 'That is 3 more than before.' ), $mails );

alg_pxf_mail_reset();
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 12, 'issues' => $issues ) ), '' );
alg_pxf_at( 'left out: count up again within 24 hours sends nothing', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );
alg_pxf_at( 'left out: start point kept when not sent', 8 === $a::get_log( $feed )['left_out_base'], $a::get_log( $feed ) );

do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 3, 'issues' => $issues ) ), '' );
alg_pxf_at( 'left out: fewer products lowers the start point', 3 === $a::get_log( $feed )['left_out_base'], $a::get_log( $feed ) );
alg_pxf_age_log( $feed, 'left_out', DAY_IN_SECONDS + 60 );
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 4, 'issues' => $issues ) ), '' );
alg_pxf_at( 'left out: a rise after a drop sends again', 1 === count( alg_pxf_mails() ), alg_pxf_mails() );

alg_pxf_mail_reset();
delete_post_meta( $feed, '_alg_pxf_alerts' );
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 4, 'excluded' => 4, 'issues' => array() ) ), '' );
alg_pxf_at( 'left out: products left out by feed rules only send nothing', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 0, 'issues' => $issues ) ), '' );
alg_pxf_at( 'left out: errors but nothing left out sends nothing', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );

$reasons = $a::top_reasons( array( 'issues' => array( 'missing_brand' => 6, 'product_error' => 2 ) ), array( 'leave_out_errors' => false ) );
alg_pxf_at( 'left out: with "leave out errors" off only unreadable products are a reason', 1 === count( $reasons ) && false !== strpos( $reasons[0], '2 products' ), $reasons );

// ---------------------------------------------------------------------------------------------------------------
// Feed not updated for more than twice its schedule (daily check).
// ---------------------------------------------------------------------------------------------------------------

delete_post_meta( $feed, '_alg_pxf_alerts' );
alg_pxf_mail_reset();
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => time() - DAY_IN_SECONDS - 3600 ) ) );
$a::daily_check();
alg_pxf_at( 'stale: daily feed updated 25 hours ago is fine', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );

update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => time() - 2 * DAY_IN_SECONDS - 3600, 'error' => 'Last run error.' ) ) );
$a::daily_check();
$mails = alg_pxf_mails();
alg_pxf_at( 'stale: daily feed updated 49 hours ago sends one email', 1 === count( $mails ), count( $mails ) );
$m = $mails ? $mails[0] : array( 'subject' => '', 'message' => '' );
alg_pxf_at( 'stale: subject', false !== strpos( $m['subject'], 'Feed not updated for a while: PXF alerts test feed' ), $m['subject'] );
alg_pxf_at( 'stale: body has the schedule, last update, last error and the link', false !== strpos( $m['message'], 'Schedule: Once a day' ) && false !== strpos( $m['message'], 'Last updated: ' ) && false !== strpos( $m['message'], 'Last error: Last run error.' ) && false !== strpos( $m['message'], $edit_url ), $m['message'] );
alg_pxf_mail_reset();
$a::daily_check();
alg_pxf_at( 'stale: next check the same day sends nothing', 0 === count( alg_pxf_mails() ), alg_pxf_mails() );

delete_post_meta( $feed, '_alg_pxf_alerts' );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'schedule' => 'hourly' ) );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => time() - 3 * HOUR_IN_SECONDS ) ) );
alg_pxf_at( 'stale: hourly feed updated 3 hours ago is late', true === $a::is_stale( $feed ) );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => time() - 90 * MINUTE_IN_SECONDS ) ) );
alg_pxf_at( 'stale: hourly feed updated 90 minutes ago is fine', false === $a::is_stale( $feed ) );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'status' => 'running', 'started' => time() - 600, 'last_good' => time() - 5 * HOUR_IN_SECONDS ) ) );
alg_pxf_at( 'stale: a run that started 10 minutes ago gets its chance', false === $a::is_stale( $feed ) );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'status' => 'running', 'started' => time() - 4 * HOUR_IN_SECONDS, 'last_good' => time() - 5 * HOUR_IN_SECONDS ) ) );
alg_pxf_at( 'stale: a run stuck for 4 hours is late', true === $a::is_stale( $feed ) );

Alg_WC_PXF_Feeds::save_config( $feed, array( 'schedule' => 'daily' ) );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => 0 ) ) );
alg_pxf_at( 'stale: never updated, just added, is fine', false === $a::is_stale( $feed ) );
global $wpdb;
$wpdb->update( $wpdb->posts, array( 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ) ), array( 'ID' => $feed ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
clean_post_cache( $feed );
alg_pxf_mail_reset();
$a::daily_check();
$mails = alg_pxf_mails();
alg_pxf_at( 'stale: never updated, added 5 days ago, sends', 1 === count( $mails ) && false !== strpos( $mails[0]['message'], 'Last updated: never' ), $mails );

// Manual feeds are skipped.
delete_post_meta( $feed, '_alg_pxf_alerts' );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'schedule' => 'manual' ) );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => time() - 60 * DAY_IN_SECONDS ) ) );
alg_pxf_mail_reset();
$a::daily_check();
alg_pxf_at( 'manual: feed not updated for 60 days sends nothing', 0 === count( alg_pxf_mails() ) && false === $a::is_stale( $feed ), alg_pxf_mails() );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'schedule' => 'daily' ) );

// ---------------------------------------------------------------------------------------------------------------
// Recipients.
// ---------------------------------------------------------------------------------------------------------------

$r = $a::parse_recipients( 'one@example.test, two@example.test;three@example.test  One@Example.test,, not-an-email, four@example' );
alg_pxf_at( 'recipients: commas, semicolons and spaces, repeats dropped', array( 'one@example.test', 'two@example.test', 'three@example.test' ) === $r['valid'], $r );
alg_pxf_at( 'recipients: invalid ones reported', array( 'not-an-email', 'four@example' ) === $r['invalid'], $r );
$r = $a::parse_recipients( '<script>x</script>@example.test' );
alg_pxf_at( 'recipients: markup is never an address', array() === $r['valid'], $r );

alg_pxf_settings_set( true, 'not-an-email, also bad' );
alg_pxf_at( 'recipients: nothing valid falls back to the site admin email', array( $admin_email ) === $a::recipients(), $a::recipients() );
alg_pxf_settings_set( true, 'a@example.test, b@example.test' );
alg_pxf_at( 'recipients: several addresses', array( 'a@example.test', 'b@example.test' ) === $a::recipients(), $a::recipients() );
delete_post_meta( $feed, '_alg_pxf_alerts' );
alg_pxf_mail_reset();
$state = Alg_WC_PXF_Engine::run( $feed, 'test', true );
Alg_WC_PXF_Engine::fail( $feed, $state['run_id'], 'Two recipients.' );
$mails = alg_pxf_mails();
alg_pxf_at( 'recipients: one email to all of them', 1 === count( $mails ) && array( 'a@example.test', 'b@example.test' ) === (array) $mails[0]['to'], $mails );

// ---------------------------------------------------------------------------------------------------------------
// Settings save (filter alg_wc_pxf_admin_save_settings) and the card on Product Feeds > Settings.
// ---------------------------------------------------------------------------------------------------------------

delete_option( 'alg_pxf_settings' );
wp_clear_scheduled_hook( 'alg_wc_pxf_alerts_check' );
$base = array( 'batch_size' => 100, 'server_cron' => false, 'remove_on_uninstall' => false );
$out  = apply_filters( 'alg_wc_pxf_admin_save_settings', $base, array( 'batch_size' => '100', 'alerts_enabled' => '1', 'alerts_recipients' => ' shop@example.test , bad address, ops@example.test ' ) );
alg_pxf_at( 'save: turned on', true === $out['alerts_enabled'], $out );
alg_pxf_at( 'save: valid recipients kept, cleaned', 'shop@example.test, ops@example.test' === $out['alerts_recipients'], $out );
alg_pxf_at( 'save: core settings untouched', 100 === $out['batch_size'] && false === $out['server_cron'], $out );
alg_pxf_at( 'save: turning on schedules the daily check', false !== wp_next_scheduled( 'alg_wc_pxf_alerts_check' ) );
$bad = get_transient( 'alg_pxf_alerts_invalid_' . get_current_user_id() );
alg_pxf_at( 'save: invalid addresses kept for the notice', array( 'bad', 'address' ) === $bad, $bad );
update_option( 'alg_pxf_settings', $out, false );
$s = Alg_WC_PXF_Admin::settings();
alg_pxf_at( 'save: read back through the admin settings', true === $s['alerts_enabled'] && 'shop@example.test, ops@example.test' === $s['alerts_recipients'], $s );

$html = alg_pxf_settings_html();
alg_pxf_at( 'card: printed inside the settings form', false !== strpos( $html, 'id="pxf-alerts"' ) && strpos( $html, 'id="pxf-alerts"' ) < strpos( $html, '</form>' ), substr( $html, 0, 300 ) );
alg_pxf_at( 'card: house classes (card, section-label, setting, toggle, input)', (bool) preg_match( '/<section class="card" id="pxf-alerts"><h2 class="section-label">Email alerts<\/h2>/', $html ) && false !== strpos( $html, 'class="toggle"' ) && false !== strpos( $html, 'id="pxf-alerts-to" class="input"' ) );
alg_pxf_at( 'card: toggle named settings[alerts_enabled] and on', (bool) preg_match( '/name="settings\[alerts_enabled\]" value="1" checked/', $html ) );
alg_pxf_at( 'card: recipients field named settings[alerts_recipients] with a label', false !== strpos( $html, 'name="settings[alerts_recipients]" value="shop@example.test, ops@example.test"' ) && false !== strpos( $html, '<label class="row-title" for="pxf-alerts-to">' ) );
$notice = strpos( $html, 'Email alerts: not saved, not a valid email address: bad, address' );
alg_pxf_at( 'card: warning about the invalid addresses, above the card', false !== $notice && $notice < strpos( $html, 'id="pxf-alerts"' ) && false !== strpos( $html, 'class="banner warn"' ) );
alg_pxf_at( 'card: the warning shows once', false === strpos( alg_pxf_settings_html(), 'not a valid email address' ) );
alg_pxf_at( 'card: no em or en dashes', ! preg_match( '/[\x{2013}\x{2014}]/u', $html ) );

$out = apply_filters( 'alg_wc_pxf_admin_save_settings', $base, array( 'alerts_enabled' => '0', 'alerts_recipients' => '' ) );
alg_pxf_at( 'save: turned off', false === $out['alerts_enabled'], $out );
alg_pxf_at( 'save: empty recipients means the site admin email', $admin_email === $out['alerts_recipients'], $out );
alg_pxf_at( 'save: turning off removes the daily check', false === wp_next_scheduled( 'alg_wc_pxf_alerts_check' ) );
update_option( 'alg_pxf_settings', $out, false );
$html = alg_pxf_settings_html();
alg_pxf_at( 'card: toggle off', false !== strpos( $html, 'name="settings[alerts_enabled]"' ) && ! preg_match( '/name="settings\[alerts_enabled\]" value="1" checked/', $html ) );

alg_pxf_settings_set( true, 'kept@example.test' );
$out = apply_filters( 'alg_wc_pxf_admin_save_settings', $base, array( 'batch_size' => '50' ) );
alg_pxf_at( 'save: a post without the alert fields keeps them', true === $out['alerts_enabled'] && 'kept@example.test' === $out['alerts_recipients'], $out );

wp_clear_scheduled_hook( 'alg_wc_pxf_alerts_check' );
$a::maybe_schedule();
alg_pxf_at( 'admin_init: puts the daily check back when on', false !== wp_next_scheduled( 'alg_wc_pxf_alerts_check' ) );
alg_pxf_settings_set( false );
$a::daily_check();
alg_pxf_at( 'daily check: removes its own event when off', false === wp_next_scheduled( 'alg_wc_pxf_alerts_check' ) );

// ---------------------------------------------------------------------------------------------------------------
// Free mode: Alg_WC_PXF::is_pro() false prints and sends nothing.
// ---------------------------------------------------------------------------------------------------------------

alg_pxf_settings_set( true, 'free@example.test' );
delete_post_meta( $feed, '_alg_pxf_alerts' );
add_filter( 'alg_wc_pxf_is_pro', '__return_false', 99 );
alg_pxf_mail_reset();
$html = alg_pxf_settings_html();
alg_pxf_at( 'free: no alerts card', false === strpos( $html, 'pxf-alerts' ) && false === strpos( $html, 'alerts_enabled' ) && false !== strpos( $html, 'settings[batch_size]' ) );
$state = Alg_WC_PXF_Engine::run( $feed, 'test', true );
Alg_WC_PXF_Engine::fail( $feed, $state['run_id'], 'Free failure.' );
do_action( 'alg_wc_pxf_run_done', $feed, alg_pxf_state( array( 'left_out' => 50, 'issues' => $issues ) ), '' );
update_post_meta( $feed, '_alg_pxf_state', alg_pxf_state( array( 'last_good' => time() - 30 * DAY_IN_SECONDS ) ) );
$a::daily_check();
alg_pxf_at( 'free: failed run, left out products and late feed send nothing', 0 === count( $GLOBALS['alg_pxf_mail'] ), $GLOBALS['alg_pxf_mail'] );
$defaults = apply_filters( 'alg_wc_pxf_admin_settings_defaults', array( 'batch_size' => 100 ) );
alg_pxf_at( 'free: no alert defaults added', array( 'batch_size' => 100 ) === $defaults, $defaults );
$out = apply_filters( 'alg_wc_pxf_admin_save_settings', $base, array( 'alerts_enabled' => '0', 'alerts_recipients' => 'x@example.test' ) );
alg_pxf_at( 'free: saving keeps the stored alert settings for when Pro is back', true === $out['alerts_enabled'] && 'free@example.test' === $out['alerts_recipients'], $out );
remove_filter( 'alg_wc_pxf_is_pro', '__return_false', 99 );

// ---------------------------------------------------------------------------------------------------------------
// Source checks.
// ---------------------------------------------------------------------------------------------------------------

$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/pro/v2/class-alg-wc-pxf-pro-alerts.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
alg_pxf_at( 'source: no em or en dashes, no Arabic', '' !== $src && ! preg_match( '/[\x{2013}\x{2014}\x{0600}-\x{06FF}]/u', $src ) );
// Every gettext call: its last argument (at the call's own level) is the plugin text domain.
$domains = array();
$tokens  = token_get_all( $src );
$count   = count( $tokens );
for ( $i = 0; $i < $count; $i++ ) {
	if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || ! in_array( $tokens[ $i ][1], array( '__', '_e', '_x', '_n', 'esc_html__', 'esc_html_e', 'esc_attr__', 'esc_attr_e' ), true ) ) {
		continue;
	}
	$depth = 0;
	$last  = '';
	for ( $j = $i + 1; $j < $count; $j++ ) {
		$tok = $tokens[ $j ];
		if ( '(' === $tok ) {
			$depth++;
		} elseif ( ')' === $tok ) {
			$depth--;
			if ( 0 === $depth ) {
				break;
			}
		} elseif ( ',' === $tok && 1 === $depth ) {
			$last = '';
		} elseif ( is_array( $tok ) && 1 === $depth && T_WHITESPACE !== $tok[0] ) {
			$last = T_CONSTANT_ENCAPSED_STRING === $tok[0] ? trim( $tok[1], '\'"' ) : '?';
		}
	}
	$domains[] = $last;
}
alg_pxf_at( 'source: every string uses the plugin text domain', count( $domains ) > 20 && array( 'product-xml-feeds-for-woocommerce' ) === array_values( array_unique( $domains ) ), array_count_values( $domains ) );

// ---------------------------------------------------------------------------------------------------------------
// Clean-up.
// ---------------------------------------------------------------------------------------------------------------

Alg_WC_PXF_Feeds::delete( $feed );
wp_clear_scheduled_hook( 'alg_wc_pxf_alerts_check' );
delete_transient( 'alg_pxf_alerts_invalid_' . get_current_user_id() );
if ( null === $saved_option ) {
	delete_option( 'alg_pxf_settings' );
} else {
	update_option( 'alg_pxf_settings', $saved_option, false );
}

$t = $GLOBALS['alg_pxf_at'];
echo "\n" . $t['pass'] . ' passed, ' . $t['fail'] . " failed\n";
