/**
 * Custom Fields screen: add, remove, reorder (buttons or drag) and edit field
 * cards. Everything is saved in one form post.
 */
( function () {
	'use strict';
	var cfg = window.ppdFields || {};
	var list = document.querySelector( '[data-ppd-fieldlist]' );
	var tpl = document.querySelector( '[data-ppd-fieldtpl]' );
	var empty = document.querySelector( '[data-ppd-fieldsempty]' );
	if ( ! list ) {
		return;
	}
	var OPTS = [ 'select', 'radio', 'checkbox' ];

	function slug( s ) {
		return String( s || '' ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' ).slice( 0, 60 );
	}
	function syncEmpty() {
		if ( empty ) {
			empty.hidden = list.querySelectorAll( '[data-ppd-field]' ).length > 0;
		}
	}
	function wire( card ) {
		var label = card.querySelector( '[data-ppd-labelin]' );
		var key = card.querySelector( '[data-ppd-keyin]' );
		var type = card.querySelector( '[data-ppd-typein]' );
		var show = card.querySelector( '[data-ppd-label]' );
		var keyShow = card.querySelector( '[data-ppd-keyshow]' );
		var opts = card.querySelector( '[data-ppd-opts]' );
		var autoKey = key && '' === key.value;
		if ( label ) {
			label.addEventListener( 'input', function () {
				show.textContent = label.value || cfg.newLabel || '';
				if ( autoKey && key ) {
					key.value = slug( label.value );
					keyShow.textContent = key.value;
				}
			} );
		}
		if ( key ) {
			key.addEventListener( 'input', function () {
				autoKey = false;
				keyShow.textContent = key.value;
			} );
		}
		if ( type && opts ) {
			type.addEventListener( 'change', function () {
				opts.hidden = OPTS.indexOf( type.value ) === -1;
			} );
		}
		// Buttons inside the card's header must not open or close it.
		card.querySelectorAll( '.ppd-cf-btn' ).forEach( function ( b ) {
			b.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				if ( b.hasAttribute( 'data-ppd-remove' ) ) {
					if ( window.confirm( cfg.confirm || '' ) ) {
						card.remove();
						syncEmpty();
					}
					return;
				}
				var step = parseInt( b.getAttribute( 'data-ppd-move' ), 10 );
				if ( step < 0 && card.previousElementSibling ) {
					list.insertBefore( card, card.previousElementSibling );
				} else if ( step > 0 && card.nextElementSibling ) {
					list.insertBefore( card.nextElementSibling, card );
				}
				b.focus();
			} );
		} );
		// Drag by the grip.
		var grip = card.querySelector( '[data-ppd-grip]' );
		if ( grip ) {
			grip.addEventListener( 'dragstart', function ( e ) {
				card.classList.add( 'is-dragging' );
				e.dataTransfer.effectAllowed = 'move';
				try {
					e.dataTransfer.setData( 'text/plain', '' );
				} catch ( err ) {}
			} );
			grip.addEventListener( 'dragend', function () {
				card.classList.remove( 'is-dragging' );
			} );
		}
	}

	list.addEventListener( 'dragover', function ( e ) {
		var dragging = list.querySelector( '.is-dragging' );
		if ( ! dragging ) {
			return;
		}
		e.preventDefault();
		var after = null;
		list.querySelectorAll( '[data-ppd-field]:not(.is-dragging)' ).forEach( function ( c ) {
			var r = c.getBoundingClientRect();
			if ( null === after && e.clientY < r.top + r.height / 2 ) {
				after = c;
			}
		} );
		list.insertBefore( dragging, after );
	} );

	list.querySelectorAll( '[data-ppd-field]' ).forEach( wire );

	var add = document.querySelector( '[data-ppd-addfield]' );
	if ( add && tpl ) {
		add.addEventListener( 'click', function () {
			var uid = 'n' + Date.now().toString( 36 ) + Math.floor( Math.random() * 1000 );
			var wrap = document.createElement( 'div' );
			wrap.innerHTML = tpl.innerHTML.split( '__UID__' ).join( uid );
			var card = wrap.firstElementChild;
			list.appendChild( card );
			wire( card );
			syncEmpty();
			var first = card.querySelector( '[data-ppd-labelin]' );
			if ( first ) {
				first.focus();
			}
		} );
	}

	var reset = document.querySelector( '[data-ppd-resetform]' );
	if ( reset ) {
		reset.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( cfg.reset || '' ) ) {
				e.preventDefault();
			}
		} );
	}
} )();
