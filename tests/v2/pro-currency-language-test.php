<?php
/**
 * Product XML Feeds for WooCommerce - Pro tests: feeds in another currency and Polylang language feeds.
 *
 * Run on a test site with the Pro plugin active:
 *     wp eval-file wp-content/plugins/product-xml-feeds-for-woocommerce-pro/tests/v2/pro-currency-language-test.php
 * Prints one PASS or FAIL line per check and a summary. None of the currency plugins or Polylang is installed on the
 * test sites: each one is mocked through the API the adapters read (WCML's global object, CURCY's settings class,
 * Aelia's filters and option, Polylang's functions and PLL() object). Creates three published test products, a tag,
 * test feeds and their files, and removes them at the end.
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

$GLOBALS['alg_pxf_t'] = array( 'pass' => 0, 'fail' => 0 );

if ( ! function_exists( 'alg_pxf_t' ) ) {
	/**
	 * alg_pxf_t: one check.
	 *
	 * @param   string $name   Check name.
	 * @param   bool   $ok     Result.
	 * @param   mixed  $detail Shown on failure.
	 */
	function alg_pxf_t( $name, $ok, $detail = '' ) {
		if ( $ok ) {
			$GLOBALS['alg_pxf_t']['pass']++;
			echo 'PASS ' . $name . "\n";
		} else {
			$GLOBALS['alg_pxf_t']['fail']++;
			echo 'FAIL ' . $name . ( '' !== $detail ? ' :: ' . ( is_scalar( $detail ) ? $detail : wp_json_encode( $detail ) ) : '' ) . "\n";
		}
	}
}

// ---------------------------------------------------------------------------------------------------------------
// Mocks of the currency plugins (test only; the real plugins are not installed on the test sites).
// ---------------------------------------------------------------------------------------------------------------

/**
 * Mock of WCML's multi-currency object ($woocommerce_wpml->multi_currency).
 */
class Alg_PXF_Test_WCML_Multi_Currency {

	/**
	 * Rates: currency => rate against the default currency.
	 *
	 * @var array
	 */
	public $rates = array();

	/**
	 * Currency options: currency => array( 'num_decimals' ).
	 *
	 * @var array
	 */
	public $options = array();

	/**
	 * get_exchange_rates.
	 *
	 * @return array
	 */
	public function get_exchange_rates() {
		return $this->rates;
	}

	/**
	 * get_currency_details_by_code.
	 *
	 * @param  string $code Code.
	 * @return array|false
	 */
	public function get_currency_details_by_code( $code ) {
		return isset( $this->options[ $code ] ) ? $this->options[ $code ] : false;
	}

}

if ( ! class_exists( 'WOOMULTI_CURRENCY_F_Data' ) ) {
	/**
	 * Mock of CURCY's (free) settings class.
	 */
	class WOOMULTI_CURRENCY_F_Data {

		/**
		 * Currency => array( 'rate', 'decimals' ).
		 *
		 * @var array
		 */
		public static $list = array();

		/**
		 * Default currency.
		 *
		 * @var string
		 */
		public static $default = 'EUR';

		/**
		 * Instance.
		 *
		 * @var self|null
		 */
		protected static $instance = null;

		/**
		 * get_ins.
		 *
		 * @return self
		 */
		public static function get_ins() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * get_list_currencies.
		 *
		 * @return array
		 */
		public function get_list_currencies() {
			return self::$list;
		}

		/**
		 * get_default_currency.
		 *
		 * @return string
		 */
		public function get_default_currency() {
			return self::$default;
		}

	}
}

$wcml_mc = new Alg_PXF_Test_WCML_Multi_Currency();
$wcml_on = function ( array $rates, array $options = array() ) use ( $wcml_mc ) {
	$wcml_mc->rates                = $rates;
	$wcml_mc->options              = $options;
	$GLOBALS['woocommerce_wpml'] = (object) array( 'multi_currency' => $wcml_mc, 'settings' => array() );
	Alg_WC_PXF_Pro_Currency::reset();
};
$wcml_off = function () {
	unset( $GLOBALS['woocommerce_wpml'] );
	Alg_WC_PXF_Pro_Currency::reset();
};
$curcy_on = function ( array $list, $default = 'EUR' ) {
	WOOMULTI_CURRENCY_F_Data::$list    = $list;
	WOOMULTI_CURRENCY_F_Data::$default = $default;
	Alg_WC_PXF_Pro_Currency::reset();
};
$curcy_off = function () {
	WOOMULTI_CURRENCY_F_Data::$list = array();
	Alg_WC_PXF_Pro_Currency::reset();
};
$aelia_enabled = array();
$aelia_on      = function ( array $enabled, array $rates ) use ( &$aelia_enabled ) {
	$aelia_enabled                                    = $enabled;
	$GLOBALS['woocommerce-aelia-currencyswitcher'] = new stdClass();
	update_option( 'wc_aelia_currency_switcher', array( 'exchange_rates' => $rates ) );
	Alg_WC_PXF_Pro_Currency::reset();
};
$aelia_off = function () {
	unset( $GLOBALS['woocommerce-aelia-currencyswitcher'] );
	delete_option( 'wc_aelia_currency_switcher' );
	Alg_WC_PXF_Pro_Currency::reset();
};
add_filter(
	'wc_aelia_cs_enabled_currencies',
	function ( $list ) use ( &$aelia_enabled ) {
		return $aelia_enabled;
	}
);
add_filter(
	'wc_aelia_cs_base_currency',
	function () {
		return 'EUR';
	}
);

// ---------------------------------------------------------------------------------------------------------------
// Set-up.
// ---------------------------------------------------------------------------------------------------------------

