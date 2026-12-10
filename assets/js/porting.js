/**
 * Import / Export screen: run "Fetch the photos" and "Copy from …" batch after
 * batch until nothing is left, showing progress. Without JavaScript each press of
 * the button runs one batch and reloads the page.
 */
( function () {
	'use strict';

	var cfg = window.pprealestatePorting || {};
	var labels = cfg.labels || {};

	function run( btn ) {
		var status = btn.parentNode.querySelector( '.ppd-run-status' );
		var say = function ( text ) {
			if ( status ) {
				status.textContent = text;
			}
		};
		btn.disabled = true;
		say( labels.working || '' );

		function step() {
			var body = new FormData();
			body.append( 'action', btn.getAttribute( 'data-ppd-run' ) );
			body.append( '_ajax_nonce', btn.getAttribute( 'data-nonce' ) );
			if ( btn.getAttribute( 'data-source' ) ) {
				body.append( 'source', btn.getAttribute( 'data-source' ) );
			}
			fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( ! res || ! res.success ) {
						throw new Error( 'failed' );
					}
					var left = parseInt( res.data.left, 10 ) || 0;
					var moved = ( parseInt( res.data.copied, 10 ) || 0 ) + ( parseInt( res.data.fetched, 10 ) || 0 ) + ( parseInt( res.data.failed, 10 ) || 0 );
					if ( left > 0 && res.data.busy ) {
						// Another tab is working on it: check again shortly.
						say( ( labels.left || '%d' ).replace( '%d', left ) );
						window.setTimeout( step, 3000 );
					} else if ( left > 0 && moved > 0 ) {
						say( ( labels.left || '%d' ).replace( '%d', left ) );
						step();
					} else if ( left > 0 ) {
						// Nothing moved this round: stop rather than loop, and show what's left.
						say( labels.stuck || '' );
						window.setTimeout( function () {
							window.location.reload();
						}, 2500 );
					} else {
						say( labels.done || '' );
						window.location.reload();
					}
				} )
				.catch( function () {
					btn.disabled = false;
					say( labels.failed || '' );
				} );
		}
		step();
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '[data-ppd-run]' ) : null;
		if ( ! btn || typeof window.fetch !== 'function' ) {
			return;
		}
		e.preventDefault();
		run( btn );
	} );
} )();
