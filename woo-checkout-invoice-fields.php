<?php
/*
Plugin Name: WooCommerce Checkout Invoice Fields
Description: Adds custom invoice fields to WooCommerce order admin pages.
Version: 1.0.6
Author: Georgi Bogdanov
Author URI: https://gbogdanov.com/
Text Domain: woo-checkout-invoice-fields
Domain Path: /languages
*/

if ( ! defined( 'WOO_CIF_INCLUDE' ) ) {
    define( 'WOO_CIF_INCLUDE', plugin_dir_path( __FILE__ ) . 'includes'  );
}

require WOO_CIF_INCLUDE . '/functions.php';

add_action( 'plugins_loaded', function () {
	// Adjust the path if you put the class elsewhere.
	require_once __DIR__ . '/includes/class-gb-plugin-updater.php';

	new GB_Plugin_Updater( __FILE__, [] );
} );

function woo_cif_load_textdomain() {
    load_plugin_textdomain( 'woo-checkout-invoice-fields', false, dirname( plugin_basename(__FILE__) ) . '/languages/' );
}

add_action( 'plugins_loaded', 'woo_cif_load_textdomain' );

/* Enqueue admin assets */
add_action( 'admin_enqueue_scripts', 'load_custom_woocommerce_invoice_back_end_assets' );
function load_custom_woocommerce_invoice_back_end_assets() {
    wp_enqueue_style(
        'admin-invoice-style',
        plugin_dir_url( __FILE__ ) . 'assets/css/admin-style.css',
        array(),
        filemtime( plugin_dir_path( __FILE__ ) . 'assets/css/admin-style.css' ) // version
    );

    wp_enqueue_script(
        'admin-invoice-script',
        plugin_dir_url( __FILE__ ) . 'assets/js/admin-script.js',
        array( 'jquery' ),
        filemtime( plugin_dir_path( __FILE__ ) . 'assets/js/admin-script.js' ), // version
        true
    );
}

/* Enqueue front-end assets */
add_action( 'wp_enqueue_scripts', 'load_custom_woocommerce_invoice_front_end_assets' );
function load_custom_woocommerce_invoice_front_end_assets() {
    wp_enqueue_style(
        'custom-invoice-style',
        plugin_dir_url( __FILE__ ) . 'assets/css/style.css',
        array(),
        filemtime( plugin_dir_path( __FILE__ ) . 'assets/css/style.css' ) // version
    );

    wp_enqueue_script(
        'custom-invoice-script',
        plugin_dir_url( __FILE__ ) . 'assets/js/script.js',
        array( 'jquery' ),
        filemtime( plugin_dir_path( __FILE__ ) . 'assets/js/script.js' ), // version
        true
    );
}
