<?php
/**
 * Plugin Name: RUANA Price Manager
 * Description: Incremento porcentual global y no acumulativo para precios de WooCommerce.
 * Version: 1.0.0
 * Author: RUANA
 * Text Domain: ruana-price-manager
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'RUANA_PM_VERSION', '1.0.0' );
define( 'RUANA_PM_FILE', __FILE__ );
define( 'RUANA_PM_PATH', plugin_dir_path( __FILE__ ) );
define( 'RUANA_PM_URL', plugin_dir_url( __FILE__ ) );

require_once RUANA_PM_PATH . 'includes/class-ruana-price-manager-pricing.php';
require_once RUANA_PM_PATH . 'includes/class-ruana-price-manager-admin.php';
require_once RUANA_PM_PATH . 'includes/class-ruana-price-manager.php';

add_action( 'plugins_loaded', array( 'Ruana_Price_Manager', 'boot' ), 30 );