wp_set_current_user( 1 );
$cur = 'Alg_WC_PXF_Pro_Currency';
alg_pxf_t( 'classes loaded', class_exists( 'Alg_WC_PXF_Pro_Currency' ) && class_exists( 'Alg_WC_PXF_Pro_Polylang' ) && class_exists( 'Alg_WC_PXF_Pro_Currency_WCML' ) && class_exists( 'Alg_WC_PXF_Pro_Currency_CURCY' ) && class_exists( 'Alg_WC_PXF_Pro_Currency_Aelia' ) );
alg_pxf_t( 'is_pro', Alg_WC_PXF::is_pro() );
alg_pxf_t( 'currency hooked on alg_wc_pxf_model at 50 (after the EU pack)', 50 === has_filter( 'alg_wc_pxf_model', array( $cur, 'filter_model' ) ) );
alg_pxf_t( 'currency hooked on alg_wc_pxf_source_value', 10 === has_filter( 'alg_wc_pxf_source_value', array( $cur, 'filter_source_value' ) ) );
alg_pxf_t( 'currency check on alg_wc_pxf_batch_start at 5', 5 === has_action( 'alg_wc_pxf_batch_start', array( $cur, 'batch_start' ) ) );
alg_pxf_t( 'Polylang hooked on alg_wc_pxf_query_args', 10 === has_filter( 'alg_wc_pxf_query_args', array( 'Alg_WC_PXF_Pro_Polylang', 'filter_query_args' ) ) );
alg_pxf_t( 'Polylang restores on alg_wc_pxf_batch_end and alg_wc_pxf_run_failed', false !== has_action( 'alg_wc_pxf_batch_end', array( 'Alg_WC_PXF_Pro_Polylang', 'batch_end' ) ) && false !== has_action( 'alg_wc_pxf_run_failed', array( 'Alg_WC_PXF_Pro_Polylang', 'restore' ) ) );
alg_pxf_t( 'shop currency is EUR', 'EUR' === $cur::shop_currency(), $cur::shop_currency() );
alg_pxf_t( 'no currency plugin detected before the mocks', array() === $cur::active_sources() );

foreach ( Alg_WC_PXF_Feeds::all() as $old ) {
	if ( 0 === strpos( (string) get_post_field( 'post_title', $old, 'raw' ), 'PXF currency test' ) ) {
		Alg_WC_PXF_Feeds::delete( $old );
	}
}
$tag = wp_insert_term( 'pxf-currency-test', 'product_tag' );
if ( is_wp_error( $tag ) ) {
	$existing = get_term_by( 'slug', 'pxf-currency-test', 'product_tag' );
	$tag_id   = $existing ? (int) $existing->term_id : 0;
} else {
	$tag_id = (int) $tag['term_id'];
}
$make = function ( $name, $regular, $sale = '' ) use ( $tag_id ) {
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_status( 'publish' );
	$p->set_regular_price( $regular );
	if ( '' !== $sale ) {
		$p->set_sale_price( $sale );
	}
	$p->set_tag_ids( array( $tag_id ) );
	$p->save();
	return (int) $p->get_id();
};
$p1  = $make( 'PXF Lampe de bureau', '20', '15' );
$p2  = $make( 'PXF Holzstuhl', '40' );
$p3  = $make( 'PXF Table en chene', '100' );
$cfg = function ( array $extra = array() ) use ( $tag_id ) {
	return Alg_WC_PXF_Feeds::merge_defaults( array_merge( array( 'channel' => 'google', 'filters' => array( 'include_tags' => array( $tag_id ) ) ), $extra ) );
};
$model = function ( $id, array $config ) {
	return Alg_WC_PXF_Product_Data::model( wc_get_product( $id ), $config );
};
$free = function ( $callback ) {
	add_filter( 'alg_wc_pxf_is_pro', '__return_false', 99 );
	try {
		$out = $callback();
	} finally {
		remove_filter( 'alg_wc_pxf_is_pro', '__return_false', 99 );
	}
	return $out;
};
$run_to_end = function ( $feed_id ) {
	$state = Alg_WC_PXF_Engine::run( $feed_id, 'test', true );
	if ( is_wp_error( $state ) ) {
		return array( 'status' => 'wp_error', 'error' => $state->get_error_message() );
	}
	for ( $i = 0; $i < 50; $i++ ) {
		$state = Alg_WC_PXF_Engine::tick( $feed_id );
		if ( ! in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
			break;
		}
	}
	return $state;
};
$google = Alg_WC_PXF_Channels::get( 'google' );

// ---------------------------------------------------------------------------------------------------------------
// Shop currency: nothing changes.
// ---------------------------------------------------------------------------------------------------------------

$wcml_on( array( 'EUR' => 1, 'USD' => 1.1 ) );
$base = $model( $p1, $cfg() );
alg_pxf_t( 'shop currency feed: price unchanged', '20.00' === $base['price'] && '15.00' === $base['sale_price'] && 'EUR' === $base['currency'], $base );
$same = $model( $p1, $cfg( array( 'currency' => 'EUR' ) ) );
alg_pxf_t( 'feed currency = shop currency: price unchanged', '20.00' === $same['price'] && '15.00' === $same['sale_price'], $same );
alg_pxf_t( 'feed currency = shop currency: no rate needed', null === $cur::resolve( $cfg( array( 'currency' => 'EUR' ) ) ) && null === $cur::resolve( $cfg() ) );

// ---------------------------------------------------------------------------------------------------------------
// WPML Multicurrency (WCML).
// ---------------------------------------------------------------------------------------------------------------

