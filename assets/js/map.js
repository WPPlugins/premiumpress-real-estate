/**
 * PremiumPress front end: maps (Leaflet, bundled), "Use my location" and the
 * auto-submitting sort menu. Plain JS, no dependencies beyond Leaflet.
 */
( function () {
	'use strict';

	var cfg = window.pprealestateMap || {};
	var labels = cfg.labels || {};

	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = s == null ? '' : String( s );
		return d.innerHTML;
	}

	/* ---- Maps ---- */

	function initMap( el ) {
		if ( el.dataset.ppdReady || typeof window.L === 'undefined' ) {
			return;
		}
		el.dataset.ppdReady = '1';

		var points;
		try {
			points = JSON.parse( el.getAttribute( 'data-points' ) || '[]' );
		} catch ( e ) {
			points = [];
		}
		if ( ! points.length ) {
			return;
		}

		var L = window.L;
		// Leaflet looks for its marker images next to leaflet.css by default; point it at ours.
		L.Icon.Default.imagePath = cfg.icons || '';

		var map = L.map( el, { scrollWheelZoom: false } );
		var tiles = cfg.tiles || {};
		L.tileLayer( tiles.url, { attribution: tiles.attribution, maxZoom: tiles.maxZoom || 19 } ).addTo( map );

		var bounds = [];
		points.forEach( function ( p ) {
			var html = p.url
				? '<a href="' + esc( p.url ) + '"><strong>' + esc( p.title ) + '</strong></a>'
				: '<strong>' + esc( p.title ) + '</strong>';
			if ( p.meta ) {
				html += '<br>' + esc( p.meta );
			}
			L.marker( [ p.lat, p.lng ], { title: p.title, alt: p.title } ).addTo( map ).bindPopup( html );
			bounds.push( [ p.lat, p.lng ] );
		} );

		if ( bounds.length === 1 ) {
			map.setView( bounds[ 0 ], 15 );
		} else {
			map.fitBounds( bounds, { padding: [ 30, 30 ], maxZoom: 15 } );
		}

		// Let people scroll past the map; zoom with the wheel only after clicking it.
		map.on( 'click', function () {
			map.scrollWheelZoom.enable();
		} );
		el.addEventListener( 'mouseleave', function () {
			map.scrollWheelZoom.disable();
		} );
	}

	/* ---- Use my location ---- */

	function initLocate( btn ) {
		var form = btn.closest( 'form' );
		if ( ! form ) {
			return;
		}
		var lat = form.querySelector( '[data-ppd-lat]' );
		var lng = form.querySelector( '[data-ppd-lng]' );
		var near = form.querySelector( '[data-ppd-near]' );
		var text = btn.querySelector( 'span' );

		if ( ! ( 'geolocation' in navigator ) ) {
			btn.hidden = true;
			return;
		}

		function clear() {
			lat.value = '';
			lng.value = '';
			btn.classList.remove( 'is-active' );
			btn.setAttribute( 'aria-pressed', 'false' );
			if ( text ) {
				text.textContent = btn.dataset.labelIdle || '';
			}
		}

		btn.addEventListener( 'click', function () {
			if ( btn.classList.contains( 'is-active' ) ) {
				clear();
				return;
			}
			if ( text ) {
				text.textContent = labels.locating || '…';
			}
			navigator.geolocation.getCurrentPosition(
				function ( pos ) {
					lat.value = pos.coords.latitude.toFixed( 5 );
					lng.value = pos.coords.longitude.toFixed( 5 );
					if ( near ) {
						near.value = '';
					}
					btn.classList.add( 'is-active' );
					btn.setAttribute( 'aria-pressed', 'true' );
					if ( text ) {
						text.textContent = labels.located || '';
					}
					form.requestSubmit ? form.requestSubmit() : form.submit();
				},
				function () {
					clear();
					window.alert( labels.locateErr || '' );
				},
				{ timeout: 10000, maximumAge: 600000 }
			);
		} );

		// Typing a place replaces the browser position.
		if ( near ) {
			near.addEventListener( 'input', function () {
				if ( near.value ) {
					clear();
				}
			} );
		}
	}

	function init() {
		document.querySelectorAll( '.ppd-map[data-points]' ).forEach( initMap );
		document.querySelectorAll( '[data-ppd-locate]' ).forEach( initLocate );
		document.querySelectorAll( 'select[data-ppd-autosubmit]' ).forEach( function ( sel ) {
			sel.addEventListener( 'change', function () {
				sel.form.submit();
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
