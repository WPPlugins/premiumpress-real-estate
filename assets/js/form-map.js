/**
 * Submit form pin picker: click the map or drag the pin to set the listing's
 * exact position. Writes into two hidden fields; without JavaScript the form
 * still works and the pin is simply not set.
 */
( function () {
	'use strict';

	var cfg = window.pprealestateFormMap || {};

	function init( el ) {
		if ( typeof window.L === 'undefined' ) {
			return;
		}
		var L = window.L;
		var form = el.closest( 'form' ) || document;
		var latIn = form.querySelector( '[data-ppd-pin-lat]' );
		var lngIn = form.querySelector( '[data-ppd-pin-lng]' );
		if ( ! latIn || ! lngIn ) {
			return;
		}
		L.Icon.Default.imagePath = cfg.icons || '';

		var start = [ parseFloat( el.getAttribute( 'data-lat' ) ) || 0, parseFloat( el.getAttribute( 'data-lng' ) ) || 0 ];
		var map = L.map( el, { scrollWheelZoom: false } ).setView( start, parseInt( el.getAttribute( 'data-zoom' ), 10 ) || 2 );
		var tiles = cfg.tiles || {};
		L.tileLayer( tiles.url, { attribution: tiles.attribution, maxZoom: tiles.maxZoom || 19 } ).addTo( map );

		var marker = null;
		function write( p ) {
			latIn.value = p.lat.toFixed( 6 );
			lngIn.value = p.lng.toFixed( 6 );
		}
		function place( latlng ) {
			if ( ! marker ) {
				marker = L.marker( latlng, { draggable: true } ).addTo( map );
				marker.on( 'dragend', function () {
					write( marker.getLatLng() );
				} );
			} else {
				marker.setLatLng( latlng );
			}
		}

		if ( el.getAttribute( 'data-has' ) === '1' ) {
			place( start );
		}
		map.on( 'click', function ( e ) {
			place( e.latlng );
			write( e.latlng );
		} );

		// The form can be inside a collapsed or resized area: redraw when it changes size.
		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( function () {
				if ( el.offsetWidth ) {
					map.invalidateSize();
				}
			} ).observe( el );
		}
	}

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-ppd-pin]' ), init );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
