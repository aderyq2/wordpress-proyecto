<?php
/**
 * Plugin Name: Ruana - Catalogo dinamico
 * Description: Componentes dinamicos y modulares para Ruana.
 * Version: 1.3.24
 * Author: Ruana
 * Text Domain: ruana-catalogo
 * Requires Plugins: woocommerce
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/modules/catalog-core.php';
require_once __DIR__ . '/modules/catalog-filters.php';
require_once __DIR__ . '/modules/product-gallery.php';
require_once __DIR__ . '/modules/product-collections.php';
require_once __DIR__ . '/modules/subcategory-tabs.php';
require_once __DIR__ . '/modules/product-variations.php';
require_once __DIR__ . '/modules/featured-products.php';
require_once __DIR__ . '/modules/latest-products.php';
require_once __DIR__ . '/modules/women-sweaters.php';
require_once __DIR__ . '/modules/single-product.php';
require_once __DIR__ . '/modules/checkout.php';

final class Ruana_Catalogo_Dinamico {
	private const VERSION = '1.3.24';
	private const FILTER_QUERY_KEY = 'ruana_subcat';
	private const FILTER_KEYS = array(
		'category'=>'ruana_cat','color'=>'ruana_color','size'=>'ruana_size','material'=>'ruana_material',
		'orderby'=>'orderby','min_price'=>'min_price','max_price'=>'max_price',
	);

	use Ruana_Catalog_Core;
	use Ruana_Catalog_Filters;
	use Ruana_Product_Gallery;
	use Ruana_Product_Collections;
	use Ruana_Subcategory_Tabs;
	use Ruana_Product_Variations;
	use Ruana_Featured_Products;
	use Ruana_Latest_Products;
	use Ruana_Women_Sweaters;
    use Ruana_Single_Product;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_collection_routes' ), 20 );
		add_action( 'wp_ajax_ruana_load_collection', array( __CLASS__, 'ajax_load_collection' ) );
		add_action( 'wp_ajax_nopriv_ruana_load_collection', array( __CLASS__, 'ajax_load_collection' ) );
		add_action( 'save_post_product', array( __CLASS__, 'invalidate_product_collection_cache' ) );
		add_action( 'save_post_product_variation', array( __CLASS__, 'invalidate_product_collection_cache' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'maybe_invalidate_deleted_product' ) );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'invalidate_product_collection_cache' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'invalidate_product_collection_cache' ) );
		add_action( 'created_product_cat', array( __CLASS__, 'invalidate_product_collection_cache' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'invalidate_product_collection_cache' ) );
		add_action( 'delete_product_cat', array( __CLASS__, 'invalidate_product_collection_cache' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_collection_query_var' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_collection_archive' ), 10 );
		add_filter( 'woocommerce_page_title', array( __CLASS__, 'collection_archive_title' ) );
		add_filter( 'get_the_archive_title', array( __CLASS__, 'collection_archive_title' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'collection_document_title' ) );
		add_filter( 'the_title', array( __CLASS__, 'collection_shop_page_title' ), 10, 2 );
		add_shortcode( 'ruana_featured_products', array( __CLASS__, 'render_featured_products' ) );
		add_shortcode( 'ruana_latest_products', array( __CLASS__, 'render_latest_products' ) );
		add_shortcode( 'ruana_chompas', array( __CLASS__, 'render_sweaters' ) );
		add_shortcode( 'ruana_chompas_mujeres', array( __CLASS__, 'render_women_sweaters' ) );
		add_shortcode( 'ruana_subcategory_tabs', array( __CLASS__, 'render_subcategory_tabs' ) );
		add_shortcode( 'ruana_product_variations', array( __CLASS__, 'render_product_variations' ) );
		add_shortcode( 'ruana_product_gallery', array( __CLASS__, 'render_product_gallery' ) );
		add_shortcode( 'ruana_catalog_progress', array( __CLASS__, 'render_catalog_progress' ) );
		add_shortcode( 'ruana_archive_intro', array( __CLASS__, 'render_archive_intro' ) );
		add_shortcode( 'ruana_catalog_filters', array( __CLASS__, 'render_catalog_filters' ) );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'ensure_loop_excerpt' ), 10, 2 );
        add_filter( 'woocommerce_product_get_short_description', array( __CLASS__, 'ensure_loop_short_description' ), 10, 2 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_product_archive' ), 20 );
		add_filter( 'cfvsw_requires_shop_settings', array( __CLASS__, 'enable_swatches_in_catalog' ) );		add_filter( 'woocommerce_gallery_image_size', static function (): string { return 'full'; } );
        self::register_single_product_hooks();
	}
}

add_action( 'wp_enqueue_scripts', static function (): void {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! class_exists( '\Elementor\Plugin' ) ) {
		return;
	}

	\Elementor\Plugin::$instance->frontend->enqueue_scripts();
}, 100 );

/**
 * Sincroniza el contador del carrito de la cabecera con los fragmentos AJAX.
 */
add_filter( 'woocommerce_add_to_cart_fragments', static function ( array $fragments ): array {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $fragments;
	}

	$count = WC()->cart->get_cart_contents_count();
	$fragments['span.hfe-cart-count'] = '<span class="hfe-cart-count">' . esc_html( (string) $count ) . '</span>';
	return $fragments;
} );

/**
 * Unifica al español los textos del carrito y checkout aportados por extensiones.
 */
