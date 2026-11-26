<?php
/**
 * Product XML Feeds for WooCommerce - Pro tests: upload of each new feed file by FTP, FTPS or SFTP (4.1, T15).
 *
 * Run on a test site with the Pro plugin active:
 *     wp eval-file wp-content/plugins/product-xml-feeds-for-woocommerce-pro/tests/v2/pro-upload-test.php
 * Prints one PASS or FAIL line per check and a summary. Uses a fake transport behind Alg_WC_PXF_Pro_Upload_Transport,
 * demo values on example.test only, and never connects to an outside server (the only real connection is SFTP to a
 * closed port on 127.0.0.1). Creates a feed named "PXF upload test" and deletes it at the end.
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$GLOBALS['alg_pxf_u'] = array( 'pass' => 0, 'fail' => 0 );

/**
 * alg_pxf_u: one check.
 *
 * @param   string $name   Check name.
 * @param   bool   $ok     Result.
 * @param   mixed  $detail Shown on failure.
 */
function alg_pxf_u( $name, $ok, $detail = '' ) {
	if ( $ok ) {
		$GLOBALS['alg_pxf_u']['pass']++;
		echo 'PASS ' . $name . "\n";
	} else {
		$GLOBALS['alg_pxf_u']['fail']++;
		echo 'FAIL ' . $name . ( '' !== $detail ? ' :: ' . ( is_scalar( $detail ) ? $detail : wp_json_encode( $detail ) ) : '' ) . "\n";
	}
}

if ( ! class_exists( 'Alg_WC_PXF_Pro_Upload' ) || ! class_exists( 'Alg_WC_PXF_Engine' ) ) {
	alg_pxf_u( 'upload and engine classes loaded', false );
	echo "\n0 passed, 1 failed\n";
	return;
}

if ( ! class_exists( 'Alg_WC_PXF_Test_Fake_Transport' ) ) :

/**
 * Test only: a transport that keeps "uploaded" files in memory and can fail or throw at any step.
 */
class Alg_WC_PXF_Test_Fake_Transport implements Alg_WC_PXF_Pro_Upload_Transport {

	/** @var array Calls: array( step, args... ). */
	public $calls = array();

	/** @var array Remote path => content. */
	public $files = array();

	/** @var array Step => error message. */
	public $fail = array();

	/** @var string Step that throws. */
	public $throw = '';

	/** @var string Current folder. */
	public $cwd = '';

	/** @var string Server key fingerprint this fake shows (SFTP). */
	public $key = '';

	public function connect( array $settings ) {
		$this->calls[] = array( 'connect', $settings );
		if ( ! empty( $settings['host_key'] ) && $settings['host_key'] !== $this->key ) {
			return new WP_Error( 'alg_pxf_upload_host_key', 'The server shows a different identity key.' );
		}
		return $this->result( 'connect' );
	}

	public function chdir( $folder ) {
		$this->calls[] = array( 'chdir', $folder );
		$r = $this->result( 'chdir' );
		if ( true === $r ) {
			$this->cwd = $folder;
		}
		return $r;
	}

	public function put( $local, $name ) {
		$this->calls[] = array( 'put', $local, $name );
		$r = $this->result( 'put' );
		if ( true === $r ) {
			$this->files[ $this->cwd . '/' . $name ] = file_get_contents( $local ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		return $r;
	}

	public function delete( $name ) {
		$this->calls[] = array( 'delete', $name );
		$r = $this->result( 'delete' );
		if ( true === $r ) {
			unset( $this->files[ $this->cwd . '/' . $name ] );
		}
		return $r;
	}

	public function rename( $from, $to ) {
		$this->calls[] = array( 'rename', $from, $to );
		$r = $this->result( 'rename' );
		if ( true === $r && isset( $this->files[ $this->cwd . '/' . $from ] ) ) {
			$this->files[ $this->cwd . '/' . $to ] = $this->files[ $this->cwd . '/' . $from ];
			unset( $this->files[ $this->cwd . '/' . $from ] );
		}
		return $r;
	}

	public function host_key() {
		return $this->key;
	}

	public function close() {
		$this->calls[] = array( 'close' );
	}

	protected function result( $step ) {
		if ( $this->throw === $step ) {
			throw new RuntimeException( 'Fake transport broke at ' . $step );
		}
		return isset( $this->fail[ $step ] ) ? new WP_Error( 'fake_' . $step, $this->fail[ $step ] ) : true;
	}

	public function steps() {
		return array_map( function ( $c ) { return $c[0]; }, $this->calls );
	}

	public function call( $step ) {
		foreach ( $this->calls as $c ) {
			if ( $step === $c[0] ) {
				return $c;
			}
		}
		return null;
	}

	public function reset() {
		$this->calls = array();
		$this->files = array();
		$this->fail  = array();
		$this->throw = '';
		$this->cwd   = '';
		$this->key   = '';
	}
}

endif;

// ---------------------------------------------------------------------------------------------------------------
// Set-up.
// ---------------------------------------------------------------------------------------------------------------

$u     = 'Alg_WC_PXF_Pro_Upload';
$fake  = new Alg_WC_PXF_Test_Fake_Transport();
$fakef = function () use ( $fake ) {
	return $fake;
};
add_filter( 'alg_wc_pxf_upload_transport', $fakef );

$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin ? $admin->ID : 1 );

// Admin screen classes (the admin module loads only in wp-admin).
foreach ( array( 'Alg_WC_PXF_Admin_UI' => 'admin/class-alg-wc-pxf-admin-ui.php', 'Alg_WC_PXF_Admin' => 'admin/class-alg-wc-pxf-admin.php' ) as $class => $file ) {
	if ( ! class_exists( $class ) && file_exists( Alg_WC_PXF::dir() . $file ) ) {
		require_once Alg_WC_PXF::dir() . $file;
	}
}

$cleanup = function () use ( $u ) {
	foreach ( Alg_WC_PXF_Feeds::all() as $old ) {
		if ( 0 === strpos( (string) get_post_field( 'post_title', $old, 'raw' ), 'PXF upload test' ) ) {
			$u::forget( $old );
			Alg_WC_PXF_Feeds::delete( $old );
		}
	}
	foreach ( (array) glob( Alg_WC_PXF_Feeds::dir() . '/pxf-upload-test*' ) as $file ) {
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
};
$cleanup();

$run = function ( $feed_id ) {
	$state = Alg_WC_PXF_Engine::run( $feed_id, 'test', true );
	if ( is_wp_error( $state ) ) {
		return array( 'status' => 'wp_error', 'error' => $state->get_error_message() );
	}
	for ( $i = 0; $i < 300; $i++ ) {
		$state = Alg_WC_PXF_Engine::tick( $feed_id );
		if ( ! in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
			break;
		}
	}
	return $state;
};

$rows = function ( $feed_id ) {
	ob_start();
	do_action( 'alg_wc_pxf_feed_settings_rows', $feed_id, Alg_WC_PXF_Feeds::get_config( $feed_id ) );
	return (string) ob_get_clean();
};

$raw_upload = function ( $feed_id ) {
	$raw = get_post_meta( $feed_id, Alg_WC_PXF_Feeds::META_CONFIG, true );
	return ( is_array( $raw ) && isset( $raw['upload'] ) ) ? $raw['upload'] : null;
};

// A small category keeps the real runs short.
$cat = 0;
foreach ( (array) get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'ASC', 'number' => 50 ) ) as $term ) {
	if ( is_object( $term ) && $term->count >= 3 ) {
		$cat = (int) $term->term_id;
		break;
	}
}
$feed  = Alg_WC_PXF_Feeds::create( array(
	'name'      => 'PXF upload test',
	'channel'   => 'google',
	'file_slug' => 'pxf-upload-test',
	'filters'   => array( 'include_cats' => $cat ? array( $cat ) : array() ),
) );
if ( is_wp_error( $feed ) ) {
	alg_pxf_u( 'test feed created', false, $feed->get_error_message() );
	echo "\n" . $GLOBALS['alg_pxf_u']['pass'] . ' passed, ' . $GLOBALS['alg_pxf_u']['fail'] . " failed\n";
	return;
}
$path = Alg_WC_PXF_Feeds::file_path( $feed );

