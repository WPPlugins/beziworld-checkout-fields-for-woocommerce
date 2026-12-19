/**
 * Beziworld Checkout Fields: admin screen.
 *
 * Renders the visual field editor (sections, drag and drop ordering, field
 * settings, options, validation, conditions, fees, display) and saves the
 * configuration through the REST API. Also handles small helpers of the
 * other tabs (confirmations, copy buttons).
 */
( function () {
	'use strict';

	var i18n = window.wp.i18n;
	var apiFetch = window.wp.apiFetch;
	var D = 'beziworld-checkout-fields-for-woocommerce';

	function __( text, domain ) {
		return i18n.__( text, domain || D );
	}

	/* Helpers of the other tabs. */

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var question = form.getAttribute && form.getAttribute( 'data-bwcf-confirm' );
		if ( question && ! window.confirm( question ) ) {
			event.preventDefault();
		}
	} );

	document.querySelectorAll( '[data-copy]' ).forEach( function ( button ) {
		if ( ! navigator.clipboard ) {
			return;
		}
		button.hidden = false;
		button.addEventListener( 'click', function () {
			navigator.clipboard.writeText( button.getAttribute( 'data-copy' ) ).then( function () {
				var text = button.textContent;
				button.textContent = button.getAttribute( 'data-done' ) || text;
				window.setTimeout( function () {
					button.textContent = text;
				}, 1500 );
			} );
		} );
	} );

	var root = document.getElementById( 'bwcf-editor' );
	var cfg = window.bwcfAdmin;
	if ( ! root || ! cfg ) {
		return;
	}

	/* DOM helpers. */

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( name ) {
			var value = attrs[ name ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( name === 'text' ) {
				node.textContent = value;
			} else if ( name === 'class' ) {
				node.className = value;
			} else if ( name.indexOf( 'on' ) === 0 && typeof value === 'function' ) {
				node.addEventListener( name.substr( 2 ), value );
			} else if ( value === true ) {
				node.setAttribute( name, '' );
			} else {
				node.setAttribute( name, String( value ) );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child === null || child === undefined || child === false ) {
				return;
			}
			node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );
		return node;
	}

	var ICONS = {
		grip: '<path d="M9 5h.01M9 12h.01M9 19h.01M15 5h.01M15 12h.01M15 19h.01"/>',
		up: '<path d="m6 15 6-6 6 6"/>',
		down: '<path d="m6 9 6 6 6-6"/>',
		edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
		trash: '<path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/>',
		save: '<path d="M5 4h11l3 3v13H5z"/><path d="M8 4v5h8V4M8 20v-6h8v6"/>',
		reset: '<path d="M4 12a8 8 0 1 0 2.3-5.7M4 4v5h5"/>',
	};

	function icon( name ) {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS( ns, 'svg' );
		svg.setAttribute( 'class', 'bw-icon' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'width', '16' );
		svg.setAttribute( 'height', '16' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'fill', 'none' );
		svg.setAttribute( 'stroke', 'currentColor' );
		svg.setAttribute( 'stroke-width', '2' );
		svg.setAttribute( 'stroke-linecap', 'round' );
		svg.setAttribute( 'stroke-linejoin', 'round' );
		var holder = document.createElementNS( ns, 'g' );
		var parser = new window.DOMParser();
		var doc = parser.parseFromString( '<svg xmlns="' + ns + '">' + ( ICONS[ name ] || '' ) + '</svg>', 'image/svg+xml' );
		Array.prototype.slice.call( doc.documentElement.childNodes ).forEach( function ( child ) {
			holder.appendChild( document.importNode( child, true ) );
		} );
		svg.appendChild( holder );
		return svg;
	}

	function button( label, opts ) {
		opts = opts || {};
		var cls = 'bw-btn' + ( opts.kind ? ' bw-btn--' + opts.kind : '' ) + ( opts.small ? ' bw-btn--sm' : '' ) + ( opts.iconOnly ? ' bw-btn--icon' : '' );
		var node = el( 'button', { type: 'button', class: cls, title: opts.iconOnly ? label : null, 'aria-label': opts.iconOnly ? label : null, onclick: opts.onClick, disabled: opts.disabled } );
		if ( opts.icon ) {
			node.appendChild( icon( opts.icon ) );
		}
		if ( ! opts.iconOnly ) {
			node.appendChild( el( 'span', { text: label } ) );
		}
		return node;
	}

	var uid = 0;

	function field( label, control, hint, wide ) {
		var id = control.id || 'bwcf-c-' + ( ++uid );
		if ( ! control.id && control.tagName !== 'DIV' ) {
			control.id = id;
		}
		return el( 'div', { class: 'bw-field' + ( wide ? ' bw-field--wide' : '' ) }, [
			el( 'label', { class: 'bw-field__label', for: control.tagName === 'DIV' ? null : id, text: label } ),
			control,
			hint ? el( 'span', { class: 'bw-field__hint', text: hint } ) : null,
		] );
	}

	function input( value, onInput, attrs ) {
		var node = el( 'input', Object.assign( { type: 'text', class: 'bw-input' }, attrs || {} ) );
		node.value = value === undefined || value === null ? '' : String( value );
		node.addEventListener( 'input', function () {
			onInput( node.value );
		} );
		return node;
	}

	function textarea( value, onInput, attrs ) {
		var node = el( 'textarea', Object.assign( { class: 'bw-textarea', rows: 3 }, attrs || {} ) );
		node.value = value || '';
		node.addEventListener( 'input', function () {
			onInput( node.value );
		} );
		return node;
	}

	function select( options, value, onChange, attrs ) {
		var node = el( 'select', Object.assign( { class: 'bw-select' }, attrs || {} ) );
		var multiple = !! ( attrs && attrs.multiple );
		var values = multiple ? ( value || [] ).map( String ) : [ String( value === undefined ? '' : value ) ];
		options.forEach( function ( option ) {
			var opt = el( 'option', { value: option[ 0 ], text: option[ 1 ] } );
			opt.selected = values.indexOf( String( option[ 0 ] ) ) !== -1;
			node.appendChild( opt );
		} );
		node.addEventListener( 'change', function () {
			if ( multiple ) {
				onChange( Array.prototype.filter.call( node.options, function ( o ) {
					return o.selected;
				} ).map( function ( o ) {
					return o.value;
				} ) );
			} else {
				onChange( node.value );
			}
		} );
		return node;
	}

	function toggle( label, checked, onChange ) {
		var box = el( 'input', { type: 'checkbox' } );
		box.checked = !! checked;
		box.addEventListener( 'change', function () {
			onChange( box.checked );
		} );
		return el( 'label', { class: 'bw-switch' }, [ box, el( 'span', { class: 'bw-switch__track', 'aria-hidden': 'true' } ), el( 'span', { text: label } ) ] );
	}

	function pairs( obj ) {
		return Object.keys( obj ).map( function ( key ) {
			return [ key, obj[ key ] ];
		} );
	}

	function list( items ) {
		return items.map( function ( item ) {
			return [ item.id, item.label ];
		} );
	}

	function clone( value ) {
		return JSON.parse( JSON.stringify( value ) );
	}

	/* State. */

	var state = {
		sections: {},
		order: [],
		current: 'billing',
		selected: -1,
		panel: 'general',
		dirty: false,
		saving: false,
		messages: [],
		lookup: {},
	};

	function section() {
		return state.sections[ state.current ];
	}

	function selectedField() {
		var s = section();
		return s && state.selected >= 0 ? s.fields[ state.selected ] : null;
	}

	function load( response ) {
		state.sections = response.sections || {};
		state.order = Object.keys( state.sections );
		if ( ! state.sections[ state.current ] ) {
			state.current = state.order[ 0 ] || 'billing';
		}
		state.dirty = false;
		if ( state.selected >= ( section() ? section().fields.length : 0 ) ) {
			state.selected = -1;
		}
	}

	function markDirty() {
		state.dirty = true;
		var status = root.querySelector( '.bw-savebar__status' );
		if ( status ) {
			status.textContent = __( 'Unsaved changes', 'beziworld-checkout-fields-for-woocommerce' );
			status.classList.add( 'is-dirty' );
		}
	}

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( state.dirty ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	function sectionLabel( id ) {
		var s = state.sections[ id ];
		if ( ! s ) {
			return id;
		}
		if ( s.custom ) {
			return s.label || id;
		}
		return s.label || cfg.coreSections[ id ] || id;
	}

	function fieldLabel( f ) {
		var label = ( f.label || '' ).replace( /<[^>]*>/g, '' );
		if ( ! label && f.source ) {
			label = f.source.label;
		}
		return label || f.key;
	}

	function typeLabel( f ) {
		if ( cfg.types[ f.type ] ) {
			return cfg.types[ f.type ].label;
		}
		return f.type;
	}

	function allFields() {
		var out = [];
		state.order.forEach( function ( sid ) {
			state.sections[ sid ].fields.forEach( function ( f ) {
				out.push( { section: sid, field: f } );
			} );
		} );
		return out;
	}

	function findField( key ) {
		var found = null;
		allFields().forEach( function ( entry ) {
			if ( entry.field.key === key ) {
				found = entry.field;
			}
		} );
		return found;
	}

	function slug( text ) {
		return String( text || '' ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /ł/g, 'l' ).replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' ).substr( 0, 40 );
	}

	function uniqueKey( base ) {
		var key = base;
		var n = 2;
		while ( findField( key ) ) {
			key = base + '_' + n++;
		}
		return key;
	}

	function newField( type ) {
		var f = clone( cfg.defaults );
		var prefix = state.current === 'billing' || state.current === 'shipping' ? state.current + '_' : ( state.current === 'order' ? 'order_' : state.current + '_' );
		f.type = type;
		f.origin = 'custom';
		f.key = uniqueKey( prefix + slug( type ) );
		f.label = cfg.types[ type ] ? cfg.types[ type ].label : type;
		if ( cfg.types[ type ] && cfg.types[ type ].options ) {
			f.options = [
				{ value: 'option_1', label: __( 'Option 1', 'beziworld-checkout-fields-for-woocommerce' ), price: 0 },
				{ value: 'option_2', label: __( 'Option 2', 'beziworld-checkout-fields-for-woocommerce' ), price: 0 },
			];
		}
		if ( type === 'heading' ) {
			f.label = __( 'Additional information', 'beziworld-checkout-fields-for-woocommerce' );
		}
		if ( type === 'paragraph' ) {
			f.label = '';
			f.content = __( 'Information for the customer.', 'beziworld-checkout-fields-for-woocommerce' );
		}
		if ( type === 'consent' ) {
			f.label = __( 'I accept the terms of the service', 'beziworld-checkout-fields-for-woocommerce' );
			f.required = true;
		}
		return f;
	}

	/* Rendering. */

	function render() {
		root.innerHTML = '';
		root.appendChild( renderSectionTabs() );
		var messages = el( 'div', { class: 'bwcf-messages' } );
		state.messages.forEach( function ( m ) {
			messages.appendChild( el( 'div', { class: 'bw-notice bw-notice--' + m.type, role: m.type === 'error' ? 'alert' : 'status' }, [ el( 'div', { class: 'bw-notice__body' }, [ el( 'p', { text: m.text } ) ] ) ] ) );
		} );
		root.appendChild( messages );
		root.appendChild( el( 'div', { class: 'bwcf-columns' }, [ renderList(), renderPanel() ] ) );
		root.appendChild( renderSavebar() );
	}

	function renderSectionTabs() {
		var nav = el( 'div', { class: 'bwcf-section-tabs', role: 'tablist', 'aria-label': __( 'Checkout sections', 'beziworld-checkout-fields-for-woocommerce' ) } );
		state.order.forEach( function ( sid ) {
			var s = state.sections[ sid ];
			nav.appendChild(
				el( 'button', {
					type: 'button',
					role: 'tab',
					class: 'bwcf-section-tab' + ( s.custom ? ' is-custom' : '' ),
					'aria-selected': sid === state.current ? 'true' : 'false',
					onclick: function () {
						state.current = sid;
						state.selected = -1;
						render();
					},
				}, [ sectionLabel( sid ), el( 'span', { class: 'bwcf-count', text: String( s.fields.length ) } ) ] )
			);
		} );
		nav.appendChild( button( __( 'Add section', 'beziworld-checkout-fields-for-woocommerce' ), { icon: 'plus', small: true, kind: 'ghost', onClick: addSection } ) );
		return nav;
	}

	function addSection() {
		var base = 'section';
		var n = 1;
		while ( state.sections[ base + '_' + n ] ) {
			n++;
		}
		var id = base + '_' + n;
		state.sections[ id ] = { id: id, label: __( 'Additional section', 'beziworld-checkout-fields-for-woocommerce' ) + ' ' + n, custom: true, position: 'woocommerce_after_order_notes', show_title: true, block_location: 'order', fields: [] };
		state.order.push( id );
		state.current = id;
		state.selected = -1;
		state.panel = 'section';
		markDirty();
		render();
	}

	function badges( f ) {
		var out = [];
		out.push( el( 'span', { class: 'bw-badge', text: typeLabel( f ) } ) );
		if ( f.origin === 'core' ) {
			out.push( el( 'span', { class: 'bw-badge bw-badge--info', text: __( 'WooCommerce', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		if ( f.origin === 'external' ) {
			out.push( el( 'span', { class: 'bw-badge bw-badge--info', text: __( 'Another plugin', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		if ( f.missing ) {
			out.push( el( 'span', { class: 'bw-badge bw-badge--warn', text: __( 'Not present now', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		if ( f.required ) {
			out.push( el( 'span', { class: 'bw-badge bw-badge--warn', text: __( 'Required', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		if ( f.conditions && f.conditions.rules && f.conditions.rules.length ) {
			out.push( el( 'span', { class: 'bw-badge bw-badge--ok', text: __( 'Conditions', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		if ( hasFee( f ) ) {
			out.push( el( 'span', { class: 'bw-badge bw-badge--ok', text: __( 'Fee', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		return out;
	}

	function hasFee( f ) {
		if ( f.fee && f.fee.enabled ) {
			return true;
		}
		return ( f.options || [] ).some( function ( o ) {
			return parseFloat( o.price || 0 ) !== 0;
		} );
	}

	function move( from, to ) {
		var fields = section().fields;
		if ( to < 0 || to >= fields.length || from === to ) {
			return;
		}
		var item = fields.splice( from, 1 )[ 0 ];
		fields.splice( to, 0, item );
		if ( state.selected === from ) {
			state.selected = to;
		} else if ( state.selected > from && state.selected <= to ) {
			state.selected--;
		} else if ( state.selected < from && state.selected >= to ) {
			state.selected++;
		}
		markDirty();
	}

	var dragFrom = -1;

	function renderList() {
		var s = section();
		var card = el( 'section', { class: 'bw-card bwcf-list-card' } );
		var addType = 'text';
		var typeOptions = pairs( cfg.types ).map( function ( pair ) {
			return [ pair[ 0 ], pair[ 1 ].label ];
		} );
		var head = el( 'div', { class: 'bw-card__head' }, [
			el( 'div', {}, [
				el( 'span', { class: 'bw-eyebrow', text: s.custom ? __( 'Custom section', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Section', 'beziworld-checkout-fields-for-woocommerce' ) } ),
				el( 'h2', { class: 'bw-card__title', text: sectionLabel( state.current ) } ),
			] ),
			el( 'div', { class: 'bw-row bwcf-add' }, [
				el( 'label', { class: 'bw-sr-only', for: 'bwcf-add-type', text: __( 'Field type', 'beziworld-checkout-fields-for-woocommerce' ) } ),
				select( typeOptions, addType, function ( v ) {
					addType = v;
				}, { id: 'bwcf-add-type' } ),
				button( __( 'Add field', 'beziworld-checkout-fields-for-woocommerce' ), {
					icon: 'plus',
					kind: 'primary',
					onClick: function () {
						s.fields.push( newField( addType ) );
						state.selected = s.fields.length - 1;
						state.panel = 'general';
						markDirty();
						render();
					},
				} ),
			] ),
		] );
		card.appendChild( head );
		if ( s.custom || state.current !== 'billing' ) {
			card.appendChild( el( 'p', { class: 'bw-card__lead', text: s.custom ? __( 'A custom section is shown at the chosen position of the classic checkout and in the order (or contact) area of the checkout block.', 'beziworld-checkout-fields-for-woocommerce' ) : ( state.current === 'shipping' ? __( 'Shipping fields are shown when the order needs a shipping address.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Fields of the additional information area, next to the order notes.', 'beziworld-checkout-fields-for-woocommerce' ) ) } ) );
		} else {
			card.appendChild( el( 'p', { class: 'bw-card__lead', text: __( 'Drag the rows to change the order. Changes of WooCommerce fields also apply to the country rules, so custom labels and required flags are not undone when the customer changes the country.', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		var ol = el( 'ol', { class: 'bwcf-list', 'aria-label': __( 'Fields of the section', 'beziworld-checkout-fields-for-woocommerce' ) } );
		if ( ! s.fields.length ) {
			card.appendChild( el( 'div', { class: 'bw-empty' }, [ el( 'p', { class: 'bw-empty__title', text: __( 'No fields yet', 'beziworld-checkout-fields-for-woocommerce' ) } ), el( 'p', { text: __( 'Choose a type and add the first field.', 'beziworld-checkout-fields-for-woocommerce' ) } ) ] ) );
		}
		s.fields.forEach( function ( f, index ) {
			var item = el( 'li', {
				class: 'bwcf-item' + ( index === state.selected ? ' is-selected' : '' ) + ( f.enabled ? '' : ' is-disabled' ),
				draggable: 'true',
				'data-index': index,
				ondragstart: function ( event ) {
					dragFrom = index;
					event.dataTransfer.effectAllowed = 'move';
					event.dataTransfer.setData( 'text/plain', String( index ) );
					item.classList.add( 'is-dragging' );
				},
				ondragend: function () {
					item.classList.remove( 'is-dragging' );
				},
				ondragover: function ( event ) {
					event.preventDefault();
					item.classList.add( 'is-over' );
				},
				ondragleave: function () {
					item.classList.remove( 'is-over' );
				},
				ondrop: function ( event ) {
					event.preventDefault();
					if ( dragFrom >= 0 ) {
						move( dragFrom, index );
						dragFrom = -1;
						render();
					}
				},
			} );
			var name = el( 'button', {
				type: 'button',
				class: 'bwcf-item__name',
				onclick: function () {
					state.selected = index;
					state.panel = state.panel === 'section' ? 'general' : state.panel;
					render();
				},
			}, [ el( 'strong', { text: fieldLabel( f ) } ), el( 'code', { class: 'bw-mono', text: f.key } ) ] );
			var enabled = toggle( __( 'Shown', 'beziworld-checkout-fields-for-woocommerce' ), f.enabled, function ( on ) {
				f.enabled = on;
				markDirty();
				item.classList.toggle( 'is-disabled', ! on );
			} );
			var actions = el( 'div', { class: 'bwcf-item__actions' }, [
				button( __( 'Move up', 'beziworld-checkout-fields-for-woocommerce' ), {
					icon: 'up',
					iconOnly: true,
					small: true,
					disabled: index === 0,
					onClick: function () {
						move( index, index - 1 );
						render();
					},
				} ),
				button( __( 'Move down', 'beziworld-checkout-fields-for-woocommerce' ), {
					icon: 'down',
					iconOnly: true,
					small: true,
					disabled: index === s.fields.length - 1,
					onClick: function () {
						move( index, index + 1 );
						render();
					},
				} ),
				button( __( 'Edit', 'beziworld-checkout-fields-for-woocommerce' ), {
					icon: 'edit',
					iconOnly: true,
					small: true,
					onClick: function () {
						state.selected = index;
						render();
					},
				} ),
				f.origin === 'custom' ? button( __( 'Duplicate', 'beziworld-checkout-fields-for-woocommerce' ), {
					icon: 'copy',
					iconOnly: true,
					small: true,
					onClick: function () {
						var copy = clone( f );
						copy.key = uniqueKey( f.key + '_copy' );
						s.fields.splice( index + 1, 0, copy );
						state.selected = index + 1;
						markDirty();
						render();
					},
				} ) : null,
				f.origin === 'custom' || f.missing ? button( __( 'Delete', 'beziworld-checkout-fields-for-woocommerce' ), {
					icon: 'trash',
					iconOnly: true,
					small: true,
					kind: 'danger',
					onClick: function () {
						if ( ! window.confirm( __( 'Delete this field? Values already stored with orders stay with the orders.', 'beziworld-checkout-fields-for-woocommerce' ) ) ) {
							return;
						}
						s.fields.splice( index, 1 );
						state.selected = -1;
						markDirty();
						render();
					},
				} ) : null,
			] );
			item.appendChild( el( 'span', { class: 'bwcf-item__grip', title: __( 'Drag to reorder', 'beziworld-checkout-fields-for-woocommerce' ) }, [ icon( 'grip' ) ] ) );
			item.appendChild( el( 'div', { class: 'bwcf-item__main' }, [ name, el( 'div', { class: 'bwcf-item__badges' }, badges( f ) ) ] ) );
			item.appendChild( enabled );
			item.appendChild( actions );
			ol.appendChild( item );
		} );
		card.appendChild( ol );
		var footer = el( 'div', { class: 'bw-row bwcf-list-foot' }, [
			button( s.custom ? __( 'Section settings', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Section title', 'beziworld-checkout-fields-for-woocommerce' ), {
				small: true,
				onClick: function () {
					state.selected = -1;
					state.panel = 'section';
					render();
				},
			} ),
			button( s.custom ? __( 'Delete section', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Restore defaults of this section', 'beziworld-checkout-fields-for-woocommerce' ), {
				small: true,
				kind: 'danger',
				icon: s.custom ? 'trash' : 'reset',
				onClick: resetSection,
			} ),
		] );
		card.appendChild( footer );
		return card;
	}

	function resetSection() {
		var s = section();
		var question = s.custom ? __( 'Delete this section and its fields?', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Restore the WooCommerce defaults of this section? Added fields of the section are removed.', 'beziworld-checkout-fields-for-woocommerce' );
		if ( ! window.confirm( question ) ) {
			return;
		}
		if ( state.dirty && ! window.confirm( __( 'Unsaved changes of other sections are lost. Continue?', 'beziworld-checkout-fields-for-woocommerce' ) ) ) {
			return;
		}
		state.saving = true;
		apiFetch( { path: cfg.restPath + '/config/reset', method: 'POST', data: { section: state.current } } )
			.then( function ( response ) {
				state.saving = false;
				load( response );
				state.selected = -1;
				state.messages = [ { type: 'success', text: __( 'The section is restored.', 'beziworld-checkout-fields-for-woocommerce' ) } ];
				render();
			} )
			.catch( fail );
	}

	/* Field panel. */

	function renderPanel() {
		var panel = el( 'aside', { class: 'bw-card bwcf-panel', 'aria-label': __( 'Field settings', 'beziworld-checkout-fields-for-woocommerce' ) } );
		if ( state.panel === 'section' && state.selected < 0 ) {
			panel.appendChild( renderSectionPanel() );
			return panel;
		}
		var f = selectedField();
		if ( ! f ) {
			panel.appendChild( el( 'div', { class: 'bw-empty' }, [ el( 'p', { class: 'bw-empty__title', text: __( 'Select a field', 'beziworld-checkout-fields-for-woocommerce' ) } ), el( 'p', { text: __( 'Click a field to edit its label, validation, conditions, fee and where it is shown.', 'beziworld-checkout-fields-for-woocommerce' ) } ) ] ) );
			return panel;
		}
		var tabs = [ [ 'general', __( 'General', 'beziworld-checkout-fields-for-woocommerce' ) ] ];
		var def = cfg.types[ f.type ] || {};
		var custom = f.origin === 'custom';
		if ( custom && def.options ) {
			tabs.push( [ 'options', __( 'Options', 'beziworld-checkout-fields-for-woocommerce' ) ] );
		}
		if ( def.stores !== false || ! custom ) {
			tabs.push( [ 'validation', __( 'Validation', 'beziworld-checkout-fields-for-woocommerce' ) ] );
		}
		tabs.push( [ 'conditions', __( 'Conditions', 'beziworld-checkout-fields-for-woocommerce' ) ] );
		if ( custom && def.stores ) {
			tabs.push( [ 'fee', __( 'Fee', 'beziworld-checkout-fields-for-woocommerce' ) ] );
			tabs.push( [ 'display', __( 'Display', 'beziworld-checkout-fields-for-woocommerce' ) ] );
		}
		if ( ! tabs.some( function ( t ) {
			return t[ 0 ] === state.panel;
		} ) ) {
			state.panel = 'general';
		}
		panel.appendChild( el( 'div', { class: 'bwcf-panel__head' }, [
			el( 'span', { class: 'bw-eyebrow', text: typeLabel( f ) } ),
			el( 'h2', { class: 'bw-card__title', text: fieldLabel( f ) } ),
		] ) );
		var nav = el( 'div', { class: 'bwcf-panel__tabs', role: 'tablist' } );
		tabs.forEach( function ( t ) {
			nav.appendChild( el( 'button', {
				type: 'button',
				role: 'tab',
				'aria-selected': t[ 0 ] === state.panel ? 'true' : 'false',
				text: t[ 1 ],
				onclick: function () {
					state.panel = t[ 0 ];
					render();
				},
			} ) );
		} );
		panel.appendChild( nav );
		var body = el( 'div', { class: 'bwcf-panel__body bw-fields' } );
		var builders = { general: generalTab, options: optionsTab, validation: validationTab, conditions: conditionsTab, fee: feeTab, display: displayTab };
		builders[ state.panel ]( body, f );
		panel.appendChild( body );
		return panel;
	}

	function refreshList() {
		var holder = root.querySelector( '.bwcf-list-card' );
		if ( holder ) {
			holder.parentNode.replaceChild( renderList(), holder );
		}
	}

	function change( f, prop, refresh ) {
		return function ( value ) {
			f[ prop ] = value;
			markDirty();
			if ( refresh ) {
				refreshList();
			}
		};
	}

	function nested( f, group, prop, refresh ) {
		return function ( value ) {
			f[ group ][ prop ] = value;
			markDirty();
			if ( refresh ) {
				refreshList();
			}
		};
	}

	function generalTab( body, f ) {
		var custom = f.origin === 'custom';
		var src = f.source || {};
		if ( ! custom ) {
			body.appendChild( el( 'p', { class: 'bwcf-hint bw-field--wide', text: f.origin === 'core' ? __( 'A WooCommerce field. Leave a text empty to keep the WooCommerce text, which follows the language and the country of the customer.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'A field added by another plugin. It is never removed by this editor; you can change its order, label and requirement, or hide it.', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		if ( f.type !== 'paragraph' ) {
			body.appendChild( field( f.type === 'heading' ? __( 'Heading text', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Label', 'beziworld-checkout-fields-for-woocommerce' ), input( f.label, change( f, 'label', true ), { placeholder: src.label || '' } ), custom ? __( 'Links are allowed, for example <a href="...">terms</a>.', 'beziworld-checkout-fields-for-woocommerce' ) : '', true ) );
		}
		if ( custom ) {
			var key = input( f.key, function ( value ) {
				f.key = value.toLowerCase().replace( /[^a-z0-9_]/g, '' );
				markDirty();
				refreshList();
			}, { class: 'bw-input bw-mono', maxlength: 60 } );
			body.appendChild( field( __( 'Field name (meta key)', 'beziworld-checkout-fields-for-woocommerce' ), key, __( 'Stored as order meta with a leading underscore. Billing fields starting with billing_ are also saved in the customer address.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
		}
		if ( f.type === 'paragraph' ) {
			body.appendChild( field( __( 'Text', 'beziworld-checkout-fields-for-woocommerce' ), textarea( f.content, change( f, 'content' ), { rows: 5 } ), __( 'Basic HTML is allowed: links, bold, lists.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
			return;
		}
		if ( f.type === 'heading' ) {
			body.appendChild( field( __( 'Description', 'beziworld-checkout-fields-for-woocommerce' ), input( f.description, change( f, 'description' ) ), '', true ) );
			body.appendChild( field( __( 'CSS class', 'beziworld-checkout-fields-for-woocommerce' ), input( f.class, change( f, 'class' ) ) ) );
			moveControl( body, f );
			return;
		}
		if ( [ 'checkbox', 'consent', 'hidden', 'file', 'multicheckbox', 'radio' ].indexOf( f.type ) === -1 || ! custom ) {
			body.appendChild( field( __( 'Placeholder', 'beziworld-checkout-fields-for-woocommerce' ), input( f.placeholder, change( f, 'placeholder' ), { placeholder: src.placeholder || '' } ) ) );
		}
		if ( f.type !== 'file' ) {
			var defaultHint = f.type === 'hidden' ? __( 'The value stored with every order.', 'beziworld-checkout-fields-for-woocommerce' ) : ( f.type === 'checkbox' || f.type === 'consent' ? __( 'Enter 1 to tick the box by default.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Prefilled value.', 'beziworld-checkout-fields-for-woocommerce' ) );
			body.appendChild( field( f.type === 'hidden' ? __( 'Value', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Default value', 'beziworld-checkout-fields-for-woocommerce' ), input( f.default, change( f, 'default' ) ), defaultHint ) );
		}
		if ( f.type !== 'hidden' ) {
			body.appendChild( field( __( 'Description', 'beziworld-checkout-fields-for-woocommerce' ), input( f.description, change( f, 'description' ) ), __( 'Short help text below the field.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
			body.appendChild( field( __( 'Width', 'beziworld-checkout-fields-for-woocommerce' ), select( [ [ 'wide', __( 'Full width', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'first', __( 'Half, left', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'last', __( 'Half, right', 'beziworld-checkout-fields-for-woocommerce' ) ] ], f.width, change( f, 'width' ) ) ) );
			body.appendChild( field( __( 'CSS class', 'beziworld-checkout-fields-for-woocommerce' ), input( f.class, change( f, 'class' ) ) ) );
			body.appendChild( el( 'div', { class: 'bw-field bw-field--wide' }, [ toggle( __( 'Required', 'beziworld-checkout-fields-for-woocommerce' ), f.required, change( f, 'required', true ) ) ] ) );
		}
		if ( f.type === 'consent' ) {
			body.appendChild( field( __( 'Link address', 'beziworld-checkout-fields-for-woocommerce' ), input( f.consent.url, nested( f, 'consent', 'url' ), { type: 'url', placeholder: 'https://' } ) ) );
			body.appendChild( field( __( 'Link text', 'beziworld-checkout-fields-for-woocommerce' ), input( f.consent.link_text, nested( f, 'consent', 'link_text' ), { placeholder: __( 'Read more', 'beziworld-checkout-fields-for-woocommerce' ) } ) ) );
		}
		if ( f.type === 'file' ) {
			body.appendChild( field( __( 'Maximum size (MB)', 'beziworld-checkout-fields-for-woocommerce' ), input( f.file.max_mb, function ( v ) {
				f.file.max_mb = parseFloat( v ) || 5;
				markDirty();
			}, { type: 'number', min: '0.1', max: '64', step: '0.1' } ) ) );
			var types = el( 'div', { class: 'bwcf-filetypes' } );
			cfg.fileTypes.forEach( function ( ext ) {
				types.appendChild( toggle( ext.toUpperCase(), f.file.types.indexOf( ext ) !== -1, function ( on ) {
					var at = f.file.types.indexOf( ext );
					if ( on && at === -1 ) {
						f.file.types.push( ext );
					} else if ( ! on && at !== -1 ) {
						f.file.types.splice( at, 1 );
					}
					markDirty();
				} ) );
			} );
			body.appendChild( field( __( 'Accepted file types', 'beziworld-checkout-fields-for-woocommerce' ), types, __( 'The type is checked from the file content, not only from the name.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
		}
		if ( ! custom && ( f.key === 'billing_email' || f.key === 'billing_country' ) ) {
			body.appendChild( el( 'p', { class: 'bwcf-hint bw-field--wide', text: f.key === 'billing_email' ? __( 'WooCommerce needs the e-mail address for order e-mails; the checkout block always shows it.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'When the country is hidden, the store country is used, so taxes and shipping zones keep working.', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		if ( custom ) {
			moveControl( body, f );
		}
	}

	function moveControl( body, f ) {
		var targets = state.order.filter( function ( sid ) {
			return sid !== state.current;
		} ).map( function ( sid ) {
			return [ sid, sectionLabel( sid ) ];
		} );
		if ( ! targets.length ) {
			return;
		}
		targets.unshift( [ '', __( 'Keep in this section', 'beziworld-checkout-fields-for-woocommerce' ) ] );
		body.appendChild( field( __( 'Move to section', 'beziworld-checkout-fields-for-woocommerce' ), select( targets, '', function ( target ) {
			if ( ! target ) {
				return;
			}
			var from = section().fields;
			from.splice( state.selected, 1 );
			state.sections[ target ].fields.push( f );
			state.current = target;
			state.selected = state.sections[ target ].fields.length - 1;
			markDirty();
			render();
		} ) ) );
	}

	function optionsTab( body, f ) {
		var table = el( 'div', { class: 'bwcf-options bw-field--wide' } );
		// translators: %s: field label.
		var priceLabel = f.fee.mode === 'percent' ? __( 'Price (%)', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Price', 'beziworld-checkout-fields-for-woocommerce' ) + ' (' + cfg.currency + ')';
		table.appendChild( el( 'div', { class: 'bwcf-options__row bwcf-options__head' }, [ el( 'span', { text: __( 'Value', 'beziworld-checkout-fields-for-woocommerce' ) } ), el( 'span', { text: __( 'Label', 'beziworld-checkout-fields-for-woocommerce' ) } ), el( 'span', { text: priceLabel } ), el( 'span', {} ) ] ) );
		f.options.forEach( function ( option, index ) {
			table.appendChild( el( 'div', { class: 'bwcf-options__row' }, [
				input( option.value, function ( v ) {
					option.value = v.replace( /,/g, '' );
					markDirty();
				}, { 'aria-label': __( 'Value', 'beziworld-checkout-fields-for-woocommerce' ), class: 'bw-input bw-mono' } ),
				input( option.label, function ( v ) {
					option.label = v;
					markDirty();
				}, { 'aria-label': __( 'Label', 'beziworld-checkout-fields-for-woocommerce' ) } ),
				input( option.price || 0, function ( v ) {
					option.price = parseFloat( v.replace( ',', '.' ) ) || 0;
					markDirty();
					refreshList();
				}, { type: 'number', step: 'any', 'aria-label': priceLabel, class: 'bw-input bw-input--num' } ),
				el( 'div', { class: 'bw-row' }, [
					button( __( 'Move up', 'beziworld-checkout-fields-for-woocommerce' ), {
						icon: 'up',
						iconOnly: true,
						small: true,
						disabled: index === 0,
						onClick: function () {
							f.options.splice( index - 1, 0, f.options.splice( index, 1 )[ 0 ] );
							markDirty();
							render();
						},
					} ),
					button( __( 'Remove option', 'beziworld-checkout-fields-for-woocommerce' ), {
						icon: 'trash',
						iconOnly: true,
						small: true,
						kind: 'danger',
						onClick: function () {
							f.options.splice( index, 1 );
							markDirty();
							render();
						},
					} ),
				] ),
			] ) );
		} );
		body.appendChild( table );
		body.appendChild( el( 'div', { class: 'bw-row bw-field--wide' }, [
			button( __( 'Add option', 'beziworld-checkout-fields-for-woocommerce' ), {
				icon: 'plus',
				small: true,
				onClick: function () {
					var n = f.options.length + 1;
					f.options.push( { value: 'option_' + n, label: __( 'Option', 'beziworld-checkout-fields-for-woocommerce' ) + ' ' + n, price: 0 } );
					markDirty();
					render();
				},
			} ),
		] ) );
		var bulk = textarea( '', function () {}, { rows: 4, placeholder: 'value : Label' } );
		body.appendChild( field( __( 'Paste options, one per line', 'beziworld-checkout-fields-for-woocommerce' ), bulk, __( 'Format: value : Label, or just the label. Replaces the list above.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
		body.appendChild( el( 'div', { class: 'bw-row bw-field--wide' }, [
			button( __( 'Replace options', 'beziworld-checkout-fields-for-woocommerce' ), {
				small: true,
				onClick: function () {
					var lines = bulk.value.split( /\r?\n/ ).map( function ( l ) {
						return l.trim();
					} ).filter( Boolean );
					if ( ! lines.length ) {
						return;
					}
					f.options = lines.map( function ( line ) {
						var parts = line.split( ':' );
						var value = parts.length > 1 ? parts.shift().trim() : slug( line );
						return { value: value.replace( /,/g, '' ) || slug( line ), label: parts.join( ':' ).trim() || line, price: 0 };
					} );
					markDirty();
					render();
				},
			} ),
		] ) );
	}

	function validationTab( body, f ) {
		var v = f.validation;
		body.appendChild( field( __( 'Format', 'beziworld-checkout-fields-for-woocommerce' ), select( pairs( cfg.rules ), v.rule, function ( value ) {
			v.rule = value;
			markDirty();
			render();
		} ), __( 'Checked in the browser and again on the server.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
		if ( v.rule === 'regex' ) {
			body.appendChild( field( __( 'Regular expression', 'beziworld-checkout-fields-for-woocommerce' ), input( v.pattern, nested( f, 'validation', 'pattern' ), { class: 'bw-input bw-mono', placeholder: '^[A-Z]{2}[0-9]{4}$' } ), __( 'Without delimiters. Example for a Polish postcode: ^[0-9]{2}-[0-9]{3}$', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
		}
		if ( [ 'text', 'textarea', 'tel', 'email', 'url' ].indexOf( f.type ) !== -1 || f.origin !== 'custom' ) {
			body.appendChild( field( __( 'Minimum length', 'beziworld-checkout-fields-for-woocommerce' ), input( v.min_length || '', function ( value ) {
				v.min_length = parseInt( value, 10 ) || 0;
				markDirty();
			}, { type: 'number', min: '0' } ) ) );
			body.appendChild( field( __( 'Maximum length', 'beziworld-checkout-fields-for-woocommerce' ), input( v.max_length || '', function ( value ) {
				v.max_length = parseInt( value, 10 ) || 0;
				markDirty();
			}, { type: 'number', min: '0' } ) ) );
		}
		if ( f.type === 'number' || f.type === 'date' ) {
			var hint = f.type === 'date' ? __( 'A date (YYYY-MM-DD) or a number of days from today, for example 1 for tomorrow.', 'beziworld-checkout-fields-for-woocommerce' ) : '';
			body.appendChild( field( __( 'Minimum', 'beziworld-checkout-fields-for-woocommerce' ), input( v.min, nested( f, 'validation', 'min' ) ), hint ) );
			body.appendChild( field( __( 'Maximum', 'beziworld-checkout-fields-for-woocommerce' ), input( v.max, nested( f, 'validation', 'max' ) ), hint ) );
		}
		body.appendChild( field( __( 'Custom error message', 'beziworld-checkout-fields-for-woocommerce' ), input( v.message, nested( f, 'validation', 'message' ) ), __( 'Leave empty for the default message.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
	}

	function operatorsFor( rule ) {
		var other = rule.type === 'field' ? findField( rule.field ) : null;
		var keys;
		switch ( rule.type ) {
			case 'field':
				if ( other && ( other.type === 'checkbox' || other.type === 'consent' ) ) {
					keys = [ 'checked', 'unchecked' ];
				} else if ( other && other.options && other.options.length && other.origin === 'custom' ) {
					keys = [ 'in', 'not_in', 'empty', 'not_empty' ];
				} else {
					keys = [ 'is', 'is_not', 'empty', 'not_empty', 'contains', 'gte', 'lte' ];
				}
				break;
			case 'cart_total':
				keys = [ 'gte', 'lte' ];
				break;
			default:
				keys = [ 'in', 'not_in' ];
		}
		return keys.map( function ( k ) {
			return [ k, cfg.operators[ k ] ];
		} );
	}

	function lookupControl( rule ) {
		var holder = el( 'div', { class: 'bwcf-lookup' } );
		var chips = el( 'div', { class: 'bwcf-chips' } );
		var results = el( 'div', { class: 'bwcf-lookup__results' } );
		var type = rule.type === 'category' ? 'category' : 'product';
		function drawChips() {
			chips.innerHTML = '';
			rule.value.forEach( function ( id, index ) {
				var label = state.lookup[ type + ':' + id ] || '#' + id;
				chips.appendChild( el( 'span', { class: 'bw-badge bwcf-chip' }, [
					label,
					el( 'button', {
						type: 'button',
						class: 'bwcf-chip__remove',
						'aria-label': __( 'Remove', 'beziworld-checkout-fields-for-woocommerce' ),
						text: '×',
						onclick: function () {
							rule.value.splice( index, 1 );
							markDirty();
							drawChips();
						},
					} ),
				] ) );
			} );
		}
		var missing = rule.value.filter( function ( id ) {
			return ! state.lookup[ type + ':' + id ];
		} );
		if ( missing.length ) {
			apiFetch( { path: cfg.restPath + '/lookup?type=' + type + '&include=' + missing.join( ',' ) } ).then( function ( items ) {
				items.forEach( function ( item ) {
					state.lookup[ type + ':' + item.id ] = item.label;
				} );
				drawChips();
			} ).catch( function () {} );
		}
		var timer = null;
		var search = input( '', function ( value ) {
			window.clearTimeout( timer );
			timer = window.setTimeout( function () {
				if ( value.length < 2 ) {
					results.innerHTML = '';
					return;
				}
				apiFetch( { path: cfg.restPath + '/lookup?type=' + type + '&search=' + encodeURIComponent( value ) } ).then( function ( items ) {
					results.innerHTML = '';
					items.forEach( function ( item ) {
						state.lookup[ type + ':' + item.id ] = item.label;
						results.appendChild( el( 'button', {
							type: 'button',
							class: 'bwcf-lookup__item',
							text: item.label,
							onclick: function () {
								if ( rule.value.indexOf( String( item.id ) ) === -1 ) {
									rule.value.push( String( item.id ) );
									markDirty();
								}
								results.innerHTML = '';
								search.value = '';
								drawChips();
							},
						} ) );
					} );
				} ).catch( function () {} );
			}, 300 );
		}, { placeholder: type === 'category' ? __( 'Search categories', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Search products', 'beziworld-checkout-fields-for-woocommerce' ), 'aria-label': type === 'category' ? __( 'Search categories', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Search products', 'beziworld-checkout-fields-for-woocommerce' ) } );
		holder.appendChild( chips );
		holder.appendChild( search );
		holder.appendChild( results );
		drawChips();
		return holder;
	}

	/**
	 * Chosen values as removable chips plus a select that adds one more.
	 *
	 * @param {Array}  items Pairs of value and label.
	 * @param {Object} rule  Rule whose value list is edited.
	 * @return {HTMLElement} Control.
	 */
	function chipSelect( items, rule ) {
		var holder = el( 'div', { class: 'bwcf-lookup' } );
		var labels = {};
		items.forEach( function ( item ) {
			labels[ String( item[ 0 ] ) ] = item[ 1 ];
		} );
		function draw() {
			holder.innerHTML = '';
			var chips = el( 'div', { class: 'bwcf-chips' } );
			rule.value.forEach( function ( value, index ) {
				chips.appendChild( el( 'span', { class: 'bw-badge bwcf-chip' }, [
					labels[ value ] || value,
					el( 'button', {
						type: 'button',
						class: 'bwcf-chip__remove',
						'aria-label': __( 'Remove', 'beziworld-checkout-fields-for-woocommerce' ),
						text: '×',
						onclick: function () {
							rule.value.splice( index, 1 );
							markDirty();
							draw();
						},
					} ),
				] ) );
			} );
			holder.appendChild( chips );
			var free = items.filter( function ( item ) {
				return rule.value.indexOf( String( item[ 0 ] ) ) === -1;
			} );
			free.unshift( [ '', __( 'Add a value...', 'beziworld-checkout-fields-for-woocommerce' ) ] );
			holder.appendChild( select( free, '', function ( value ) {
				if ( value ) {
					rule.value.push( value );
					markDirty();
					draw();
				}
			}, { 'aria-label': __( 'Values', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		draw();
		return holder;
	}

	function valueControl( rule ) {
		var op = rule.operator;
		if ( [ 'empty', 'not_empty', 'checked', 'unchecked' ].indexOf( op ) !== -1 ) {
			return null;
		}
		var multi = function ( items ) {
			return chipSelect( items, rule );
		};
		switch ( rule.type ) {
			case 'product':
			case 'category':
				return lookupControl( rule );
			case 'shipping_method':
				return multi( list( cfg.shipping ) );
			case 'payment_method':
				return multi( list( cfg.payments ) );
			case 'role':
				return multi( list( cfg.roles ) );
			case 'country':
				return multi( list( cfg.countries ) );
			case 'cart_total':
				return input( rule.value[ 0 ] || '', function ( v ) {
					rule.value = [ v ];
					markDirty();
				}, { type: 'number', step: 'any', 'aria-label': __( 'Amount', 'beziworld-checkout-fields-for-woocommerce' ) } );
			case 'field':
				var other = findField( rule.field );
				if ( other && other.origin === 'custom' && other.options && other.options.length && ( op === 'in' || op === 'not_in' ) ) {
					return multi( other.options.map( function ( o ) {
						return [ o.value, o.label ];
					} ) );
				}
				return input( rule.value.join( ', ' ), function ( v ) {
					rule.value = op === 'contains' || op === 'gte' || op === 'lte' ? [ v ] : v.split( ',' ).map( function ( s ) {
						return s.trim();
					} ).filter( Boolean );
					markDirty();
				}, { 'aria-label': __( 'Value', 'beziworld-checkout-fields-for-woocommerce' ), placeholder: __( 'Value, or several separated by commas', 'beziworld-checkout-fields-for-woocommerce' ) } );
		}
		return null;
	}

	function conditionsTab( body, f ) {
		var c = f.conditions;
		body.appendChild( field( __( 'Action', 'beziworld-checkout-fields-for-woocommerce' ), select( [ [ 'show', __( 'Show the field only when', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'hide', __( 'Hide the field when', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'require', __( 'Make the field required when', 'beziworld-checkout-fields-for-woocommerce' ) ] ], c.action, function ( v ) {
			c.action = v;
			markDirty();
		} ) ) );
		body.appendChild( field( __( 'Match', 'beziworld-checkout-fields-for-woocommerce' ), select( [ [ 'all', __( 'all rules match', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'any', __( 'any rule matches', 'beziworld-checkout-fields-for-woocommerce' ) ] ], c.match, function ( v ) {
			c.match = v;
			markDirty();
		} ) ) );
		var others = allFields().filter( function ( entry ) {
			var t = cfg.types[ entry.field.type ];
			return entry.field.key !== f.key && ( ! t || t.stores !== false );
		} ).map( function ( entry ) {
			return [ entry.field.key, sectionLabel( entry.section ) + ': ' + fieldLabel( entry.field ) ];
		} );
		var wrap = el( 'div', { class: 'bwcf-rules bw-field--wide' } );
		if ( ! c.rules.length ) {
			wrap.appendChild( el( 'p', { class: 'bwcf-hint', text: __( 'No conditions: the field is always shown.', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
		c.rules.forEach( function ( rule, index ) {
			var rowNode = el( 'div', { class: 'bwcf-rule' } );
			rowNode.appendChild( select( pairs( cfg.conditionTypes ), rule.type, function ( v ) {
				rule.type = v;
				rule.value = [];
				rule.operator = operatorsFor( rule )[ 0 ][ 0 ];
				markDirty();
				render();
			}, { 'aria-label': __( 'Condition', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
			if ( rule.type === 'field' ) {
				if ( ! rule.field && others.length ) {
					rule.field = others[ 0 ][ 0 ];
				}
				rowNode.appendChild( select( others, rule.field, function ( v ) {
					rule.field = v;
					rule.value = [];
					rule.operator = operatorsFor( rule )[ 0 ][ 0 ];
					markDirty();
					render();
				}, { 'aria-label': __( 'Field', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
			}
			if ( rule.type === 'country' ) {
				rowNode.appendChild( select( [ [ 'billing', __( 'Billing country', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'shipping', __( 'Shipping country', 'beziworld-checkout-fields-for-woocommerce' ) ] ], rule.scope, function ( v ) {
					rule.scope = v;
					markDirty();
				}, { 'aria-label': __( 'Address', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
			}
			var ops = operatorsFor( rule );
			if ( ! ops.some( function ( o ) {
				return o[ 0 ] === rule.operator;
			} ) ) {
				rule.operator = ops[ 0 ][ 0 ];
			}
			rowNode.appendChild( select( ops, rule.operator, function ( v ) {
				rule.operator = v;
				markDirty();
				render();
			}, { 'aria-label': __( 'Operator', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
			var control = valueControl( rule );
			if ( control ) {
				rowNode.appendChild( control );
			}
			rowNode.appendChild( button( __( 'Remove rule', 'beziworld-checkout-fields-for-woocommerce' ), {
				icon: 'trash',
				iconOnly: true,
				small: true,
				kind: 'danger',
				onClick: function () {
					c.rules.splice( index, 1 );
					markDirty();
					render();
				},
			} ) );
			wrap.appendChild( rowNode );
		} );
		body.appendChild( wrap );
		body.appendChild( el( 'div', { class: 'bw-row bw-field--wide' }, [
			button( __( 'Add rule', 'beziworld-checkout-fields-for-woocommerce' ), {
				icon: 'plus',
				small: true,
				onClick: function () {
					var rule = { type: others.length ? 'field' : 'product', field: others.length ? others[ 0 ][ 0 ] : '', scope: 'billing', operator: 'is', value: [] };
					rule.operator = operatorsFor( rule )[ 0 ][ 0 ];
					c.rules.push( rule );
					markDirty();
					render();
				},
			} ),
		] ) );
		var note = f.origin === 'custom' ? ( cfg.blockRules ? __( 'In the checkout block the conditions work live through WooCommerce rules; comparisons of numbers in other fields are checked when the order is placed.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'This WooCommerce version cannot show conditions live in the checkout block; they are applied when the order is placed.', 'beziworld-checkout-fields-for-woocommerce' ) ) : __( 'Conditions of WooCommerce fields apply in the classic checkout.', 'beziworld-checkout-fields-for-woocommerce' );
		body.appendChild( el( 'p', { class: 'bwcf-hint bw-field--wide', text: note } ) );
	}

	function feeTab( body, f ) {
		var fee = f.fee;
		body.appendChild( el( 'div', { class: 'bw-field bw-field--wide' }, [ toggle( __( 'Add a fee when the field is filled or ticked', 'beziworld-checkout-fields-for-woocommerce' ), fee.enabled, function ( on ) {
			fee.enabled = on;
			markDirty();
			refreshList();
		} ) ] ) );
		body.appendChild( field( __( 'Fee name in the cart', 'beziworld-checkout-fields-for-woocommerce' ), input( fee.label, nested( f, 'fee', 'label' ), { placeholder: fieldLabel( f ) } ), '', true ) );
		body.appendChild( field( __( 'Type', 'beziworld-checkout-fields-for-woocommerce' ), select( [ [ 'fixed', __( 'Fixed amount', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'percent', __( 'Percentage of the cart subtotal', 'beziworld-checkout-fields-for-woocommerce' ) ] ], fee.mode, function ( v ) {
			fee.mode = v;
			markDirty();
		} ) ) );
		body.appendChild( field( __( 'Amount', 'beziworld-checkout-fields-for-woocommerce' ), input( fee.amount, function ( v ) {
			fee.amount = parseFloat( String( v ).replace( ',', '.' ) ) || 0;
			markDirty();
		}, { type: 'number', step: 'any' } ), __( 'A negative amount gives a discount.', 'beziworld-checkout-fields-for-woocommerce' ) ) );
		body.appendChild( el( 'div', { class: 'bw-field bw-field--wide' }, [ toggle( __( 'Taxable', 'beziworld-checkout-fields-for-woocommerce' ), fee.taxable, nested( f, 'fee', 'taxable' ) ) ] ) );
		if ( cfg.types[ f.type ] && cfg.types[ f.type ].options ) {
			body.appendChild( el( 'p', { class: 'bwcf-hint bw-field--wide', text: __( 'Each option can also have its own price on the Options tab; it uses the same type (fixed or percentage).', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
	}

	function displayTab( body, f ) {
		var d = f.display;
		var flags = [
			[ 'admin', __( 'Order screen (editable)', 'beziworld-checkout-fields-for-woocommerce' ) ],
			[ 'emails', __( 'Order e-mails', 'beziworld-checkout-fields-for-woocommerce' ) ],
			[ 'thankyou', __( 'Thank you page and My Account orders', 'beziworld-checkout-fields-for-woocommerce' ) ],
			[ 'account', __( 'My Account forms', 'beziworld-checkout-fields-for-woocommerce' ) ],
			[ 'user_meta', __( 'Remember for the customer and prefill next time', 'beziworld-checkout-fields-for-woocommerce' ) ],
		];
		var box = el( 'div', { class: 'bw-checklist bw-field--wide' } );
		flags.forEach( function ( flag ) {
			box.appendChild( toggle( flag[ 1 ], d[ flag[ 0 ] ], nested( f, 'display', flag[ 0 ] ) ) );
		} );
		body.appendChild( box );
		var def = cfg.types[ f.type ] || {};
		if ( def.block ) {
			body.appendChild( field( __( 'Place in the checkout block', 'beziworld-checkout-fields-for-woocommerce' ), select( [
				[ 'auto', __( 'Automatic (address form for billing and shipping fields, order area otherwise)', 'beziworld-checkout-fields-for-woocommerce' ) ],
				[ 'contact', __( 'Contact information', 'beziworld-checkout-fields-for-woocommerce' ) ],
				[ 'address', __( 'Address forms', 'beziworld-checkout-fields-for-woocommerce' ) ],
				[ 'order', __( 'Order area (additional information)', 'beziworld-checkout-fields-for-woocommerce' ) ],
			], f.block.location, nested( f, 'block', 'location' ) ), __( 'WooCommerce shows a field of the address forms in both the billing and the shipping address.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
			if ( def.enhance ) {
				body.appendChild( el( 'p', { class: 'bwcf-hint bw-field--wide', text: __( 'The checkout block has no native control of this type; the field is registered as a text field and turned into the right control in the browser.', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
			}
		} else {
			body.appendChild( el( 'p', { class: 'bwcf-hint bw-field--wide', text: f.type === 'hidden' ? __( 'Hidden values are stored with orders from both checkouts.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'This type is shown in the classic checkout only; the checkout block has no place for it.', 'beziworld-checkout-fields-for-woocommerce' ) } ) );
		}
	}

	function renderSectionPanel() {
		var s = section();
		var body = el( 'div', { class: 'bw-fields' } );
		body.appendChild( el( 'div', { class: 'bwcf-panel__head bw-field--wide' }, [ el( 'span', { class: 'bw-eyebrow', text: __( 'Section', 'beziworld-checkout-fields-for-woocommerce' ) } ), el( 'h2', { class: 'bw-card__title', text: sectionLabel( state.current ) } ) ] ) );
		body.appendChild( field( __( 'Title', 'beziworld-checkout-fields-for-woocommerce' ), input( s.label, function ( v ) {
			s.label = v;
			markDirty();
			var tab = root.querySelector( '.bwcf-section-tab[aria-selected="true"]' );
			if ( tab && tab.firstChild ) {
				tab.firstChild.nodeValue = v || cfg.coreSections[ state.current ] || state.current;
			}
		}, { placeholder: cfg.coreSections[ state.current ] || '' } ), s.custom ? '' : __( 'Used in e-mails and on the order screen; the checkout keeps the WooCommerce headings.', 'beziworld-checkout-fields-for-woocommerce' ), true ) );
		if ( s.custom ) {
			body.appendChild( field( __( 'Position in the classic checkout', 'beziworld-checkout-fields-for-woocommerce' ), select( pairs( cfg.positions ), s.position, function ( v ) {
				s.position = v;
				markDirty();
			} ), '', true ) );
			body.appendChild( field( __( 'Place in the checkout block', 'beziworld-checkout-fields-for-woocommerce' ), select( [ [ 'order', __( 'Order area (additional information)', 'beziworld-checkout-fields-for-woocommerce' ) ], [ 'contact', __( 'Contact information', 'beziworld-checkout-fields-for-woocommerce' ) ] ], s.block_location, function ( v ) {
				s.block_location = v;
				markDirty();
			} ) ) );
			body.appendChild( el( 'div', { class: 'bw-field bw-field--wide' }, [ toggle( __( 'Show the title above the fields', 'beziworld-checkout-fields-for-woocommerce' ), s.show_title, function ( on ) {
				s.show_title = on;
				markDirty();
			} ) ] ) );
		}
		return body;
	}

	function renderSavebar() {
		var status = el( 'span', { class: 'bw-savebar__status' + ( state.dirty ? ' is-dirty' : '' ), text: state.dirty ? __( 'Unsaved changes', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'All changes saved', 'beziworld-checkout-fields-for-woocommerce' ) } );
		return el( 'div', { class: 'bw-savebar' }, [
			status,
			el( 'a', { class: 'bw-btn', href: cfg.checkoutUrl, target: '_blank', rel: 'noopener noreferrer', text: __( 'Open the checkout', 'beziworld-checkout-fields-for-woocommerce' ) } ),
			button( __( 'Discard changes', 'beziworld-checkout-fields-for-woocommerce' ), {
				disabled: ! state.dirty,
				onClick: function () {
					if ( window.confirm( __( 'Discard all unsaved changes?', 'beziworld-checkout-fields-for-woocommerce' ) ) ) {
						fetchConfig();
					}
				},
			} ),
			button( state.saving ? __( 'Saving...', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Save changes', 'beziworld-checkout-fields-for-woocommerce' ), { kind: 'primary', icon: 'save', disabled: state.saving, onClick: save } ),
		] );
	}

	/* Persistence. */

	var STRIP = [ 'source', 'fresh', 'missing', 'section' ];

	function payload() {
		var sections = {};
		state.order.forEach( function ( sid ) {
			var s = clone( state.sections[ sid ] );
			s.fields = s.fields.map( function ( f ) {
				STRIP.forEach( function ( prop ) {
					delete f[ prop ];
				} );
				if ( f.origin !== 'custom' ) {
					delete f.options;
				}
				return f;
			} );
			sections[ sid ] = s;
		} );
		return { version: 1, sections: sections };
	}

	function fail( error ) {
		state.saving = false;
		state.messages = [ { type: 'error', text: error && error.message ? error.message : __( 'The request failed. Check your connection and try again.', 'beziworld-checkout-fields-for-woocommerce' ) } ];
		render();
	}

	function save() {
		var keys = {};
		var problem = '';
		allFields().forEach( function ( entry ) {
			if ( ! entry.field.key ) {
				problem = __( 'Every field needs a name.', 'beziworld-checkout-fields-for-woocommerce' );
			} else if ( keys[ entry.field.key ] ) {
				problem = __( 'Two fields have the same name:', 'beziworld-checkout-fields-for-woocommerce' ) + ' ' + entry.field.key;
			}
			keys[ entry.field.key ] = true;
		} );
		if ( problem ) {
			state.messages = [ { type: 'error', text: problem } ];
			render();
			return;
		}
		state.saving = true;
		render();
		var selectedKey = selectedField() ? selectedField().key : '';
		apiFetch( { path: cfg.restPath + '/config', method: 'PUT', data: { config: payload() } } )
			.then( function ( response ) {
				state.saving = false;
				load( response );
				state.selected = -1;
				if ( selectedKey ) {
					section().fields.forEach( function ( f, i ) {
						if ( f.key === selectedKey ) {
							state.selected = i;
						}
					} );
				}
				var errors = response.errors || [];
				state.messages = errors.length ? errors.map( function ( text ) {
					return { type: 'warn', text: text };
				} ) : [ { type: 'success', text: __( 'Checkout fields saved.', 'beziworld-checkout-fields-for-woocommerce' ) } ];
				render();
			} )
			.catch( fail );
	}

	/**
	 * Opens the section, field and panel named in the address hash, for
	 * example #section=billing&field=billing_nip&panel=conditions.
	 */
	function applyHash() {
		var params = {};
		window.location.hash.replace( /^#/, '' ).split( '&' ).forEach( function ( part ) {
			var pair = part.split( '=' );
			if ( pair[ 0 ] ) {
				params[ decodeURIComponent( pair[ 0 ] ) ] = decodeURIComponent( pair[ 1 ] || '' );
			}
		} );
		if ( params.section && state.sections[ params.section ] ) {
			state.current = params.section;
		}
		if ( params.field ) {
			section().fields.forEach( function ( f, index ) {
				if ( f.key === params.field ) {
					state.selected = index;
				}
			} );
		}
		if ( params.panel ) {
			state.panel = params.panel;
		}
	}

	var firstLoad = true;

	function fetchConfig() {
		apiFetch( { path: cfg.restPath + '/config' } )
			.then( function ( response ) {
				load( response );
				state.messages = [];
				if ( firstLoad ) {
					firstLoad = false;
					applyHash();
				}
				render();
			} )
			.catch( fail );
	}

	document.addEventListener( 'keydown', function ( event ) {
		if ( ( event.ctrlKey || event.metaKey ) && event.key === 's' && root.contains( document.activeElement ) ) {
			event.preventDefault();
			save();
		}
	} );

	fetchConfig();
}() );
