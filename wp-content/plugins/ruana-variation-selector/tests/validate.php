<?php

define( 'ABSPATH', __DIR__ );

function sanitize_hex_color( $color ) {
	return preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/i', $color ) ? $color : null;
}

function remove_accents( $value ) {
	return strtr( $value, array( 'ó' => 'o', 'Ó' => 'O', 'ñ' => 'n', 'Ñ' => 'N' ) );
}

function wp_strip_all_tags( $value ) {
	return strip_tags( $value );
}

require dirname( __DIR__ ) . '/includes/class-ruana-variation-selector.php';

$map = Ruana_Variation_Selector::parse_color_map_text(
	"Azul marino = #0B1F3A\nMarrón = #795548\nInválido = red\n<script> = #ffffff"
);

if ( '#0b1f3a' !== ( $map['azul-marino'] ?? '' ) || '#795548' !== ( $map['marron'] ?? '' ) || isset( $map['invalido'] ) || isset( $map['script'] ) ) {
	fwrite( STDERR, "Falló la validación del mapa de colores.\n" );
	exit( 1 );
}

echo "OK: sanitización y normalización del mapa de colores.\n";