// ---------------------------------------------------------------------------------------------------------------
// Loading and hooks.
// ---------------------------------------------------------------------------------------------------------------

alg_pxf_u( 'is_pro', Alg_WC_PXF::is_pro() );
alg_pxf_u( 'classes loaded: upload, transport interface, FTP, SFTP', interface_exists( 'Alg_WC_PXF_Pro_Upload_Transport' ) && class_exists( 'Alg_WC_PXF_Pro_Upload_FTP' ) && class_exists( 'Alg_WC_PXF_Pro_Upload_SFTP' ) );
alg_pxf_u( 'hooked on alg_wc_pxf_run_done', false !== has_action( 'alg_wc_pxf_run_done', array( $u, 'on_run_done' ) ) );
alg_pxf_u( 'hooked on alg_wc_pxf_feed_settings_rows', false !== has_action( 'alg_wc_pxf_feed_settings_rows', array( $u, 'rows' ) ) );
alg_pxf_u( 'hooked on alg_wc_pxf_sanitize_config', false !== has_filter( 'alg_wc_pxf_sanitize_config', array( $u, 'sanitize' ) ) );
alg_pxf_u( 'hooked on alg_wc_pxf_admin_sanitize_config', false !== has_filter( 'alg_wc_pxf_admin_sanitize_config', array( $u, 'admin_sanitize' ) ) );
alg_pxf_u( 'background action alg_wc_pxf_upload hooked', false !== has_action( 'alg_wc_pxf_upload', array( $u, 'upload' ) ) );
alg_pxf_u( 'JavaScript file present', file_exists( plugin_dir_path( ALG_WC_PRODUCT_XML_FEEDS_FILE ) . 'includes/pro/v2/assets/upload.js' ) );

// ---------------------------------------------------------------------------------------------------------------
// Upload off: nothing happens.
// ---------------------------------------------------------------------------------------------------------------

$s = $u::settings( Alg_WC_PXF_Feeds::get_config( $feed ) );
alg_pxf_u( 'defaults: upload off, FTP, passive, no password', false === $s['enabled'] && 'ftp' === $s['protocol'] && true === $s['passive'] && '' === $s['pass'], $s );
$state = $run( $feed );
alg_pxf_u( 'off: the run finishes with a file', 'done' === $state['status'] && file_exists( $path ) && $state['written'] > 0, $state['status'] . ' ' . $state['error'] . ' written ' . $state['written'] );
alg_pxf_u( 'off: no upload queued after the run', array() === $u::pending( $feed ) );
alg_pxf_u( 'off: no connection made', array() === $fake->calls );
alg_pxf_u( 'off: no upload result saved', '' === get_post_meta( $feed, $u::META, true ) );
alg_pxf_u( 'off: the upload action does nothing', false === $u::upload( $feed ) && array() === $fake->calls );

// ---------------------------------------------------------------------------------------------------------------
// Sanitize (REST and JavaScript path: Alg_WC_PXF_Feeds::save_config()).
// ---------------------------------------------------------------------------------------------------------------

