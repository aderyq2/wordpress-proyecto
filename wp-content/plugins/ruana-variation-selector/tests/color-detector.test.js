'use strict';

const detector = require( '../assets/js/color-detector.js' );
const manual = {
	'azul-marino': '#0b1f3a',
	rojo: '#aa0000'
};

const cases = [
	[ 'MULTICOLOR ROJO', 'solid', '#aa0000' ],
	[ 'ROJO MULTICOLOR', 'solid', '#aa0000' ],
	[ 'TEJIDO ARTESANAL ROJO', 'solid', '#aa0000' ],
	[ 'TEJIDO ARTESANAL ROJA', 'solid', '#aa0000' ],
	[ 'MULTICOLOR VERDE', 'solid', '#2e7d32' ],
	[ 'MULTICOLOR CELESTE', 'solid', '#63b3d1' ],
	[ 'AZUL MARINO', 'solid', '#0b1f3a' ],
	[ 'MARRÓN OSCURO', 'solid', null ],
	[ 'PLOMO CLARO', 'solid', null ],
	[ 'ROJO Y AZUL', 'double', null ],
	[ 'ROJO, AZUL Y VERDE', 'multi', null ],
	[ 'MULTICOLOR', 'multi', null ],
	[ 'DISEÑO DESCONOCIDO', 'unknown', null ]
];

cases.forEach( ( [ label, type, color ] ) => {
	const result = detector.detect( label, manual );
	if ( result.type !== type || ( color && result.colors[ 0 ] !== color ) ) {
		throw new Error( `${ label }: esperado ${ type } ${ color || ''}, recibido ${ JSON.stringify( result ) }` );
	}
} );

console.log( 'OK: colores simples, compuestos, tonalidades y multicolor.' );
