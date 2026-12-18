<?php

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['rfd_transients'] = array();

class WP_REST_Request {
	/** @var array<string,mixed> */
	private array $params;
	/** @param array<string,mixed> $params */
	public function __construct( array $params ) { $this->params = $params; }
	public function get_param( string $key ) { return $this->params[ $key ] ?? null; }
}

class WP_Error {}

class WC_Product {
	public function __construct( private int $id, private string $description ) {}
	public function get_id(): int { return $this->id; }
	public function get_status(): string { return 'publish'; }
	public function get_short_description(): string { return $this->description; }
}

function strip_shortcodes( string $value ): string {
	return preg_replace( '/\[[^\]]+\]/', '', $value ) ?? '';
}

function wp_strip_all_tags( string $value, bool $remove_breaks = false ): string {
	$value = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $value ) ?? '';
	$value = strip_tags( $value );
	return $remove_breaks ? ( preg_replace( '/[\r\n\t ]+/', ' ', $value ) ?? '' ) : $value;
}

function get_bloginfo( string $field ): string {
	return 'charset' === $field ? 'UTF-8' : '';
}

function sanitize_key( string $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) ?? ''; }
function absint( $value ): int { return abs( (int) $value ); }
function get_post_type( int $id ): string { return in_array( $id, array( 10, 11 ), true ) ? 'product' : ''; }
function esc_url_raw( string $url ): string { return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : ''; }
function home_url( string $path = '' ): string { return 'https://ruana.test' . $path; }
function wp_parse_url( string $url, int $component ) { return parse_url( $url, $component ); }
function url_to_postid( string $url ): int {
	$path = parse_url( $url, PHP_URL_PATH );
	return '/producto/con-descripcion/' === $path ? 10 : ( '/producto/sin-descripcion/' === $path ? 11 : 0 );
}
function wc_get_product( int $id ): ?WC_Product {
	return 10 === $id ? new WC_Product( 10, '<p>Fibra <strong>natural</strong>.</p>' ) : ( 11 === $id ? new WC_Product( 11, '' ) : null );
}
function get_transient( string $key ) { return $GLOBALS['rfd_transients'][ $key ] ?? false; }
function set_transient( string $key, $value, int $expiration ): bool {
	unset( $expiration );
	$GLOBALS['rfd_transients'][ $key ] = $value;
	return true;
}
function delete_transient( string $key ): bool {
	unset( $GLOBALS['rfd_transients'][ $key ] );
	return true;
}
function rest_ensure_response( $value ) { return $value; }

require_once dirname( __DIR__ ) . '/includes/class-ruana-featured-description.php';

function rfd_assert_same( string $expected, string $actual, string $message ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $message . ' Esperado: ' . $expected . ' / Obtenido: ' . $actual );
	}
}

function rfd_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

rfd_assert_same(
	'Tejido artesanal & ligero.',
	Ruana_Featured_Description::clean_description( '<p>Tejido <strong>artesanal</strong> &amp; ligero.</p>' ),
	'No limpió correctamente HTML y entidades.'
);
rfd_assert_same( '', Ruana_Featured_Description::clean_description( '   ' ), 'El contenido vacío no quedó vacío.' );
rfd_assert_same(
	'Descripción segura',
	Ruana_Featured_Description::clean_description( '<script>alert(1)</script><span>Descripción segura</span>' ),
	'No eliminó contenido ejecutable.'
);
rfd_assert_same(
	'Texto final',
	Ruana_Featured_Description::clean_description( '[galeria id="2"] Texto   final' ),
	'No eliminó shortcodes o espacios repetidos.'
);

$response = Ruana_Featured_Description::rest_descriptions(
	new WP_REST_Request(
		array(
			'items' => array(
				array( 'key' => 'p0', 'url' => 'https://ruana.test/producto/con-descripcion/' ),
				array( 'key' => 'p1', 'url' => 'https://ruana.test/producto/sin-descripcion/' ),
				array( 'key' => 'p2', 'url' => 'https://externo.test/producto/con-descripcion/' ),
			),
		)
	)
);
rfd_assert_same( 'Fibra natural.', $response['descriptions']['p0'] ?? '', 'No devolvió la descripción del producto correcto.' );
rfd_assert( ! isset( $response['descriptions']['p1'] ), 'Devolvió un elemento vacío.' );
rfd_assert( ! isset( $response['descriptions']['p2'] ), 'Aceptó una URL externa.' );
rfd_assert( isset( $GLOBALS['rfd_transients']['ruana_fd_description_10'] ), 'No almacenó la descripción en caché.' );
Ruana_Featured_Description::clear_product_cache( 10 );
rfd_assert( ! isset( $GLOBALS['rfd_transients']['ruana_fd_description_10'] ), 'No invalidó la caché al actualizar el producto.' );

echo "OK: descripción pública, producto correcto, vacío omitido, URL externa rechazada, limpieza y caché.\n";