$wcml = new Alg_WC_PXF_Pro_Currency_WCML();
$wcml_on( array( 'EUR' => 1, 'USD' => '1.1', 'JPY' => 160.37 ), array( 'USD' => array( 'num_decimals' => 2 ), 'JPY' => array( 'num_decimals' => 0 ) ) );
alg_pxf_t( 'WCML: detected', $wcml->is_active() && array( 'EUR', 'USD', 'JPY' ) === $wcml->currencies(), $wcml->currencies() );
alg_pxf_t( 'WCML: rate EUR to USD 1.1', abs( 1.1 - (float) $wcml->rate( 'USD', 'EUR' ) ) < 1e-9, $wcml->rate( 'USD', 'EUR' ) );
alg_pxf_t( 'WCML: no rate for GBP', null === $wcml->rate( 'GBP', 'EUR' ) );
alg_pxf_t( 'WCML: decimals from num_decimals', 0 === $wcml->decimals( 'JPY' ) && 2 === $wcml->decimals( 'USD' ) );
$m = $model( $p1, $cfg( array( 'currency' => 'USD' ) ) );
alg_pxf_t( 'WCML: price 20.00 EUR becomes 22.00 USD, sale 15.00 becomes 16.50', '22.00' === $m['price'] && '16.50' === $m['sale_price'] && 'USD' === $m['currency'], $m );
$item = Alg_WC_PXF_Mapper::item( $m, $google, $cfg( array( 'currency' => 'USD' ) ) );
alg_pxf_t( 'WCML: Google item "22.00 USD" and "16.50 USD"', '22.00 USD' === $item['price'] && '16.50 USD' === $item['sale_price'], array( $item['price'], isset( $item['sale_price'] ) ? $item['sale_price'] : '' ) );
$rate = $cur::resolve( $cfg( array( 'currency' => 'USD' ) ) );
alg_pxf_t( 'WCML: rate source reported', is_array( $rate ) && 'wcml' === $rate['source'] && 'EUR' === $rate['from'] && 'USD' === $rate['to'], $rate );

// Rounding to the currency's decimals.
$m = $model( $p1, $cfg( array( 'currency' => 'JPY' ) ) );
alg_pxf_t( 'rounding: JPY has no decimals (20 x 160.37 = 3207.4 gives 3207, 15 x 160.37 = 2405.55 gives 2406)', '3207' === $m['price'] && '2406' === $m['sale_price'], $m );
$item = Alg_WC_PXF_Mapper::item( $m, $google, $cfg( array( 'currency' => 'JPY' ) ) );
alg_pxf_t( 'Google item writes "3207 JPY" (no decimals in the file either)', '3207 JPY' === $item['price'] && '2406 JPY' === $item['sale_price'], array( $item['price'], isset( $item['sale_price'] ) ? $item['sale_price'] : '' ) );
alg_pxf_t( 'rounding: ISO decimals JPY 0, KWD 3, USD 2', 0 === $cur::iso_decimals( 'JPY' ) && 3 === $cur::iso_decimals( 'KWD' ) && 2 === $cur::iso_decimals( 'USD' ) );
alg_pxf_t( 'rounding: 2 decimals, half up (19.99 x 1.1 = 21.989 gives 21.99)', '21.99' === $cur::convert( '19.99', array( 'rate' => 1.1, 'decimals' => 2 ) ) );
alg_pxf_t( 'rounding: 3 decimals (20 x 0.333333 gives 6.667)', '6.667' === $cur::convert( '20.00', array( 'rate' => 0.333333, 'decimals' => 3 ) ) );
alg_pxf_t( 'convert keeps an empty price empty', '' === $cur::convert( '', array( 'rate' => 1.1, 'decimals' => 2 ) ) );
add_filter( 'alg_wc_pxf_converted_price', $ends99 = function ( $value ) {
	return floor( $value ) + 0.99;
} );
alg_pxf_t( 'filter alg_wc_pxf_converted_price can round to .99 (22.00 gives 22.99)', '22.99' === $cur::convert( '20.00', array( 'rate' => 1.1, 'decimals' => 2 ) ) );
remove_filter( 'alg_wc_pxf_converted_price', $ends99 );

// Prices with VAT that the mapper reads from the product (idealo, Pricerunner, Skroutz).
$var_id = (int) wc_get_product_id_by_sku( 'EDGE-VAR' );
foreach ( array( 'idealo' => array( $p1, 'price' ), 'pricerunner' => array( $p1, 'Price' ) ) as $ch => $what ) {
	$spec = Alg_WC_PXF_Channels::get( $ch );
	$conf = $cfg( array( 'channel' => $ch, 'currency' => 'USD' ) );
	$was  = $free( function () use ( $model, $what, $spec, $conf ) {
		return Alg_WC_PXF_Mapper::item( $model( $what[0], $conf ), $spec, $conf );
	} );
	$now  = Alg_WC_PXF_Mapper::item( $model( $what[0], $conf ), $spec, $conf );
	$want = number_format( round( (float) $was[ $what[1] ] * 1.1, 2 ), 2, '.', '' );
	$from = $was[ $what[1] ];
	alg_pxf_t( "$ch: price with VAT read from the product is converted ($from EUR to $want USD)", $want === $now[ $what[1] ], array( $was[ $what[1] ], $now[ $what[1] ] ) );
}
if ( $var_id ) {
	$spec = Alg_WC_PXF_Channels::get( 'pricerunner' );
	$conf = $cfg( array( 'channel' => 'pricerunner', 'currency' => 'USD' ) );
	$was  = $free( function () use ( $model, $var_id, $spec, $conf ) {
		return Alg_WC_PXF_Mapper::item( $model( $var_id, $conf ), $spec, $conf );
	} );
	$now  = Alg_WC_PXF_Mapper::item( $model( $var_id, $conf ), $spec, $conf );
	$want = number_format( round( (float) $was['Price'] * 1.1, 2 ), 2, '.', '' );
	alg_pxf_t( "pricerunner: variable product converted once ($was[Price] EUR to $want USD)", $want === $now['Price'], array( $was['Price'], $now['Price'] ) );

	$spec  = Alg_WC_PXF_Channels::get( 'skroutz' );
	$conf  = $cfg( array( 'channel' => 'skroutz', 'currency' => 'USD' ) );
	$was   = $free( function () use ( $model, $var_id, $spec, $conf ) {
		return Alg_WC_PXF_Mapper::items( $model( $var_id, $conf ), $spec, $conf );
	} );
	$now   = Alg_WC_PXF_Mapper::items( $model( $var_id, $conf ), $spec, $conf );
	$ok    = count( $was ) === count( $now ) && count( $now ) > 0;
	$check = array();
	$conv  = function ( $before, $after ) use ( &$ok, &$check ) {
		if ( ! isset( $before['price'] ) && ! isset( $after['price'] ) ) {
			return; // A group or size without any price.
		}
		$want    = isset( $before['price'] ) ? number_format( round( (float) $before['price'] * 1.1, 2 ), 2, '.', '' ) : 'none';
		$got     = isset( $after['price'] ) ? $after['price'] : 'none';
		$ok      = $ok && $want === $got;
		$check[] = ( isset( $before['price'] ) ? $before['price'] : 'none' ) . ' > ' . $got;
	};
	foreach ( $now as $i => $it ) {
		$conv( $was[ $i ], $it );
		foreach ( isset( $it['variations'] ) ? (array) $it['variations'] : array() as $j => $row ) {
			$conv( isset( $was[ $i ]['variations'][ $j ] ) ? $was[ $i ]['variations'][ $j ] : array(), $row );
		}
	}
	$ok = $ok && ! empty( $check );
	alg_pxf_t( 'skroutz: color groups and their sizes converted once', $ok, $check );
} else {
	alg_pxf_t( 'EDGE-VAR product exists', false );
}