$cfg = Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array(
	'enabled'   => '1',
	'protocol'  => 'SFTP',
	'host'      => ' sftp://Demo@Files.Example.test:2222/some/path ',
	'port'      => '',
	'user'      => " demo\x01user ",
	'password'  => 'Demo pass 1!',
	'folder'    => '\\feeds\\daily\\',
	'file_name' => '..\\My Feed File?.xml',
	'passive'   => '0',
	'pass'      => 'v1:forged',
	'extra'     => 'not kept',
) ) );
$up  = $cfg['upload'];
alg_pxf_u( 'sanitize: on, protocol lower-cased', true === $up['enabled'] && 'sftp' === $up['protocol'], $up );
alg_pxf_u( 'sanitize: address without scheme, user or path; port taken from it', 'files.example.test' === $up['host'] && 2222 === $up['port'], $up );
alg_pxf_u( 'sanitize: user name without control characters', 'demouser' === $up['user'], $up['user'] );
alg_pxf_u( 'sanitize: folder with forward slashes, no trailing slash', '/feeds/daily' === $up['folder'], $up['folder'] );
alg_pxf_u( 'sanitize: file name without folders or unsafe characters', 'My-Feed-File.xml' === $up['file_name'], $up['file_name'] );
alg_pxf_u( 'sanitize: passive off', false === $up['passive'] );
alg_pxf_u( 'sanitize: unknown keys and the typed password are not kept', ! isset( $up['extra'] ) && ! isset( $up['password'] ) );
alg_pxf_u( 'sanitize: a posted "pass" is never taken', 'v1:forged' !== $up['pass'] && 0 === strpos( $up['pass'], 'v1:' ) );
$c = $u::clean( array( 'protocol' => 'gopher', 'port' => '99999', 'enabled' => 'no', 'host' => 'FTP.example.test', 'file_name' => '.hidden.xml' ) );
alg_pxf_u( 'sanitize: unknown protocol becomes FTP, bad port becomes the usual one, off', 'ftp' === $c['protocol'] && 0 === $c['port'] && false === $c['enabled'], $c );
alg_pxf_u( 'sanitize: no leading dot in the file name; passive on by default', 'hidden.xml' === $c['file_name'] && true === $c['passive'], $c );
$c = $u::clean( array( 'port' => '2121', 'host' => 'ftp.example.test:21', 'folder' => '/' ) );
alg_pxf_u( 'sanitize: a set port wins over the port in the address; root folder kept', 2121 === $c['port'] && 'ftp.example.test' === $c['host'] && '/' === $c['folder'], $c );

// ---------------------------------------------------------------------------------------------------------------
// Password encrypted at rest.
// ---------------------------------------------------------------------------------------------------------------

$raw  = $raw_upload( $feed );
$enc1 = (string) $raw['pass'];
global $wpdb;
$db = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $feed, Alg_WC_PXF_Feeds::META_CONFIG ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
alg_pxf_u( 'password: not in the database in plain text', '' !== $db && false === strpos( $db, 'Demo pass 1!' ) );
alg_pxf_u( 'password: stored encrypted (v1:), no "password" key', 0 === strpos( $enc1, 'v1:' ) && ! isset( $raw['password'] ), $raw );
alg_pxf_u( 'password: decrypts to the typed one', 'Demo pass 1!' === $u::decrypt( $enc1 ) );
alg_pxf_u( 'password: two encryptions of one password differ', $u::encrypt( 'x' ) !== $u::encrypt( 'x' ) );
$tampered = substr( $enc1, 0, -1 ) . ( 'a' === substr( $enc1, -1 ) ? 'b' : 'a' );
alg_pxf_u( 'password: a changed cipher text is refused', false === $u::decrypt( $tampered ) && false === $u::decrypt( 'plain' ) && false === $u::decrypt( '' ) );

Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'enabled' => '1', 'protocol' => 'sftp', 'host' => 'files.example.test', 'port' => '2222', 'user' => 'demouser', 'password' => '', 'folder' => '/feeds/daily', 'file_name' => '', 'passive' => '1' ) ) );
alg_pxf_u( 'password: an empty password field keeps the saved one', $enc1 === $raw_upload( $feed )['pass'] );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'schedule' => 'manual' ) );
$raw = $raw_upload( $feed );
alg_pxf_u( 'password: saving other settings keeps it', $enc1 === $raw['pass'] && 'files.example.test' === $raw['host'] );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'folder' => '/feeds' ) ) );
$raw = $raw_upload( $feed );
alg_pxf_u( 'password: a partial upload change keeps the rest', $enc1 === $raw['pass'] && 'files.example.test' === $raw['host'] && 'demouser' === $raw['user'] && '/feeds' === $raw['folder'] && true === $raw['enabled'], $raw );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'pass' => 'v1:00ff' ) ) );
alg_pxf_u( 'password: a posted "pass" never replaces the saved one', $enc1 === $raw_upload( $feed )['pass'] );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'host' => 'other.example.test' ) ) );
alg_pxf_u( 'password: a new server without a password clears the saved one', '' === $raw_upload( $feed )['pass'] );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'host' => 'files.example.test', 'password' => 'Demo pass 2!' ) ) );
$enc2 = (string) $raw_upload( $feed )['pass'];
alg_pxf_u( 'password: a new password replaces it', 'Demo pass 2!' === $u::decrypt( $enc2 ) && $enc2 !== $enc1 );

$in  = array( 'upload' => array( 'enabled' => '1', 'protocol' => 'ftps', 'host' => 'ftp.example.test', 'user' => 'demo', 'password' => 'Typed 3', 'pass' => 'v1:forged', 'folder' => 'feeds', 'file_name' => '', 'passive' => '1' ) );
$out = class_exists( 'Alg_WC_PXF_Admin' ) ? Alg_WC_PXF_Admin::sanitize_config( $in ) : apply_filters( 'alg_wc_pxf_admin_sanitize_config', array(), $in );
alg_pxf_u( 'admin form: typed password passed on for encryption, posted "pass" dropped', isset( $out['upload'] ) && 'Typed 3' === $out['upload']['password'] && ! isset( $out['upload']['pass'] ) && 'ftps' === $out['upload']['protocol'], $out );

