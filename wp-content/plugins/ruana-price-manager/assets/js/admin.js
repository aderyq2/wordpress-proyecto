( function () {
	'use strict';

	var percentage = document.getElementById( 'ruana-pm-percentage' );
	var enabled = document.querySelector( 'input[name="enabled"]' );
	var profit = document.getElementById( 'ruana-pm-profit' );
	var finalPrice = document.getElementById( 'ruana-pm-final' );

	if ( ! percentage || ! enabled || ! profit || ! finalPrice ) {
		return;
	}

	function money( value ) {
		return 'S/ ' + value.toFixed( 2 );
	}

	function update() {
		var rate = enabled.checked ? Math.max( 0, Number.parseFloat( percentage.value ) || 0 ) : 0;
		var utility = Math.round( 100 * rate ) / 100;
		profit.textContent = money( utility );
		finalPrice.textContent = money( 100 + utility );
	}

	percentage.addEventListener( 'input', update );
	enabled.addEventListener( 'change', update );
	update();
}() );

