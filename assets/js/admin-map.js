/**
 * Location box pin picker: a map with a draggable pin bound to the Latitude and
 * Longitude fields, plus "Find on map" (address lookup) when the site owner has
 * turned lookup on.
 */
( function () {
	'use strict';

	var cfg = window.pprealestateAdminMap || {};
	var labels = cfg.labels || {};

	function init() {
		var box = document.getElementById( 'ppd-location' );
		var latIn = document.getElementById( 'ppd-lat' );
		var lngIn = document.getElementById( 'ppd-lng' );
		if ( ! box || ! latIn || ! lngIn || typeof window.L === 'undefined' ) {
			return;
		}
		var L = window.L;
		L.Icon.Default.imagePath = cfg.icons || '';

		var wrap = document.createElement( 'div' );
		wrap.className = 'ppd-admin-map-wrap';
		var mapEl = document.createElement( 'div' );
		mapEl.className = 'ppd-admin-map';
		var help = document.createElement( 'p' );
		help.className = 'description';
		help.textContent = labels.help || '';
		wrap.appendChild( mapEl );
		wrap.appendChild( help );

		var tools = document.createElement( 'p' );
		tools.className = 'ppd-admin-map-tools';
		var status = document.createElement( 'span' );
		status.className = 'ppd-admin-map-status';
		status.setAttribute( 'role', 'status' );

		if ( cfg.lookup ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'button';
			btn.textContent = labels.find || '';
			btn.addEventListener( 'click', lookup );
			tools.appendChild( btn );
		}
		tools.appendChild( status );
		wrap.appendChild( tools );

		var inside = box.querySelector( '.inside' );
		( inside || box ).appendChild( wrap );

		var hasPin = latIn.value !== '' && lngIn.value !== '';
		var start = hasPin ? [ parseFloat( latIn.value ), parseFloat( lngIn.value ) ] : [ 51.505, -0.09 ];
		var map = L.map( mapEl ).setView( start, hasPin ? 15 : 3 );
		var tiles = cfg.tiles || {};
		L.tileLayer( tiles.url, { attribution: tiles.attribution, maxZoom: tiles.maxZoom || 19 } ).addTo( map );

		var marker = null;
		function place( lat, lng, zoom ) {
			if ( ! marker ) {
				marker = L.marker( [ lat, lng ], { draggable: true } ).addTo( map );
				marker.on( 'dragend', function () {
					var p = marker.getLatLng();
					write( p.lat, p.lng );
				} );
			} else {
				marker.setLatLng( [ lat, lng ] );
			}
			if ( zoom ) {
				map.setView( [ lat, lng ], zoom );
			}
		}
		function write( lat, lng ) {
			latIn.value = lat.toFixed( 6 );
			lngIn.value = lng.toFixed( 6 );
		}

		if ( hasPin ) {
			place( start[ 0 ], start[ 1 ] );
		}
		map.on( 'click', function ( e ) {
			place( e.latlng.lat, e.latlng.lng );
			write( e.latlng.lat, e.latlng.lng );
		} );

		// Typing coordinates moves the pin.
		[ latIn, lngIn ].forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				var la = parseFloat( latIn.value );
				var ln = parseFloat( lngIn.value );
				if ( ! isNaN( la ) && ! isNaN( ln ) ) {
					place( la, ln, 15 );
				}
			} );
		} );

		// Meta boxes can start hidden, collapsed or in a resizable panel: redraw the map
		// whenever its box actually changes size, keeping the pin in view.
		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( function () {
				if ( mapEl.offsetWidth ) {
					map.invalidateSize();
					if ( marker ) {
						map.panTo( marker.getLatLng(), { animate: false } );
					}
				}
			} ).observe( mapEl );
		} else {
			setTimeout( function () {
				map.invalidateSize();
			}, 400 );
		}

		function lookup() {
			var parts = [ 'address', 'city', 'region', 'postcode', 'country' ]
				.map( function ( k ) {
					var el = document.getElementById( 'ppd-' + k );
					return el ? el.value.trim() : '';
				} )
				.filter( Boolean );
			if ( ! parts.length ) {
				status.textContent = labels.noAddr || '';
				return;
			}
			status.textContent = labels.finding || '';
			var body = new FormData();
			body.append( 'action', cfg.action );
			body.append( '_ajax_nonce', cfg.nonce );
			body.append( 'q', parts.join( ', ' ) );
			fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( res && res.success ) {
						place( res.data.lat, res.data.lng, 16 );
						write( res.data.lat, res.data.lng );
						status.textContent = res.data.label || '';
					} else {
						status.textContent = ( res && res.data && res.data.message ) || labels.failed || '';
					}
				} )
				.catch( function () {
					status.textContent = labels.failed || '';
				} );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
