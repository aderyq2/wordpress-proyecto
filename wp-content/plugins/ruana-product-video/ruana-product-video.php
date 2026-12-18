<?php
/**
 * Plugin Name: RUANA – Video de Productos
 * Description: Añade videos de YouTube a la galería nativa de productos WooCommerce.
 * Version: 1.1.1
 * Author: RUANA
 * Text Domain: ruana-product-video
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'RUANA_PRODUCT_VIDEO_VERSION', '1.1.1' );
define( 'RUANA_PRODUCT_VIDEO_FILE', __FILE__ );
define( 'RUANA_PRODUCT_VIDEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'RUANA_PRODUCT_VIDEO_URL', plugin_dir_url( __FILE__ ) );

require_once RUANA_PRODUCT_VIDEO_PATH . 'includes/class-ruana-product-video.php';

add_action(
	'plugins_loaded',
	static function () {
		if ( class_exists( 'WooCommerce' ) ) {
			Ruana_Product_Video::instance();
		}
	}
);
