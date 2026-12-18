<?php

function wp_parse_url( $url ) {
	return parse_url( $url );
}

function __( $text ) {
	return $text;
}

function esc_url( $url ) {
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $value ) {
	return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
}

function esc_html__( $text ) {
	return $text;
}

class WC_Product {
	private $id;
	private $meta;

	public function __construct( $id, $meta ) {
		$this->id   = $id;
		$this->meta = $meta;
	}

	public function get_id() {
		return $this->id;
	}

	public function get_meta( $key ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}

	public function get_image_id() {
		return 10;
	}
}

define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/class-ruana-product-video.php';

$valid = array(
	'https://youtu.be/dQw4w9WgXcQ',
	'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
	'https://youtube.com/embed/dQw4w9WgXcQ',
	'https://youtube.com/shorts/dQw4w9WgXcQ',
	'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
);

$invalid = array(
	'https://example.com/watch?v=dQw4w9WgXcQ',
	'https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ',
	'javascript:alert(1)',
	'https://youtube.com/watch?v=short',
);

foreach ( $valid as $url ) {
	if ( 'dQw4w9WgXcQ' !== Ruana_Product_Video::extract_youtube_id( $url ) ) {
		fwrite( STDERR, "Falló URL válida: {$url}\n" );
		exit( 1 );
	}
}

foreach ( $invalid as $url ) {
	if ( '' !== Ruana_Product_Video::extract_youtube_id( $url ) ) {
		fwrite( STDERR, "Aceptó URL inválida: {$url}\n" );
		exit( 1 );
	}
}

if ( '9:16' !== Ruana_Product_Video::detect_aspect_ratio( 'https://youtube.com/shorts/dQw4w9WgXcQ' ) || '16:9' !== Ruana_Product_Video::detect_aspect_ratio( 'https://youtube.com/watch?v=dQw4w9WgXcQ' ) ) {
	fwrite( STDERR, "Falló la detección de orientación.\n" );
	exit( 1 );
}

$reflection = new ReflectionClass( 'Ruana_Product_Video' );
$plugin     = $reflection->newInstanceWithoutConstructor();
$get_video = $reflection->getMethod( 'get_video_html' );
$get_video->setAccessible( true );
$product    = new WC_Product( 101, array( Ruana_Product_Video::META_URL => 'https://youtu.be/dQw4w9WgXcQ' ) );
$video_html = $get_video->invoke( $plugin, $product );

if (
	1 !== substr_count( $video_html, 'ruana-product-video-slide' ) ||
	false === strpos( $video_html, 'data-ruana-youtube-id="dQw4w9WgXcQ"' ) ||
	false === strpos( $video_html, 'ruana-product-video-stage' ) ||
	false !== strpos( $video_html, '<p class="ruana-product-video-fallback"' )
) {
	fwrite( STDERR, "Falló la generación de la diapositiva final.\n" );
	exit( 1 );
}

echo "OK: URLs de YouTube y diapositiva final.\n";
