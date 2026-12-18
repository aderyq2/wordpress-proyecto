( function ( $, window, document ) {
	'use strict';

	var config = window.RuanaShippingManager || {};
	var token = '';
	var fields = [ 'carrier', 'department', 'province', 'district', 'min_weight', 'max_weight', 'price', 'route_minimum', 'agency_code', 'agency_name' ];
	var $modal = $( '#ruana-sm-modal' );
	var $file = $( '#ruana-sm-file' );
	var $confirm = $( '#ruana-sm-confirm' );

	function responseMessage( xhr ) {
		return xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : ( config.i18n.error || 'Error' );
	}

	function openModal() {
		$modal.prop( 'hidden', false );
		document.body.classList.add( 'ruana-sm-open' );
		$( '#ruana-sm-cancel' ).trigger( 'focus' );
	}

	function closeModal() {
		$modal.prop( 'hidden', true );
		document.body.classList.remove( 'ruana-sm-open' );
		token = '';
		$file.val( '' );
	}

	function renderErrors( errors ) {
		var $container = $( '#ruana-sm-errors' ).empty();
		if ( ! errors || ! errors.length ) {
			return;
		}
		var $list = $( '<ul>' );
		errors.forEach( function ( error ) { $list.append( $( '<li>' ).text( error ) ); } );
		$container.append( $( '<p>' ).append( $( '<strong>' ).text( 'Errores encontrados:' ) ), $list );
	}

	function renderPreview( data ) {
		token = data.token || '';
		$( '#ruana-sm-summary' ).text( 'Registros: ' + data.total + ' · Nuevos: ' + data.created + ' · Actualizaciones: ' + data.updated + ( data.truncated ? ' · Se muestran los primeros 100.' : '' ) );
		renderErrors( data.errors || [] );

		var $head = $modal.find( 'thead' ).empty();
		var $body = $modal.find( 'tbody' ).empty();
		var $headRow = $( '<tr>' ).append( $( '<th>' ).text( 'Estado' ) );
		( config.headers || [] ).forEach( function ( header ) { $headRow.append( $( '<th>' ).text( header ) ); } );
		$head.append( $headRow );
		( data.rows || [] ).forEach( function ( row ) {
			var status = row.status === 'created' ? ( config.i18n.created || 'Nueva' ) : ( config.i18n.updated || 'Actualiza' );
			var $row = $( '<tr>' ).append( $( '<td>' ).text( status ) );
			fields.forEach( function ( field ) { $row.append( $( '<td>' ).text( row[ field ] ) ); } );
			$body.append( $row );
		} );
		$confirm.prop( 'disabled', ! token || ( data.errors || [] ).length > 0 );
		openModal();
	}

	function upload( file ) {
		var formData = new FormData();
		formData.append( 'action', 'ruana_sm_preview' );
		formData.append( 'nonce', config.nonce || '' );
		formData.append( 'file', file );
		$( '#ruana-sm-summary' ).text( config.i18n.uploading || 'Validando…' );
		renderErrors( [] );
		$confirm.prop( 'disabled', true );
		openModal();

		$.ajax( {
			url: config.ajaxUrl,
			method: 'POST',
			data: formData,
			processData: false,
			contentType: false
		} ).done( function ( response ) {
			if ( response && response.success ) {
				renderPreview( response.data );
			} else {
				renderErrors( [ response && response.data && response.data.message ? response.data.message : config.i18n.error ] );
			}
		} ).fail( function ( xhr ) {
			renderErrors( [ responseMessage( xhr ) ] );
		} );
	}

	$( document )
		.on( 'click', '#ruana-sm-import', function () { $file.trigger( 'click' ); } )
		.on( 'change', '#ruana-sm-file', function () {
			if ( this.files && this.files[ 0 ] ) {
				upload( this.files[ 0 ] );
			}
		} )
		.on( 'click', '#ruana-sm-cancel', closeModal )
		.on( 'click', '#ruana-sm-modal', function ( event ) { if ( event.target === this ) { closeModal(); } } )
		.on( 'keydown', function ( event ) { if ( event.key === 'Escape' && ! $modal.prop( 'hidden' ) ) { closeModal(); } } )
		.on( 'click', '#ruana-sm-confirm', function () {
			if ( ! token ) {
				return;
			}
			$confirm.prop( 'disabled', true ).text( config.i18n.confirming || 'Importando…' );
			$.post( config.ajaxUrl, { action: 'ruana_sm_confirm', nonce: config.nonce, token: token } )
				.done( function ( response ) {
					if ( response && response.success ) {
						window.location.reload();
						return;
					}
					renderErrors( [ response && response.data && response.data.message ? response.data.message : config.i18n.error ] );
					$confirm.prop( 'disabled', false ).text( 'Confirmar importación' );
				} )
				.fail( function ( xhr ) {
					renderErrors( [ responseMessage( xhr ) ] );
					$confirm.prop( 'disabled', false ).text( 'Confirmar importación' );
				} );
		} );
}( jQuery, window, document ) );