// ---------------------------------------------------------------------------------------------------------------
// Never in the page HTML or a REST response.
// ---------------------------------------------------------------------------------------------------------------

$html = $rows( $feed );
alg_pxf_u( 'screen: rows printed (toggle, fields, test button)', false !== strpos( $html, 'name="config[upload][enabled]"' ) && false !== strpos( $html, 'name="config[upload][host]"' ) && false !== strpos( $html, 'data-pxf-upload-test' ) );
alg_pxf_u( 'screen: saved values shown', false !== strpos( $html, 'value="files.example.test"' ) && false !== strpos( $html, 'value="demouser"' ) && false !== strpos( $html, 'value="2222"' ) );
alg_pxf_u( 'screen: "Saved. Leave empty to keep it." for the password', false !== strpos( $html, 'Saved. Leave empty to keep it.' ) );
alg_pxf_u( 'screen: password field empty', 1 === preg_match( '/<input id="pxf-up-pass" class="input" type="password" name="config\[upload\]\[password\]" value="" /', $html ) );
alg_pxf_u( 'screen: password not in the HTML, plain or encrypted', false === strpos( $html, 'Demo pass 2!' ) && false === strpos( $html, $enc2 ) && false === strpos( $html, substr( $enc2, 3, 40 ) ) );
alg_pxf_u( 'screen: script queued', wp_script_is( 'alg-wc-pxf-pro-upload', 'enqueued' ) );
$res  = rest_do_request( new WP_REST_Request( 'GET', '/alg-pxf/v1/feeds/' . $feed ) );
$data = $res->get_data();
$json = (string) wp_json_encode( $data );
alg_pxf_u( 'REST feed: no password, has_password true', 200 === $res->get_status() && isset( $data['config']['upload'] ) && ! isset( $data['config']['upload']['pass'] ) && true === $data['config']['upload']['has_password'], $data['config']['upload'] ?? null );
alg_pxf_u( 'REST feed: password not in the JSON, plain or encrypted', false === strpos( $json, 'Demo pass 2!' ) && false === strpos( $json, substr( $enc2, 3, 40 ) ) );
$put  = new WP_REST_Request( 'PUT', '/alg-pxf/v1/feeds/' . $feed );
$put->set_header( 'content-type', 'application/json' );
$put->set_body( wp_json_encode( array( 'config' => $data['config'] ) ) );
$res  = rest_do_request( $put );
alg_pxf_u( 'REST feed: saving the returned config back keeps the password', 200 === $res->get_status() && $enc2 === $raw_upload( $feed )['pass'] && false === strpos( (string) wp_json_encode( $res->get_data() ), substr( $enc2, 3, 40 ) ) );

// ---------------------------------------------------------------------------------------------------------------
// Upload after a run, in the background.
// ---------------------------------------------------------------------------------------------------------------

Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'enabled' => '1', 'protocol' => 'sftp', 'host' => 'files.example.test', 'port' => '2222', 'user' => 'demouser', 'folder' => '/feeds', 'file_name' => '', 'passive' => '1' ) ) );
$done = array();
$on_done = function ( $feed_id, $record ) use ( &$done ) {
	$done[] = array( $feed_id, $record );
};
add_action( 'alg_wc_pxf_upload_done', $on_done, 10, 2 );
$fake->reset();
$state = $run( $feed );
alg_pxf_u( 'on: the run finishes', 'done' === $state['status'], $state['status'] . ' ' . $state['error'] );
alg_pxf_u( 'on: one Action Scheduler action queued (hook alg_wc_pxf_upload, group alg-pxf)', 1 === count( $u::pending( $feed ) ) );
alg_pxf_u( 'on: nothing sent during the run', array() === $fake->calls );
alg_pxf_u( 'on: the screen says it waits to upload', false !== strpos( $rows( $feed ), 'Waiting to upload' ) );
do_action( 'alg_wc_pxf_run_done', $feed, $state, $path );
alg_pxf_u( 'on: still one pending upload after a second run', 1 === count( $u::pending( $feed ) ) );

