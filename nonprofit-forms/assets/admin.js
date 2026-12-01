( function () {
	'use strict';

	var __ = wp.i18n.__;
	var types = window.npfrmAdmin ? window.npfrmAdmin.types : [];
	var store = document.getElementById( 'npfrm-fields-json' );
	var holder = document.getElementById( 'npfrm-builder' );
	var addBtn = document.getElementById( 'npfrm-add-field' );
	if ( ! store || ! holder ) {
		return;
	}

	var fields = [];
	try {
		fields = JSON.parse( store.value ) || [];
	} catch ( e ) {
		fields = [];
	}

	function uid() {
		return 'f' + Math.random().toString( 36 ).slice( 2, 8 );
	}

	function sync() {
		store.value = JSON.stringify( fields );
	}

	function make( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function typeInfo( slug ) {
		return types.filter( function ( t ) {
			return t.slug === slug;
		} )[ 0 ] || types[ 0 ];
	}

	function move( i, dir ) {
		var j = i + dir;
		if ( j < 0 || j >= fields.length ) {
			return;
		}
		var tmp = fields[ i ];
		fields[ i ] = fields[ j ];
		fields[ j ] = tmp;
		render();
	}

	function render() {
		holder.textContent = '';
		fields.forEach( function ( f, i ) {
			var row = make( 'div', { 'class': 'npfrm-row' } );
			var head = make( 'div', { 'class': 'npfrm-row-head' } );

			var type = make( 'select', { 'aria-label': __( 'Field type', 'nonprofit-forms' ) } );
			types.forEach( function ( t ) {
				var o = make( 'option', { value: t.slug }, t.label );
				if ( t.slug === f.type ) {
					o.selected = true;
				}
				type.appendChild( o );
			} );
			type.addEventListener( 'change', function () {
				f.type = type.value;
				render();
			} );

			var label = make( 'input', { type: 'text', value: f.label || '', 'aria-label': __( 'Label', 'nonprofit-forms' ), placeholder: __( 'Label', 'nonprofit-forms' ) } );
			label.addEventListener( 'input', function () {
				f.label = label.value;
				sync();
			} );

			var req = make( 'label' );
			var cb = make( 'input', { type: 'checkbox' } );
			cb.checked = !! f.required;
			cb.addEventListener( 'change', function () {
				f.required = cb.checked;
				sync();
			} );
			req.appendChild( cb );
			req.appendChild( document.createTextNode( ' ' + __( 'Required', 'nonprofit-forms' ) ) );

			var tools = make( 'span', { 'class': 'npfrm-row-tools' } );
			[
				[ '\u2191', __( 'Move up', 'nonprofit-forms' ), function () { move( i, -1 ); } ],
				[ '\u2193', __( 'Move down', 'nonprofit-forms' ), function () { move( i, 1 ); } ],
				[ '\u00d7', __( 'Remove field', 'nonprofit-forms' ), function () {
					fields.splice( i, 1 );
					render();
				} ],
			].forEach( function ( t ) {
				var b = make( 'button', { type: 'button', 'class': 'button', 'aria-label': t[ 1 ] }, t[ 0 ] );
				b.addEventListener( 'click', t[ 2 ] );
				tools.appendChild( b );
			} );

			head.appendChild( type );
			head.appendChild( label );
			head.appendChild( req );
			head.appendChild( tools );
			row.appendChild( head );

			var info = typeInfo( f.type );
			var extra = make( 'div', { 'class': 'npfrm-row-extra' } );
			if ( info.choices ) {
				var opts = make( 'textarea', { rows: 3, 'aria-label': __( 'Choices, one per line', 'nonprofit-forms' ), placeholder: __( 'Choices, one per line', 'nonprofit-forms' ) } );
				opts.value = f.options || '';
				opts.addEventListener( 'input', function () {
					f.options = opts.value;
					sync();
				} );
				extra.appendChild( opts );
			} else if ( 'consent' !== f.type ) {
				var ph = make( 'input', { type: 'text', value: f.placeholder || '', 'aria-label': __( 'Placeholder', 'nonprofit-forms' ), placeholder: __( 'Placeholder (optional)', 'nonprofit-forms' ) } );
				ph.addEventListener( 'input', function () {
					f.placeholder = ph.value;
					sync();
				} );
				extra.appendChild( ph );
			}
			row.appendChild( extra );

			// Conditional rule: show only if an earlier field has a given answer.
			var earlier = fields.slice( 0, i ).filter( function ( o ) {
				return 'consent' !== o.type;
			} );
			if ( earlier.length ) {
				var cond = make( 'div', { 'class': 'npfrm-cond' } );
				var rule = f.show_if && f.show_if.field ? f.show_if : null;
				var on = make( 'input', { type: 'checkbox' } );
				on.checked = !! rule;
				var onLabel = make( 'label' );
				onLabel.appendChild( on );
				onLabel.appendChild( document.createTextNode( ' ' + __( 'Show only if', 'nonprofit-forms' ) + ' ' ) );
				cond.appendChild( onLabel );

				var who = make( 'select', { 'aria-label': __( 'Earlier field', 'nonprofit-forms' ) } );
				earlier.forEach( function ( o ) {
					var opt = make( 'option', { value: o.id }, o.label || o.id );
					if ( rule && rule.field === o.id ) {
						opt.selected = true;
					}
					who.appendChild( opt );
				} );
				var op = make( 'select', { 'aria-label': __( 'Condition', 'nonprofit-forms' ) } );
				[ [ 'equals', __( 'is', 'nonprofit-forms' ) ], [ 'not_equals', __( 'is not', 'nonprofit-forms' ) ] ].forEach( function ( o ) {
					var opt = make( 'option', { value: o[ 0 ] }, o[ 1 ] );
					if ( rule && rule.op === o[ 0 ] ) {
						opt.selected = true;
					}
					op.appendChild( opt );
				} );
				var val = make( 'input', { type: 'text', value: rule ? rule.value : '', 'aria-label': __( 'Answer', 'nonprofit-forms' ), placeholder: __( 'Answer, exactly as shown', 'nonprofit-forms' ) } );
				function save() {
					if ( on.checked ) {
						f.show_if = { field: who.value, op: op.value, value: val.value };
					} else {
						f.show_if = {};
					}
					who.disabled = op.disabled = val.disabled = ! on.checked;
					sync();
				}
				[ on, who, op ].forEach( function ( n ) {
					n.addEventListener( 'change', save );
				} );
				val.addEventListener( 'input', save );
				who.disabled = op.disabled = val.disabled = ! on.checked;
				cond.appendChild( who );
				cond.appendChild( op );
				cond.appendChild( val );
				row.appendChild( cond );
			}
			holder.appendChild( row );
		} );
		sync();
	}

	// Ready form templates. Each replaces the field list with a set the admin can then edit.
	var templates = {
		enquiry: [
			{ type: 'text', label: __( 'Your name', 'nonprofit-forms' ), required: true },
			{ type: 'email', label: __( 'Email', 'nonprofit-forms' ), required: true },
			{ type: 'mobile_in', label: __( 'Mobile number', 'nonprofit-forms' ), required: false },
			{ type: 'select', label: __( 'How did you hear about us?', 'nonprofit-forms' ), required: false, options: __( 'A friend', 'nonprofit-forms' ) + '\n' + __( 'Social media', 'nonprofit-forms' ) + '\n' + __( 'Newspaper', 'nonprofit-forms' ) + '\n' + __( 'Event', 'nonprofit-forms' ) + '\n' + __( 'Other', 'nonprofit-forms' ) },
			{ type: 'textarea', label: __( 'Your message', 'nonprofit-forms' ), required: true },
			{ type: 'consent', label: __( 'I agree that this organisation may use my details to reply to me.', 'nonprofit-forms' ), required: true }
		],
		volunteer: [
			{ type: 'text', label: __( 'Your name', 'nonprofit-forms' ), required: true },
			{ type: 'email', label: __( 'Email', 'nonprofit-forms' ), required: true },
			{ type: 'mobile_in', label: __( 'Mobile number', 'nonprofit-forms' ), required: true },
			{ type: 'address_in', label: __( 'Where do you live?', 'nonprofit-forms' ), required: false },
			{ type: 'checkboxes', label: __( 'I can help with', 'nonprofit-forms' ), required: false, options: __( 'Teaching', 'nonprofit-forms' ) + '\n' + __( 'Events', 'nonprofit-forms' ) + '\n' + __( 'Fundraising', 'nonprofit-forms' ) + '\n' + __( 'Social media', 'nonprofit-forms' ) + '\n' + __( 'Field work', 'nonprofit-forms' ) },
			{ type: 'checkboxes', label: __( 'Days you are usually free', 'nonprofit-forms' ), required: false, options: __( 'Weekdays', 'nonprofit-forms' ) + '\n' + __( 'Weekends', 'nonprofit-forms' ) },
			{ type: 'date', label: __( 'When can you start?', 'nonprofit-forms' ), required: false },
			{ type: 'textarea', label: __( 'Anything we should know?', 'nonprofit-forms' ), required: false },
			{ type: 'consent', label: __( 'I agree that this organisation may use my details to contact me about volunteering.', 'nonprofit-forms' ), required: true }
		],
		beneficiary: [
			{ type: 'text', label: __( 'Full name', 'nonprofit-forms' ), required: true },
			{ type: 'date', label: __( 'Date of birth', 'nonprofit-forms' ), required: false },
			{ type: 'mobile_in', label: __( 'Mobile number', 'nonprofit-forms' ), required: true },
			{ type: 'address_in', label: __( 'Address', 'nonprofit-forms' ), required: true },
			{ type: 'checkboxes', label: __( 'Support needed', 'nonprofit-forms' ), required: false, options: __( 'Education', 'nonprofit-forms' ) + '\n' + __( 'Health', 'nonprofit-forms' ) + '\n' + __( 'Food', 'nonprofit-forms' ) + '\n' + __( 'Livelihood', 'nonprofit-forms' ) + '\n' + __( 'Documents', 'nonprofit-forms' ) },
			{ type: 'textarea', label: __( 'Tell us about the situation', 'nonprofit-forms' ), required: false },
			{ type: 'consent', label: __( 'I agree that this organisation may use my details to process this request.', 'nonprofit-forms' ), required: true }
		]
	};

	Array.prototype.forEach.call( document.querySelectorAll( '[data-npfrm-template]' ), function ( btn ) {
		btn.addEventListener( 'click', function () {
			var set = templates[ btn.getAttribute( 'data-npfrm-template' ) ];
			if ( ! set ) {
				return;
			}
			if ( fields.length && ! window.confirm( __( 'Replace the current fields with this template?', 'nonprofit-forms' ) ) ) {
				return;
			}
			fields = set.map( function ( f ) {
				return {
					id: uid(),
					type: f.type,
					label: f.label,
					required: !! f.required,
					placeholder: f.placeholder || '',
					options: f.options || '',
					show_if: {}
				};
			} );
			sync();
			render();
		} );
	} );

	var guardianBtn = document.getElementById( 'npfrm-add-guardian' );
	if ( guardianBtn ) {
		guardianBtn.addEventListener( 'click', function () {
			// Under-18 block: a yes/no question, then guardian details shown only for "Yes".
			var q = uid();
			var rule = { field: q, op: 'equals', value: __( 'Yes', 'nonprofit-forms' ) };
			fields.push(
				{ id: q, type: 'radio', label: __( 'Are you under 18?', 'nonprofit-forms' ), required: true, placeholder: '', options: __( 'Yes', 'nonprofit-forms' ) + '\n' + __( 'No', 'nonprofit-forms' ) },
				{ id: uid(), type: 'text', label: __( 'Parent or guardian name', 'nonprofit-forms' ), required: true, placeholder: '', options: '', show_if: rule },
				{ id: uid(), type: 'mobile_in', label: __( 'Parent or guardian mobile', 'nonprofit-forms' ), required: true, placeholder: '', options: '', show_if: rule },
				{ id: uid(), type: 'consent', label: __( 'I am the parent or guardian and I agree to this person taking part.', 'nonprofit-forms' ), required: true, placeholder: '', options: '', show_if: rule }
			);
			render();
		} );
	}

	addBtn.addEventListener( 'click', function () {
		fields.push( { id: uid(), type: 'text', label: '', required: false, placeholder: '', options: '', show_if: {} } );
		render();
	} );

	render();
}() );