// The EU pack's 30-day lowest price (set at priority 10) is converted too.
add_filter( 'alg_wc_pxf_model', $lowest = function ( $m ) {
	$m['lowest_price_30d'] = '18.00';
	return $m;
}, 20 );
$m = $model( $p1, $cfg( array( 'currency' => 'USD' ) ) );
remove_filter( 'alg_wc_pxf_model', $lowest, 20 );
alg_pxf_t( 'lowest_price_30d (EU pack) 18.00 EUR becomes 19.80 USD', '19.80' === $m['lowest_price_30d'], $m['lowest_price_30d'] );

// Custom template feeds are not converted.
$m = $model( $p1, $cfg( array( 'channel' => 'custom', 'currency' => 'USD' ) ) );
alg_pxf_t( 'custom template feed: model prices left alone', '20.00' === $m['price'] && ! $cur::applies( $cfg( array( 'channel' => 'custom', 'currency' => 'USD' ) ) ), $m['price'] );
$wcml_off();

// ---------------------------------------------------------------------------------------------------------------
// CURCY.
// ---------------------------------------------------------------------------------------------------------------

$curcy = new Alg_WC_PXF_Pro_Currency_CURCY();
alg_pxf_t( 'CURCY: not active with no currencies', ! $curcy->is_active() );
$curcy_on( array( 'EUR' => array( 'rate' => 1, 'decimals' => 2 ), 'USD' => array( 'rate' => '1.2', 'decimals' => '2' ), 'GBP' => array( 'rate' => '0.85', 'decimals' => '2' ) ) );
alg_pxf_t( 'CURCY: detected', $curcy->is_active() && array( 'EUR', 'USD', 'GBP' ) === $curcy->currencies(), $curcy->currencies() );
$m = $model( $p1, $cfg( array( 'currency' => 'USD' ) ) );
alg_pxf_t( 'CURCY: 20.00 EUR becomes 24.00 USD, sale 18.00', '24.00' === $m['price'] && '18.00' === $m['sale_price'], $m );
$rate = $cur::resolve( $cfg( array( 'currency' => 'GBP' ) ) );
alg_pxf_t( 'CURCY: GBP rate 0.85 from curcy', is_array( $rate ) && 'curcy' === $rate['source'] && abs( 0.85 - $rate['rate'] ) < 1e-9, $rate );
$curcy_on( array( 'USD' => array( 'rate' => 1, 'decimals' => 2 ), 'EUR' => array( 'rate' => '0.8', 'decimals' => 2 ), 'GBP' => array( 'rate' => '0.7', 'decimals' => 2 ) ), 'USD' );
alg_pxf_t( 'CURCY: rates rebased when its default currency is not the shop currency (0.7 / 0.8 = 0.875)', abs( 0.875 - (float) $curcy->rate( 'GBP', 'EUR' ) ) < 1e-9, $curcy->rate( 'GBP', 'EUR' ) );
$curcy_off();

// ---------------------------------------------------------------------------------------------------------------
// Aelia Currency Switcher.
// ---------------------------------------------------------------------------------------------------------------

$aelia = new Alg_WC_PXF_Pro_Currency_Aelia();
alg_pxf_t( 'Aelia: not active before the mock', ! $aelia->is_active() );
$aelia_on( array( 'EUR', 'USD', 'CHF' ), array( 'USD' => array( 'rate' => '1.05', 'rate_markup' => '0.05', 'decimals' => 2 ), 'CHF' => array( 'rate' => '0.95', 'decimals' => 2 ), 'GBP' => array( 'rate' => '0.85' ) ) );
alg_pxf_t( 'Aelia: detected', $aelia->is_active() && array( 'EUR', 'USD', 'CHF' ) === $aelia->currencies(), $aelia->currencies() );
alg_pxf_t( 'Aelia: rate with markup 1.05 + 0.05', abs( 1.1 - (float) $aelia->rate( 'USD', 'EUR' ) ) < 1e-9, $aelia->rate( 'USD', 'EUR' ) );
alg_pxf_t( 'Aelia: a currency that is not enabled has no rate', null === $aelia->rate( 'GBP', 'EUR' ) );
$m = $model( $p1, $cfg( array( 'currency' => 'CHF' ) ) );
alg_pxf_t( 'Aelia: 20.00 EUR becomes 19.00 CHF', '19.00' === $m['price'] && '14.25' === $m['sale_price'] && 'CHF' === $m['currency'], $m );