do_action( 'alg_wc_pxf_upload', $feed ); // What Action Scheduler runs in the background.
$name    = Alg_WC_PXF_Feeds::file_name( $feed );
$connect = $fake->call( 'connect' );
$put     = $fake->call( 'put' );
alg_pxf_u( 'upload: connect, folder, put, rename, close', array( 'connect', 'chdir', 'put', 'rename', 'close' ) === $fake->steps(), $fake->steps() );
alg_pxf_u( 'upload: server, port, user and decrypted password', $connect && 'files.example.test' === $connect[1]['host'] && 2222 === $connect[1]['port'] && 'demouser' === $connect[1]['user'] && 'Demo pass 2!' === $connect[1]['pass'] && $connect[1]['timeout'] > 0 );
alg_pxf_u( 'upload: into the folder', array( 'chdir', '/feeds' ) === $fake->call( 'chdir' ) );
alg_pxf_u( 'upload: the feed file under its own name (via a temporary name)', $put && $path === $put[1] && $name . '.uploading' === $put[2] && array( 'rename', $name . '.uploading', $name ) === $fake->call( 'rename' ), $put );
alg_pxf_u( 'upload: the server got the same bytes', isset( $fake->files[ '/feeds/' . $name ] ) && file_get_contents( $path ) === $fake->files[ '/feeds/' . $name ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$r = $u::result( $feed );
alg_pxf_u( 'upload: result ok with time, file and server', true === $r['ok'] && $r['time'] > 0 && $name === $r['file'] && 'files.example.test' === $r['host'] && '' === $r['message'] && 0 === $r['queued'] && $r['bytes'] === filesize( $path ), $r );
$st = Alg_WC_PXF_Feeds::get_state( $feed, true );
alg_pxf_u( 'upload: result kept in the feed state', isset( $st['upload'] ) && true === $st['upload']['ok'] && $r['time'] === $st['upload']['time'] && 'done' === $st['status'] );
alg_pxf_u( 'upload: alg_wc_pxf_upload_done fired', 1 === count( $done ) && $feed === $done[0][0] && true === $done[0][1]['ok'] );
$html = $rows( $feed );
alg_pxf_u( 'screen: last upload shown as Uploaded with the file name', false !== strpos( $html, 'Uploaded' ) && false !== strpos( $html, esc_html( $name ) ) );
$u::forget( $feed );
alg_pxf_u( 'upload: pending action removed by forget()', array() === $u::pending( $feed ) );

$fresh = Alg_WC_PXF_Engine::run( $feed, 'test', true );
$st    = Alg_WC_PXF_Feeds::get_state( $feed, true );
alg_pxf_u( 'state: a new run keeps the last upload result', ! is_wp_error( $fresh ) && isset( $st['upload'] ) && true === $st['upload']['ok'] && in_array( $st['status'], array( 'queued', 'running' ), true ) );
for ( $i = 0; $i < 300; $i++ ) {
	$st = Alg_WC_PXF_Engine::tick( $feed );
	if ( ! in_array( $st['status'], array( 'queued', 'running' ), true ) ) {
		break;
	}
}
$u::forget( $feed );

Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'file_name' => 'shop-feed.xml' ) ) );
$fake->reset();
$u::upload( $feed );
$put = $fake->call( 'put' );
alg_pxf_u( 'upload: own file name on the server', $put && 'shop-feed.xml.uploading' === $put[2] && isset( $fake->files['/feeds/shop-feed.xml'] ) );

// ---------------------------------------------------------------------------------------------------------------
// A failed upload keeps the local feed and records a plain error.
// ---------------------------------------------------------------------------------------------------------------

clearstatcache();
$md5    = md5_file( $path );
$before = Alg_WC_PXF_Feeds::get_state( $feed, true );
$fake->reset();
$fake->fail['put'] = 'The file could not be written on the server. Check that this user may write in the folder.';
$ok = $u::upload( $feed );
clearstatcache();
$after = Alg_WC_PXF_Feeds::get_state( $feed, true );
$r     = $u::result( $feed );
alg_pxf_u( 'failed: upload returns false', false === $ok );
alg_pxf_u( 'failed: local file kept as it was', file_exists( $path ) && md5_file( $path ) === $md5 );
alg_pxf_u( 'failed: run state untouched', 'done' === $after['status'] && $before['last_good'] === $after['last_good'] && $before['written'] === $after['written'] && '' === $after['error'] && $before['run_id'] === $after['run_id'] );
alg_pxf_u( 'failed: plain error recorded with the time', false === $r['ok'] && $fake->fail['put'] === $r['message'] && $r['time'] > 0, $r );
alg_pxf_u( 'failed: kept in the feed state too', isset( $after['upload'] ) && false === $after['upload']['ok'] && $fake->fail['put'] === $after['upload']['message'] );
alg_pxf_u( 'failed: connection closed', 'close' === end( $fake->calls )[0] );
$html = $rows( $feed );
alg_pxf_u( 'screen: Upload failed with the reason', false !== strpos( $html, 'Upload failed' ) && false !== strpos( $html, esc_html( $fake->fail['put'] ) ) );

$fake->reset();
$fake->throw = 'put';
$caught = '';
try {
	$ok = $u::upload( $feed );
} catch ( Throwable $e ) {
	$caught = $e->getMessage();
}
$r = $u::result( $feed );
alg_pxf_u( 'failed: an exception in the transport is caught and recorded', '' === $caught && false === $ok && false !== strpos( $r['message'], 'Fake transport broke at put' ) && file_exists( $path ) && md5_file( $path ) === $md5, $r['message'] );

$fake->reset();
$fake->fail['connect'] = 'Could not reach files.example.test on port 2222. Check the server address and the port.';
$u::upload( $feed );
alg_pxf_u( 'failed: no connection, nothing written', array( 'connect', 'close' ) === $fake->steps() && $fake->fail['connect'] === $u::result( $feed )['message'], $fake->steps() );

$fake->reset();
$fake->fail['chdir'] = 'The folder "/feeds" was not found on the server.';
$u::upload( $feed );
alg_pxf_u( 'failed: missing folder, nothing written', array( 'connect', 'chdir', 'close' ) === $fake->steps() && $fake->fail['chdir'] === $u::result( $feed )['message'] );

$cfg_raw = get_post_meta( $feed, Alg_WC_PXF_Feeds::META_CONFIG, true );
$cfg_bad = $cfg_raw;
$cfg_bad['upload']['pass'] = $tampered;
update_post_meta( $feed, Alg_WC_PXF_Feeds::META_CONFIG, $cfg_bad );
$fake->reset();
$u::upload( $feed );
alg_pxf_u( 'failed: unreadable saved password gives a plain message, no connection', array() === $fake->calls && false !== strpos( $u::result( $feed )['message'], 'saved password can not be read' ) );
update_post_meta( $feed, Alg_WC_PXF_Feeds::META_CONFIG, $cfg_raw );

