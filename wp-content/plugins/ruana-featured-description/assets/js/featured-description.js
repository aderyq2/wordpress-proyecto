( function ( window, document ) {
	'use strict';

	var config = window.RuanaFeaturedDescription || {};
	var cardSelector = '.ruana-featured-card';
	var descriptionClass = 'ruana-featured-card__description';

	function productId( card, link ) {
		var nodes = [ card, link ];
		var attributes = [ 'data-product-id', 'data-product_id', 'data-id' ];
		var found = 0;

		nodes.some( function ( node ) {
			if ( ! node ) {
				return false;
			}
			return attributes.some( function ( attribute ) {
				var value = Number.parseInt( node.getAttribute( attribute ) || '', 10 );
				if ( value > 0 ) {
					found = value;
					return true;
				}
				return false;
			} );
		} );

		return found;
	}

	function collect() {
		var requests = [];
		var groups = new Map();
		var limit = Math.max( 1, Number.parseInt( config.limit || 20, 10 ) );

		document.querySelectorAll( cardSelector ).forEach( function ( card ) {
			if ( card.querySelector( '.' + descriptionClass ) ) {
				return;
			}
			var title = card.querySelector( '.ruana-featured-card__title' );
			var link = card.querySelector( '.ruana-featured-card__link[href]' );
			if ( ! title || ! link ) {
				return;
			}

			var id = productId( card, link );
			var url = link.href || '';
			var identity = id > 0 ? 'id:' + id : 'url:' + url;
			if ( ! id && ! url ) {
				return;
			}

			if ( ! groups.has( identity ) ) {
				if ( requests.length >= limit ) {
					return;
				}
				var key = 'p' + requests.length;
				groups.set( identity, { key: key, titles: [] } );
				requests.push( { key: key, id: id, url: url } );
			}
			groups.get( identity ).titles.push( title );
		} );

		return { requests: requests, groups: groups };
	}

	function insertDescriptions( payload, groups ) {
		var descriptions = payload && payload.descriptions ? payload.descriptions : {};
		groups.forEach( function ( group ) {
			var text = descriptions[ group.key ];
			if ( typeof text !== 'string' || ! text.trim() ) {
				return;
			}
			group.titles.forEach( function ( title ) {
				if ( title.nextElementSibling && title.nextElementSibling.classList.contains( descriptionClass ) ) {
					return;
				}
				var description = document.createElement( 'span' );
				description.className = descriptionClass;
				description.textContent = text;
				title.insertAdjacentElement( 'afterend', description );
			} );
		} );
	}

	function init() {
		if ( ! config.endpoint || window.ruanaFeaturedDescriptionLoaded ) {
			return;
		}
		window.ruanaFeaturedDescriptionLoaded = true;
		var collected = collect();
		if ( ! collected.requests.length ) {
			return;
		}

		window.fetch( config.endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { items: collected.requests } )
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( 'Request failed' );
			}
			return response.json();
		} ).then( function ( payload ) {
			insertDescriptions( payload, collected.groups );
		} ).catch( function () {
			// La tarjeta original permanece intacta si la solicitud no está disponible.
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init, { once: true } );
	} else {
		init();
	}
}( window, document ) );

