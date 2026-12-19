/**
 * Beziworld Checkout Fields: enhancements of the checkout block.
 *
 * The Additional Checkout Fields API offers text, select, checkbox and date
 * fields. Fields of other types are registered as text fields carrying a
 * data-bwcf-type attribute; this script turns them into the right control
 * (number, e-mail, phone, URL, time, colour, multi-checkbox, file upload)
 * and writes the value back into the registered input, so WooCommerce
 * validates and stores it as usual. It also sends the values of fields with
 * fees to the cart, so the totals follow the choices of the customer.
 */
( function () {
	'use strict';

	var data = window.bwcfBlocks || {};
	var byKey = data.fields || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
	var setter = Object.getOwnPropertyDescriptor( window.HTMLInputElement.prototype, 'value' ).set;

	function __( text, domain ) {
		return i18n ? i18n.__( text, domain || 'beziworld-checkout-fields-for-woocommerce' ) : text;
	}

	function sprintf( format, value ) {
		return i18n ? i18n.sprintf( format, value ) : String( format ).replace( '%s', value );
	}

	/**
	 * Sets the value of a React controlled input so the checkout store sees it.
	 *
	 * @param {HTMLInputElement} input Input.
	 * @param {string}           value Value.
	 */
	function setValue( input, value ) {
		setter.call( input, value );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'blur', { bubbles: true } ) );
	}

	function wrapper( input ) {
		return input.closest( '.wc-block-components-text-input' ) || input.parentNode;
	}

	function after( input, node ) {
		var box = wrapper( input );
		var old = box && box.parentNode ? box.parentNode.querySelectorAll( '[data-bwcf-for="' + input.id + '"]' ) : [];
		for ( var i = 0; i < old.length; i++ ) {
			if ( old[ i ].className === node.className ) {
				old[ i ].parentNode.removeChild( old[ i ] );
			}
		}
		node.setAttribute( 'data-bwcf-for', input.id );
		if ( box && box.parentNode ) {
			box.parentNode.insertBefore( node, box.nextSibling );
		}
	}

	function options( input ) {
		var conf = byKey[ input.getAttribute( 'data-bwcf-key' ) ];
		if ( conf && conf.opts && conf.opts.length ) {
			return conf.opts;
		}
		try {
			var text = document.createElement( 'textarea' );
			text.innerHTML = input.getAttribute( 'data-bwcf-options' ) || '[]';
			return JSON.parse( text.value ) || [];
		} catch ( e ) {
			return [];
		}
	}

	function multiCheckbox( input ) {
		var box = wrapper( input );
		box.classList.add( 'bwcf-block-proxy' );
		var group = document.createElement( 'div' );
		group.className = 'bwcf-block-choices';
		group.setAttribute( 'role', 'group' );
		var chosen = input.value ? input.value.split( /\s*,\s*/ ) : [];
		options( input ).forEach( function ( option, index ) {
			var id = input.id + '-opt-' + index;
			var label = document.createElement( 'label' );
			label.className = 'bwcf-block-choice';
			label.setAttribute( 'for', id );
			var box2 = document.createElement( 'input' );
			box2.type = 'checkbox';
			box2.id = id;
			box2.value = option.value;
			box2.checked = chosen.indexOf( option.value ) !== -1;
			box2.addEventListener( 'change', function () {
				var values = [];
				var all = group.querySelectorAll( 'input[type="checkbox"]' );
				for ( var i = 0; i < all.length; i++ ) {
					if ( all[ i ].checked ) {
						values.push( all[ i ].value );
					}
				}
				setValue( input, values.join( ', ' ) );
			} );
			label.appendChild( box2 );
			label.appendChild( document.createTextNode( ' ' + option.label ) );
			group.appendChild( label );
		} );
		after( input, group );
	}

	function fileField( input, conf ) {
		var box = wrapper( input );
		box.classList.add( 'bwcf-block-proxy' );
		var holder = document.createElement( 'div' );
		holder.className = 'bwcf-block-file';
		var picker = document.createElement( 'input' );
		picker.type = 'file';
		picker.id = input.id + '-file';
		picker.setAttribute( 'aria-label', input.getAttribute( 'aria-label' ) || ( box.querySelector( 'label' ) || {} ).textContent || '' );
		picker.accept = ( conf.types || [] ).map( function ( ext ) {
			return '.' + ext + ( ext === 'jpg' ? ',.jpeg' : '' );
		} ).join( ',' );
		var status = document.createElement( 'span' );
		status.className = 'bwcf-file-status';
		status.setAttribute( 'aria-live', 'polite' );
		var hint = document.createElement( 'span' );
		hint.className = 'bwcf-file-hint';
		// translators: %s: list of file types.
		hint.textContent = sprintf( __( 'Allowed: %s', 'beziworld-checkout-fields-for-woocommerce' ), ( conf.types || [] ).join( ', ' ).toUpperCase() ) + ( conf.max ? ', ' + conf.max : '' );
		picker.addEventListener( 'change', function () {
			if ( ! picker.files || ! picker.files.length ) {
				return;
			}
			var form = new FormData();
			form.append( 'action', 'bwcf_upload' );
			form.append( 'nonce', data.nonce || '' );
			form.append( 'field', input.getAttribute( 'data-bwcf-key' ) );
			form.append( 'file', picker.files[ 0 ] );
			status.textContent = __( 'Uploading...', 'beziworld-checkout-fields-for-woocommerce' );
			setValue( input, '' );
			fetch( data.ajax, { method: 'POST', body: form, credentials: 'same-origin' } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( json ) {
					if ( json && json.success ) {
						setValue( input, json.data.token );
						// translators: %s: file name and size.
						status.textContent = sprintf( __( 'Uploaded: %s', 'beziworld-checkout-fields-for-woocommerce' ), json.data.name + ' (' + json.data.size + ')' );
					} else {
						picker.value = '';
						status.textContent = json && json.data && json.data.message ? json.data.message : __( 'The file could not be uploaded.', 'beziworld-checkout-fields-for-woocommerce' );
					}
				} )
				.catch( function () {
					picker.value = '';
					status.textContent = __( 'The file could not be uploaded.', 'beziworld-checkout-fields-for-woocommerce' );
				} );
		} );
		holder.appendChild( picker );
		holder.appendChild( status );
		holder.appendChild( hint );
		after( input, holder );
	}

	function colorField( input ) {
		var swatch = document.createElement( 'input' );
		swatch.type = 'color';
		swatch.className = 'bwcf-block-swatch';
		swatch.setAttribute( 'aria-hidden', 'true' );
		swatch.tabIndex = -1;
		swatch.value = /^#[0-9a-f]{6}$/i.test( input.value ) ? input.value : '#000000';
		swatch.addEventListener( 'input', function () {
			setValue( input, swatch.value );
		} );
		input.setAttribute( 'placeholder', '#rrggbb' );
		after( input, swatch );
	}

	function consent( input ) {
		var url = input.getAttribute( 'data-bwcf-link' );
		var holder = input.closest( '.wc-block-components-checkbox' );
		var label = holder ? holder.querySelector( '.wc-block-components-checkbox__label' ) : null;
		if ( ! url || ! label || label.querySelector( '.bwcf-consent-link' ) ) {
			return;
		}
		var link = document.createElement( 'a' );
		link.className = 'bwcf-consent-link';
		link.href = url;
		link.target = '_blank';
		link.rel = 'noopener noreferrer';
		link.textContent = input.getAttribute( 'data-bwcf-link-text' ) || __( 'Read more', 'beziworld-checkout-fields-for-woocommerce' );
		link.addEventListener( 'click', function ( event ) {
			event.stopPropagation();
		} );
		label.appendChild( document.createTextNode( ' ' ) );
		label.appendChild( link );
	}

	function describe( input, conf ) {
		if ( ! conf || ! conf.desc ) {
			return;
		}
		var hint = document.createElement( 'span' );
		hint.className = 'bwcf-block-desc';
		hint.textContent = conf.desc;
		after( input, hint );
	}

	/**
	 * Enhances one registered input.
	 *
	 * @param {HTMLInputElement} input Input with data-bwcf-type.
	 */
	function enhance( input ) {
		if ( input.getAttribute( 'data-bwcf-done' ) === input.id && document.querySelector( '[data-bwcf-for="' + input.id + '"]' ) ) {
			return;
		}
		input.setAttribute( 'data-bwcf-done', input.id );
		var type = input.getAttribute( 'data-bwcf-type' );
		var conf = byKey[ input.getAttribute( 'data-bwcf-key' ) ] || {};
		switch ( type ) {
			case 'number':
			case 'email':
			case 'tel':
			case 'url':
			case 'date':
				if ( input.type === 'text' ) {
					input.type = type;
				}
				if ( type === 'number' ) {
					input.step = 'any';
				}
				break;
			case 'time':
				input.setAttribute( 'inputmode', 'numeric' );
				break;
			case 'color':
				colorField( input );
				break;
			case 'multicheckbox':
				multiCheckbox( input );
				break;
			case 'file':
				fileField( input, conf );
				break;
			case 'consent':
				consent( input );
				break;
		}
		if ( type !== 'consent' && type !== 'checkbox' ) {
			describe( input, conf );
		}
	}

	var pending = false;

	function scan() {
		pending = false;
		var list = document.querySelectorAll( '[data-bwcf-type]' );
		for ( var i = 0; i < list.length; i++ ) {
			enhance( list[ i ] );
		}
	}

	var observer = new MutationObserver( function () {
		if ( ! pending ) {
			pending = true;
			window.requestAnimationFrame( scan );
		}
	} );

	/* Fees: send the values of fee fields to the cart. */

	var lastSent = '';
	var feeTimer = null;

	function feeValues() {
		var select = window.wp && window.wp.data ? window.wp.data.select : null;
		if ( ! select ) {
			return null;
		}
		var checkout = select( 'wc/store/checkout' );
		var cart = select( 'wc/store/cart' );
		if ( ! checkout || ! cart ) {
			return null;
		}
		var additional = checkout.getAdditionalFields ? checkout.getAdditionalFields() || {} : {};
		var customer = cart.getCustomerData ? cart.getCustomerData() || {} : {};
		var billing = customer.billingAddress || {};
		var shipping = customer.shippingAddress || {};
		var values = { billing_country: billing.country || '', shipping_country: shipping.country || '' };
		( data.feeKeys || [] ).forEach( function ( key ) {
			var conf = byKey[ key ];
			if ( ! conf ) {
				return;
			}
			var source = conf.loc === 'address' ? ( conf.sect === 'shipping' ? shipping : billing ) : additional;
			var value = source[ conf.id ];
			if ( value === true ) {
				value = '1';
			} else if ( value === false || value === undefined || value === null ) {
				value = '';
			}
			values[ key ] = String( value );
		} );
		return values;
	}

	function syncFees() {
		var values = feeValues();
		var api = window.wc && window.wc.blocksCheckout ? window.wc.blocksCheckout : null;
		if ( ! values || ! api || typeof api.extensionCartUpdate !== 'function' ) {
			return;
		}
		var json = JSON.stringify( values );
		if ( json === lastSent ) {
			return;
		}
		lastSent = json;
		api.extensionCartUpdate( { namespace: 'bwcf', data: { values: values } } );
	}

	function watchFees() {
		var hasFees = Object.keys( byKey ).some( function ( key ) {
			return byKey[ key ].fee;
		} );
		if ( ! hasFees || ! window.wp || ! window.wp.data || ! window.wp.data.subscribe ) {
			return;
		}
		window.wp.data.subscribe( function () {
			window.clearTimeout( feeTimer );
			feeTimer = window.setTimeout( syncFees, 500 );
		} );
	}

	function start() {
		scan();
		observer.observe( document.body, { childList: true, subtree: true } );
		watchFees();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
