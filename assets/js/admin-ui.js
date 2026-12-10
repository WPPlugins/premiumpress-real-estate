/**
 * PremiumPress Directory admin screens: the phone drawer, dark mode, the top-bar
 * search, bulk selection on the Listings table, and the setup banner's close
 * button. Dark mode and the hidden banner are remembered in this browser only.
 */
( function () {
	'use strict';

	var cfg = window.ppdAdminUI || { index: [], noMatch: '', dark: '', light: '' };
	var store = {
		get: function ( k ) {
			try {
				return window.localStorage.getItem( k );
			} catch ( e ) {
				return null;
			}
		},
		set: function ( k, v ) {
			try {
				window.localStorage.setItem( k, v );
			} catch ( e ) {}
		},
	};

	function each( sel, fn, root ) {
		Array.prototype.forEach.call( ( root || document ).querySelectorAll( sel ), fn );
	}

	/* Drawer (tablet and phone) */
	var shell = document.querySelector( '[data-ppd-shell]' );
	if ( shell ) {
		each( '[data-ppd-drawer-open]', function ( b ) {
			b.addEventListener( 'click', function () {
				shell.classList.add( 'is-drawer-open' );
				var first = shell.querySelector( '.ppd-a-link' );
				if ( first ) {
					first.focus();
				}
			} );
		} );
		each( '[data-ppd-drawer-close]', function ( b ) {
			b.addEventListener( 'click', function () {
				shell.classList.remove( 'is-drawer-open' );
			} );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && shell.classList.contains( 'is-drawer-open' ) ) {
				shell.classList.remove( 'is-drawer-open' );
			}
		} );
	}

	/* Dark mode */
	var root = document.documentElement;
	each( '[data-ppd-dark]', function ( b ) {
		var sync = function () {
			var on = root.classList.contains( 'ppd-a-dark' );
			b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			b.setAttribute( 'title', on ? cfg.light : cfg.dark );
			b.setAttribute( 'aria-label', on ? cfg.light : cfg.dark );
		};
		sync();
		b.addEventListener( 'click', function () {
			root.classList.toggle( 'ppd-a-dark' );
			store.set( 'ppdAdminDark', root.classList.contains( 'ppd-a-dark' ) ? '1' : '0' );
			sync();
		} );
	} );

	/* Top-bar search over our screens and settings */
	each( '[data-ppd-search]', function ( wrap ) {
		var input = wrap.querySelector( 'input' );
		var list = wrap.querySelector( '.ppd-a-search-res' );
		var active = -1;
		var norm = function ( s ) {
			return String( s || '' ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
		};
		var close = function () {
			list.hidden = true;
			active = -1;
		};
		var draw = function () {
			var q = norm( input.value.trim() );
			list.textContent = '';
			active = -1;
			if ( ! q ) {
				close();
				return;
			}
			var seen = {};
			var hits = cfg.index.filter( function ( it ) {
				var ok = norm( it.t ).indexOf( q ) !== -1 || norm( it.d ).indexOf( q ) !== -1;
				var key = it.t + '|' + it.u;
				if ( ok && ! seen[ key ] ) {
					seen[ key ] = true;
					return true;
				}
				return false;
			} ).slice( 0, 8 );
			if ( ! hits.length ) {
				var none = document.createElement( 'div' );
				none.className = 'ppd-a-search-none';
				none.textContent = cfg.noMatch;
				list.appendChild( none );
			}
			hits.forEach( function ( it ) {
				var a = document.createElement( 'a' );
				a.href = it.u;
				a.setAttribute( 'role', 'option' );
				var t = document.createElement( 'strong' );
				t.textContent = it.t;
				var d = document.createElement( 'span' );
				d.textContent = it.d;
				a.appendChild( t );
				a.appendChild( d );
				list.appendChild( a );
			} );
			list.hidden = false;
		};
		var move = function ( step ) {
			var items = list.querySelectorAll( 'a' );
			if ( ! items.length ) {
				return;
			}
			active = ( active + step + items.length ) % items.length;
			each( 'a', function ( a, i ) {
				a.classList.toggle( 'is-on', i === active );
			}, list );
		};
		input.addEventListener( 'input', draw );
		input.addEventListener( 'focus', draw );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				move( 1 );
			} else if ( 'ArrowUp' === e.key ) {
				e.preventDefault();
				move( -1 );
			} else if ( 'Enter' === e.key ) {
				var items = list.querySelectorAll( 'a' );
				var go = items[ active >= 0 ? active : 0 ];
				if ( go ) {
					e.preventDefault();
					window.location.href = go.href;
				}
			} else if ( 'Escape' === e.key ) {
				close();
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! wrap.contains( e.target ) ) {
				close();
			}
		} );
	} );

	/* Listings: select rows, show the bulk bar */
	each( '[data-ppd-bulk]', function ( form ) {
		var bar = form.querySelector( '[data-ppd-bulkbar]' );
		var count = form.querySelector( '[data-ppd-bulkcount]' );
		var all = form.querySelector( '[data-ppd-checkall]' );
		var boxes = function () {
			return form.querySelectorAll( 'input[name="ids[]"]' );
		};
		var sync = function () {
			var n = 0;
			each( 'input[name="ids[]"]', function ( b ) {
				n += b.checked ? 1 : 0;
			}, form );
			bar.hidden = 0 === n;
			count.textContent = n + ' ×';
			if ( all ) {
				all.checked = n > 0 && n === boxes().length;
				all.indeterminate = n > 0 && n < boxes().length;
			}
		};
		if ( all ) {
			all.addEventListener( 'change', function () {
				each( 'input[name="ids[]"]', function ( b ) {
					b.checked = all.checked;
				}, form );
				sync();
			} );
		}
		form.addEventListener( 'change', function ( e ) {
			if ( e.target && 'ids[]' === e.target.name ) {
				sync();
			}
		} );
		form.addEventListener( 'submit', function ( e ) {
			var sel = form.querySelector( 'select[name="do"]' );
			if ( ! sel || ! sel.value ) {
				e.preventDefault();
			}
		} );
	} );

	/* Close an open "…" menu when clicking elsewhere */
	document.addEventListener( 'click', function ( e ) {
		each( '.ppd-a-menu[open]', function ( d ) {
			if ( ! d.contains( e.target ) ) {
				d.removeAttribute( 'open' );
			}
		} );
	} );

	/* Ask before deleting */
	each( '[data-ppd-confirm]', function ( a ) {
		a.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( a.getAttribute( 'data-ppd-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	// Finish screen: copy the "add your listing" link.
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '[data-ppd-copy]' ) : null;
		if ( ! btn ) {
			return;
		}
		var src = btn.parentNode.querySelector( '[data-ppd-copy-src]' );
		if ( ! src ) {
			return;
		}
		src.select();
		var done = function () {
			var was = btn.textContent;
			btn.textContent = btn.getAttribute( 'data-done' );
			setTimeout( function () {
				btn.textContent = was;
			}, 2000 );
		};
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( src.value ).then( done, function () {} );
		} else {
			document.execCommand( 'copy' );
			done();
		}
	} );

	// Ready-made designs: a theme design opens the "comes with the theme" message.
	( function () {
		var dlg = document.querySelector( '[data-ppd-pro-dialog]' );
		if ( ! dlg || ! dlg.showModal ) {
			return;
		}
		document.addEventListener( 'click', function ( e ) {
			var card = e.target.closest ? e.target.closest( '[data-ppd-pro]' ) : null;
			if ( card ) {
				dlg.querySelector( '[data-ppd-pro-title]' ).textContent = card.getAttribute( 'data-ppd-pro' );
				dlg.querySelector( '[data-ppd-pro-pic]' ).src = card.getAttribute( 'data-pic' );
				dlg.showModal();
				return;
			}
			if ( e.target.closest && ( e.target.closest( '[data-ppd-pro-close]' ) || e.target === dlg ) ) {
				dlg.close();
			}
		} );
	} )();

	// Site name & logo: pick an image from the Media Library.
	each( '[data-ppd-media]', function ( box ) {
		var id = box.querySelector( '[data-ppd-media-id]' );
		var img = box.querySelector( '[data-ppd-media-img]' );
		var pic = img.parentNode;
		var frame;
		box.querySelector( '[data-ppd-media-pick]' ).addEventListener( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			if ( ! frame ) {
				frame = wp.media( { title: box.getAttribute( 'data-title' ), library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					id.value = a.id;
					img.src = ( a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
					pic.classList.remove( 'is-empty' );
				} );
			}
			frame.open();
		} );
		box.querySelector( '[data-ppd-media-clear]' ).addEventListener( 'click', function () {
			id.value = '0';
			img.removeAttribute( 'src' );
			pic.classList.add( 'is-empty' );
		} );
	} );

	// Brand page: colour boxes, logo type, size and the live preview.
	each( '[data-ppd-brand]', function ( form ) {
		var pv = form.querySelector( '[data-ppd-preview]' );
		var val = function ( k ) {
			var hex = form.querySelector( '[data-ppd-hex="' + k + '"]' );
			return hex && /^#[0-9a-f]{6}$/i.test( hex.value ) ? hex.value : ( hex ? hex.getAttribute( 'data-default' ) : '' );
		};
		var font = function ( k ) {
			var sel = form.querySelector( '[data-ppd-live="' + k + '"]' );
			var opt = sel && sel.options[ sel.selectedIndex ];
			return opt ? opt.getAttribute( 'data-stack' ) : '';
		};
		var mode = function () {
			var r = form.querySelector( '[data-ppd-logomode]:checked' );
			return r ? r.value : 'text';
		};
		var paint = function () {
			var m = mode();
			form.querySelectorAll( '[data-ppd-show]' ).forEach( function ( el ) {
				el.hidden = el.getAttribute( 'data-ppd-show' ).split( ' ' ).indexOf( m ) < 0;
			} );
			pv.style.setProperty( '--bp-primary', val( 'primary' ) );
			pv.style.setProperty( '--bp-secondary', val( 'secondary' ) );
			pv.style.setProperty( '--bp-bg', val( 'background' ) );
			pv.style.setProperty( '--bp-card', val( 'cards' ) );
			pv.style.setProperty( '--bp-head', font( 'head_font' ) || 'inherit' );
			pv.style.setProperty( '--bp-body', font( 'body_font' ) || 'inherit' );
			[ 'primary', 'secondary', 'background', 'cards' ].forEach( function ( k ) {
				var t = pv.querySelector( '[data-ppd-tok="' + k + '"]' );
				var tv = pv.querySelector( '[data-ppd-tokv="' + k + '"]' );
				if ( t ) { t.style.background = val( k ); tv.textContent = val( k ); }
			} );
			var name = form.querySelector( '[data-ppd-live="name"]' );
			pv.querySelector( '[data-ppd-pv-name]' ).textContent = name ? name.value : '';
			var logo = pv.querySelector( '[data-ppd-pv-logo]' );
			var pick = form.querySelector( '[data-ppd-live="logo"]' );
			var src = pick ? pick.parentNode.querySelector( '[data-ppd-media-img]' ).getAttribute( 'src' ) : '';
			var hasImg = !! src && pick.value !== '0' && pick.value !== '';
			logo.hidden = ! hasImg || m === 'text';
			if ( hasImg && logo.getAttribute( 'src' ) !== src ) {
				logo.setAttribute( 'src', src );
			}
			pv.querySelector( '[data-ppd-pv-name]' ).hidden = m === 'image' && hasImg;
			var size = form.querySelector( '[data-ppd-live="size"]' );
			logo.style.height = Math.round( 32 * size.value / 100 ) + 'px';
			form.querySelector( '[data-ppd-size-out]' ).textContent = size.value + '%';
		};
		form.querySelectorAll( '[data-ppd-swatch]' ).forEach( function ( sw ) {
			sw.addEventListener( 'input', function () {
				form.querySelector( '[data-ppd-hex="' + sw.getAttribute( 'data-ppd-swatch' ) + '"]' ).value = sw.value;
				paint();
			} );
		} );
		form.querySelectorAll( '[data-ppd-hex]' ).forEach( function ( hex ) {
			hex.addEventListener( 'input', function () {
				if ( /^#[0-9a-f]{6}$/i.test( hex.value ) ) {
					form.querySelector( '[data-ppd-swatch="' + hex.getAttribute( 'data-ppd-hex' ) + '"]' ).value = hex.value;
				}
				paint();
			} );
		} );
		form.addEventListener( 'input', paint );
		form.addEventListener( 'change', paint );
		form.addEventListener( 'click', function () { setTimeout( paint, 0 ); } );
		// The media picker fills the hidden id after a choice; repaint then too.
		form.querySelectorAll( '.ppd-brand-main [data-ppd-media-img]' ).forEach( function ( im ) {
			new MutationObserver( paint ).observe( im, { attributes: true, attributeFilter: [ 'src' ] } );
		} );
		paint();
	} );

	// A button that asks before it submits its form (e.g. removing sample listings).
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-ppd-confirm-submit]' ) : null;
		if ( b && ! window.confirm( b.getAttribute( 'data-ppd-confirm-submit' ) ) ) {
			e.preventDefault();
		}
	} );
} )();