// Detection order: WCML, then CURCY, then Aelia; the next one when the first has no rate for the currency.
$wcml_on( array( 'EUR' => 1, 'USD' => 1.3 ) );
$curcy_on( array( 'EUR' => array( 'rate' => 1, 'decimals' => 2 ), 'USD' => array( 'rate' => '1.2', 'decimals' => 2 ), 'CHF' => array( 'rate' => '0.9', 'decimals' => 2 ) ) );
$rate = $cur::resolve( $cfg( array( 'currency' => 'USD' ) ) );
alg_pxf_t( 'order: WCML first when all three have a rate', is_array( $rate ) && 'wcml' === $rate['source'] && abs( 1.3 - $rate['rate'] ) < 1e-9, $rate );
$rate = $cur::resolve( $cfg( array( 'currency' => 'CHF' ) ) );
alg_pxf_t( 'order: CURCY when WCML has no rate for CHF', is_array( $rate ) && 'curcy' === $rate['source'], $rate );
$curcy_off();
$rate = $cur::resolve( $cfg( array( 'currency' => 'CHF' ) ) );
alg_pxf_t( 'order: Aelia when neither WCML nor CURCY has CHF', is_array( $rate ) && 'aelia' === $rate['source'], $rate );
$rate = $cur::resolve( $cfg( array( 'currency' => 'USD', 'currency_rate' => '2' ) ) );
alg_pxf_t( 'order: a plugin rate goes before the fixed rate', is_array( $rate ) && 'wcml' === $rate['source'], $rate );
$rate = $cur::resolve( $cfg( array( 'currency' => 'SEK', 'currency_rate' => '11.5' ) ) );
alg_pxf_t( 'order: fixed rate when no plugin has the currency', is_array( $rate ) && 'fixed' === $rate['source'] && abs( 11.5 - $rate['rate'] ) < 1e-9, $rate );
$wcml_off();
$aelia_off();
alg_pxf_t( 'all mocks off: no source active', array() === $cur::active_sources() );

// ---------------------------------------------------------------------------------------------------------------
// Fixed rate and missing rate.
// ---------------------------------------------------------------------------------------------------------------

$m = $model( $p1, $cfg( array( 'currency' => 'USD', 'currency_rate' => '1.25' ) ) );
alg_pxf_t( 'fixed rate: 20.00 EUR at 1.25 becomes 25.00 USD', '25.00' === $m['price'] && '18.75' === $m['sale_price'], $m );
$m = $model( $p1, $cfg( array( 'currency' => 'KWD', 'currency_rate' => '0.333333' ) ) );
alg_pxf_t( 'fixed rate: KWD rounded to 3 decimals', '6.667' === $m['price'], $m['price'] );
$rate = $cur::resolve( $cfg( array( 'currency' => 'USD' ) ) );
alg_pxf_t( 'missing rate: plain message', is_wp_error( $rate ) && false !== strpos( $rate->get_error_message(), 'No exchange rate from EUR to USD' ) && false !== strpos( $rate->get_error_message(), 'fixed rate' ), is_wp_error( $rate ) ? $rate->get_error_message() : $rate );
$threw = '';
try {
	$model( $p1, $cfg( array( 'currency' => 'USD' ) ) );
} catch ( Throwable $e ) {
	$threw = $e->getMessage();
}
alg_pxf_t( 'missing rate: building the model stops instead of writing EUR prices as USD', 0 === strpos( $threw, 'No exchange rate' ), $threw );
$threw = '';
try {
	$cur::batch_start( 0, $cfg( array( 'currency' => 'USD' ) ), array() );
} catch ( Throwable $e ) {
	$threw = $e->getMessage();
}
alg_pxf_t( 'missing rate: batch start throws with "last good file was kept"', false !== strpos( $threw, 'last good file was kept' ), $threw );

// Real runs: a good USD file, then the rate goes away and the run fails with the last good file kept.
$wcml_on( array( 'EUR' => 1, 'USD' => 1.1 ) );
$feed = Alg_WC_PXF_Feeds::create( array( 'name' => 'PXF currency test USD', 'channel' => 'google', 'file_slug' => 'pxf-currency-test-usd', 'currency' => 'USD', 'schedule' => 'manual', 'variation_mode' => 'all', 'filters' => array( 'include_tags' => array( $tag_id ) ) ) );
$state = $run_to_end( $feed );
$path  = Alg_WC_PXF_Feeds::file_path( $feed );
$body  = file_exists( $path ) ? (string) file_get_contents( $path ) : '';
alg_pxf_t( 'run with a rate: done, 3 products', 'done' === $state['status'] && 3 === (int) $state['written'], $state );
alg_pxf_t( 'run with a rate: file has 22.00 USD, 44.00 USD, 110.00 USD and no EUR price', false !== strpos( $body, '22.00 USD' ) && false !== strpos( $body, '16.50 USD' ) && false !== strpos( $body, '44.00 USD' ) && false !== strpos( $body, '110.00 USD' ) && false === strpos( $body, ' EUR<' ), substr( $body, 0, 300 ) );
$hash = md5( $body );
$wcml_off();
$state = $run_to_end( $feed );
alg_pxf_t( 'run without a rate: failed with a plain message', 'failed' === $state['status'] && 0 === strpos( $state['error'], 'No exchange rate from EUR to USD' ), $state['error'] );
alg_pxf_t( 'run without a rate: no product written', 0 === (int) $state['written'], $state['written'] );
alg_pxf_t( 'run without a rate: last good file kept as it was, no temporary file left', file_exists( $path ) && md5( (string) file_get_contents( $path ) ) === $hash && ! file_exists( $path . '.tmp' ) );
Alg_WC_PXF_Feeds::save_config( $feed, array( 'currency_rate' => '1.5' ) );
$state = $run_to_end( $feed );
$body  = file_exists( $path ) ? (string) file_get_contents( $path ) : '';
alg_pxf_t( 'run with the fixed rate 1.5: done, 30.00 USD', 'done' === $state['status'] && false !== strpos( $body, '30.00 USD' ), $state );

