<?php
/**
* Plugin Name: Gift Cards - Coupon Input
* Plugin URI: https://woocommerce.com/products/gift-cards
* Description: Mini-extension for WooCommerce Gift Cards that allows you to use the default coupon form to apply and redeem gift cards.
* Version: 2.1.0
* Author: WooCommerce
* Author URI: https://woocommerce.com/
*
* Text Domain: woocommerce-gift-cards-coupon-input
* Domain Path: /languages/
*
* Requires at least: 6.2
* Tested up to: 7.2
*
* WC requires at least: 8.2
* WC tested up to: 11.4
*
* Copyright: © 2017-2024 WooCommerce.
* License: GNU General Public License v3.0
* License URI: http://www.gnu.org/licenses/gpl-3.0.html
*/

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 *
 * @class    WC_GC_Coupon_Input
 * @version  2.1.0
 */
class WC_GC_Coupon_Input {

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	public static $version = '2.1.0';

	/**
	 * Min required GC version.
	 *
	 * @var string
	 */
	public static $req_gc_version = '2.0';

	/**
	 * First Gift Cards version with this feature built in.
	 *
	 * @var string
	 */
	public static $merged_gc_version = '2.15.0';

	/**
	 * GC URL.
	 *
	 * @var string
	 */
	private static $gc_url = 'https://woocommerce.com/products/gift-cards/';

	/**
	 * Plugin URL.
	 *
	 * @return string
	 */
	public static function plugin_url() {
		return plugins_url( basename( plugin_dir_path(__FILE__) ), basename( __FILE__ ) );
	}

	/**
	 * Plugin path.
	 *
	 * @return string
	 */
	public static function plugin_path() {
		return untrailingslashit( plugin_dir_path( __FILE__ ) );
	}

	/**
	 * Fire in the hole!
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'load_plugin' ) );

		// Declare HPOS compatibility here: newer versions of Gift Cards unhook the callback above.
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_hpos_compatibility' ) );
	}

	/**
	 * Hooks.
	 */
	public static function load_plugin() {

		if ( ! function_exists( 'WC_GC' ) || version_compare( WC_GC()->get_plugin_version( true ), self::$req_gc_version ) < 0 ) {
			add_action( 'admin_notices', array( __CLASS__, 'gc_version_check_notice' ) );
			return false;
		}

		// Entering gift card codes in the coupon field is built into Gift Cards from this version on, so there is nothing to do here.
		if ( version_compare( WC_GC()->get_plugin_version( true ), self::$merged_gc_version ) >= 0 ) {
			return false;
		}

		// Tell stores with an older Gift Cards that this is the last planned release.
		add_action( 'admin_notices', array( __CLASS__, 'retirement_notice' ) );
		add_action( 'wp_ajax_wc_gc_coupon_input_dismiss_retirement_notice', array( __CLASS__, 'dismiss_retirement_notice' ) );

		// Localization.
		add_action( 'init', array( __CLASS__, 'localize_plugin' ) );

		// Declare Blocks incompatibility.
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_blocks_compatibility' ) );

		// Remove GC native form.
		if ( version_compare( WC_GC()->get_plugin_version( true ), '1.7.0' ) < 0 ) {
			remove_action( 'woocommerce_proceed_to_checkout', array( WC_GC()->cart, 'display_form' ), 9 );
			remove_action( 'woocommerce_review_order_before_submit', array( WC_GC()->cart, 'display_form' ), 9 );
		} else {
			remove_action( 'woocommerce_proceed_to_checkout', array( WC_GC()->cart, 'display_form' ), 9 );
			remove_action( 'woocommerce_review_order_before_payment', array( WC_GC()->cart, 'display_form' ), 9 );
		}

		// Extend the coupon input.
		add_action( 'wc_ajax_apply_coupon',  array( __CLASS__, 'maybe_apply_gift_card' ), 9 );
	}

	/**
	 * GC Version check notice.
	 */
	public static function gc_version_check_notice() {
	    echo '<div class="error"><p>' . sprintf( __( '<strong>Gift Cards &ndash; Coupon Input</strong> requires <a href="%1$s" target="_blank">WooCommerce Gift Cards</a> version <strong>%2$s</strong> or higher.', 'woocommerce-gift-cards-coupon-input' ), self::$gc_url, self::$req_gc_version ) . '</p></div>';
	}

