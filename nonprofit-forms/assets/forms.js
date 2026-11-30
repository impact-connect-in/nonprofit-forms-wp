( function () {
	'use strict';

	// Show or hide fields that depend on another answer. The server applies the same rules.
	function value( form, name ) {
		var els = form.querySelectorAll( '[name="' + name + '"], [name="' + name + '[]"]' );
		var out = [];
		Array.prototype.forEach.call( els, function ( el ) {
			if ( 'checkbox' === el.type || 'radio' === el.type ) {
				if ( el.checked ) {
					out.push( el.value );
				}
			} else {
				out.push( el.value );
			}
		} );
		return out;
	}

	function refresh( form ) {
		var items = form.querySelectorAll( '[data-npfrm-if]' );
		Array.prototype.forEach.call( items, function ( item ) {
			var have = value( form, item.getAttribute( 'data-npfrm-if' ) );
			var match = have.indexOf( item.getAttribute( 'data-npfrm-val' ) ) !== -1;
			var show = 'equals' === item.getAttribute( 'data-npfrm-op' ) ? match : ! match;
			// A field controlled by a hidden field stays hidden.
			var ctrl = form.querySelector( '[name="' + item.getAttribute( 'data-npfrm-if' ) + '"], [name="' + item.getAttribute( 'data-npfrm-if' ) + '[]"]' );
			var wrap = ctrl ? ctrl.closest( '.npfrm-field' ) : null;
			if ( wrap && wrap.hidden ) {
				show = false;
			}
			item.hidden = ! show;
			Array.prototype.forEach.call( item.querySelectorAll( 'input, select, textarea' ), function ( el ) {
				el.disabled = ! show;
			} );
		} );
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '.npfrm-form' ), function ( form ) {
			form.addEventListener( 'input', function () { refresh( form ); } );
			form.addEventListener( 'change', function () { refresh( form ); } );
			// Run twice so chained rules settle.
			refresh( form );
			refresh( form );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );

( function () {
	'use strict';

	// India address cascade: State > District > Town > PIN from the bundled India Post directory.
	var dataPromise = null;

	function loadData( url ) {
		if ( ! dataPromise ) {
			dataPromise = fetch( url ).then( function ( r ) { return r.json(); } );
		}
		return dataPromise;
	}

	function fill( select, items, keep ) {
		var cur = keep ? select.value : '';
		select.length = 1;
		items.forEach( function ( v ) {
			var o = document.createElement( 'option' );
			o.value = v;
			o.textContent = v;
			select.appendChild( o );
		} );
		if ( cur ) { select.value = cur; }
	}

	function update( box ) {
		var s = box.querySelector( '.npfrm-addrin-state' ).value;
		var d = box.querySelector( '.npfrm-addrin-district' ).value;
		var t = box.querySelector( '.npfrm-addrin-town' ).value;
		var p = box.querySelector( '.npfrm-addrin-pin' ).value;
		box.querySelector( 'input[type="hidden"]' ).value = ( s && d && t && p ) ? s + ' | ' + d + ' | ' + t + ' | ' + p : '';
	}

	function initBox( box ) {
		var stateEl = box.querySelector( '.npfrm-addrin-state' );
		var distEl = box.querySelector( '.npfrm-addrin-district' );
		var filterEl = box.querySelector( '.npfrm-addrin-filter' );
		var townEl = box.querySelector( '.npfrm-addrin-town' );
		var pinEl = box.querySelector( '.npfrm-addrin-pin' );
		var data;

		loadData( box.getAttribute( 'data-json' ) ).then( function ( json ) {
			data = json;
			fill( stateEl, Object.keys( data ) );
			stateEl.disabled = false;
			var pre = ( box.getAttribute( 'data-value' ) || '' ).split( ' | ' );
			if ( 4 === pre.length && data[ pre[0] ] ) {
				stateEl.value = pre[0];
				onState();
				distEl.value = pre[1];
				onDistrict();
				townEl.value = pre[2];
				onTown();
				pinEl.value = pre[3];
				update( box );
			}
		} ).catch( function () {
			stateEl.options[0].textContent = 'Address list failed to load';
		} );

		function onState() {
			var s = stateEl.value;
			fill( distEl, s ? Object.keys( data[ s ] ) : [] );
			distEl.disabled = ! s;
			fill( townEl, [] );
			townEl.disabled = true;
			filterEl.value = '';
			filterEl.disabled = true;
			fill( pinEl, [] );
			pinEl.disabled = true;
			update( box );
		}

		function onDistrict() {
			var s = stateEl.value, d = distEl.value;
			var towns = ( s && d ) ? data[ s ][ d ].map( function ( r ) { return r[0]; } ) : [];
			fill( townEl, towns );
			townEl.disabled = ! towns.length;
			filterEl.disabled = ! towns.length;
			fill( pinEl, [] );
			pinEl.disabled = true;
			update( box );
		}

		function onTown() {
			var s = stateEl.value, d = distEl.value, t = townEl.value;
			var pins = [];
			if ( s && d && t ) {
				data[ s ][ d ].forEach( function ( r ) {
					if ( r[0] === t ) { pins = r[1]; }
				} );
			}
			fill( pinEl, pins );
			pinEl.disabled = ! pins.length;
			if ( 1 === pins.length ) { pinEl.value = pins[0]; }
			update( box );
		}

		stateEl.addEventListener( 'change', onState );
		distEl.addEventListener( 'change', onDistrict );
		townEl.addEventListener( 'change', onTown );
		pinEl.addEventListener( 'change', function () { update( box ); } );
		filterEl.addEventListener( 'input', function () {
			var q = filterEl.value.toLowerCase();
			var s = stateEl.value, d = distEl.value;
			if ( ! s || ! d ) { return; }
			var towns = data[ s ][ d ].map( function ( r ) { return r[0]; } ).filter( function ( t ) {
				return ! q || t.toLowerCase().indexOf( q ) !== -1;
			} );
			fill( townEl, towns.slice( 0, 500 ) );
		} );
	}

	function init() {
		document.querySelectorAll( '.npfrm-addrin' ).forEach( initBox );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
