<?php
/**
 * Plugin Name: RUANA Featured Description
 * Description: Muestra automáticamente la descripción corta de los productos destacados de WooCommerce en la página principal de RUANA.
 * Version: 1.0.0
 * Author: RUANA
 * Text Domain: ruana-featured-description
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'RUANA_FD_VERSION', '1.0.0' );
define( 'RUANA_FD_PATH', plugin_dir_path( __FILE__ ) );
define( 'RUANA_FD_URL', plugin_dir_url( __FILE__ ) );

require_once RUANA_FD_PATH . 'includes/class-ruana-featured-description.php';

add_action( 'plugins_loaded', array( 'Ruana_Featured_Description', 'boot' ), 30 );