// Preview shows the plain message instead of wrong prices.
Alg_WC_PXF_Feeds::save_config( $feed, array( 'currency_rate' => '' ) );
$req = new WP_REST_Request( 'GET', '/alg-pxf/v1/feeds/' . $feed . '/preview' );
$req->set_param( 'product', $p1 );
$res = rest_do_request( $req );
$err = $res->as_error();
alg_pxf_t( 'preview without a rate: error with the plain message', is_wp_error( $err ) && false !== strpos( $err->get_error_message(), 'No exchange rate from EUR to USD' ), $res->get_data() );
$wcml_on( array( 'EUR' => 1, 'USD' => 1.1 ) );
$res  = rest_do_request( $req );
$data = $res->get_data();
alg_pxf_t( 'preview with a rate: converted model and item', 200 === $res->get_status() && '22.00' === $data['model']['price'] && '22.00 USD' === $data['item']['price'], $data );
$wcml_off();

// ---------------------------------------------------------------------------------------------------------------
// Config sanitize.
// ---------------------------------------------------------------------------------------------------------------

$saved = Alg_WC_PXF_Feeds::save_config( $feed, array( 'currency' => 'usd', 'currency_rate' => ' 1,25 ' ) );
alg_pxf_t( 'sanitize: currency upper case, rate "1,25" saved as "1.25"', 'USD' === $saved['currency'] && '1.25' === $saved['currency_rate'], $saved );
foreach ( array( '0', '-3', 'abc', '', '1e999' ) as $bad ) {
	$saved = Alg_WC_PXF_Feeds::save_config( $feed, array( 'currency_rate' => $bad ) );
	alg_pxf_t( "sanitize: rate \"$bad\" saved as empty", '' === $saved['currency_rate'], $saved['currency_rate'] );
}
$saved = Alg_WC_PXF_Feeds::save_config( $feed, array( 'currency_rate' => array( '1' ) ) );
alg_pxf_t( 'sanitize: an array rate saved as empty', '' === $saved['currency_rate'], $saved['currency_rate'] );
$saved = Alg_WC_PXF_Feeds::save_config( $feed, array( 'currency_rate' => '1.0800' ) );
alg_pxf_t( 'sanitize: trailing zeros dropped (1.08)', '1.08' === $saved['currency_rate'], $saved['currency_rate'] );
if ( ! class_exists( 'Alg_WC_PXF_Admin' ) ) { // The admin module loads in wp-admin only.
	require_once Alg_WC_PXF::dir() . 'admin/class-alg-wc-pxf-admin-ui.php';
	require_once Alg_WC_PXF::dir() . 'admin/class-alg-wc-pxf-admin.php';
}
$posted = Alg_WC_PXF_Admin::sanitize_config( array( 'currency' => 'chf', 'currency_rate' => '0,95', 'language' => 'fr' ) );
alg_pxf_t( 'admin form post: currency, fixed rate and language kept', 'CHF' === $posted['currency'] && '0.95' === $posted['currency_rate'] && 'fr' === $posted['language'], $posted );
$posted = Alg_WC_PXF_Admin::sanitize_config( array( 'currency_rate' => '<b>2</b>' ) );
alg_pxf_t( 'admin form post: a bad rate is emptied', '' === $posted['currency_rate'], $posted );

// Settings rows.
$wcml_on( array( 'EUR' => 1, 'USD' => 1.1 ) );
ob_start();
do_action( 'alg_wc_pxf_feed_settings_rows', $feed, Alg_WC_PXF_Feeds::get_config( $feed ) );
$html = ob_get_clean();
alg_pxf_t( 'settings rows: currency select and fixed rate field', false !== strpos( $html, 'name="config[currency]"' ) && false !== strpos( $html, 'name="config[currency_rate]"' ), $html );
alg_pxf_t( 'settings rows: plugin currencies grouped, rate shown', false !== strpos( $html, 'Rates from WPML Multicurrency' ) && false !== strpos( $html, 'Rate now: 1 EUR = 1.1 USD' ), $html );
alg_pxf_t( 'settings rows: any ISO currency offered for a fixed rate', false !== strpos( $html, 'value="SEK"' ) && false !== strpos( $html, 'value="USD" selected' ), $html );
alg_pxf_t( 'settings rows: no em or en dash', false === strpos( $html, "\xE2\x80\x94" ) && false === strpos( $html, "\xE2\x80\x93" ) );
$wcml_off();

// ---------------------------------------------------------------------------------------------------------------
// Free mode changes nothing.
// ---------------------------------------------------------------------------------------------------------------

$wcml_on( array( 'EUR' => 1, 'USD' => 1.1 ) );
$free( function () use ( $model, $p1, $cfg, $cur, $feed, $tag_id ) {
	$m = $model( $p1, $cfg( array( 'currency' => 'USD' ) ) );
	alg_pxf_t( 'free: model prices not converted', '20.00' === $m['price'] && '15.00' === $m['sale_price'], $m );
	$c = $cur::sanitize_config( array( 'currency_rate' => '1,25' ) );
	alg_pxf_t( 'free: config sanitize leaves the config alone', '1,25' === $c['currency_rate'], $c );
	$o = $cur::admin_sanitize_config( array(), array( 'currency_rate' => '2' ) );
	alg_pxf_t( 'free: admin sanitize adds nothing', array() === $o, $o );
	$threw = '';
	try {
		$cur::batch_start( 0, $cfg( array( 'currency' => 'GBP' ) ), array() );
	} catch ( Throwable $e ) {
		$threw = $e->getMessage();
	}
	alg_pxf_t( 'free: no run check', '' === $threw, $threw );
	ob_start();
	do_action( 'alg_wc_pxf_feed_settings_rows', $feed, Alg_WC_PXF_Feeds::get_config( $feed ) );
	$html = ob_get_clean();
	alg_pxf_t( 'free: no currency or language rows', false === strpos( $html, 'config[currency' ) && false === strpos( $html, 'config[language]' ), $html );
	$args = Alg_WC_PXF_Engine::query_args( 0, $cfg( array( 'language' => 'fr' ) ) );
	alg_pxf_t( 'free: product query unchanged by the language', ! isset( $args['lang'] ), $args );
	return null;
} );
$wcml_off();