	/**
	 * Load textdomain.
	 *
	 * @return void
	 */
	public static function localize_plugin() {
		load_plugin_textdomain( 'woocommerce-gift-cards-coupon-input', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
	}

	/**
	 * Declare cart/checkout Blocks incompatibility.
	 *
	 * @since 1.0.3
	 */
	public static function declare_blocks_compatibility() {

		if ( ! class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', plugin_basename( __FILE__ ), false );
	}

	/**
	 * Tell stores with an older Gift Cards that this is the last planned release.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public static function retirement_notice() {

		// Gift Cards stops early on an unsupported WooCommerce version, and then its screens do not exist.
		if ( ! WC_GC()->is_plugin_initialized() ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, array_merge( array( 'plugins' ), WC_GC()->get_screen_ids() ), true ) || ! current_user_can( 'activate_plugins' ) || get_option( 'wc_gc_coupon_input_retirement_notice_dismissed' ) ) {
			return;
		}

		/* translators: 1: version of Gift Cards, 2: URL of the documentation */
		$notice = sprintf( __( '<strong>Entering gift card codes in the coupon field</strong> is built into <strong>Gift Cards %1$s</strong> and newer. The <strong>Gift Cards - Coupon Input</strong> plugin keeps working with your current version, but this is its last planned release. Its WordPress.org listing closes in February 2027. Keep it active until you run Gift Cards %1$s or newer and have checked that the feature works there. Then you can remove it. <a href="%2$s" target="_blank">Learn more</a>', 'woocommerce-gift-cards-coupon-input' ), self::$merged_gc_version, 'https://woocommerce.com/document/gift-cards/compatibility-and-integrations/' );

		echo '<div id="wc_gc_coupon_input_retirement_notice" class="notice notice-info is-dismissible"><p>' . wp_kses_post( $notice ) . '</p></div>';

		wp_print_inline_script_tag(
			sprintf(
				'jQuery( function( $ ) { $( "#wc_gc_coupon_input_retirement_notice" ).on( "click", ".notice-dismiss", function() { $.post( ajaxurl, { action: "wc_gc_coupon_input_dismiss_retirement_notice", security: "%s" } ); } ); } );',
				esc_js( wp_create_nonce( 'wc_gc_coupon_input_dismiss_retirement_notice' ) )
			)
		);
	}

	/**
	 * Keep the retirement notice hidden on this site.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public static function dismiss_retirement_notice() {

		check_ajax_referer( 'wc_gc_coupon_input_dismiss_retirement_notice', 'security' );

		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( -1, 403 );
		}

		update_option( 'wc_gc_coupon_input_retirement_notice_dismissed', 'yes', false );
		wp_die();
	}

	/**
	 * Declare HPOS incompatibility.
	 *
	 * @since 2.0.0
	 */
	public static function declare_hpos_compatibility() {

		if ( ! class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', plugin_basename( __FILE__ ), true );
	}

	/**
	 * Extend the coupon input AJAX endpoint.
	 *
	 * @return void
	 */
	public static function maybe_apply_gift_card() {

		check_ajax_referer( 'apply-coupon', 'security' );

		if ( ! empty( $_POST[ 'coupon_code' ] ) ) {

			// Try to guess if input includes a gift card.
			$coupon_code = wp_unslash( $_POST[ 'coupon_code' ] );
			$match       = preg_match( apply_filters( 'woocommerce_gc_coupon_input_pattern', '/(?>[a-zA-Z0-9]{4}\-){3}[a-zA-Z0-9]{4}/', $coupon_code ), $coupon_code, $matches );

			if ( $match && ! empty( $matches ) ) {

				$giftcard_code = array_pop( $matches );
				$results       = WC_GC()->db->giftcards->query( array( 'return' => 'objects', 'code' => $giftcard_code, 'limit' => 1 ) );
				$giftcard_data = count( $results ) ? array_shift( $results ) : false;

				if ( $giftcard_data ) {

					$giftcard = new WC_GC_Gift_Card( $giftcard_data );

					try {

						// If logged in check if auto-redeem is on.
						if ( get_current_user_id() && apply_filters( 'woocommerce_gc_auto_redeem', false ) ) {
							$giftcard->redeem( get_current_user_id() );
						} else {
							WC_GC()->giftcards->apply_giftcard_to_session( $giftcard );
						}

						wc_add_notice( __( 'Gift Card code applied successfully!', 'woocommerce-gift-cards' ) );

					} catch ( Exception $e ) {
						wc_add_notice( $e->getMessage(), 'error' );
					}

				} else {
					wc_add_notice( __( 'Gift Card not found.', 'woocommerce-gift-cards' ), 'error' );
				}

				wc_print_notices();
				wp_die();
			}
		}
	}
}

WC_GC_Coupon_Input::init();
