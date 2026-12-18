( function ( $, window, document ) {
	'use strict';

	var config = window.ruanaVariationSelector || {};
	var colors = config.colors || {};
	var detector = window.RuanaVariationColorDetector;

	function normalize( value ) {
		return detector ? detector.normalize( value ) : String( value || '' ).toLowerCase();
	}

	function attributeType( select ) {
		var $select = $( select );
		var label = $select.closest( 'tr' ).find( 'th.label label' ).first().text();
		var source = normalize( ( $select.attr( 'name' ) || '' ) + ' ' + label );
		var colorKeywords = config.colorKeywords || [];
		var sizeKeywords = config.sizeKeywords || [];

		if ( colorKeywords.some( function ( keyword ) { return source.indexOf( normalize( keyword ) ) !== -1; } ) ) {
			return 'color';
		}
		if ( sizeKeywords.some( function ( keyword ) { return source.indexOf( normalize( keyword ) ) !== -1; } ) ) {
			return 'size';
		}
		if ( detector && optionSnapshot( select ).some( function ( option ) {
			return detector.detect( option.text || option.value, colors ).type !== 'unknown';
		} ) ) {
			return 'color';
		}
		return 'select';
	}

	function hasExternalSwatches( select ) {
		var $select = $( select );
		return $select.closest( '.cfvsw-hidden-select, .variable-item-wrapper' ).length > 0 ||
			$select.closest( 'td.value' ).find( '.cfvsw-swatches-container, .variable-items-wrapper, .thwvsf-wrapper-ul' ).length > 0;
	}

	function resolveColor( option ) {
		if ( ! detector ) {
			return { type: 'unknown', colors: [], background: '' };
		}
		var result = detector.detect( option.text, colors );
		return result.type === 'unknown' ? detector.detect( option.value, colors ) : result;
	}

	function optionSnapshot( select ) {
		var storedOptions = $( select ).data( 'attribute_options' );
		var source = storedOptions && storedOptions.length ? storedOptions : select.options;

		return Array.prototype.slice.call( source ).filter( function ( option ) {
			return option.value !== '';
		} ).map( function ( option ) {
			return { value: option.value, text: option.text };
		} );
	}

	function buildControl( select, type ) {
		var $select = $( select );
		var label = $select.closest( 'tr' ).find( 'th.label label' ).first();
		var labelId = label.attr( 'id' ) || 'ruana-vs-label-' + Math.random().toString( 36 ).slice( 2 );
		label.attr( 'id', labelId );

		var control = document.createElement( 'div' );
		control.className = 'ruana-vs-options ruana-vs-options--' + type;
		control.setAttribute( 'role', 'radiogroup' );
		control.setAttribute( 'aria-labelledby', labelId );

		optionSnapshot( select ).forEach( function ( option ) {
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'ruana-vs-option';
			button.dataset.value = option.value;
			button.setAttribute( 'role', 'radio' );
			button.setAttribute( 'aria-checked', 'false' );
			button.setAttribute( 'aria-label', option.text );

			if ( type === 'color' ) {
				var swatch = document.createElement( 'span' );
				var detectedColor = resolveColor( option );
				swatch.className = 'ruana-vs-color ruana-vs-color--' + detectedColor.type;
				if ( detectedColor.background ) {
					swatch.style.setProperty( '--ruana-vs-color', detectedColor.background );
				}
				swatch.setAttribute( 'aria-hidden', 'true' );
				button.appendChild( swatch );
			}

			var text = document.createElement( 'span' );
			text.className = 'ruana-vs-option-label';
			text.textContent = option.text;
			button.appendChild( text );
			control.appendChild( button );
		} );

		control.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.ruana-vs-option' );
			if ( ! button || button.disabled ) {
				return;
			}
			$select.val( button.dataset.value ).trigger( 'change' );
		} );

		$select.addClass( 'ruana-vs-native-hidden' ).after( control );
		$select.data( 'ruanaVsControl', control );
	}

	function setupSingleSize( select, option ) {
		var $select = $( select );
		var $cell = $select.closest( 'td.value' );
		var attributeName = $select.attr( 'data-attribute_name' ) || $select.attr( 'name' ) || '';
		var external = $cell.find( '.cfvsw-swatches-container, .variable-items-wrapper, .thwvsf-wrapper-ul' ).filter( function () {
			var ownAttribute = $( this ).attr( 'swatches-attr' ) || $( this ).attr( 'data-attribute_name' ) || '';
			return ! ownAttribute || ownAttribute === attributeName;
		} ).first();
		var notice = document.createElement( 'p' );
		var template = config.singleSizeText || 'Disponible únicamente en talla %s';

		notice.className = 'ruana-vs-single-size';
		notice.setAttribute( 'role', 'status' );
		notice.textContent = template.replace( '%s', option.text );
		$select.addClass( 'ruana-vs-native-hidden' );
		if ( external.length ) {
			external.addClass( 'ruana-vs-external-hidden' ).after( notice );
		} else {
			$select.after( notice );
		}
		$select.data( 'ruanaVsSingleSize', { value: option.value, notice: notice } );
	}

	function ensureSingleSize( select ) {
		var $select = $( select );
		var single = $select.data( 'ruanaVsSingleSize' );
		if ( ! single || select.value === single.value || $select.data( 'ruanaVsAutoSelecting' ) ) {
			return;
		}

		var optionExists = Array.prototype.some.call( select.options, function ( option ) {
			return option.value === single.value;
		} );
		if ( ! optionExists ) {
			return;
		}

		$select.data( 'ruanaVsAutoSelecting', true );
		$select.val( single.value ).trigger( 'change' );
		window.setTimeout( function () { $select.removeData( 'ruanaVsAutoSelecting' ); }, 0 );
	}

	function syncSelect( select ) {
		var control = $( select ).data( 'ruanaVsControl' );
		if ( ! control ) {
			return;
		}

		var available = {};
		Array.prototype.slice.call( select.options ).forEach( function ( option ) {
			if ( option.value ) {
				available[ option.value ] = ! option.disabled && ( ! option.classList.contains( 'attached' ) || option.classList.contains( 'enabled' ) );
			}
		} );

		control.querySelectorAll( '.ruana-vs-option' ).forEach( function ( button ) {
			var selected = select.value === button.dataset.value;
			var enabled = available[ button.dataset.value ] === true;
			button.disabled = ! enabled;
			button.classList.toggle( 'is-selected', selected );
			button.classList.toggle( 'is-unavailable', ! enabled );
			button.setAttribute( 'aria-checked', selected ? 'true' : 'false' );
			button.setAttribute( 'aria-disabled', enabled ? 'false' : 'true' );
			button.title = enabled ? '' : ( config.unavailableText || 'No disponible' );
		} );
	}

	function syncForm( form ) {
		$( form ).find( 'select[name^="attribute_"]' ).each( function () {
			ensureSingleSize( this );
			syncSelect( this );
		} );
	}

	function initForm( form ) {
		var $form = $( form );
		if ( $form.data( 'ruanaVsReady' ) ) {
			return;
		}
		$form.data( 'ruanaVsReady', true );

		$form.find( 'select[name^="attribute_"]' ).each( function () {
			var type = attributeType( this );
			var originalOptions = optionSnapshot( this );

			if ( type === 'size' && originalOptions.length === 1 ) {
				setupSingleSize( this, originalOptions[ 0 ] );
				return;
			}

			if ( type === 'size' && originalOptions.length > 1 && this.value ) {
				$( this ).val( '' );
				$( this ).data( 'ruanaVsClearedDefault', true );
			}

			if ( hasExternalSwatches( this ) ) {
				return;
			}
			if ( type === 'select' ) {
				$( this ).addClass( 'ruana-vs-modern-select' );
				return;
			}
			buildControl( this, type );
		} );

		$form.on( 'change.ruanaVS', 'select[name^="attribute_"]', function () {
			window.requestAnimationFrame( function () { syncForm( form ); } );
		} );
		$form.on( 'woocommerce_update_variation_values.ruanaVS found_variation.ruanaVS reset_data.ruanaVS hide_variation.ruanaVS show_variation.ruanaVS', function () {
			window.requestAnimationFrame( function () { syncForm( form ); } );
		} );
		$form.on( 'click.ruanaVS', '.reset_variations', function () {
			window.setTimeout( function () { syncForm( form ); }, 0 );
		} );

		syncForm( form );
		$form.find( 'select[name^="attribute_"]' ).filter( function () {
			return $( this ).data( 'ruanaVsClearedDefault' ) === true;
		} ).trigger( 'change' );
	}

	$( function () {
		$( '.variations_form' ).each( function () { initForm( this ); } );
	} );

	$( document ).on( 'wc_variation_form', '.variations_form', function () {
		initForm( this );
	} );
}( jQuery, window, document ) );
