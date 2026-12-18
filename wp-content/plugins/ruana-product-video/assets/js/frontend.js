( function ( $, window, document ) {
	'use strict';

	function resetSlide( slide ) {
		var $slide = $( slide );
		$slide.find( '.ruana-product-video-player' ).empty().attr( 'aria-hidden', 'true' );
		$slide.removeClass( 'ruana-product-video-playing ruana-product-video-error' );
	}

	function playSlide( slide ) {
		var $slide = $( slide );
		var id = $slide.attr( 'data-ruana-youtube-id' );
		var $player = $slide.find( '.ruana-product-video-player' );

		if ( ! id || $slide.hasClass( 'ruana-product-video-playing' ) ) {
			return;
		}

		var iframe = document.createElement( 'iframe' );
		iframe.src = 'https://www.youtube.com/embed/' + encodeURIComponent( id ) + '?autoplay=1&playsinline=1&rel=0&enablejsapi=1&origin=' + encodeURIComponent( window.location.origin );
		iframe.title = 'Video del producto';
		iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
		iframe.allowFullscreen = true;
		iframe.referrerPolicy = 'strict-origin-when-cross-origin';
		iframe.addEventListener( 'error', function () {
			$slide.addClass( 'ruana-product-video-error' );
		} );

		$player.empty().append( iframe ).attr( 'aria-hidden', 'false' );
		$slide.addClass( 'ruana-product-video-playing' );
	}

	function referenceHeight( gallery, width ) {
		var reference = gallery.querySelector( '.woocommerce-product-gallery__image:not(.ruana-product-video-slide)' );
		var image = reference ? reference.querySelector( 'img' ) : null;
		var height = reference ? reference.getBoundingClientRect().height : 0;

		if ( ! height && image && image.naturalWidth && image.naturalHeight ) {
			height = width * image.naturalHeight / image.naturalWidth;
		}

		if ( ! height ) {
			var viewport = gallery.querySelector( '.flex-viewport' );
			height = viewport ? viewport.getBoundingClientRect().height : 0;
		}

		return Math.max( 1, Math.round( height ) );
	}

	function layoutGallery( gallery ) {
		var slide = gallery.querySelector( '.ruana-product-video-slide' );
		if ( ! slide ) {
			return;
		}

		var frame = slide.querySelector( '.ruana-product-video-frame' );
		var stage = slide.querySelector( '.ruana-product-video-stage' );
		var width = slide.getBoundingClientRect().width || gallery.getBoundingClientRect().width;
		if ( ! frame || ! stage || ! width ) {
			return;
		}

		var height = referenceHeight( gallery, width );
		var ratio = slide.classList.contains( 'ruana-product-video-vertical' ) ? 9 / 16 : 16 / 9;
		var frameWidth = width;
		var frameHeight = frameWidth / ratio;

		if ( frameHeight > height ) {
			frameHeight = height;
			frameWidth = frameHeight * ratio;
		}

		slide.style.height = height + 'px';
		stage.style.height = height + 'px';
		frame.style.width = Math.round( frameWidth ) + 'px';
		frame.style.height = Math.round( frameHeight ) + 'px';
	}

	function syncGallery( gallery ) {
		var $gallery = $( gallery );
		var $slides = $gallery.find( '.woocommerce-product-gallery__image' );
		var $active = $slides.filter( '.flex-active-slide' ).first();

		if ( ! $active.length && $slides.length === 1 ) {
			$active = $slides.first();
		}

		$slides.filter( '.ruana-product-video-slide' ).each( function () {
			if ( ! $active.is( this ) ) {
				resetSlide( this );
			}
		} );

		$gallery.toggleClass( 'ruana-product-video-active', $active.hasClass( 'ruana-product-video-slide' ) );
	}

	function decorateThumbnail( gallery ) {
		var $gallery = $( gallery );
		var $slides = $gallery.find( '.woocommerce-product-gallery__image' );
		var $thumbs = $gallery.find( '.flex-control-thumbs li' );

		$slides.each( function ( index ) {
			if ( $( this ).hasClass( 'ruana-product-video-slide' ) ) {
				var $thumb = $thumbs.eq( index );
				if ( ! $thumb.hasClass( 'ruana-product-video-thumb' ) ) {
					$thumb.addClass( 'ruana-product-video-thumb' ).append( '<span class="ruana-product-video-thumb-play" aria-hidden="true"></span>' );
				}
			}
		} );
	}

	function initGallery( gallery ) {
		var $gallery = $( gallery );
		if ( ! $gallery.find( '.ruana-product-video-slide' ).length || $gallery.data( 'ruanaProductVideoReady' ) ) {
			return;
		}

		$gallery.data( 'ruanaProductVideoReady', true );
		layoutGallery( gallery );
		decorateThumbnail( gallery );
		syncGallery( gallery );

		var observer = new MutationObserver( function ( mutations ) {
			if ( mutations.some( function ( mutation ) { return mutation.attributeName === 'class'; } ) ) {
				syncGallery( gallery );
			}
		} );
		$gallery.find( '.woocommerce-product-gallery__image' ).each( function () {
			observer.observe( this, { attributes: true, attributeFilter: [ 'class' ] } );
		} );

		$gallery.on( 'click', '.ruana-product-video-placeholder', function ( event ) {
			event.preventDefault();
			event.stopPropagation();
			playSlide( $( this ).closest( '.ruana-product-video-slide' ).get( 0 ) );
		} );

		var referenceImage = gallery.querySelector( '.woocommerce-product-gallery__image:not(.ruana-product-video-slide) img' );
		if ( referenceImage && ! referenceImage.complete ) {
			referenceImage.addEventListener( 'load', function () { layoutGallery( gallery ); }, { once: true } );
		}

		var pending;
		$( window ).on( 'resize.ruanaProductVideo orientationchange.ruanaProductVideo', function () {
			window.cancelAnimationFrame( pending );
			pending = window.requestAnimationFrame( function () { layoutGallery( gallery ); } );
		} );
	}

	$( function () {
		$( '.woocommerce-product-gallery' ).each( function () { initGallery( this ); } );
	} );

	$( document.body ).on( 'wc-product-gallery-after-init', function ( event, gallery ) {
		initGallery( gallery );
	} );
}( jQuery, window, document ) );
