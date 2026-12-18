( function () {
	'use strict';

	var input = document.getElementById( '_ruana_product_video_url' );
	var preview = document.querySelector( '.ruana-product-video-preview' );
	var remove = document.querySelector( '.ruana-product-video-remove' );
	var status = document.querySelector( '.ruana-product-video-status' );

	if ( ! input || ! preview || ! remove ) {
		return;
	}

	function videoId( value ) {
		var match = String( value || '' ).trim().match( /(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/))([A-Za-z0-9_-]{11})/i );
		return match ? match[ 1 ] : '';
	}

	function refresh() {
		var id = videoId( input.value );
		preview.innerHTML = id ? '<img src="https://i.ytimg.com/vi/' + encodeURIComponent( id ) + '/hqdefault.jpg" alt="">' : '';
		remove.hidden = ! input.value;
		status.textContent = input.value && ! id ? 'La URL de YouTube no es válida.' : '';
	}

	input.addEventListener( 'input', refresh );
	input.addEventListener( 'change', refresh );
	remove.addEventListener( 'click', function () {
		input.value = '';
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		input.focus();
	} );
}() );