rename( $path, $path . '.hold' );
$fake->reset();
$u::upload( $feed );
rename( $path . '.hold', $path );
alg_pxf_u( 'failed: missing local file gives a plain message, no connection', array() === $fake->calls && false !== strpos( $u::result( $feed )['message'], 'feed file is missing' ) );

// ---------------------------------------------------------------------------------------------------------------
// Test connection route: permission, nonce, behaviour.
// ---------------------------------------------------------------------------------------------------------------

$routes = rest_get_server()->get_routes();
alg_pxf_u( 'route: POST alg-pxf/v1/feeds/<id>/upload-test registered', isset( $routes['/alg-pxf/v1/feeds/(?P<id>\d+)/upload-test'] ) );
$test = function ( $body, $nonce = null ) use ( $feed ) {
	$request = new WP_REST_Request( 'POST', '/alg-pxf/v1/feeds/' . $feed . '/upload-test' );
	$request->set_header( 'content-type', 'application/json' );
	if ( null !== $nonce ) {
		$request->set_header( 'X-WP-Nonce', $nonce );
	}
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$meta_before = get_post_meta( $feed, $u::META, true );
$cfg_before  = get_post_meta( $feed, Alg_WC_PXF_Feeds::META_CONFIG, true );

$fake->reset();
$res = $test( array() );
alg_pxf_u( 'route: no nonce refused (403)', 403 === $res->get_status() && 'alg_pxf_bad_nonce' === $res->as_error()->get_error_code() && array() === $fake->calls, $res->get_status() );
$res = $test( array(), 'not-a-nonce' );
alg_pxf_u( 'route: wrong nonce refused (403)', 403 === $res->get_status() && array() === $fake->calls );
wp_set_current_user( 0 );
$res = $test( array(), wp_create_nonce( 'wp_rest' ) );
alg_pxf_u( 'route: logged-out visitor refused (401)', 401 === $res->get_status() && array() === $fake->calls, $res->get_status() );
$writer = get_user_by( 'login', 'writer' ); // Contributor on the test sites.
if ( $writer && ! user_can( $writer, 'manage_woocommerce' ) ) {
	wp_set_current_user( $writer->ID );
	$res = $test( array(), wp_create_nonce( 'wp_rest' ) );
	alg_pxf_u( 'route: user without manage_woocommerce refused (403)', 403 === $res->get_status() && array() === $fake->calls, $res->get_status() );
} else {
	echo "SKIP route: no test user without manage_woocommerce\n";
}
wp_set_current_user( $admin ? $admin->ID : 1 );
$nonce = wp_create_nonce( 'wp_rest' );

$fake->reset();
$res  = $test( array(), $nonce );
$data = $res->get_data();
$put  = $fake->call( 'put' );
$del  = $fake->call( 'delete' );
alg_pxf_u( 'route: saved settings work: connect, folder, put, delete, close', 200 === $res->get_status() && true === $data['ok'] && array( 'connect', 'chdir', 'put', 'delete', 'close' ) === $fake->steps(), $data );
alg_pxf_u( 'route: small test file written and deleted again', $put && 0 === strpos( $put[2], 'pxf-connection-test-' ) && $del && $put[2] === $del[1] && array() === $fake->files );
alg_pxf_u( 'route: local test file removed', $put && ! file_exists( $put[1] ) );
alg_pxf_u( 'route: uses the saved password', 'Demo pass 2!' === $fake->call( 'connect' )[1]['pass'] );
alg_pxf_u( 'route: plain message', is_string( $data['message'] ) && 0 === strpos( $data['message'], 'Connected.' ), $data['message'] );

$fake->reset();
$res  = $test( array( 'upload' => array( 'protocol' => 'ftp', 'host' => 'new.example.test', 'user' => 'demouser', 'password' => '' ) ), $nonce );
$data = $res->get_data();
alg_pxf_u( 'route: a new server without a password asks for it, no connection', 200 === $res->get_status() && false === $data['ok'] && false !== strpos( $data['message'], 'Type the password' ) && array() === $fake->calls, $data );
$fake->reset();
$res     = $test( array( 'upload' => array( 'protocol' => 'ftp', 'host' => 'new.example.test', 'port' => '2121', 'user' => 'other', 'password' => 'Typed 4', 'folder' => '', 'passive' => '1' ) ), $nonce );
$data    = $res->get_data();
$connect = $fake->call( 'connect' );
alg_pxf_u( 'route: values from the screen used before saving', true === $data['ok'] && 'new.example.test' === $connect[1]['host'] && 2121 === $connect[1]['port'] && 'other' === $connect[1]['user'] && 'Typed 4' === $connect[1]['pass'] && true === $connect[1]['passive'] && null === $fake->call( 'chdir' ), $connect );
$fake->reset();
$fake->fail['delete'] = 'Permission denied';
$data = $test( array(), $nonce )->get_data();
alg_pxf_u( 'route: test file left behind is reported', true === $data['ok'] && false !== strpos( $data['message'], 'could not delete it again' ), $data );
$fake->reset();
$fake->fail['connect'] = 'The server did not accept the user name or password.';
$data = $test( array(), $nonce )->get_data();
alg_pxf_u( 'route: failed login reported in plain words', false === $data['ok'] && $fake->fail['connect'] === $data['message'], $data );
alg_pxf_u( 'route: testing changes no settings and no upload result', $cfg_before === get_post_meta( $feed, Alg_WC_PXF_Feeds::META_CONFIG, true ) && $meta_before === get_post_meta( $feed, $u::META, true ) );
$res = rest_do_request( new WP_REST_Request( 'POST', '/alg-pxf/v1/feeds/999999999/upload-test' ) );
alg_pxf_u( 'route: unknown feed refused', 200 !== $res->get_status() );

// ---------------------------------------------------------------------------------------------------------------
// Real transports (no outside server).
// ---------------------------------------------------------------------------------------------------------------

remove_filter( 'alg_wc_pxf_upload_transport', $fakef );
$t = $u::transport( 'ftp' );
if ( function_exists( 'ftp_connect' ) ) {
	alg_pxf_u( 'ftp: transport ready (PHP ftp extension on)', $t instanceof Alg_WC_PXF_Pro_Upload_FTP );
} else {
	alg_pxf_u( 'ftp: plain message when PHP has no ftp extension', is_wp_error( $t ) && false !== strpos( $t->get_error_message(), 'no FTP support' ), is_wp_error( $t ) ? $t->get_error_message() : '' );
}
$t = $u::transport( 'ftps' );
if ( function_exists( 'ftp_ssl_connect' ) ) {
	alg_pxf_u( 'ftps: transport ready (ftp_ssl_connect exists)', $t instanceof Alg_WC_PXF_Pro_Upload_FTP );
} else {
	alg_pxf_u( 'ftps: plain message when PHP has no FTP over TLS', is_wp_error( $t ) && '' !== $t->get_error_message() );
}
$ftp = new Alg_WC_PXF_Pro_Upload_FTP( false );
$r   = $ftp->connect( array( 'host' => '127.0.0.1', 'port' => 1, 'user' => 'demo', 'pass' => 'demo', 'passive' => true, 'timeout' => 5 ) );
alg_pxf_u( 'ftp: closed local port or no extension gives a plain error', is_wp_error( $r ) && '' !== $r->get_error_message() );
$t = $u::transport( 'sftp' );
alg_pxf_u( 'sftp: bundled phpseclib loads (scoped namespace)', $t instanceof Alg_WC_PXF_Pro_Upload_SFTP && class_exists( 'Alg_WC_PXF_Vendor\\phpseclib3\\Net\\SFTP' ) );
alg_pxf_u( 'sftp: the plugin loads no global phpseclib3 classes', ! class_exists( 'phpseclib3\\Net\\SFTP', false ) );
$started = microtime( true );
$r       = ( $t instanceof Alg_WC_PXF_Pro_Upload_SFTP ) ? $t->connect( array( 'host' => '127.0.0.1', 'port' => 1, 'user' => 'demo', 'pass' => 'demo', 'passive' => true, 'timeout' => 5 ) ) : null;
alg_pxf_u( 'sftp: closed local port gives a plain error', is_wp_error( $r ) && 0 === strpos( $r->get_error_message(), 'Could not reach 127.0.0.1 on port 1.' ) && ( microtime( true ) - $started ) < 15, is_wp_error( $r ) ? $r->get_error_message() : $r );
if ( class_exists( 'Alg_WC_PXF_Vendor\\phpseclib3\\Crypt\\EC' ) ) {
	$key = Alg_WC_PXF_Vendor\phpseclib3\Crypt\EC::createKey( 'Ed25519' );
	alg_pxf_u( 'sftp: library crypto works (Ed25519 sign and verify)', true === $key->getPublicKey()->verify( 'pxf', $key->sign( 'pxf' ) ) );
}
add_filter( 'alg_wc_pxf_upload_transport', $fakef );

// ---------------------------------------------------------------------------------------------------------------
// Free mode: shows nothing, does nothing.
// ---------------------------------------------------------------------------------------------------------------

add_filter( 'alg_wc_pxf_is_pro', '__return_false', 999 );
$meta_before = get_post_meta( $feed, $u::META, true );
$up_before   = $raw_upload( $feed );
$fake->reset();
alg_pxf_u( 'free: is_pro false', false === Alg_WC_PXF::is_pro() );
alg_pxf_u( 'free: no rows on the screen', '' === trim( $rows( $feed ) ) );
do_action( 'alg_wc_pxf_run_done', $feed, Alg_WC_PXF_Feeds::get_state( $feed ), $path );
alg_pxf_u( 'free: nothing queued after a run', array() === $u::pending( $feed ) && $meta_before === get_post_meta( $feed, $u::META, true ) );
alg_pxf_u( 'free: the upload action does nothing', false === $u::upload( $feed ) && array() === $fake->calls );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'upload' => array( 'enabled' => '0', 'host' => 'free.example.test', 'password' => 'Free 5' ) ) );
alg_pxf_u( 'free: posted upload settings are not taken; saved ones stay', $up_before === $raw_upload( $feed ) );
$out = apply_filters( 'alg_wc_pxf_admin_sanitize_config', array(), array( 'upload' => array( 'enabled' => '1' ) ) );
alg_pxf_u( 'free: admin form adds no upload settings', ! isset( $out['upload'] ) );
$res = $test( array(), $nonce );
alg_pxf_u( 'free: test connection refused', 200 !== $res->get_status() && array() === $fake->calls, $res->get_status() );
remove_filter( 'alg_wc_pxf_is_pro', '__return_false', 999 );

