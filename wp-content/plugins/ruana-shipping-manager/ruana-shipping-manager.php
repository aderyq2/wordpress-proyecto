<?php
/**
 * Plugin Name: RUANA Shipping Manager
 * Description: Importación y exportación masiva de las tarifas manuales de Logística RUANA.
 * Version: 1.0.1
 * Author: RUANA
 * Text Domain: ruana-shipping-manager
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce, ruana-envios
 */

defined( 'ABSPATH' ) || exit;

define( 'RUANA_SM_VERSION', '1.0.1' );
define( 'RUANA_SM_FILE', __FILE__ );
define( 'RUANA_SM_PATH', plugin_dir_path( __FILE__ ) );
define( 'RUANA_SM_URL', plugin_dir_url( __FILE__ ) );

require_once RUANA_SM_PATH . 'includes/class-ruana-shipping-manager-xlsx.php';
require_once RUANA_SM_PATH . 'includes/class-ruana-shipping-manager-importer.php';
require_once RUANA_SM_PATH . 'includes/class-ruana-shipping-manager.php';

add_action( 'plugins_loaded', array( 'Ruana_Shipping_Manager', 'boot' ), 30 );