add_filter( 'gettext', static function ( string $translation, string $text, string $domain ): string {
	$exact = array(
		'Cart'                   => 'Carrito',
		'View Available Coupons' => 'Ver cupones disponibles',
		'Available Coupons'      => 'Cupones disponibles',
		'Loading coupons...'     => 'Cargando cupones...',
		'Show Order Summary'     => 'Mostrar resumen del pedido',
		'Hide Order Summary'     => 'Ocultar resumen del pedido',
	);

	if ( isset( $exact[ $text ] ) ) {
		return $exact[ $text ];
	}

	return strtr(
		$translation,
		array(
			'Welcome Back'                       => 'Bienvenido de nuevo',
			'Apartment, suite, unit, etc.'       => 'Departamento, interior, piso, etc.',
			'View available discount coupons'    => 'Ver cupones de descuento disponibles',
		)
	);
}, 20, 3 );

add_filter( 'woocommerce_checkout_fields', static function ( array $fields ): array {
	$required_billing = array( 'billing_first_name', 'billing_last_name', 'billing_country', 'billing_address_1', 'billing_city', 'billing_state', 'billing_postcode', 'billing_phone' );
	foreach ( $required_billing as $field_key ) {
		if ( isset( $fields['billing'][ $field_key ] ) ) {
			$fields['billing'][ $field_key ]['required'] = true;
			$fields['billing'][ $field_key ]['custom_attributes']['aria-required'] = 'true';
			$fields['billing'][ $field_key ]['custom_attributes']['required'] = 'required';
		}
	}

	if ( isset( $fields['billing']['billing_address_2'] ) ) {
		
		$fields['billing']['billing_address_2']['label']       = 'Departamento, interior, piso, etc.';
		$fields['billing']['billing_address_2']['placeholder'] = 'Departamento, interior, piso, etc. (opcional)';
	}
	return $fields;
} );

/**
 * Traduce textos dinámicos que Power Coupons inserta desde JavaScript.
 */
add_action( 'wp_enqueue_scripts', static function (): void {
	if ( ( ! function_exists( 'is_cart' ) || ! is_cart() ) && ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) ) {
		return;
	}

	$script = 'jQuery(function(jq){function translateRuanaCheckout(){var button=document.querySelector("#power-coupons-view-coupons-btn");var heading=document.querySelector("#power-coupons-drawer-heading");var loading=document.querySelector("#power-coupons-drawer [role=status]");if(button){button.textContent="Ver cupones disponibles";button.setAttribute("aria-label","Ver cupones disponibles");}if(heading){heading.textContent="Cupones disponibles";}if(loading){loading.textContent="Cargando cupones...";}}translateRuanaCheckout();jq(document.body).on("updated_checkout wc_fragments_loaded wc_fragments_refreshed",translateRuanaCheckout);});';
	wp_add_inline_script( 'jquery-core', $script, 'after' );
}, 120 );


/**
 * Refuerza la estructura accesible del checkout y evita IDs duplicados
 * cuando Elementor renderiza versiones desktop y movil del mismo menu.
 */
add_action( 'wp_body_open', static function (): void {
	if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() ) {
		echo '<h1 class="screen-reader-text">Finalizar compra</h1>';
	}
}, 5 );

add_action( 'wp_enqueue_scripts', static function (): void {
	$script = '(function(){function fixMenuIds(){var seen={};document.querySelectorAll("header [id^=menu-item-]").forEach(function(item,index){if(!seen[item.id]){seen[item.id]=true;return;}item.id=item.id+"--ruana-"+index;});}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",fixMenuIds,{once:true});}else{fixMenuIds();}window.addEventListener("elementor/frontend/init",fixMenuIds,{once:true});})();';
	wp_add_inline_script( 'jquery-core', $script, 'after' );
}, 125 );

/**
 * Refuerzo para CartFlows: restaura semantica obligatoria y encabezado
 * despues de cada reconstruccion AJAX del checkout.
 */
add_action( 'wp_enqueue_scripts', static function (): void {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
		return;
	}

	$script = '(function(){function reinforceRuanaCheckout(){var scope=document.querySelector("main")||document.body;if(!document.querySelector("h1")){var h=document.createElement("h1");h.className="screen-reader-text";h.textContent="Finalizar compra";scope.insertBefore(h,scope.firstChild);}var required=["billing_first_name","billing_last_name","billing_country","billing_address_1","billing_city","billing_state","billing_postcode","billing_phone"];required.forEach(function(name){var field=document.querySelector("[name=\""+name+"\"]");if(field){field.setAttribute("required","required");field.setAttribute("aria-required","true");}});["wcf_custom_coupon_field","order_review_coupon_code"].forEach(function(id){var nodes=[].slice.call(document.querySelectorAll("#"+id));if(nodes.length<2){return;}var preferred=nodes.find(function(node){return !!(node.offsetWidth||node.offsetHeight||node.getClientRects().length);})||nodes[0];nodes.forEach(function(node,index){if(node!==preferred){node.id=id+"--ruana-hidden-"+index;}});});}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",reinforceRuanaCheckout,{once:true});}else{reinforceRuanaCheckout();}if(window.jQuery){jQuery(document.body).on("updated_checkout country_to_state_changed",reinforceRuanaCheckout);}})();';
	wp_add_inline_script( 'jquery-core', $script, 'after' );
}, 130 );

Ruana_Catalogo_Dinamico::init();