// ---------------------------------------------------------------------------------------------------------------
// 4.1 safety: written under a temporary name, then renamed; SFTP server key saved at the first upload.
// ---------------------------------------------------------------------------------------------------------------

$sf = Alg_WC_PXF_Feeds::create( array( 'name' => 'Upload safety', 'channel' => 'google', 'country' => 'US' ) );
Alg_WC_PXF_Feeds::save_config( $sf, array( 'schedule' => 'manual', 'upload' => array( 'enabled' => '1', 'protocol' => 'ftp', 'host' => 'files.example.test', 'user' => 'demo', 'password' => 'Safe 1', 'folder' => '/feeds', 'file_name' => 'safe.xml' ) ) );
$run( $sf );
$fake->reset();
$ok    = $u::upload( $sf );
$steps = $fake->steps();
$put   = $fake->call( 'put' );
$ren   = $fake->call( 'rename' );
alg_pxf_u( 'safe: written as safe.xml.uploading, then renamed to safe.xml', $ok && 'safe.xml.uploading' === $put[2] && array( 'rename', 'safe.xml.uploading', 'safe.xml' ) === $ren, $fake->calls );
alg_pxf_u( 'safe: only safe.xml is left on the server', array( '/feeds/safe.xml' ) === array_keys( $fake->files ), array_keys( $fake->files ) );

