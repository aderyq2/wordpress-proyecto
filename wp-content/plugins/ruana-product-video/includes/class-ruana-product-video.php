<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Product_Video {
	const META_URL      = '_ruana_product_video_url';
	const META_ASPECT   = '_ruana_product_video_aspect';
	const NONCE_ACTION  = 'ruana_product_video_save';
	const NONCE_NAME    = 'ruana_product_video_nonce';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'render_admin_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_admin_fields' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'woocommerce_product_thumbnails', array( $this, 'render_video' ), 30 );
	}

	public function render_admin_fields() {
		global $product_object;

		$product = $product_object instanceof WC_Product ? $product_object : null;
		$url     = $product ? (string) $product->get_meta( self::META_URL, true ) : '';
		$video_id = self::extract_youtube_id( $url );

		echo '<div class="options_group ruana-product-video-fields">';
		echo '<p class="form-field"><strong>' . esc_html__( 'VIDEO DEL PRODUCTO', 'ruana-product-video' ) . '</strong></p>';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		woocommerce_wp_text_input(
			array(
				'id'          => self::META_URL,
				'label'       => __( 'URL de YouTube', 'ruana-product-video' ),
				'placeholder' => 'https://www.youtube.com/watch?v=…',
				'desc_tip'    => true,
				'description' => __( 'Acepta enlaces youtube.com, youtu.be y youtube-nocookie.com.', 'ruana-product-video' ),
				'value'       => $url,
				'type'        => 'url',
			)
		);

		echo '<p class="form-field ruana-product-video-preview-field">';
		echo '<label>' . esc_html__( 'Vista previa', 'ruana-product-video' ) . '</label>';
		echo '<span class="ruana-product-video-preview" data-video-id="' . esc_attr( $video_id ) . '">';
		if ( $video_id ) {
			echo '<img src="' . esc_url( self::thumbnail_url( $video_id ) ) . '" alt="" />';
		}
		echo '</span> ';
		echo '<button type="button" class="button ruana-product-video-remove"' . ( $video_id ? '' : ' hidden' ) . '>' . esc_html__( 'Eliminar enlace', 'ruana-product-video' ) . '</button>';
		echo '<span class="ruana-product-video-status" aria-live="polite"></span>';
		echo '</p></div>';
	}

	public function save_admin_fields( $product ) {
		if ( ! $product instanceof WC_Product || ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}

		$nonce = isset( $_POST[ self::NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		$raw_url  = isset( $_POST[ self::META_URL ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ self::META_URL ] ) ) ) : '';
		$url      = esc_url_raw( $raw_url );
		if ( '' === $raw_url ) {
			$product->delete_meta_data( self::META_URL );
			$product->delete_meta_data( self::META_ASPECT );
			return;
		}

		$video_id = self::extract_youtube_id( $url );
		if ( ! $video_id ) {
			if ( class_exists( 'WC_Admin_Meta_Boxes' ) ) {
				WC_Admin_Meta_Boxes::add_error( __( 'Video del producto: ingresa una URL válida de YouTube.', 'ruana-product-video' ) );
			}
			return;
		}

		$product->update_meta_data( self::META_URL, 'https://www.youtube.com/watch?v=' . $video_id );
		$product->update_meta_data( self::META_ASPECT, self::detect_aspect_ratio( $raw_url ) );
	}

	public function enqueue_admin_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
			return;
		}

		wp_enqueue_style( 'ruana-product-video-admin', RUANA_PRODUCT_VIDEO_URL . 'assets/css/admin.css', array(), RUANA_PRODUCT_VIDEO_VERSION );
		wp_enqueue_script( 'ruana-product-video-admin', RUANA_PRODUCT_VIDEO_URL . 'assets/js/admin.js', array(), RUANA_PRODUCT_VIDEO_VERSION, true );
	}

	public function enqueue_frontend_assets() {
		if ( ! is_product() ) {
			return;
		}

		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || ! self::extract_youtube_id( (string) $product->get_meta( self::META_URL, true ) ) ) {
			return;
		}

		wp_enqueue_style( 'ruana-product-video', RUANA_PRODUCT_VIDEO_URL . 'assets/css/frontend.css', array(), RUANA_PRODUCT_VIDEO_VERSION );
		wp_enqueue_script( 'ruana-product-video', RUANA_PRODUCT_VIDEO_URL . 'assets/js/frontend.js', array( 'jquery', 'wc-single-product' ), RUANA_PRODUCT_VIDEO_VERSION, true );
	}

	public function render_video() {
		$product = $this->current_product();
		if ( ! $product ) {
			return;
		}

		$html = $this->get_video_html( $product );
		if ( $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	private function get_video_html( $product ) {
		$video_id = self::extract_youtube_id( (string) $product->get_meta( self::META_URL, true ) );
		if ( ! $video_id ) {
			return '';
		}

		$thumbnail = self::thumbnail_url( $video_id );
		$label     = __( 'Reproducir video del producto', 'ruana-product-video' );
		$watch_url = 'https://www.youtube.com/watch?v=' . rawurlencode( $video_id );
		$is_vertical = '9:16' === $product->get_meta( self::META_ASPECT, true );
		$slide_class = $is_vertical ? ' ruana-product-video-vertical' : '';

		return sprintf(
			'<div class="woocommerce-product-gallery__image ruana-product-video-slide%7$s" data-thumb="%1$s" data-ruana-youtube-id="%2$s"><div class="ruana-product-video-stage"><div class="ruana-product-video-frame"><button type="button" class="ruana-product-video-placeholder" aria-label="%3$s"><img src="%1$s" alt="%3$s" loading="lazy" /><span class="ruana-product-video-play" aria-hidden="true"></span></button><div class="ruana-product-video-player" aria-hidden="true"></div><div class="ruana-product-video-fallback" role="alert"><span>%5$s</span> <a href="%4$s" target="_blank" rel="noopener noreferrer">%6$s</a></div></div></div></div>',
			esc_url( $thumbnail ),
			esc_attr( $video_id ),
			esc_attr( $label ),
			esc_url( $watch_url ),
			esc_html__( '¿No se reproduce?', 'ruana-product-video' ),
			esc_html__( 'Ver en YouTube', 'ruana-product-video' ),
			esc_attr( $slide_class )
		);
	}

	private function current_product() {
		global $product;
		return $product instanceof WC_Product ? $product : null;
	}

	public static function extract_youtube_id( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$host = strtolower( preg_replace( '/^www\./', '', $parts['host'] ) );
		$id   = '';

		if ( 'youtu.be' === $host ) {
			$id = trim( isset( $parts['path'] ) ? $parts['path'] : '', '/' );
		} elseif ( in_array( $host, array( 'youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com' ), true ) ) {
			$path = trim( isset( $parts['path'] ) ? $parts['path'] : '', '/' );
			if ( 'watch' === $path && ! empty( $parts['query'] ) ) {
				parse_str( $parts['query'], $query );
				$id = isset( $query['v'] ) ? $query['v'] : '';
			} elseif ( preg_match( '#^(?:embed|shorts|live)/([^/?]+)#', $path, $matches ) ) {
				$id = $matches[1];
			}
		}

		return preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ? $id : '';
	}

	public static function detect_aspect_ratio( $url ) {
		$parts = wp_parse_url( trim( (string) $url ) );
		$path  = is_array( $parts ) && isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		return 0 === strpos( $path, 'shorts/' ) ? '9:16' : '16:9';
	}

	private static function thumbnail_url( $video_id ) {
		return 'https://i.ytimg.com/vi/' . rawurlencode( $video_id ) . '/hqdefault.jpg';
	}
}
