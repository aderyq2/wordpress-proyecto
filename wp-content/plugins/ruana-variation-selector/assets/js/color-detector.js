( function ( root, factory ) {
	'use strict';
	var detector = factory();
	if ( typeof module === 'object' && module.exports ) {
		module.exports = detector;
	} else {
		root.RuanaVariationColorDetector = detector;
	}
}( typeof globalThis !== 'undefined' ? globalThis : this, function () {
	'use strict';

	var catalog = {
		rojo: [ 'rojo', 'roja' ],
		negro: [ 'negro', 'negra' ],
		blanco: [ 'blanco', 'blanca' ],
		gris: [ 'gris', 'plomo' ],
		marron: [ 'marron', 'cafe' ],
		verde: [ 'verde' ],
		celeste: [ 'celeste' ],
		azul: [ 'azul' ],
		amarillo: [ 'amarillo', 'amarilla' ],
		naranja: [ 'naranja', 'anaranjado', 'anaranjada' ],
		rosado: [ 'rosado', 'rosada', 'rosa' ],
		fucsia: [ 'fucsia', 'magenta' ],
		morado: [ 'morado', 'morada', 'violeta', 'purpura', 'lila' ],
		beige: [ 'beige', 'crema' ],
		turquesa: [ 'turquesa' ],
		dorado: [ 'dorado', 'dorada' ],
		plateado: [ 'plateado', 'plateada' ],
		camel: [ 'camel' ],
		coral: [ 'coral' ],
		vino: [ 'vino', 'burdeos', 'borgona' ]
	};

	var values = {
		rojo: '#c62828', negro: '#111111', blanco: '#ffffff', gris: '#808080',
		marron: '#795548', verde: '#2e7d32', celeste: '#63b3d1', azul: '#1565c0',
		amarillo: '#f9c80e', naranja: '#ef6c00', rosado: '#e8a0b7', fucsia: '#c2185b',
		morado: '#6a1b9a', beige: '#d8c3a5', turquesa: '#26a69a', dorado: '#c9a227',
		plateado: '#a7a9ac', camel: '#b88a5a', coral: '#e76f51', vino: '#722f37'
	};

	var wordIndex = {};
	Object.keys( catalog ).forEach( function ( key ) {
		catalog[ key ].forEach( function ( word ) { wordIndex[ word ] = key; } );
	} );

	function normalize( value ) {
		var text = String( value || '' );
		if ( typeof text.normalize === 'function' ) {
			text = text.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
		}
		return text.toLowerCase().trim().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' );
	}

	function validHex( color ) {
		return /^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/i.test( color || '' );
	}

	function expandHex( color ) {
		return color.length === 4 ? '#' + color.slice( 1 ).split( '' ).map( function ( value ) { return value + value; } ).join( '' ) : color;
	}

	function mix( color, target, amount ) {
		color = expandHex( color );
		if ( ! validHex( color ) ) {
			return color;
		}
		var source = [ 1, 3, 5 ].map( function ( index ) { return parseInt( color.slice( index, index + 2 ), 16 ); } );
		return '#' + source.map( function ( channel ) {
			return Math.round( channel + ( target - channel ) * amount ).toString( 16 ).padStart( 2, '0' );
		} ).join( '' );
	}

	function applyTone( color, tone ) {
		if ( tone === 'claro' || tone === 'clara' ) {
			return mix( color, 255, 0.32 );
		}
		if ( tone === 'pastel' ) {
			return mix( color, 255, 0.48 );
		}
		if ( tone === 'oscuro' || tone === 'oscura' ) {
			return mix( color, 0, 0.32 );
		}
		if ( tone === 'marino' || tone === 'marina' ) {
			return mix( color, 0, 0.48 );
		}
		return color;
	}

	function adjacentTone( tokens, start, end, used ) {
		var candidates = [ start - 1, end + 1 ];
		for ( var index = 0; index < candidates.length; index++ ) {
			var position = candidates[ index ];
			var token = tokens[ position ];
			if ( position >= 0 && ! used[ position ] && [ 'claro', 'clara', 'oscuro', 'oscura', 'pastel', 'marino', 'marina' ].indexOf( token ) !== -1 ) {
				used[ position ] = true;
				return token;
			}
		}
		return '';
	}

	function addResult( results, key, color ) {
		if ( ! results.some( function ( item ) { return item.key === key || item.color === color; } ) ) {
			results.push( { key: key, color: color } );
		}
	}

	function detect( value, manualMap ) {
		var normalized = normalize( value );
		var tokens = normalized ? normalized.split( '-' ) : [];
		var used = {};
		var results = [];
		var multicolor = tokens.indexOf( 'multicolor' ) !== -1 || tokens.indexOf( 'multicolores' ) !== -1 || normalized.indexOf( 'multi-color' ) !== -1;
		var manualLookup = {};
		Object.keys( manualMap || {} ).forEach( function ( key ) {
			if ( validHex( manualMap[ key ] ) ) {
				manualLookup[ normalize( key ) ] = manualMap[ key ];
			}
		} );
		var manual = Object.keys( manualMap || {} ).filter( function ( key ) { return validHex( manualMap[ key ] ); } ).map( function ( key ) {
			return { key: normalize( key ), color: manualMap[ key ] };
		} ).filter( function ( item ) { return item.key; } ).sort( function ( a, b ) {
			return b.key.split( '-' ).length - a.key.split( '-' ).length;
		} );

		manual.forEach( function ( item ) {
			var phrase = item.key.split( '-' );
			for ( var start = 0; start <= tokens.length - phrase.length; start++ ) {
				var matches = phrase.every( function ( token, offset ) { return ! used[ start + offset ] && tokens[ start + offset ] === token; } );
				if ( ! matches ) {
					continue;
				}
				for ( var offset = 0; offset < phrase.length; offset++ ) {
					used[ start + offset ] = true;
				}
				var tone = adjacentTone( tokens, start, start + phrase.length - 1, used );
				addResult( results, item.key, applyTone( item.color, tone ) );
				break;
			}
		} );

		tokens.forEach( function ( token, index ) {
			if ( used[ index ] || ! wordIndex[ token ] ) {
				return;
			}
			used[ index ] = true;
			var key = wordIndex[ token ];
			var tone = adjacentTone( tokens, index, index, used );
			addResult( results, key, applyTone( manualLookup[ key ] || values[ key ], tone ) );
		} );

		var detected = results.map( function ( item ) { return item.color; } );
		if ( detected.length === 1 ) {
			return { type: 'solid', colors: detected, background: detected[ 0 ] };
		}
		if ( detected.length === 2 ) {
			return { type: 'double', colors: detected, background: 'linear-gradient(135deg, ' + detected[ 0 ] + ' 0 50%, ' + detected[ 1 ] + ' 50% 100%)' };
		}
		if ( detected.length >= 3 ) {
			return { type: 'multi', colors: detected, background: 'conic-gradient(' + detected.join( ', ' ) + ', ' + detected[ 0 ] + ')' };
		}
		if ( multicolor ) {
			return { type: 'multi', colors: [], background: 'conic-gradient(#c62828, #f9c80e, #2e7d32, #1565c0, #6a1b9a, #c62828)' };
		}
		return { type: 'unknown', colors: [], background: '' };
	}

	return { detect: detect, normalize: normalize };
} ) );