$fake->reset();
$fake->fail['rename'] = 'rename refused';
$ok = $u::upload( $sf );
alg_pxf_u( 'safe: a failed rename deletes the temporary file and records the error', ! $ok && array() === $fake->files && in_array( 'delete', $fake->steps(), true ) && false !== strpos( (string) $u::result( $sf )['message'], 'rename refused' ), $u::result( $sf ) );
alg_pxf_u( 'safe: the local feed file is kept', file_exists( Alg_WC_PXF_Feeds::file_path( $sf ) ) );

// SFTP key.
Alg_WC_PXF_Feeds::save_config( $sf, array( 'upload' => array( 'protocol' => 'sftp', 'password' => 'Safe 2' ) ) );
$fake->reset();
$fake->key = 'SHA256:FirstKeyAAAA';
$ok        = $u::upload( $sf );
$saved     = $raw_upload( $sf );
alg_pxf_u( 'key: the first SFTP upload saves the server key', $ok && 'SHA256:FirstKeyAAAA' === $saved['host_key'], $saved );
alg_pxf_u( 'key: the password is still the saved one after the key is saved', 'Safe 2' === $u::password( $u::settings( Alg_WC_PXF_Feeds::get_config( $sf ) ) ) );
$fake->reset();
$fake->key = 'SHA256:FirstKeyAAAA';
alg_pxf_u( 'key: the same key uploads again', $u::upload( $sf ) && 'SHA256:FirstKeyAAAA' === $fake->call( 'connect' )[1]['host_key'] );
$fake->reset();
$fake->key = 'SHA256:OtherKeyBBBB';
$ok        = $u::upload( $sf );
alg_pxf_u( 'key: another key stops the upload before anything is sent', ! $ok && null === $fake->call( 'put' ) && false !== strpos( (string) $u::result( $sf )['message'], 'identity key' ), $u::result( $sf ) );
Alg_WC_PXF_Feeds::save_config( $sf, array( 'upload' => array( 'host_key' => 'SHA256:Forged' ) ) );
alg_pxf_u( 'key: a posted key is never taken', 'SHA256:FirstKeyAAAA' === $raw_upload( $sf )['host_key'] );
Alg_WC_PXF_Feeds::save_config( $sf, array( 'upload' => array( 'forget_host_key' => '1' ) ) );
alg_pxf_u( 'key: "Forget the saved server key" clears it', '' === $raw_upload( $sf )['host_key'] );
$fake->reset();
$fake->key = 'SHA256:OtherKeyBBBB';
alg_pxf_u( 'key: after forgetting, the next upload saves the new key', $u::upload( $sf ) && 'SHA256:OtherKeyBBBB' === $raw_upload( $sf )['host_key'] );
Alg_WC_PXF_Feeds::save_config( $sf, array( 'upload' => array( 'host' => 'new.example.test', 'password' => 'Safe 3' ) ) );
alg_pxf_u( 'key: a new server address clears the saved key', '' === $raw_upload( $sf )['host_key'] );
$fake->reset();
$fake->key = 'SHA256:CheckKeyCCCC';
$c = $u::check( $u::settings( Alg_WC_PXF_Feeds::get_config( $sf ) ), 'Safe 3' );
alg_pxf_u( 'key: Test connection names the server key', ! empty( $c['ok'] ) && false !== strpos( $c['message'], 'SHA256:CheckKeyCCCC' ), $c );
alg_pxf_u( 'key: the Server key row is on the screen for SFTP', false !== strpos( $rows( $sf ), 'data-pxf-upload-sftp-only' ) );
Alg_WC_PXF_Feeds::delete( $sf );
wp_delete_post( $sf, true );

// ---------------------------------------------------------------------------------------------------------------
// House rules on the new files, deleting a feed, clean-up.
// ---------------------------------------------------------------------------------------------------------------

$root  = plugin_dir_path( ALG_WC_PRODUCT_XML_FEEDS_FILE );
$files = array_merge( (array) glob( $root . 'includes/pro/v2/class-alg-wc-pxf-pro-upload*.php' ), array( $root . 'includes/pro/v2/assets/upload.js', $root . 'includes/pro/v2/lib/autoload.php', __FILE__ ) );
$bad   = array();
foreach ( $files as $file ) {
	$text = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( preg_match( '/\x{2013}|\x{2014}|[\x{0600}-\x{06FF}]/u', $text ) ) {
		$bad[] = basename( $file );
	}
}
alg_pxf_u( 'house rules: no em or en dashes and no Arabic in the new files', 5 <= count( $files ) && array() === $bad, $bad );

$u::queue( $feed );
alg_pxf_u( 'delete: a pending upload exists before', 1 === count( $u::pending( $feed ) ) );
Alg_WC_PXF_Feeds::delete( $feed );
alg_pxf_u( 'delete: deleting the feed removes its pending upload', array() === $u::pending( $feed ) );

remove_action( 'alg_wc_pxf_upload_done', $on_done, 10 );
remove_filter( 'alg_wc_pxf_upload_transport', $fakef );
$cleanup();

$t = $GLOBALS['alg_pxf_u'];
echo "\n" . $t['pass'] . ' passed, ' . $t['fail'] . " failed\n";
