/**
 * Telegram in two steps: paste the bot token, then press Start in Telegram. The chat is found,
 * saved and greeted by itself.
 */
( function () {
	'use strict';

	var config = window.dealrootTelegram;

	if ( ! config ) {
		return;
	}

	function post( action, data ) {
		var body = new URLSearchParams();

		body.append( 'action', action );
		body.append( 'nonce', config.nonce );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			return response.json();
		} );
	}

	function usable( value ) {
		return /^\d+:[A-Za-z0-9_-]{20,}$/.test( value ) || 0 === value.indexOf( '••••••••' );
	}

	document.querySelectorAll( '[data-telegram-token]' ).forEach( function ( token ) {
		var scope = token.closest( 'form' ) || document;
		var chat = scope.querySelector( '[data-telegram-chat]' );
		var box = scope.querySelector( '[data-telegram-connect]' );
		var toggle = scope.querySelector( '[name$="[telegram_enabled]"][type=checkbox]' );

		if ( ! box ) {
			return;
		}

		var link = box.querySelector( 'a' );
		var status = box.querySelector( '[data-telegram-status]' );
		var timer = 0;
		var wait = 0;
		var asked = '';

		var say = function ( text, state ) {
			status.textContent = text;
			status.classList.toggle( 'is-ok', 'ok' === state );
			status.classList.toggle( 'is-error', 'error' === state );
		};

		var stop = function () {
			window.clearTimeout( timer );
			timer = 0;
		};

		// Looks for the chat every few seconds for three minutes after the link is shown.
		var look = function ( value, until ) {
			post( 'dealroot_setup_chat', { token: value, save: 1 } ).then( function ( result ) {
				if ( value !== token.value.trim() ) {
					return;
				}

				if ( result && result.success ) {
					stop();
					if ( chat ) {
						chat.value = result.data.id;
					}
					if ( toggle ) {
						toggle.checked = true;
					}
					link.hidden = true;
					say( config.connected.replace( '%s', result.data.title || result.data.id ), 'ok' );
					return;
				}

				if ( Date.now() < until ) {
					timer = window.setTimeout( function () {
						look( value, until );
					}, 3000 );
				} else {
					say( config.notFound, 'error' );
				}
			} ).catch( function () {
				say( config.failed, 'error' );
			} );
		};

		var start = function () {
			var value = token.value.trim();

			stop();

			if ( ! usable( value ) || value === asked ) {
				return;
			}

			asked = value;
			box.hidden = false;
			link.hidden = true;
			say( config.checking, '' );

			post( 'dealroot_setup_bot', { token: value } ).then( function ( result ) {
				if ( value !== token.value.trim() ) {
					return;
				}

				if ( ! result || ! result.success ) {
					asked = '';
					say( result && result.data && result.data.message ? result.data.message : config.failed, 'error' );
					return;
				}

				link.href = result.data.link;
				link.textContent = config.open.replace( '%s', '@' + result.data.name );
				link.hidden = false;
				say( config.press, '' );
				look( value, Date.now() + 180000 );
			} ).catch( function () {
				asked = '';
				say( config.failed, 'error' );
			} );
		};

		token.addEventListener( 'input', function () {
			window.clearTimeout( wait );
			wait = window.setTimeout( start, 600 );
		} );

		// A saved token without a chat: go on where the setup stopped.
		if ( token.value.trim() && chat && ! chat.value.trim() ) {
			start();
		}
	} );
} )();
