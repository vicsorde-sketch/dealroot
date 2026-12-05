/**
 * Setup assistant: the checks of the test enquiry and the Telegram buttons.
 */
( function () {
	'use strict';

	var config = window.dealrootSetup;

	if ( ! config ) {
		return;
	}

	function post( action, data ) {
		var body = new URLSearchParams();

		body.append( 'action', action );
		body.append( 'nonce', config.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			return response.json();
		} );
	}

	// Test enquiry: each line turns green when its part arrives.
	var checks = document.querySelector( '[data-setup-checks]' );

	if ( checks ) {
		var timer = 0;
		var since = config.since;

		var mark = function ( name, text, link ) {
			var line = checks.querySelector( '[data-check="' + name + '"]' );

			if ( ! line ) {
				return;
			}

			line.classList.add( 'is-ok' );
			line.textContent = text;

			if ( link ) {
				var anchor = document.createElement( 'a' );
				anchor.href = link;
				anchor.textContent = config.open;
				line.appendChild( document.createTextNode( ' ' ) );
				line.appendChild( anchor );
			}
		};

		var check = function () {
			post( 'dealroot_setup_check', { since: since } ).then( function ( result ) {
				var data = result && result.success ? result.data : null;

				if ( ! data ) {
					return;
				}
				if ( data.visits > config.visits ) {
					mark( 'visit', config.visit );
				}
				if ( data.page ) {
					mark( 'live', config.onPage.replace( '%s', data.page ) );
				}
				if ( data.lead ) {
					mark( 'lead', data.lead.who ? config.lead.replace( '%1$s', data.lead.who ).replace( '%2$s', data.lead.form || '—' ) : config.leadOnly, data.lead.url );
					mark( 'visit', config.visit );
					window.clearInterval( timer );
				}
			} ).catch( function () {} );
		};

		var start = function () {
			if ( ! timer ) {
				timer = window.setInterval( check, 3000 );
			}
		};

		var test = document.querySelector( '[data-setup-test]' );
		if ( test ) {
			test.addEventListener( 'click', start );
		}

		// Coming back to the page after the form was sent elsewhere.
		document.addEventListener( 'visibilitychange', function () {
			if ( 'visible' === document.visibilityState ) {
				check();
			}
		} );

		start();
	}

	// Telegram: find the chat the bot was written to, and send a test message.
	var group = document.querySelector( '[data-telegram]' );

	if ( group ) {
		var token = document.getElementById( 'dealroot-setup-token' );
		var chat = document.getElementById( 'dealroot-setup-chat' );
		var output = group.querySelector( '[data-telegram-result]' );
		var toggle = document.getElementById( 'dealroot-setup-telegram_enabled' );

		var say = function ( text, ok ) {
			output.textContent = text;
			output.classList.toggle( 'is-ok', !! ok );
			output.classList.toggle( 'is-error', ! ok );
		};

		var failed = function ( result ) {
			say( result && result.data && result.data.message ? result.data.message : config.failed, false );
		};

		group.querySelector( '[data-find-chat]' ).addEventListener( 'click', function ( event ) {
			var button = event.currentTarget;

			button.disabled = true;
			say( config.looking, true );

			post( 'dealroot_setup_chat', { token: token.value.trim() } ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					failed( result );
					return;
				}

				chat.value = result.data.id;
				say( result.data.title ? result.data.title + ' (' + result.data.id + ')' : result.data.id, true );
				if ( toggle ) {
					toggle.checked = true;
				}
			} ).catch( failed ).then( function () {
				button.disabled = false;
			} );
		} );

		group.querySelector( '[data-test-telegram]' ).addEventListener( 'click', function ( event ) {
			var button = event.currentTarget;

			button.disabled = true;
			say( config.sending, true );

			post( 'dealroot_setup_telegram', { token: token.value.trim(), chat: chat.value.trim() } ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					failed( result );
					return;
				}

				say( config.sent, true );
				if ( toggle ) {
					toggle.checked = true;
				}
			} ).catch( failed ).then( function () {
				button.disabled = false;
			} );
		} );
	}
} )();
