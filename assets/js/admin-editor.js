/**
 * The step-by-step listing editor: steps, photos (WordPress Media Library),
 * completeness ring and checklist, review states, tags, fields for the chosen
 * categories, and a warning before leaving with unsaved changes.
 */
( function ( $ ) {
	'use strict';
	var cfg = window.ppdEditor || {};
	var form = document.querySelector( '[data-ppd-editor]' );
	if ( ! form ) {
		return;
	}
	form.classList.add( 'is-js' );
	var dirty = false;

	function q( s, r ) {
		return ( r || form ).querySelector( s );
	}
	function qa( s, r ) {
		return Array.prototype.slice.call( ( r || form ).querySelectorAll( s ) );
	}

	/* ---------- Steps ---------- */
	var stepIn = q( '[data-ppd-stepin]' );
	var order = qa( '.ppd-ed-step' ).map( function ( b ) {
		return parseInt( b.getAttribute( 'data-ppd-goto' ), 10 );
	} );
	function go( n, scroll ) {
		if ( order.indexOf( n ) === -1 ) {
			n = order[ 0 ];
		}
		form.setAttribute( 'data-step', String( n ) );
		stepIn.value = String( n );
		qa( '[data-ppd-panel]' ).forEach( function ( el ) {
			el.hidden = parseInt( el.getAttribute( 'data-ppd-panel' ), 10 ) !== n;
		} );
		var at = order.indexOf( n );
		qa( '.ppd-ed-step' ).forEach( function ( b, i ) {
			b.classList.toggle( 'is-active', i === at );
			b.classList.toggle( 'is-done', i < at );
			b.setAttribute( 'aria-current', i === at ? 'step' : 'false' );
			var sub = b.querySelector( 'small' );
			sub.textContent = i === at ? cfg.progress || '' : sub.getAttribute( 'data-ppd-sub' );
		} );
		// The map and the text editor were drawn while hidden.
		window.dispatchEvent( new Event( 'resize' ) );
		if ( scroll ) {
			var top = q( '.ppd-ed-steps' ).getBoundingClientRect().top + window.pageYOffset - 60;
			window.scrollTo( { top: Math.max( 0, top ), behavior: 'smooth' } );
		}
		update();
	}
	form.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-ppd-goto]' );
		if ( b && form.contains( b ) ) {
			e.preventDefault();
			go( parseInt( b.getAttribute( 'data-ppd-goto' ), 10 ), true );
		}
	} );

	/* ---------- Photos ---------- */
	var idsIn = q( '[data-ppd-images]' );
	var grid = q( '[data-ppd-photos]' );
	var countEl = q( '[data-ppd-photocount]' );
	var srcs = {};
	qa( '.ppd-ed-photo', grid ).forEach( function ( f ) {
		var img = f.querySelector( 'img' );
		srcs[ f.getAttribute( 'data-id' ) ] = img ? img.src : '';
	} );
	function ids() {
		return idsIn.value ? idsIn.value.split( ',' ).filter( Boolean ) : [];
	}
	function setIds( list ) {
		idsIn.value = list.join( ',' );
		drawPhotos();
		dirty = true;
		update();
	}
	function btn( cls, label, glyph, fn ) {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'ppd-ed-photobtn ' + cls;
		b.setAttribute( 'aria-label', label );
		b.title = label;
		b.textContent = glyph;
		b.addEventListener( 'click', fn );
		return b;
	}
	function drawPhotos() {
		var list = ids();
		grid.textContent = '';
		list.forEach( function ( id, i ) {
			var fig = document.createElement( 'figure' );
			fig.className = 'ppd-ed-photo';
			var img = document.createElement( 'img' );
			img.src = srcs[ id ] || '';
			img.alt = '';
			fig.appendChild( img );
			if ( 0 === i ) {
				var tag = document.createElement( 'span' );
				tag.className = 'ppd-ed-main';
				tag.textContent = cfg.main || '';
				fig.appendChild( tag );
			}
			var bar = document.createElement( 'div' );
			bar.className = 'ppd-ed-photobar';
			if ( i > 0 ) {
				bar.appendChild( btn( '', cfg.left || '', '←', function () {
					var l = ids();
					l.splice( i - 1, 0, l.splice( i, 1 )[ 0 ] );
					setIds( l );
				} ) );
			}
			if ( i < list.length - 1 ) {
				bar.appendChild( btn( '', cfg.right || '', '→', function () {
					var l = ids();
					l.splice( i + 1, 0, l.splice( i, 1 )[ 0 ] );
					setIds( l );
				} ) );
			}
			bar.appendChild( btn( 'is-danger', cfg.remove || '', '×', function () {
				var l = ids();
				l.splice( i, 1 );
				setIds( l );
			} ) );
			fig.appendChild( bar );
			grid.appendChild( fig );
		} );
		if ( countEl ) {
			countEl.textContent = list.length ? ( 1 === list.length ? cfg.onePhoto : String( cfg.nPhotos || '%d' ).replace( '%d', list.length ) ) : '';
			countEl.hidden = ! list.length;
		}
	}
	var frame = null;
	var add = q( '[data-ppd-addphotos]' );
	if ( add && window.wp && wp.media ) {
		add.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = wp.media( {
					title: cfg.pick || '',
					button: { text: cfg.use || '' },
					library: { type: 'image' },
					multiple: 'add',
				} );
				frame.on( 'select', function () {
					var list = ids();
					frame.state().get( 'selection' ).each( function ( att ) {
						var a = att.toJSON();
						var id = String( a.id );
						var s = a.sizes || {};
						srcs[ id ] = ( s.medium || s.thumbnail || s.full || {} ).url || a.url;
						if ( list.indexOf( id ) === -1 && list.length < ( cfg.max || 30 ) ) {
							list.push( id );
						}
					} );
					setIds( list );
				} );
			}
			frame.open();
		} );
	}
	drawPhotos();

	/* ---------- Tags ---------- */
	var tagsBox = q( '[data-ppd-tags]' );
	if ( tagsBox ) {
		var tagsVal = q( '[data-ppd-tagsval]', tagsBox );
		var tagIn = q( '[data-ppd-tagin]', tagsBox );
		var wrap = document.createElement( 'div' );
		wrap.className = 'ppd-ed-taglist';
		tagsBox.insertBefore( wrap, tagIn );
		var tags = function () {
			return tagsVal.value ? tagsVal.value.split( ',' ).map( function ( t ) {
				return t.trim();
			} ).filter( Boolean ) : [];
		};
		var drawTags = function () {
			wrap.textContent = '';
			tags().forEach( function ( t, i ) {
				var chip = document.createElement( 'span' );
				chip.className = 'ppd-ed-tag';
				chip.textContent = t;
				var x = document.createElement( 'button' );
				x.type = 'button';
				x.setAttribute( 'aria-label', '× ' + t );
				x.textContent = '×';
				x.addEventListener( 'click', function () {
					var l = tags();
					l.splice( i, 1 );
					tagsVal.value = l.join( ',' );
					dirty = true;
					drawTags();
				} );
				chip.appendChild( x );
				wrap.appendChild( chip );
			} );
		};
		var addTag = function () {
			var v = tagIn.value.replace( /,/g, ' ' ).trim();
			if ( v ) {
				var l = tags();
				if ( l.indexOf( v ) === -1 && l.length < 20 ) {
					l.push( v );
				}
				tagsVal.value = l.join( ',' );
				tagIn.value = '';
				dirty = true;
				drawTags();
			}
		};
		tagIn.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key || ',' === e.key ) {
				e.preventDefault();
				addTag();
			}
		} );
		tagIn.addEventListener( 'blur', addTag );
		drawTags();
	}

	/* ---------- Fields for the chosen categories ---------- */
	function scopeFields() {
		var picked = qa( '[data-ppd-cat]:checked' ).map( function ( c ) {
			return c.value;
		} );
		qa( '[data-ppd-cats]' ).forEach( function ( el ) {
			var want = el.getAttribute( 'data-ppd-cats' );
			var list = want ? want.split( ',' ) : [];
			el.hidden = !! list.length && !! picked.length && ! list.some( function ( c ) {
				return picked.indexOf( c ) !== -1;
			} );
		} );
	}

	/* ---------- Completeness and review ---------- */
	function filled( sel ) {
		return qa( sel ).some( function ( el ) {
			return ( el.type === 'checkbox' || el.type === 'radio' ) ? el.checked : String( el.value || '' ).trim() !== '';
		} );
	}
	function contentText() {
		var ed = window.tinymce && window.tinymce.get( 'ppd_content' );
		var html = ed && ! ed.isHidden() ? ed.getContent() : ( q( '#ppd_content' ) || {} ).value || '';
		return String( html ).replace( /<[^>]*>/g, '' ).trim();
	}
	function update() {
		var title = String( ( q( '#ppd-ed-title' ) || {} ).value || '' ).trim() !== '';
		var text = contentText() !== '';
		var photo = ids().length > 0;
		var cat = filled( '[data-ppd-cat]' );
		var pin = filled( '#ppd-lat' ) && filled( '#ppd-lng' );
		var addr = filled( '[data-ppd-check="addr"]' );
		var contact = filled( '[data-ppd-check="contact"]' );
		var checks = { basics: title && text, photo: photo, details: cat, location: pin, contact: contact };
		var rows = qa( '[data-ppd-checkrow]' );
		var done = 0;
		rows.forEach( function ( li ) {
			var ok = !! checks[ li.getAttribute( 'data-ppd-checkrow' ) ];
			li.classList.toggle( 'is-done', ok );
			done += ok ? 1 : 0;
		} );
		var pct = rows.length ? Math.round( done / rows.length * 100 ) : 0;
		var ring = q( '[data-ppd-ring]' );
		if ( ring ) {
			ring.setAttribute( 'stroke-dasharray', pct + ' 100' );
		}
		var pctEl = q( '[data-ppd-pct]' );
		if ( pctEl ) {
			pctEl.textContent = pct + '%';
		}
		var states = {
			1: title && text ? 'done' : ( title || text ? 'warn' : 'none' ),
			2: photo ? 'done' : 'none',
			3: cat ? 'done' : 'warn',
			4: pin ? 'done' : ( addr ? 'warn' : 'none' ),
			5: contact ? 'done' : 'none',
		};
		var words = { done: cfg.complete, warn: cfg.attention, none: cfg.nothing };
		qa( '[data-ppd-review]' ).forEach( function ( li ) {
			var st = states[ li.getAttribute( 'data-ppd-review' ) ] || 'none';
			li.className = 'is-' + st;
			li.querySelector( '.ppd-ed-state' ).textContent = words[ st ] || '';
		} );
		scopeFields();
	}

	form.addEventListener( 'input', function () {
		dirty = true;
		update();
	} );
	form.addEventListener( 'change', function () {
		dirty = true;
		update();
	} );
	$( document ).on( 'tinymce-editor-init', function ( e, ed ) {
		if ( ed && 'ppd_content' === ed.id ) {
			ed.on( 'keyup change', function () {
				dirty = true;
				update();
			} );
			update();
		}
	} );
	form.addEventListener( 'submit', function () {
		dirty = false;
		if ( window.tinymce && window.tinymce.triggerSave ) {
			window.tinymce.triggerSave();
		}
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = cfg.leave || '';
			return cfg.leave || '';
		}
	} );
	var trash = document.querySelector( '[data-ppd-trash]' );
	if ( trash ) {
		trash.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( cfg.trash || '' ) ) {
				e.preventDefault();
			} else {
				dirty = false;
			}
		} );
	}

	go( parseInt( form.getAttribute( 'data-step' ), 10 ) || 1, false );
}( window.jQuery ) );
