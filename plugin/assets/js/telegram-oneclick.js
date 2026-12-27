/**
 * Telegram with one click: gets a link to the Dealroot bot, opens it, and waits until Start was
 * pressed there. Then the page reloads with the chat connected.
 */
( function () {
	'use strict';

	var config = window.dealrootTelegramOneclick;

	if ( ! config ) {
		return;
	}

	function post( action ) {
		var body = new URLSearchParams();

		body.append( 'action', action );
		body.append( 'nonce', config.nonce );

		return window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			return response.json();
		} );
	}

	document.querySelectorAll( '[data-telegram-oneclick]' ).forEach( function ( box ) {
		var button = box.querySelector( '[data-telegram-oneclick-start]' );
		var status = box.querySelector( '[data-telegram-oneclick-status]' );
		var timer = 0;

		var say = function ( text, state ) {
			status.textContent = text;
			status.classList.toggle( 'is-ok', 'ok' === state );
			status.classList.toggle( 'is-error', 'error' === state );
		};

		// Asks every three seconds for ten minutes whether Start was pressed.
		var wait = function ( until ) {
			timer = window.setTimeout( function () {
				post( 'dealroot_telegram_status' ).then( function ( reply ) {
					if ( reply && reply.success && reply.data.linked ) {
						say( config.connected.replace( '%s', reply.data.title || 'Telegram' ), 'ok' );
						window.setTimeout( function () {
							window.location.reload();
						}, 1800 );
						return;
					}

					if ( Date.now() < until ) {
						wait( until );
					} else {
						button.disabled = false;
						say( config.timeout, 'error' );
					}
				} ).catch( function () {
					if ( Date.now() < until ) {
						wait( until );
					}
				} );
			}, 3000 );
		};

		button.addEventListener( 'click', function () {
			// The window opens right away, so the browser does not block it as a pop-up.
			var opened = window.open( '', '_blank' );

			button.disabled = true;
			window.clearTimeout( timer );
			say( config.opening );

			post( 'dealroot_telegram_link' ).then( function ( reply ) {
				if ( ! reply || ! reply.success ) {
					if ( opened ) {
						opened.close();
					}
					button.disabled = false;
					say( ( reply && reply.data && reply.data.message ) || config.failed, 'error' );
					return;
				}

				if ( opened ) {
					opened.location.href = reply.data.url;
				} else {
					window.location.href = reply.data.url;
				}

				say( config.waiting );
				wait( Date.now() + 10 * 60 * 1000 );
			} ).catch( function () {
				if ( opened ) {
					opened.close();
				}
				button.disabled = false;
				say( config.failed, 'error' );
			} );
		} );
	} );
}() );