// ---------------------------------------------------------------------------------------------------------------
// Polylang (mocked API: pll_languages_list(), pll_is_translated_post_type(), PLL()->model->get_language(), curlang).
// ---------------------------------------------------------------------------------------------------------------

$pll_langs = array(
	'en' => (object) array( 'slug' => 'en', 'name' => 'English', 'locale' => 'en_US' ),
	'fr' => (object) array( 'slug' => 'fr', 'name' => 'French', 'locale' => 'fr_FR' ),
	'de' => (object) array( 'slug' => 'de', 'name' => 'German', 'locale' => 'de_DE' ),
);
$pll_model = new class( $pll_langs ) {
	/**
	 * Languages.
	 *
	 * @var array
	 */
	public $langs;

	/**
	 * Constructor.
	 *
	 * @param array $langs Languages.
	 */
	public function __construct( $langs ) {
		$this->langs = $langs;
	}

	/**
	 * get_language.
	 *
	 * @param  string $slug Slug.
	 * @return object|false
	 */
	public function get_language( $slug ) {
		return isset( $this->langs[ $slug ] ) ? $this->langs[ $slug ] : false;
	}
};
$GLOBALS['alg_pxf_test_pll']        = (object) array( 'curlang' => $pll_langs['en'], 'model' => $pll_model );
$GLOBALS['alg_pxf_test_translated'] = true;
if ( ! function_exists( 'PLL' ) ) {
	/**
	 * Mock of PLL().
	 *
	 * @return object
	 */
	function PLL() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
		return $GLOBALS['alg_pxf_test_pll'];
	}
}
if ( ! function_exists( 'pll_languages_list' ) ) {
	/**
	 * Mock of pll_languages_list().
	 *
	 * @param  array $args Args.
	 * @return array
	 */
	function pll_languages_list( $args = array() ) {
		$field = isset( $args['fields'] ) ? $args['fields'] : 'slug';
		return array_values( wp_list_pluck( $GLOBALS['alg_pxf_test_pll']->model->langs, $field ) );
	}
}
if ( ! function_exists( 'pll_is_translated_post_type' ) ) {
	/**
	 * Mock of pll_is_translated_post_type().
	 *
	 * @param  string $post_type Post type.
	 * @return bool
	 */
	function pll_is_translated_post_type( $post_type ) {
		return ! empty( $GLOBALS['alg_pxf_test_translated'] ) && 'product' === $post_type;
	}
}
$pll = 'Alg_WC_PXF_Pro_Polylang';
if ( ! taxonomy_exists( 'language' ) ) {
	register_taxonomy( 'language', array( 'product', 'product_variation' ), array( 'public' => false, 'query_var' => false, 'rewrite' => false ) );
}
wp_set_object_terms( $p1, 'fr', 'language' );
wp_set_object_terms( $p2, 'de', 'language' );
wp_set_object_terms( $p3, 'fr', 'language' );

alg_pxf_t( 'Polylang: detected', $pll::is_active() && array( 'en', 'fr', 'de' ) === array_keys( $pll::languages() ) );
alg_pxf_t( 'Polylang: slug from slug or locale', 'fr' === $pll::slug( array( 'language' => 'fr' ) ) && 'fr' === $pll::slug( array( 'language' => 'fr_FR' ) ) && 'de' === $pll::slug( array( 'language' => 'de-DE' ) ) && '' === $pll::slug( array( 'language' => 'xx' ) ) );
$args = Alg_WC_PXF_Engine::query_args( 0, $cfg( array( 'language' => 'fr' ) ) );
$has  = false;
foreach ( $args['tax_query'] as $tq ) {
	$has = $has || ( is_array( $tq ) && isset( $tq['taxonomy'] ) && 'language' === $tq['taxonomy'] && array( 'fr' ) === $tq['terms'] );
}
alg_pxf_t( 'Polylang: product query gets lang=fr and a language tax query', 'fr' === $args['lang'] && $has, $args );
$ids = Alg_WC_PXF_Engine::query_ids( 0, $cfg( array( 'language' => 'fr' ) ), array( 'last_date' => '', 'last_id' => 0 ), 50 );
sort( $ids );
$want = array( $p1, $p3 );
sort( $want );
alg_pxf_t( 'Polylang: only the French products', $want === $ids, $ids );
$ids = Alg_WC_PXF_Engine::query_ids( 0, $cfg( array( 'language' => 'de' ) ), array( 'last_date' => '', 'last_id' => 0 ), 50 );
alg_pxf_t( 'Polylang: only the German product', array( $p2 ) === $ids, $ids );
alg_pxf_t( 'Polylang: count for the progress bar', 2 === Alg_WC_PXF_Engine::count_products( 0, $cfg( array( 'language' => 'fr' ) ) ) );
$ids = Alg_WC_PXF_Engine::query_ids( 0, $cfg(), array( 'last_date' => '', 'last_id' => 0 ), 50 );
alg_pxf_t( 'Polylang: no feed language, every product', 3 === count( $ids ), $ids );
$GLOBALS['alg_pxf_test_translated'] = false;
$args                               = Alg_WC_PXF_Engine::query_args( 0, $cfg( array( 'language' => 'fr' ) ) );
alg_pxf_t( 'Polylang: products not translated in Polylang, query unchanged', ! isset( $args['lang'] ), $args );
$GLOBALS['alg_pxf_test_translated'] = true;
$free( function () use ( $cfg, $pll ) {
	$args = Alg_WC_PXF_Engine::query_args( 0, $cfg( array( 'language' => 'fr' ) ) );
	alg_pxf_t( 'free with Polylang: product query unchanged', ! isset( $args['lang'] ), $args );
	$pll::batch_start( 0, $cfg( array( 'language' => 'fr' ) ), array() );
	alg_pxf_t( 'free with Polylang: no language switch', 'en' === PLL()->curlang->slug );
	$pll::batch_end( 0, $cfg( array( 'language' => 'fr' ) ), array() );
	ob_start();
	do_action( 'alg_wc_pxf_feed_settings_rows', 0, $cfg( array( 'language' => 'fr' ) ) );
	alg_pxf_t( 'free with Polylang: no language row', false === strpos( (string) ob_get_clean(), 'config[language]' ) );
	return null;
} );

