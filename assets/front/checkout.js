/**
 * Beziworld Checkout Fields: classic checkout and My Account address forms.
 *
 * Shows and hides conditional fields while the customer fills the form,
 * switches the required marker, checks values as they are typed, uploads
 * files to the private storage and keeps the colour inputs in sync.
 * The server repeats every check when the order is placed.
 */
( function ( $ ) {
	'use strict';

	var data = window.bwcfCheckout || {};
	var fields = data.fields || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
	var serverState = {};

	function __( text, domain ) {
		return i18n ? i18n.__( text, domain || 'beziworld-checkout-fields-for-woocommerce' ) : text;
	}

	function sprintf() {
		var args = Array.prototype.slice.call( arguments );
		if ( i18n ) {
			return i18n.sprintf.apply( null, args );
		}
		var i = 1;
		return String( args[ 0 ] ).replace( /%(\d\$)?[sd]/g, function () {
			return String( args[ i++ ] );
		} );
	}

	function readState() {
		var holder = document.getElementById( 'bwcf-state' );
		if ( ! holder ) {
			return;
		}
		try {
			serverState = JSON.parse( holder.getAttribute( 'data-state' ) || '{}' ) || {};
		} catch ( e ) {
			serverState = {};
		}
	}

	function row( key ) {
		return document.getElementById( key + '_field' );
	}

	function controls( key ) {
		return document.querySelectorAll( '[name="' + key + '"], [name="' + key + '[]"]' );
	}

	/**
	 * Current value of a field, in the stored format.
	 *
	 * @param {string} key Field key.
	 * @return {string} Value.
	 */
	function value( key ) {
		var list = controls( key );
		var out = [];
		for ( var i = 0; i < list.length; i++ ) {
			var el = list[ i ];
			if ( el.type === 'radio' || el.type === 'checkbox' ) {
				if ( el.checked ) {
					out.push( el.type === 'checkbox' && el.name === key ? '1' : el.value );
				}
			} else if ( el.tagName === 'SELECT' && el.multiple ) {
				for ( var j = 0; j < el.options.length; j++ ) {
					if ( el.options[ j ].selected ) {
						out.push( el.options[ j ].value );
					}
				}
			} else if ( el.type !== 'hidden' || list.length === 1 ) {
				out.push( el.value );
			}
		}
		return out.join( ', ' ).trim();
	}

	function shipToDifferent() {
		var box = document.getElementById( 'ship-to-different-address-checkbox' );
		return box ? box.checked : false;
	}

	function country( scope ) {
		var code = value( scope + '_country' );
		if ( scope === 'shipping' && ( ! shipToDifferent() || ! code ) ) {
			code = value( 'billing_country' );
		}
		return ( code || '' ).toUpperCase();
	}

	function shippingMethods() {
		var out = [];
		var list = document.querySelectorAll( '[name^="shipping_method"]' );
		for ( var i = 0; i < list.length; i++ ) {
			var el = list[ i ];
			if ( ( el.type === 'radio' && ! el.checked ) || ! el.value ) {
				continue;
			}
			out.push( el.value );
			out.push( el.value.split( ':' )[ 0 ] );
		}
		return out;
	}

	function paymentMethod() {
		var el = document.querySelector( 'input[name="payment_method"]:checked' );
		return el ? el.value : '';
	}

	function intersects( have, want ) {
		for ( var i = 0; i < have.length; i++ ) {
			if ( want.indexOf( String( have[ i ] ) ) !== -1 ) {
				return true;
			}
		}
		return false;
	}

	function setRule( op, have, want ) {
		var hit = intersects( have, want );
		if ( op === 'is_not' || op === 'not_in' ) {
			return ! hit;
		}
		if ( op === 'empty' ) {
			return have.length === 0;
		}
		if ( op === 'not_empty' ) {
			return have.length > 0;
		}
		return hit;
	}

	function fieldRule( rule, depth ) {
		var key = rule.field;
		var other = fields[ key ];
		var current = value( key );
		if ( other && depth < 5 && other.rules && other.rules.length && ! state( key, depth + 1 ).visible ) {
			current = '';
		}
		var multi = other && ( other.type === 'multiselect' || other.type === 'multicheckbox' );
		var items = current === '' ? [] : ( multi ? current.split( /\s*,\s*/ ) : [ current ] );
		var want = ( rule.value || [] ).map( String );
		var on = [ '1', 'yes', 'on', 'true' ].indexOf( current.toLowerCase() ) !== -1;
		switch ( rule.operator ) {
			case 'empty':
				return current === '';
			case 'not_empty':
				return current !== '';
			case 'checked':
				return on;
			case 'unchecked':
				return ! on;
			case 'contains':
				return !! want[ 0 ] && current.toLowerCase().indexOf( want[ 0 ].toLowerCase() ) !== -1;
			case 'gte':
				return current !== '' && ! isNaN( current ) && parseFloat( current ) >= parseFloat( want[ 0 ] || 0 );
			case 'lte':
				return current !== '' && ! isNaN( current ) && parseFloat( current ) <= parseFloat( want[ 0 ] || 0 );
			case 'is_not':
			case 'not_in':
				return ! intersects( items, want );
			default:
				return intersects( items, want );
		}
	}

	function rule( key, r, index, depth ) {
		var fromServer = serverState[ key ];
		if ( fromServer && fromServer[ index ] !== null && fromServer[ index ] !== undefined ) {
			return !! fromServer[ index ];
		}
		var want = ( r.value || [] ).map( String );
		switch ( r.type ) {
			case 'field':
				return fieldRule( r, depth );
			case 'country':
				var code = country( r.scope );
				return setRule( r.operator, code ? [ code ] : [], want.map( function ( v ) {
					return v.toUpperCase();
				} ) );
			case 'shipping_method':
				return setRule( r.operator, shippingMethods(), want );
			case 'payment_method':
				var method = paymentMethod();
				return setRule( r.operator, method ? [ method ] : [], want );
		}
		return false;
	}

	/**
	 * Visibility and requirement of a field.
	 *
	 * @param {string} key   Field key.
	 * @param {number} depth Recursion depth.
	 * @return {{visible: boolean, required: boolean}} State.
	 */
	function state( key, depth ) {
		var f = fields[ key ];
		if ( ! f || ! f.rules || ! f.rules.length ) {
			return { visible: true, required: !! ( f && f.required ) };
		}
		var any = f.match === 'any';
		var match = ! any;
		for ( var i = 0; i < f.rules.length; i++ ) {
			var result = rule( key, f.rules[ i ], i, depth || 0 );
			if ( any && result ) {
				match = true;
				break;
			}
			if ( ! any && ! result ) {
				match = false;
				break;
			}
		}
		if ( f.action === 'require' ) {
			return { visible: true, required: f.required || match };
		}
		var visible = f.action === 'hide' ? ! match : match;
		return { visible: visible, required: f.required && visible };
	}

	function setRequired( el, required ) {
		el.classList.toggle( 'validate-required', required );
		var label = el.querySelector( 'label' );
		if ( ! label ) {
			return;
		}
		var marker = label.querySelector( '.required, .optional' );
		if ( marker ) {
			if ( marker.previousSibling && marker.previousSibling.nodeType === 3 ) {
				marker.previousSibling.nodeValue = marker.previousSibling.nodeValue.replace( / $/, '' );
			}
			marker.parentNode.removeChild( marker );
		}
		var span = document.createElement( 'span' );
		if ( required ) {
			span.className = 'required';
			span.setAttribute( 'aria-hidden', 'true' );
			span.textContent = '*';
		} else {
			span.className = 'optional';
			span.textContent = '(' + __( 'optional', 'beziworld-checkout-fields-for-woocommerce' ) + ')';
		}
		label.appendChild( document.createTextNode( ' ' ) );
		label.appendChild( span );
		var list = el.querySelectorAll( 'input, select, textarea' );
		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ].type !== 'hidden' && list[ i ].type !== 'checkbox' ) {
				if ( required ) {
					list[ i ].setAttribute( 'aria-required', 'true' );
				} else {
					list[ i ].removeAttribute( 'aria-required' );
				}
			}
		}
	}

	function apply() {
		Object.keys( fields ).forEach( function ( key ) {
			var f = fields[ key ];
			if ( ! f.rules || ! f.rules.length ) {
				return;
			}
			var el = row( key );
			if ( ! el ) {
				return;
			}
			var st = state( key, 0 );
			el.style.display = st.visible ? '' : 'none';
			el.classList.toggle( 'bwcf-is-hidden', ! st.visible );
			if ( ! st.visible ) {
				el.classList.remove( 'woocommerce-invalid', 'woocommerce-invalid-required-field' );
			}
			if ( el.classList.contains( 'validate-required' ) !== st.required ) {
				setRequired( el, st.required );
			}
		} );
	}

	/* Validators shared with the server rules. */

	function digits( v ) {
		return v.replace( /[\s\-.]/g, '' ).toUpperCase();
	}

	function nip( v ) {
		v = digits( v ).replace( /^PL/, '' );
		if ( ! /^\d{10}$/.test( v ) || v === '0000000000' ) {
			return false;
		}
		var w = [ 6, 5, 7, 2, 3, 4, 5, 6, 7 ];
		var sum = 0;
		for ( var i = 0; i < 9; i++ ) {
			sum += w[ i ] * parseInt( v[ i ], 10 );
		}
		var check = sum % 11;
		return check !== 10 && check === parseInt( v[ 9 ], 10 );
	}

	function pesel( v ) {
		v = digits( v );
		if ( ! /^\d{11}$/.test( v ) ) {
			return false;
		}
		var w = [ 1, 3, 7, 9, 1, 3, 7, 9, 1, 3 ];
		var sum = 0;
		for ( var i = 0; i < 10; i++ ) {
			sum += w[ i ] * parseInt( v[ i ], 10 );
		}
		if ( ( 10 - ( sum % 10 ) ) % 10 !== parseInt( v[ 10 ], 10 ) ) {
			return false;
		}
		var month = parseInt( v.substr( 2, 2 ), 10 );
		var base = Math.floor( month / 20 ) * 20;
		var years = { 0: 1900, 20: 2000, 40: 2100, 60: 2200, 80: 1800 };
		if ( years[ base ] === undefined ) {
			return false;
		}
		var year = years[ base ] + parseInt( v.substr( 0, 2 ), 10 );
		var day = parseInt( v.substr( 4, 2 ), 10 );
		var date = new Date( year, month - base - 1, day );
		return date.getFullYear() === year && date.getMonth() === month - base - 1 && date.getDate() === day;
	}

	function regon( v ) {
		v = digits( v );
		var w;
		if ( /^\d{9}$/.test( v ) ) {
			w = [ 8, 9, 2, 3, 4, 5, 6, 7 ];
		} else if ( /^\d{14}$/.test( v ) ) {
			if ( ! regon( v.substr( 0, 9 ) ) ) {
				return false;
			}
			w = [ 2, 4, 8, 5, 0, 9, 7, 3, 6, 1, 2, 4, 8 ];
		} else {
			return false;
		}
		var sum = 0;
		for ( var i = 0; i < w.length; i++ ) {
			sum += w[ i ] * parseInt( v[ i ], 10 );
		}
		var check = sum % 11;
		return ( check === 10 ? 0 : check ) === parseInt( v[ w.length ], 10 );
	}

	function vatEu( v, code ) {
		v = digits( v );
		var patterns = data.vat || {};
		var prefix = v.substr( 0, 2 );
		if ( prefix === 'GR' ) {
			prefix = 'EL';
		}
		var number = v.substr( 2 );
		if ( ! patterns[ prefix ] ) {
			prefix = code === 'GR' ? 'EL' : code;
			number = v;
			if ( ! patterns[ prefix ] ) {
				return false;
			}
		}
		if ( ! new RegExp( '^' + patterns[ prefix ] + '$' ).test( number ) ) {
			return false;
		}
		return prefix === 'PL' ? nip( number ) : true;
	}

	function check( key, f ) {
		var v = value( key );
		if ( v === '' ) {
			return '';
		}
		var label = f.label || key;
		var length = v.length;
		var bad = '';
		if ( f.minLen && length < f.minLen ) {
			// translators: 1: field label, 2: number of characters.
			bad = sprintf( __( '%1$s must have at least %2$d characters.', 'beziworld-checkout-fields-for-woocommerce' ), label, f.minLen );
		} else if ( f.maxLen && length > f.maxLen ) {
			// translators: 1: field label, 2: number of characters.
			bad = sprintf( __( '%1$s can have at most %2$d characters.', 'beziworld-checkout-fields-for-woocommerce' ), label, f.maxLen );
		} else {
			var section = f.section === 'shipping' ? 'shipping' : 'billing';
			var ok = true;
			switch ( f.rule ) {
				case 'nip':
					ok = nip( v );
					// translators: %s: field label.
					bad = __( '%s is not a valid Polish tax number (NIP).', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				case 'pesel':
					ok = pesel( v );
					// translators: %s: field label.
					bad = __( '%s is not a valid PESEL number.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				case 'regon':
					ok = regon( v );
					// translators: %s: field label.
					bad = __( '%s is not a valid REGON number.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				case 'vat_eu':
					ok = vatEu( v, country( section ) );
					// translators: %s: field label.
					bad = __( '%s is not a valid EU VAT number. Enter it with the country prefix, for example PL1234567890.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				case 'email':
					ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v );
					// translators: %s: field label.
					bad = __( '%s is not a valid e-mail address.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				case 'digits':
					ok = /^\d+$/.test( v );
					// translators: %s: field label.
					bad = __( '%s may contain digits only.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				case 'letters':
					try {
						ok = new RegExp( '^[\\p{L}\\s\'\\-]+$', 'u' ).test( v );
					} catch ( e ) {
						ok = true;
					}
					// translators: %s: field label.
					bad = __( '%s may contain letters only.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				case 'regex':
					try {
						ok = new RegExp( f.pattern, 'u' ).test( v );
					} catch ( e ) {
						ok = true;
					}
					// translators: %s: field label.
					bad = __( '%s has an invalid format.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
			}
			bad = ok ? '' : sprintf( bad, label );
		}
		if ( bad && f.message ) {
			bad = f.message;
		}
		return bad;
	}

	function showError( key, message ) {
		var el = row( key );
		if ( ! el ) {
			return;
		}
		var box = el.querySelector( '.bwcf-error' );
		if ( ! message ) {
			if ( box ) {
				box.parentNode.removeChild( box );
			}
			el.classList.remove( 'bwcf-invalid' );
			return;
		}
		if ( ! box ) {
			box = document.createElement( 'span' );
			box.className = 'bwcf-error';
			box.setAttribute( 'role', 'alert' );
			el.appendChild( box );
		}
		box.textContent = message;
		el.classList.add( 'bwcf-invalid', 'woocommerce-invalid' );
	}

	function keyOf( el ) {
		var holder = el.closest ? el.closest( '[data-bwcf-key]' ) : null;
		var key = el.getAttribute( 'data-bwcf-key' ) || ( holder ? holder.getAttribute( 'data-bwcf-key' ) : '' );
		if ( ! key && el.name ) {
			key = el.name.replace( /\[\]$/, '' );
		}
		return key;
	}

	function validateInput( el ) {
		if ( ! data.live ) {
			return;
		}
		var key = keyOf( el );
		var f = fields[ key ];
		if ( f && ( f.rule || f.minLen || f.maxLen ) ) {
			showError( key, check( key, f ) );
		}
	}

	/* File uploads. */

	function upload( input ) {
		var key = input.getAttribute( 'data-bwcf-file' );
		var el = row( key );
		var token = el ? el.querySelector( '.bwcf-file-token' ) : null;
		var status = el ? el.querySelector( '.bwcf-file-status' ) : null;
		if ( ! input.files || ! input.files.length || ! token ) {
			return;
		}
		var form = new FormData();
		form.append( 'action', 'bwcf_upload' );
		form.append( 'nonce', data.nonce || '' );
		form.append( 'field', key );
		form.append( 'file', input.files[ 0 ] );
		token.value = '';
		if ( status ) {
			status.textContent = __( 'Uploading...', 'beziworld-checkout-fields-for-woocommerce' );
			status.className = 'bwcf-file-status is-busy';
		}
		fetch( data.ajax, { method: 'POST', body: form, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( json && json.success ) {
					token.value = json.data.token;
					if ( status ) {
						// translators: %s: file name and size.
						status.textContent = sprintf( __( 'Uploaded: %s', 'beziworld-checkout-fields-for-woocommerce' ), json.data.name + ' (' + json.data.size + ')' );
						status.className = 'bwcf-file-status is-done';
					}
					showError( key, '' );
				} else {
					input.value = '';
					if ( status ) {
						status.textContent = '';
						status.className = 'bwcf-file-status';
					}
					showError( key, json && json.data && json.data.message ? json.data.message : __( 'The file could not be uploaded.', 'beziworld-checkout-fields-for-woocommerce' ) );
				}
				$( input ).trigger( 'change.bwcfdone' );
			} )
			.catch( function () {
				input.value = '';
				showError( key, __( 'The file could not be uploaded.', 'beziworld-checkout-fields-for-woocommerce' ) );
			} );
	}

	var timer = null;

	function schedule() {
		window.clearTimeout( timer );
		timer = window.setTimeout( apply, 60 );
	}

	document.addEventListener( 'change', function ( event ) {
		var t = event.target;
		if ( t.classList && t.classList.contains( 'bwcf-file-input' ) ) {
			upload( t );
			return;
		}
		if ( t.classList && t.classList.contains( 'bwcf-color-picker' ) ) {
			var text = t.parentNode.querySelector( '.bwcf-color' );
			if ( text ) {
				text.value = t.value;
			}
		}
		validateInput( t );
		schedule();
	} );

	document.addEventListener( 'input', function ( event ) {
		var t = event.target;
		if ( t.classList && t.classList.contains( 'bwcf-color' ) && /^#[0-9a-f]{6}$/i.test( t.value ) ) {
			var picker = t.parentNode.querySelector( '.bwcf-color-picker' );
			if ( picker ) {
				picker.value = t.value.toLowerCase();
			}
		}
		schedule();
	} );

	document.addEventListener(
		'blur',
		function ( event ) {
			if ( event.target && event.target.name ) {
				validateInput( event.target );
			}
		},
		true
	);

	$( document.body ).on( 'updated_checkout country_to_state_changed', function () {
		readState();
		apply();
	} );

	$( function () {
		readState();
		apply();
	} );

	window.bwcfClassic = { state: state, apply: apply, nip: nip, pesel: pesel, regon: regon, vatEu: vatEu };
}( window.jQuery ) );
