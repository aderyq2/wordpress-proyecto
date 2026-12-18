<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Variation_Selector {
	const OPTION_COLOR_MAP = 'ruana_vs_color_map';
	const SETTINGS_SECTION = 'ruana_variation_selector';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 30 );
		add_filter( 'woocommerce_get_sections_products', array( $this, 'add_settings_section' ) );
		add_filter( 'woocommerce_get_settings_products', array( $this, 'get_settings' ), 10, 2 );
		add_action( 'woocommerce_update_options_products_' . self::SETTINGS_SECTION, array( $this, 'save_settings' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::OPTION_COLOR_MAP, array( $this, 'sanitize_color_map_option' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'maybe_show_compatibility_notice' ) );
	}

	public function enqueue_assets() {
		if ( ! is_product() ) {
			return;
		}

		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return;
		}

		wp_enqueue_style( 'ruana-variation-selector', RUANA_VS_URL . 'assets/css/frontend.css', array(), RUANA_VS_VERSION );
		wp_enqueue_script( 'ruana-variation-color-detector', RUANA_VS_URL . 'assets/js/color-detector.js', array(), RUANA_VS_VERSION, true );
		wp_enqueue_script( 'ruana-variation-selector', RUANA_VS_URL . 'assets/js/frontend.js', array( 'jquery', 'wc-add-to-cart-variation', 'ruana-variation-color-detector' ), RUANA_VS_VERSION, true );
		wp_localize_script(
			'ruana-variation-selector',
			'ruanaVariationSelector',
			array(
				'colors'          => $this->get_product_color_map( $product ),
				'colorKeywords'   => array( 'color', 'colour', 'tono', 'colores' ),
				'sizeKeywords'    => array( 'talla', 'tallas', 'size', 'sizes', 'tamano', 'tamanos', 'medida' ),
				'unavailableText' => __( 'No disponible', 'ruana-variation-selector' ),
				'singleSizeText'  => __( 'Disponible únicamente en talla %s', 'ruana-variation-selector' ),
			)
		);
	}

	public function add_settings_section( $sections ) {
		$sections[ self::SETTINGS_SECTION ] = __( 'Selector RUANA', 'ruana-variation-selector' );
		return $sections;
	}

	public function get_settings( $settings, $current_section ) {
		if ( self::SETTINGS_SECTION !== $current_section ) {
			return $settings;
		}

		return array(
			array(
				'title' => __( 'Equivalencias de colores', 'ruana-variation-selector' ),
				'type'  => 'title',
				'desc'  => __( 'Una equivalencia por línea: nombre = color hexadecimal. Ejemplo: Azul marino = #0b1f3a', 'ruana-variation-selector' ),
				'id'    => 'ruana_vs_colors_section',
			),
			array(
				'title'    => __( 'Mapa de colores', 'ruana-variation-selector' ),
				'id'       => self::OPTION_COLOR_MAP,
				'type'     => 'textarea',
				'css'      => 'width:520px;min-height:300px;font-family:monospace;',
				'default'  => self::default_color_map_text(),
				'desc_tip' => false,
				'desc'     => __( 'Solo se aceptan colores hexadecimales de 3 o 6 dígitos.', 'ruana-variation-selector' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ruana_vs_colors_section',
			),
		);
	}

	public function save_settings() {
		woocommerce_update_options( $this->get_settings( array(), self::SETTINGS_SECTION ) );
	}

	public function sanitize_color_map_option( $value, $option, $raw_value ) {
		$clean = array();
		foreach ( preg_split( '/\R/', (string) $raw_value ) as $line ) {
			if ( false === strpos( $line, '=' ) ) {
				continue;
			}

			list( $label, $color ) = array_map( 'trim', explode( '=', $line, 2 ) );
			$label = sanitize_text_field( wp_strip_all_tags( $label ) );
			$key   = self::normalize_key( $label );
			$color = sanitize_hex_color( $color );
			if ( $key && $color ) {
				$clean[ $key ] = $label . ' = ' . strtolower( $color );
			}
		}

		return implode( "\n", array_values( $clean ) );
	}

	public function maybe_show_compatibility_notice() {
		if ( ! defined( 'CFVSW_VER' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'woocommerce' ) ) {
			return;
		}

		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'RUANA Variation Selector detectó Variation Swatches for WooCommerce. Para evitar controles duplicados, respetará los atributos que ese plugin ya haya transformado.', 'ruana-variation-selector' );
		echo '</p></div>';
	}

	private function get_product_color_map( $product ) {
		$saved = get_option( self::OPTION_COLOR_MAP, self::default_color_map_text() );
		$map   = self::parse_color_map_text( (string) $saved );

		foreach ( $product->get_variation_attributes() as $attribute_name => $values ) {
			if ( ! taxonomy_exists( $attribute_name ) || ! self::is_color_attribute( $attribute_name ) ) {
				continue;
			}

			foreach ( $values as $slug ) {
				$term = get_term_by( 'slug', $slug, $attribute_name );
				if ( ! $term || is_wp_error( $term ) ) {
					continue;
				}

				$term_color = sanitize_hex_color( (string) get_term_meta( $term->term_id, 'cfvsw_color', true ) );
				if ( $term_color ) {
					$map[ self::normalize_key( $slug ) ]       = $term_color;
					$map[ self::normalize_key( $term->name ) ] = $term_color;
				}
			}
		}

		return apply_filters( 'ruana_variation_selector_color_map', $map, $product );
	}

	private static function is_color_attribute( $attribute_name ) {
		$label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $attribute_name ) : $attribute_name;
		$haystack = self::normalize_key( $attribute_name . ' ' . $label );
		return false !== strpos( $haystack, 'color' ) || false !== strpos( $haystack, 'colour' ) || false !== strpos( $haystack, 'tono' );
	}

	public static function parse_color_map_text( $text ) {
		$map = array();
		foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
			if ( false === strpos( $line, '=' ) ) {
				continue;
			}

			list( $label, $color ) = array_map( 'trim', explode( '=', $line, 2 ) );
			$key   = self::normalize_key( $label );
			$color = sanitize_hex_color( $color );
			if ( $key && $color ) {
				$map[ $key ] = strtolower( $color );
			}
		}

		return $map;
	}

	private static function normalize_key( $value ) {
		$value = remove_accents( wp_strip_all_tags( (string) $value ) );
		$value = strtolower( trim( $value ) );
		return preg_replace( '/[^a-z0-9]+/', '-', $value );
	}

	private static function default_color_map_text() {
		return implode(
			"\n",
			array(
				'Negro = #111111',
				'Blanco = #ffffff',
				'Gris = #808080',
				'Beige = #d8c3a5',
				'Marrón = #795548',
				'Rojo = #c62828',
				'Rosado = #e8a0b7',
				'Naranja = #ef6c00',
				'Amarillo = #f9c80e',
				'Verde = #2e7d32',
				'Azul = #1565c0',
				'Celeste = #63b3d1',
				'Morado = #6a1b9a',
				'Azul marino = #0b1f3a',
			)
		);
	}
}
