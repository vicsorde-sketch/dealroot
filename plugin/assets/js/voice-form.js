/**
 * Enquiries said instead of typed: a button with a microphone at the top of each enquiry form.
 * The recording is sent to this site, written down and sorted into the fields, which the
 * visitor checks before sending the form as usual. Nothing is filled into a field that already
 * holds something, and consent boxes are never touched.
 *
 * @package Dealroot
 */
( function () {
	'use strict';

	var config = window.dealrootVoiceForm;

	if (
		! config ||
		! window.isSecureContext ||
		! window.MediaRecorder ||
		! window.FormData ||
		! window.fetch ||
		! navigator.mediaDevices ||
		! navigator.mediaDevices.getUserMedia
	) {
		return;
	}

	var TYPES = /^(text|email|tel|number|date|url|search)$/;
	var SKIP = /pass(word)?|pwd|login|user_?name|coupon|captcha|honeypot|hp_|_wpcf7|nonce|token/i;
	var FORMATS = [ 'audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4', 'audio/webm' ];
	var style = false;

	function css() {
		if ( style ) {
			return;
		}

		style = true;

		var sheet = document.createElement( 'style' );

		sheet.textContent =
			'.dealroot-voice{margin:0 0 1em;font-size:.9375em;line-height:1.4}' +
			'.dealroot-voice__button{display:inline-flex;align-items:center;gap:.5em;padding:.55em 1.1em;border:1px solid currentColor;border-radius:999px;background:transparent;color:inherit;font:inherit;cursor:pointer}' +
			'.dealroot-voice__button:focus-visible{outline:2px solid currentColor;outline-offset:2px}' +
			'.dealroot-voice__button svg{width:1.1em;height:1.1em;flex:none}' +
			'.dealroot-voice.is-recording .dealroot-voice__button{border-color:#c62828;color:#c62828}' +
			'.dealroot-voice__dot{width:.6em;height:.6em;border-radius:50%;background:#c62828;animation:dealroot-voice 1s ease-in-out infinite}' +
			'.dealroot-voice__status{margin:.4em 0 0;opacity:.8}' +
			'.dealroot-voice__status:empty{display:none}' +
			'.dealroot-voice-filled{box-shadow:0 0 0 2px rgba(46,125,50,.55)!important;transition:box-shadow .6s ease}' +
			'@keyframes dealroot-voice{50%{opacity:.25}}' +
			'@media (prefers-reduced-motion:reduce){.dealroot-voice__dot{animation:none}}';
		document.head.appendChild( sheet );
	}

	function visible( field ) {
		return !! ( field.offsetWidth || field.offsetHeight || field.getClientRects().length );
	}

	function fillable( field ) {
		var tag = field.tagName;
		var type = ( field.getAttribute( 'type' ) || 'text' ).toLowerCase();

		if ( field.disabled || field.readOnly || field.getAttribute( 'aria-hidden' ) === 'true' || '-1' === field.getAttribute( 'tabindex' ) ) {
			return false;
		}

		if ( SKIP.test( ( field.name || '' ) + ' ' + ( field.id || '' ) + ' ' + ( field.autocomplete || '' ) ) ) {
			return false;
		}

		if ( 'SELECT' === tag ) {
			return ! field.multiple;
		}

		return 'TEXTAREA' === tag || ( 'INPUT' === tag && TYPES.test( type ) && 'search' !== type );
	}

	function labelOf( field ) {
		var text = '';
		var wrap;

		if ( field.labels && field.labels.length ) {
			text = field.labels[ 0 ].textContent;
		}

		if ( ! text && field.getAttribute( 'aria-labelledby' ) ) {
			var by = document.getElementById( field.getAttribute( 'aria-labelledby' ).split( ' ' )[ 0 ] );
			text = by ? by.textContent : '';
		}

		if ( ! text ) {
			text = field.getAttribute( 'aria-label' ) || field.getAttribute( 'placeholder' ) || '';
		}

		if ( ! text ) {
			wrap = field.closest( '.gfield, .wpforms-field, .ff-el-group, .nf-field-container, .elementor-field-group, .forminator-field, .frm_form_field, p' );
			var label = wrap ? wrap.querySelector( 'label, .gfield_label, .wpforms-field-label' ) : null;
			text = label ? label.textContent : '';
		}

		if ( ! text ) {
			text = ( field.name || '' ).replace( /[\[\]_-]+/g, ' ' );
		}

		return text.replace( /\*/g, '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 60 );
	}

	// Enquiry forms: a message field, or at least two fields of which one is for an email or a
	// phone number. Log-in, search and comment forms and the checkout are left alone.
	function isEnquiry( form ) {
		if ( form.querySelector( 'input[type="password"]' ) || form.getAttribute( 'role' ) === 'search' ) {
			return false;
		}

		if ( form.matches( '#commentform, .comment-form, form.checkout, form.woocommerce-cart-form, .woocommerce-form-login, .search-form, [action*="wp-comments-post"], [action*="wp-login"]' ) ) {
			return false;
		}

		var fields = Array.prototype.filter.call( form.querySelectorAll( 'input, textarea, select' ), fillable );
		var contact = fields.some( function ( field ) {
			return /email|tel/.test( field.type ) || /mail|phone|tel|telefon/i.test( field.name || '' );
		} );

		return fields.length >= 2 && ( contact || fields.some( function ( field ) {
			return 'TEXTAREA' === field.tagName;
		} ) );
	}

	function describe( form ) {
		var fields = [];
		var elements = [];

		Array.prototype.forEach.call( form.querySelectorAll( 'input, textarea, select' ), function ( field ) {
			if ( ! fillable( field ) || ! visible( field ) || fields.length >= 16 ) {
				return;
			}

			var label = labelOf( field );

			if ( ! label ) {
				return;
			}

			var item = {
				key: 'f' + elements.length,
				label: label,
				type: 'TEXTAREA' === field.tagName ? 'textarea' : 'SELECT' === field.tagName ? 'select' : ( field.getAttribute( 'type' ) || 'text' ).toLowerCase(),
			};

			if ( 'select' === item.type ) {
				item.options = Array.prototype.map.call( field.options, function ( option ) {
					return option.value ? option.textContent.trim() : '';
				} ).filter( Boolean ).slice( 0, 12 );
			}

			elements.push( field );
			fields.push( item );
		} );

		return { fields: fields, elements: elements };
	}

	// Sets a value the way typing would, so forms built with React or Vue notice it too.
	function put( field, value ) {
		var proto = 'TEXTAREA' === field.tagName ? window.HTMLTextAreaElement : 'SELECT' === field.tagName ? window.HTMLSelectElement : window.HTMLInputElement;
		var setter = Object.getOwnPropertyDescriptor( proto.prototype, 'value' );

		if ( 'SELECT' === field.tagName ) {
			var match = Array.prototype.filter.call( field.options, function ( option ) {
				return option.textContent.trim() === value || option.value === value;
			} )[ 0 ];

			if ( ! match ) {
				return false;
			}

			value = match.value;
		}

		if ( setter && setter.set ) {
			setter.set.call( field, value );
		} else {
			field.value = value;
		}

		[ 'input', 'change', 'blur' ].forEach( function ( name ) {
			field.dispatchEvent( new Event( name, { bubbles: true } ) );
		} );

		field.classList.add( 'dealroot-voice-filled' );
		window.setTimeout( function () {
			field.classList.remove( 'dealroot-voice-filled' );
		}, 2500 );

		return true;
	}

	function fill( described, answer ) {
		var filled = 0;
		var values = answer.fields || {};

		described.elements.forEach( function ( field, index ) {
			var value = values[ 'f' + index ];

			if ( ! value ) {
				return;
			}

			// What the visitor typed already stays; a message gets the spoken part added.
			if ( field.value && 'SELECT' !== field.tagName ) {
				if ( 'TEXTAREA' !== field.tagName ) {
					return;
				}

				value = field.value.replace( /\s+$/, '' ) + '\n\n' + value;
			}

			filled += put( field, value ) ? 1 : 0;
		} );

		// No field could be sorted out: the words go into the message as they were said.
		if ( ! filled && answer.text ) {
			var area = described.elements.filter( function ( field ) {
				return 'TEXTAREA' === field.tagName && ! field.value;
			} )[ 0 ];

			filled += area && put( area, answer.text ) ? 1 : 0;
		}

		return filled;
	}

	function icon() {
		return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v5M8 22h8"/></svg>';
	}

	// Plugin and ID of a form, as the Forms screen lists them: there the owner can take the
	// microphone off single forms.
	var PLUGINS = [
		[ 'cf7', '.wpcf7-form', 'input:_wpcf7' ],
		[ 'wpforms', '.wpforms-form', 'data-formid' ],
		[ 'gravityforms', '.gform_wrapper form', 'input:gform_submit' ],
		[ 'fluentforms', '.frm-fluent-form', 'data-form_id' ],
		[ 'formidable', '.frm-show-form', 'input:form_id' ],
		[ 'forminator', '.forminator-custom-form', 'data-form-id' ],
		[ 'jetformbuilder', '.jet-form-builder', 'data-form-id' ],
		[ 'everestforms', '.everest-form', 'data-formid' ],
		[ 'wsform', '.wsf-form', 'data-id' ],
		[ 'sureforms', '.srfm-form', 'form-id' ],
		[ 'happyforms', 'form[id^="happyforms-form-"]', 'input:happyforms_form_id' ],
		[ 'kadence', '.kb-advanced-form', 'input:_kb_adv_form_post_id' ],
	];

	function switchedOff( form ) {
		var off = config.off || [];

		if ( ! off.length ) {
			return false;
		}

		var ninja = form.closest( '[id^="nf-form-"][id$="-cont"]' );
		var keys = ninja ? [ 'ninjaforms:' + ninja.id.replace( /\D/g, '' ) ] : [];

		PLUGINS.forEach( function ( plugin ) {
			if ( form.matches( plugin[ 1 ] ) ) {
				var input = 0 === plugin[ 2 ].indexOf( 'input:' ) ? form.querySelector( 'input[name="' + plugin[ 2 ].slice( 6 ) + '"]' ) : null;
				keys.push( plugin[ 0 ] + ':' + ( input ? input.value : form.getAttribute( plugin[ 2 ] ) || '' ) );
			}
		} );

		return off.some( function ( key ) {
			if ( 0 === key.indexOf( 'css:' ) ) {
				try {
					return form.matches( key.slice( 4 ) );
				} catch ( error ) {
					return false;
				}
			}

			return keys.indexOf( key ) > -1;
		} );
	}

	function attach( form ) {
		if ( form.dataset.dealrootVoice ) {
			return;
		}

		form.dataset.dealrootVoice = '1';
		css();

		var box = document.createElement( 'div' );
		var button = document.createElement( 'button' );
		var status = document.createElement( 'p' );
		var recorder = null;
		var timer = null;
		var started = 0;

		box.className = 'dealroot-voice';
		button.type = 'button';
		button.className = 'dealroot-voice__button';
		status.className = 'dealroot-voice__status';
		status.setAttribute( 'aria-live', 'polite' );
		box.appendChild( button );
		box.appendChild( status );

		function idle( text ) {
			box.classList.remove( 'is-recording' );
			button.disabled = false;
			button.innerHTML = icon() + '<span></span>';
			button.lastChild.textContent = config.text.speak;
			status.textContent = text || '';
		}

		function tick() {
			var seconds = Math.floor( ( Date.now() - started ) / 1000 );
			var left = Math.max( 0, config.seconds - seconds );

			button.lastChild.textContent = config.text.stop + ' · ' + Math.floor( left / 60 ) + ':' + ( '0' + ( left % 60 ) ).slice( -2 );

			if ( seconds >= config.seconds && recorder && 'recording' === recorder.state ) {
				recorder.stop();
			}
		}

		function send( blob, type ) {
			var described = describe( form );
			var data = new FormData();

			button.disabled = true;
			button.lastChild.textContent = config.text.working;
			status.textContent = '';

			data.append( 'audio', blob, 'voice.' + ( /mp4/.test( type ) ? 'm4a' : /ogg/.test( type ) ? 'ogg' : 'webm' ) );
			data.append( 'fields', JSON.stringify( described.fields ) );
			data.append( 'lang', config.lang );

			window.fetch( config.endpoint, { method: 'POST', body: data, credentials: 'same-origin' } )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( String( response.status ) );
					}

					return response.json();
				} )
				.then( function ( answer ) {
					idle( fill( described, answer ) ? config.text.filled : config.text.nothing );
				} )
				.catch( function () {
					idle( config.text.failed );
				} );
		}

		function record() {
			navigator.mediaDevices.getUserMedia( { audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true } } ).then( function ( stream ) {
				var type = FORMATS.filter( function ( format ) {
					return window.MediaRecorder.isTypeSupported && window.MediaRecorder.isTypeSupported( format );
				} )[ 0 ] || '';
				var chunks = [];
				var options = { audioBitsPerSecond: 32000 };

				if ( type ) {
					options.mimeType = type;
				}

				recorder = new window.MediaRecorder( stream, options );
				recorder.ondataavailable = function ( event ) {
					if ( event.data && event.data.size ) {
						chunks.push( event.data );
					}
				};
				recorder.onstop = function () {
					window.clearInterval( timer );
					stream.getTracks().forEach( function ( track ) {
						track.stop();
					} );

					var blob = new Blob( chunks, { type: recorder.mimeType || type || 'audio/webm' } );

					recorder = null;

					if ( Date.now() - started < 1500 || blob.size < 1000 ) {
						idle( config.text.nothing );
						return;
					}

					send( blob, blob.type );
				};

				started = Date.now();
				recorder.start( 1000 );
				box.classList.add( 'is-recording' );
				button.innerHTML = '<span class="dealroot-voice__dot" aria-hidden="true"></span><span></span>';
				status.textContent = config.text.listening + ' ' + config.text.note;
				tick();
				timer = window.setInterval( tick, 500 );
			} ).catch( function () {
				idle( config.text.denied );
			} );
		}

		button.addEventListener( 'click', function () {
			if ( recorder && 'recording' === recorder.state ) {
				recorder.stop();
				return;
			}

			record();
		} );

		idle();
		form.insertBefore( box, form.firstChild );
	}

	function scan() {
		Array.prototype.forEach.call( document.querySelectorAll( 'form' ), function ( form ) {
			if ( ! form.dataset.dealrootVoice && isEnquiry( form ) && ! switchedOff( form ) ) {
				attach( form );
			}
		} );
	}

	scan();

	// Forms in pop-ups and those drawn later by their plugin.
	if ( window.MutationObserver ) {
		var waiting = null;

		new window.MutationObserver( function () {
			if ( waiting ) {
				return;
			}

			waiting = window.setTimeout( function () {
				waiting = null;
				scan();
			}, 400 );
		} ).observe( document.body, { childList: true, subtree: true } );
	}
}() );