// Switch and restore around a batch.
$before = determine_locale();
$pll::batch_start( 0, $cfg( array( 'language' => 'fr' ) ), array() );
$during = PLL()->curlang;
$loc    = determine_locale();
$pll::batch_end( 0, $cfg( array( 'language' => 'fr' ) ), array() );
alg_pxf_t( 'Polylang: current language is French during the batch', is_object( $during ) && 'fr' === $during->slug );
alg_pxf_t( 'Polylang: locale switched when fr_FR is installed', in_array( 'fr_FR', get_available_languages(), true ) ? 'fr_FR' === $loc : $before === $loc, $loc );
alg_pxf_t( 'Polylang: language and locale restored after the batch', 'en' === PLL()->curlang->slug && determine_locale() === $before, PLL()->curlang );
$pll::batch_start( 0, $cfg( array( 'language' => 'fr' ) ), array() );
do_action( 'alg_wc_pxf_run_failed', 0, array() );
alg_pxf_t( 'Polylang: restored when the run fails', 'en' === PLL()->curlang->slug );

// A full French feed.
$seen = array();
add_filter( 'alg_wc_pxf_model', $spy = function ( $m ) use ( &$seen ) {
	$seen[] = is_object( PLL()->curlang ) ? PLL()->curlang->slug : '';
	return $m;
} );
$fr_feed = Alg_WC_PXF_Feeds::create( array( 'name' => 'PXF currency test French', 'channel' => 'google', 'file_slug' => 'pxf-currency-test-fr', 'language' => 'fr', 'schedule' => 'manual', 'filters' => array( 'include_tags' => array( $tag_id ) ) ) );
$state   = $run_to_end( $fr_feed );
remove_filter( 'alg_wc_pxf_model', $spy );
$fpath = Alg_WC_PXF_Feeds::file_path( $fr_feed );
$body  = file_exists( $fpath ) ? (string) file_get_contents( $fpath ) : '';
alg_pxf_t( 'French feed: done with 2 products', 'done' === $state['status'] && 2 === (int) $state['written'], $state );
alg_pxf_t( 'French feed: French titles in, the German product out', false !== strpos( $body, 'PXF Lampe de bureau' ) && false !== strpos( $body, 'PXF Table en chene' ) && false === strpos( $body, 'PXF Holzstuhl' ), substr( $body, 0, 400 ) );
alg_pxf_t( 'French feed: every product built while French was the current language', ! empty( $seen ) && array( 'fr' ) === array_values( array_unique( $seen ) ), $seen );
alg_pxf_t( 'French feed: language restored after the run', 'en' === PLL()->curlang->slug );

// French feed in another currency: both at once.
$wcml_on( array( 'EUR' => 1, 'USD' => 1.1 ) );
Alg_WC_PXF_Feeds::save_config( $fr_feed, array( 'currency' => 'USD' ) );
$state = $run_to_end( $fr_feed );
$body  = file_exists( $fpath ) ? (string) file_get_contents( $fpath ) : '';
alg_pxf_t( 'French feed in USD: 22.00 USD and 110.00 USD', 'done' === $state['status'] && false !== strpos( $body, '22.00 USD' ) && false !== strpos( $body, '110.00 USD' ) && false === strpos( $body, '44.00 USD' ), $state );
$wcml_off();
Alg_WC_PXF_Feeds::save_config( $fr_feed, array( 'currency' => '' ) );

// Unknown language: the run fails plainly.
Alg_WC_PXF_Feeds::save_config( $fr_feed, array( 'language' => 'xx' ) );
$state = $run_to_end( $fr_feed );
alg_pxf_t( 'unknown language: run failed with a plain message', 'failed' === $state['status'] && false !== strpos( $state['error'], 'is not set up in Polylang' ), $state['error'] );
alg_pxf_t( 'unknown language: language restored', 'en' === PLL()->curlang->slug );

// Language row.
require_once Alg_WC_PXF::dir() . 'admin/class-alg-wc-pxf-admin-ui.php';
ob_start();
do_action( 'alg_wc_pxf_feed_settings_rows', $fr_feed, array_merge( Alg_WC_PXF_Feeds::get_config( $fr_feed ), array( 'language' => 'fr_FR' ) ) );
$html = ob_get_clean();
alg_pxf_t( 'settings rows: language select with the Polylang languages, locale shown as its slug', false !== strpos( $html, 'name="config[language]"' ) && false !== strpos( $html, 'value="fr" selected' ) && false !== strpos( $html, 'German (de)' ), $html );

// ---------------------------------------------------------------------------------------------------------------
// Clean-up.
// ---------------------------------------------------------------------------------------------------------------

foreach ( array( $feed, $fr_feed ) as $id ) {
	$file = Alg_WC_PXF_Feeds::file_path( $id );
	Alg_WC_PXF_Feeds::delete( $id );
	foreach ( array( $file, $file . '.deleted', $file . '.tmp' ) as $f ) {
		if ( file_exists( $f ) ) {
			wp_delete_file( $f );
		}
	}
}
foreach ( array( $p1, $p2, $p3 ) as $id ) {
	wp_delete_object_term_relationships( $id, 'language' );
	wp_delete_post( $id, true );
}
foreach ( array( 'en', 'fr', 'de' ) as $slug ) {
	$term = get_term_by( 'slug', $slug, 'language' );
	if ( $term ) {
		wp_delete_term( (int) $term->term_id, 'language' );
	}
}
if ( $tag_id ) {
	wp_delete_term( $tag_id, 'product_tag' );
}
delete_option( 'wc_aelia_currency_switcher' );

$t = $GLOBALS['alg_pxf_t'];
echo "\n" . $t['pass'] . ' passed, ' . $t['fail'] . " failed\n";
