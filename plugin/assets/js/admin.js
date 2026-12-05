( function () {
	'use strict';

	var settings = window.dealrootAdmin || {};
	var numbers = window.Intl ? new window.Intl.NumberFormat( document.documentElement.lang || undefined ) : null;

	function post( data ) {
		var body = new URLSearchParams();
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return window.fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function submit( form ) {
		if ( form.requestSubmit ) {
			form.requestSubmit();
		} else {
			form.submit();
		}
	}

	// Asks for the amount of a won deal. Resolves with the amount, '' for none, or null when cancelled.
	function askValue( currency, value ) {
		var dialog = document.getElementById( 'dealroot-won' );

		if ( ! dialog || 'function' !== typeof dialog.showModal ) {
			return Promise.resolve( window.prompt( dialog ? dialog.querySelector( 'label' ).textContent : '', value || '' ) );
		}

		var amount = dialog.querySelector( '#dealroot-won-value' );
		var unit = dialog.querySelector( '#dealroot-won-currency' );

		amount.value = value || '';
		if ( currency ) {
			unit.value = currency;
		}

		return new Promise( function ( resolve ) {
			dialog.addEventListener( 'close', function done() {
				dialog.removeEventListener( 'close', done );
				resolve( 'save' === dialog.returnValue ? amount.value.trim() : null );
			} );
			dialog.returnValue = '';
			dialog.showModal();
			amount.focus();
		} );
	}

	// Copy buttons next to the conversion names.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-dealroot-copy]' ) : null;
		var field = button ? document.getElementById( button.getAttribute( 'data-dealroot-copy' ) ) : null;

		if ( ! field || event.defaultPrevented ) {
			return;
		}

		event.preventDefault();

		function copied() {
			if ( ! button.hasAttribute( 'data-label' ) ) {
				button.setAttribute( 'data-label', button.textContent );
			}
			window.clearTimeout( button.dealrootTimer );
			button.textContent = button.getAttribute( 'data-copied' );
			button.dealrootTimer = window.setTimeout( function () {
				button.textContent = button.getAttribute( 'data-label' );
			}, 1500 );
		}

		function fallback() {
			field.focus();
			field.select();
			try {
				if ( document.execCommand( 'copy' ) ) {
					copied();
				}
			} catch ( error ) {
				// The text stays selected, so it can be copied by hand.
			}
		}

		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( field.value ).then( copied, fallback );
		} else {
			fallback();
		}
	} );

	// Menus such as Export.
	document.querySelectorAll( '[data-dealroot-menu]' ).forEach( function ( menu ) {
		var toggle = menu.querySelector( '.dealroot-menu__toggle' );
		var list = menu.querySelector( '.dealroot-menu__list' );

		function set( open ) {
			list.hidden = ! open;
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}

		toggle.addEventListener( 'click', function () {
			set( list.hidden );
			if ( ! list.hidden ) {
				var first = list.querySelector( 'a' );
				if ( first ) {
					first.focus();
				}
			}
		} );

		document.addEventListener( 'click', function ( event ) {
			if ( ! list.hidden && ! menu.contains( event.target ) ) {
				set( false );
			}
		} );

		menu.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && ! list.hidden ) {
				set( false );
				toggle.focus();
			}
		} );
	} );

	// Filters that apply as soon as they change.
	document.addEventListener( 'change', function ( event ) {
		var field = event.target;

		if ( ! field.hasAttribute || ! field.hasAttribute( 'data-dealroot-submit' ) || ! field.form ) {
			return;
		}

		var page = field.form.querySelector( 'input[name="paged"]' );
		if ( page ) {
			page.value = '1';
		}

		submit( field.form );
	} );

	// Status changes from the list and the board.
	function count( column, change ) {
		var badge = column ? column.querySelector( '[data-dealroot-count]' ) : null;

		if ( ! badge ) {
			return;
		}

		var value = Math.max( 0, parseInt( badge.textContent.replace( /\D/g, '' ), 10 ) + change ) || 0;
		badge.textContent = numbers ? numbers.format( value ) : String( value );
	}

	function setStatus( select, status, previous ) {
		var data = {
			action: 'dealroot_quick_status',
			nonce: settings.nonce,
			lead: select.getAttribute( 'data-lead' ),
			status: status,
		};

		var ask = 'won' === status
			? askValue( select.getAttribute( 'data-currency' ), select.getAttribute( 'data-value' ) )
			: Promise.resolve( '' );

		return ask.then( function ( value ) {
			if ( null === value ) {
				select.value = previous;
				return;
			}

			if ( 'won' === status && '' !== value ) {
				data.value = value;
			}

			select.disabled = true;
			select.classList.add( 'is-saving' );

			return post( data ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( 'failed' );
				}

				select.disabled = false;
				select.classList.remove( 'is-saving' );
				select.className = select.className.replace( /dealroot-status--\w+/, 'dealroot-status--' + result.data.status );
				select.setAttribute( 'data-status', result.data.status );
				select.value = result.data.status;
				select.title = settings.saved;

				if ( data.value ) {
					select.setAttribute( 'data-value', data.value );
				}

				document.querySelectorAll( '.dealroot-value[data-lead="' + data.lead + '"]' ).forEach( function ( cell ) {
					cell.textContent = '—' === result.data.value && cell.closest( '.dealroot-ticket' ) ? '' : result.data.value;
					cell.classList.toggle( 'dealroot-value--lost', 'lost' === result.data.status && '—' !== result.data.value );
					cell.classList.toggle( 'dealroot-underline', 'won' === result.data.status && '—' !== result.data.value );
				} );

				var ticket = select.closest( '.dealroot-ticket' );
				var target = document.querySelector( '.dealroot-board__column[data-status="' + result.data.status + '"]' );

				if ( ticket && target && ! target.contains( ticket ) ) {
					count( ticket.closest( '.dealroot-board__column' ), -1 );
					target.querySelector( '.dealroot-board__list' ).prepend( ticket );
					count( target, 1 );
				} else if ( ticket && ! target ) {
					// Spam has no column.
					count( ticket.closest( '.dealroot-board__column' ), -1 );
					ticket.remove();
				}
			} );
		} ).catch( function () {
			select.disabled = false;
			select.classList.remove( 'is-saving' );
			select.value = previous;
			window.alert( settings.failed );
		} );
	}

	document.addEventListener( 'change', function ( event ) {
		var select = event.target;

		if ( ! select.classList || ! select.classList.contains( 'dealroot-quick-status' ) ) {
			return;
		}

		setStatus( select, select.value, select.getAttribute( 'data-status' ) );
	} );

	// Board: drag a card to another column.
	var board = document.querySelector( '[data-dealroot-board]' );

	if ( board ) {
		var dragged = null;

		board.addEventListener( 'dragstart', function ( event ) {
			dragged = event.target.closest ? event.target.closest( '.dealroot-ticket' ) : null;

			if ( ! dragged ) {
				return;
			}

			dragged.classList.add( 'is-dragging' );
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData( 'text/plain', dragged.getAttribute( 'data-lead' ) );
		} );

		board.addEventListener( 'dragend', function () {
			if ( dragged ) {
				dragged.classList.remove( 'is-dragging' );
			}
			board.querySelectorAll( '.is-over' ).forEach( function ( column ) {
				column.classList.remove( 'is-over' );
			} );
			dragged = null;
		} );

		board.addEventListener( 'dragover', function ( event ) {
			var column = event.target.closest( '.dealroot-board__column' );

			if ( ! dragged || ! column ) {
				return;
			}

			event.preventDefault();
			event.dataTransfer.dropEffect = 'move';

			board.querySelectorAll( '.is-over' ).forEach( function ( other ) {
				if ( other !== column ) {
					other.classList.remove( 'is-over' );
				}
			} );
			column.classList.add( 'is-over' );
		} );

		board.addEventListener( 'drop', function ( event ) {
			var column = event.target.closest( '.dealroot-board__column' );

			if ( ! dragged || ! column ) {
				return;
			}

			event.preventDefault();
			column.classList.remove( 'is-over' );

			var select = dragged.querySelector( '.dealroot-quick-status' );
			var status = column.getAttribute( 'data-status' );
			var previous = select.getAttribute( 'data-status' );

			if ( status !== previous ) {
				select.value = status;
				setStatus( select, status, previous );
			}
		} );
	}

	// Lead screen: the Won step asks for the amount first.
	document.querySelectorAll( '[data-dealroot-stage]' ).forEach( function ( form ) {
		form.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-dealroot-won]' );

			if ( ! button ) {
				return;
			}

			event.preventDefault();

			askValue( form.getAttribute( 'data-currency' ), form.getAttribute( 'data-value' ) ).then( function ( value ) {
				if ( null === value ) {
					return;
				}

				[ [ 'status', 'won' ], [ 'value', value ] ].forEach( function ( pair ) {
					var input = document.createElement( 'input' );
					input.type = 'hidden';
					input.name = pair[ 0 ];
					input.value = pair[ 1 ];
					form.appendChild( input );
				} );

				form.submit();
			} );
		} );
	} );

	// Icons of the sources: from the server's cache, which loads the missing ones from the websites.
	var icons = {};
	var asking = false;
	var askAgain = false;

	function showIcon( tile, src ) {
		tile.removeAttribute( 'data-dealroot-icon' );

		if ( ! src ) {
			return;
		}

		var image = new window.Image();
		image.onload = function () {
			tile.textContent = '';
			tile.style.backgroundImage = 'url(' + src + ')';
			tile.className = 'dealroot-source-icon has-image';
		};
		image.src = src;
	}

	// Icons the server had in its cache.
	document.querySelectorAll( '[data-dealroot-image]' ).forEach( function ( tile ) {
		var src = tile.getAttribute( 'data-dealroot-image' );

		tile.removeAttribute( 'data-dealroot-image' );
		showIcon( tile, 0 === src.indexOf( 'data:image/' ) ? src : '' );
	} );

	function loadIcons( attempt ) {
		if ( ! settings.icons ) {
			return;
		}

		if ( asking ) {
			askAgain = true;
			return;
		}

		var tiles = {};

		document.querySelectorAll( '[data-dealroot-icon]' ).forEach( function ( tile ) {
			var row = tile.closest( 'tr' );
			var host = tile.getAttribute( 'data-dealroot-icon' );

			if ( row && row.hidden ) {
				return;
			}

			if ( 'string' === typeof icons[ host ] ) {
				showIcon( tile, icons[ host ] );
				return;
			}

			( tiles[ host ] = tiles[ host ] || [] ).push( tile );
		} );

		var hosts = Object.keys( tiles ).slice( 0, 12 );

		if ( ! hosts.length ) {
			return;
		}

		var body = new URLSearchParams();
		body.append( 'action', 'dealroot_site_icons' );
		body.append( '_ajax_nonce', settings.iconsNonce );
		hosts.forEach( function ( host ) {
			body.append( 'hosts[]', host );
		} );

		asking = true;

		window.fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( result ) {
			var more = false;

			asking = false;

			if ( ! result || ! result.success ) {
				return;
			}

			hosts.forEach( function ( host ) {
				var icon = result.data ? result.data[ host ] : '';

				// The server loads a few icons per request and leaves the others for the next one.
				if ( null === icon ) {
					more = true;
					return;
				}

				icons[ host ] = 'string' === typeof icon ? icon : '';
				tiles[ host ].forEach( function ( tile ) {
					showIcon( tile, icons[ host ] );
				} );
			} );

			attempt = attempt || 0;

			if ( askAgain || ( more && attempt < 20 ) ) {
				askAgain = false;
				loadIcons( attempt + 1 );
			}
		} ).catch( function () {
			asking = false;
		} );
	}

	var offer = document.querySelector( '[data-dealroot-icons-offer]' );

	if ( offer ) {
		offer.addEventListener( 'submit', function ( event ) {
			var button = offer.querySelector( 'button' );

			event.preventDefault();
			button.disabled = true;

			post( {
				action: 'dealroot_site_icons',
				_ajax_nonce: settings.iconsNonce,
				enable: 1,
			} ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( 'not saved' );
				}
				settings.icons = true;
				offer.remove();
				loadIcons();
			} ).catch( function () {
				offer.submit();
			} );
		} );
	}

	// Report: ten rows per page; the page stays in the address for the way back from a lead.
	function format( text, values ) {
		return String( text ).replace( /%(\d)\$s/g, function ( match, position ) {
			var value = values[ position - 1 ];
			return numbers && 'number' === typeof value ? numbers.format( value ) : String( value );
		} );
	}

	document.querySelectorAll( '[data-dealroot-paged]' ).forEach( function ( table ) {
		var per = parseInt( table.getAttribute( 'data-dealroot-paged' ), 10 ) || 10;
		var rows = Array.prototype.slice.call( table.tBodies[ 0 ].rows );
		var pages = Math.ceil( rows.length / per );
		var section = table.closest( '.dealroot-report' );
		var nav = section ? section.querySelector( '[data-dealroot-pager]' ) : null;
		var current = 1;

		if ( ! nav || pages < 2 ) {
			return;
		}

		function numbersShown() {
			var list = [];
			var page;

			if ( pages <= 7 ) {
				for ( page = 1; page <= pages; page++ ) {
					list.push( page );
				}
				return list;
			}

			list.push( 1 );
			if ( current > 3 ) {
				list.push( 0 );
			}
			for ( page = Math.max( 2, current - 1 ); page <= Math.min( pages - 1, current + 1 ); page++ ) {
				list.push( page );
			}
			if ( current < pages - 2 ) {
				list.push( 0 );
			}
			list.push( pages );

			return list;
		}

		function button( label, page, text ) {
			var item = document.createElement( 'button' );

			item.type = 'button';
			item.className = 'dealroot-pager__page';
			item.setAttribute( 'data-page', String( page ) );
			item.textContent = text;

			if ( label ) {
				item.setAttribute( 'aria-label', label );
			}

			return item;
		}

		function render() {
			var first = ( current - 1 ) * per + 1;
			var last = Math.min( rows.length, current * per );
			var status = document.createElement( 'span' );
			var list = document.createElement( 'span' );
			var previous = button( settings.previous, current - 1, '\u2039' );
			var next = button( settings.next, current + 1, '\u203A' );

			status.className = 'dealroot-pager__status';
			status.setAttribute( 'aria-live', 'polite' );
			status.textContent = format( settings.range, [ first, last, rows.length ] );

			list.className = 'dealroot-pager__pages';
			previous.disabled = 1 === current;
			previous.classList.add( 'dealroot-pager__step' );
			next.disabled = pages === current;
			next.classList.add( 'dealroot-pager__step' );
			list.appendChild( previous );

			numbersShown().forEach( function ( page ) {
				var item;

				if ( 0 === page ) {
					item = document.createElement( 'span' );
					item.className = 'dealroot-pager__gap';
					item.textContent = '\u2026';
				} else {
					item = button( format( settings.page, [ page ] ), page, numbers ? numbers.format( page ) : String( page ) );
					if ( page === current ) {
						item.setAttribute( 'aria-current', 'page' );
					}
				}

				list.appendChild( item );
			} );

			list.appendChild( next );
			nav.textContent = '';
			nav.appendChild( status );
			nav.appendChild( list );
		}

		function go( page ) {
			current = Math.min( Math.max( 1, page ), pages );

			rows.forEach( function ( row, index ) {
				row.hidden = Math.floor( index / per ) + 1 !== current;
				row.classList.toggle( 'is-last', index === Math.min( rows.length, current * per ) - 1 );
			} );

			render();
			loadIcons();

			if ( window.URL && window.history.replaceState ) {
				var address = new window.URL( window.location.href );

				if ( current > 1 ) {
					address.searchParams.set( 'rp', String( current ) );
				} else {
					address.searchParams.delete( 'rp' );
				}
				window.history.replaceState( window.history.state, '', address.toString() );
			}
		}

		nav.addEventListener( 'click', function ( event ) {
			var item = event.target.closest( '[data-page]' );

			if ( ! item || item.disabled ) {
				return;
			}

			var wanted = parseInt( item.getAttribute( 'data-page' ), 10 );
			var kind = item.classList.contains( 'dealroot-pager__step' ) ? ( wanted < current ? 'previous' : 'next' ) : '';

			go( wanted );

			// Keep the keyboard where it was: on the same arrow, or on the page that is now shown.
			var focus = kind
				? nav.querySelectorAll( '.dealroot-pager__step' )[ 'previous' === kind ? 0 : 1 ]
				: nav.querySelector( '[aria-current="page"]' );

			if ( focus && ! focus.disabled ) {
				focus.focus();
			} else {
				nav.querySelector( '[aria-current="page"]' ).focus();
			}
		} );

		table.classList.add( 'is-paged' );
		nav.hidden = false;
		go( parseInt( new URLSearchParams( window.location.search ).get( 'rp' ), 10 ) || 1 );
	} );

	loadIcons();

	// Settings: show when there are unsaved changes, and which section is in view.
	var options = document.querySelector( '[data-dealroot-settings]' );

	if ( options ) {
		var bar = options.querySelector( '.dealroot-savebar' );
		var note = options.querySelector( '.dealroot-savebar__note' );
		var dirty = false;
		var sending = false;

		// What the form holds, to tell a real change from an event that changed nothing, e.g.
		// a field filled in by a script or a section opened from the menu.
		var state = function () {
			var parts = [];

			new window.FormData( options ).forEach( function ( value, name ) {
				parts.push( name + '=' + ( 'string' === typeof value ? value : value.name ) );
			} );

			return parts.join( '&' );
		};
		var saved = state();

		function changed() {
			dirty = state() !== saved;
			bar.classList.toggle( 'is-dirty', dirty );
			note.hidden = ! dirty;
		}

		// Scripts of the fields may fill in values while the page loads.
		window.addEventListener( 'load', function () {
			saved = state();
			changed();
		} );

		options.addEventListener( 'input', changed );
		options.addEventListener( 'change', changed );
		options.addEventListener( 'submit', function () {
			sending = true;
		} );

		window.addEventListener( 'beforeunload', function ( event ) {
			if ( dirty && ! sending ) {
				event.preventDefault();
				event.returnValue = settings.unsaved || '';
			}
		} );

		// One section at a time, picked in the menu: the page stays short and each section is
		// found where the menu says. All sections stay in the one form, so Save keeps them all.
		var nav = document.querySelector( '.dealroot-settings__nav' );
		var sections = Array.prototype.slice.call( options.querySelectorAll( '.dealroot-settings__section' ) );
		var links = nav ? Array.prototype.slice.call( nav.querySelectorAll( 'a[href^="#dealroot-section-"]' ) ) : [];
		var find = nav ? nav.querySelector( '[data-settings-find]' ) : null;
		var none = options.querySelector( '[data-settings-none]' );

		var sectionOf = function ( id ) {
			var target = id ? document.getElementById( id ) : null;

			return target ? target.closest( '.dealroot-settings__section' ) : null;
		};

		var open = function ( section, scroll ) {
			if ( ! section ) {
				return;
			}

			sections.forEach( function ( item ) {
				item.classList.toggle( 'is-shown', item === section );
			} );

			links.forEach( function ( link ) {
				var current = link.getAttribute( 'href' ) === '#' + section.id;

				link.classList.toggle( 'is-current', current && !! link.closest( 'li' ) );

				if ( current && link.closest( 'li' ) ) {
					link.setAttribute( 'aria-current', 'true' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
			} );

			try {
				window.sessionStorage.setItem( 'dealroot-settings-section', section.id );
			} catch ( error ) {
				// Kept only while the page is open.
			}

			if ( scroll ) {
				window.scrollTo( { top: 0 } );
			}
		};

		if ( sections.length > 1 ) {
			var start = sectionOf( window.location.hash.slice( 1 ) );

			if ( ! start ) {
				try {
					start = sectionOf( window.sessionStorage.getItem( 'dealroot-settings-section' ) );
				} catch ( error ) {
					start = null;
				}
			}

			options.classList.add( 'is-paged' );
			open( start || sections[ 0 ], false );

			// A link into a field, e.g. from a notice, still opens its section.
			if ( start && window.location.hash ) {
				var target = document.getElementById( window.location.hash.slice( 1 ) );

				if ( target ) {
					target.scrollIntoView( { block: 'start' } );
				}
			}

			links.forEach( function ( link ) {
				link.addEventListener( 'click', function ( event ) {
					event.preventDefault();

					if ( find && '' !== find.value ) {
						find.value = '';
						search( '' );
					}

					open( sectionOf( link.getAttribute( 'href' ).slice( 1 ) ), true );
					window.history.replaceState( null, '', link.getAttribute( 'href' ) );
				} );
			} );

			window.addEventListener( 'hashchange', function () {
				open( sectionOf( window.location.hash.slice( 1 ) ), false );
			} );

			// A field the browser refuses shows its section, so the message can be seen.
			options.addEventListener( 'invalid', function ( event ) {
				var section = event.target.closest ? event.target.closest( '.dealroot-settings__section' ) : null;

				if ( section && ! options.classList.contains( 'is-searching' ) ) {
					open( section, false );
				}
			}, true );
		}

		// Find a setting by any word of its label or its explanation, in every section.
		var search = function ( query ) {
			var words = query.toLowerCase().split( /\s+/ ).filter( Boolean );
			var found = 0;

			options.classList.toggle( 'is-searching', words.length > 0 );

			sections.forEach( function ( section ) {
				var title = section.querySelector( 'h2' );
				var whole = words.length > 0 && words.every( function ( word ) {
					return title && -1 !== title.textContent.toLowerCase().indexOf( word );
				} );
				var hits = 0;

				section.querySelectorAll( '.dealroot-setting' ).forEach( function ( row ) {
					var hit = whole || words.every( function ( word ) {
						return -1 !== row.textContent.toLowerCase().indexOf( word );
					} );

					row.classList.toggle( 'is-hidden', words.length > 0 && ! hit );
					hits += hit ? 1 : 0;
				} );

				section.classList.toggle( 'is-found', words.length > 0 && ( whole || hits > 0 ) );
				found += words.length > 0 && ( whole || hits > 0 ) ? 1 : 0;
			} );

			if ( none ) {
				none.hidden = ! words.length || found > 0;
			}
		};

		if ( find ) {
			find.addEventListener( 'input', function () {
				search( find.value );
			} );

			find.addEventListener( 'keydown', function ( event ) {
				if ( 'Escape' === event.key ) {
					find.value = '';
					search( '' );
				}
			} );
		}
	}
	// Quick replies: an empty row only when one more is wanted.
	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest ? event.target.closest( '[data-reply-add]' ) : null;
		var rows = add ? document.querySelectorAll( '.dealroot-replies-edit__row[hidden]' ) : [];

		if ( ! rows.length ) {
			return;
		}

		rows[ 0 ].hidden = false;
		rows[ 0 ].querySelector( 'input' ).focus();
		add.hidden = rows.length < 2;
	} );

	// A question about the leads: the assistant turns it into a query, the numbers come from the site.
	var ask = document.querySelector( '[data-ask]' );

	if ( ask ) {
		var askForm = ask.querySelector( '[data-ask-form]' );
		var question = ask.querySelector( '[data-ask-question]' );
		var askNote = ask.querySelector( '[data-ask-note]' );
		var thread = ask.querySelector( '[data-ask-thread]' );
		var empty = ask.querySelector( '[data-ask-empty]' );
		var clear = ask.querySelector( '[data-ask-clear]' );
		var left = ask.querySelector( '[data-ask-left]' );

		var element = function ( tag, className, text ) {
			var node = document.createElement( tag );

			if ( className ) {
				node.className = className;
			}

			if ( 'string' === typeof text ) {
				node.textContent = text;
			}

			return node;
		};

		var scrollDown = function () {
			thread.scrollTop = thread.scrollHeight;

			// On its own screen the conversation grows with the page, the field stays at the bottom.
			if ( ask.classList.contains( 'dealroot-ask--screen' ) && thread.lastElementChild && ! thread.lastElementChild.hidden ) {
				thread.lastElementChild.scrollIntoView( { block: 'nearest' } );
			}
		};

		// The answer of the assistant as a message: words, figures with bars, and where to go on.
		// The same words with case, spaces and the question mark left out, to see when a title only repeats the question.
		var plain = function ( text ) {
			return String( text || '' ).toLowerCase().replace( /[\s?¿!.,:;]+/g, ' ' ).trim();
		};

		var answerBubble = function ( data, asked ) {
			var rows = data.rows || [];
			var done = data.done && ! rows.length && ! data.error;
			var bubble = element( 'div', 'dealroot-chat__msg dealroot-chat__msg--ai' + ( done ? ' is-done' : '' ) + ( data.error ? ' is-error' : '' ) );
			var showTitle = data.title && ( rows.length || data.total || data.text ) && ! data.done && ! data.error && plain( data.title ) !== plain( asked );
			var showPeriod = data.period && ( rows.length || data.total );

			// Title and period share one line.
			if ( showTitle || showPeriod ) {
				var head = element( 'p', 'dealroot-chat__head' );

				if ( showTitle ) {
					head.appendChild( element( 'span', 'dealroot-chat__title', data.title ) );
				}

				if ( showPeriod ) {
					head.appendChild( element( 'span', 'dealroot-chat__period', data.period ) );
				}

				bubble.appendChild( head );
			}

			if ( data.text ) {
				var words = element( 'p', 'dealroot-chat__text' );

				if ( done ) {
					words.appendChild( element( 'span', 'dashicons dashicons-yes', '' ) ).setAttribute( 'aria-hidden', 'true' );
				}

				// The check of a done order is drawn, not written.
				words.appendChild( document.createTextNode( done ? data.text.replace( /^✓\s*/, '' ) : data.text ) );
				bubble.appendChild( words );
			}

			if ( rows.length ) {
				var list = element( 'ol', 'dealroot-chat__rows' );
				var bars = data.bars || [];
				var most = Math.max.apply( null, [ 0 ].concat( bars ) );

				// Each row on one line: what, a bar, how many.
				rows.forEach( function ( row, index ) {
					var item = element( 'li' );
					var url = ( data.links || [] )[ index ];
					var label = url ? element( 'a', 'dealroot-chat__label', String( row[ 0 ] ) ) : element( 'span', 'dealroot-chat__label', String( row[ 0 ] ) );
					var track = element( 'span', 'dealroot-chat__track' );

					if ( url ) {
						label.href = url;
					}

					label.title = String( row[ 0 ] );
					item.appendChild( label );
					track.setAttribute( 'aria-hidden', 'true' );

					if ( most > 0 && 'number' === typeof bars[ index ] ) {
						var bar = element( 'span', 'dealroot-ask__bar' );

						bar.style.width = Math.max( 2, Math.round( bars[ index ] / most * 100 ) ) + '%';
						track.appendChild( bar );
					}

					item.appendChild( track );
					item.appendChild( element( 'span', 'dealroot-chat__figure', String( row[ 1 ] ) ) );
					list.appendChild( item );
				} );

				bubble.appendChild( list );
			}

			if ( data.total || ( data.link && data.link.url ) ) {
				var foot = element( 'p', 'dealroot-chat__foot' );

				if ( data.total ) {
					foot.appendChild( element( 'span', 'dealroot-chat__total', settings.askTotal.replace( '%s', data.total ) ) );
				}

				if ( data.link && data.link.url ) {
					var go = element( 'a', 'dealroot-chat__link', data.link.label );

					go.href = data.link.url;
					foot.appendChild( go );
				}

				bubble.appendChild( foot );
			}

			return bubble;
		};

		var add = function ( asked, data ) {
			empty.hidden = true;
			clear.hidden = false;
			thread.appendChild( element( 'div', 'dealroot-chat__msg dealroot-chat__msg--me', asked ) );

			if ( data ) {
				thread.appendChild( answerBubble( data, asked ) );
			}
		};

		// The conversation so far, kept for each user.
		try {
			JSON.parse( ask.getAttribute( 'data-ask-history' ) || '[]' ).forEach( function ( item ) {
				add( item.q, item.a );
			} );
		} catch ( error ) {}

		scrollDown();

		askForm.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			var asked = question.value.trim();

			if ( ! asked ) {
				question.focus();
				return;
			}

			add( asked, null );

			var waiting = element( 'div', 'dealroot-chat__msg dealroot-chat__msg--ai is-waiting', settings.asking );

			thread.appendChild( waiting );
			scrollDown();
			question.value = '';
			askNote.textContent = '';
			askForm.querySelector( 'button[type=submit]' ).disabled = true;

			post( { action: 'dealroot_ai_ask', nonce: settings.askNonce, question: asked } ).then( function ( result ) {
				if ( result && result.data && 'string' === typeof result.data.left ) {
					left.textContent = result.data.left;
					left.hidden = ! result.data.left;
				}

				var data = result && result.success ? result.data : {
					text: result && result.data && result.data.message ? result.data.message : settings.aiFailed,
					error: true,
				};

				thread.replaceChild( answerBubble( data, asked ), waiting );
			} ).catch( function () {
				thread.replaceChild( answerBubble( { text: settings.aiFailed, error: true } ), waiting );
			} ).then( function () {
				askForm.querySelector( 'button[type=submit]' ).disabled = false;
				scrollDown();
				question.focus();
			} );
		} );

		clear.addEventListener( 'click', function () {
			post( { action: 'dealroot_ai_ask_clear', nonce: settings.askNonce } ).then( function () {
				thread.querySelectorAll( '.dealroot-chat__msg' ).forEach( function ( message ) {
					message.remove();
				} );
				empty.hidden = false;
				clear.hidden = true;
				question.focus();
			} );
		} );

		// Asking by voice: recorded in the browser, written down by the assistant, then asked.
		var voice = ask.querySelector( '[data-ask-voice]' );

		if ( voice && navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder ) {
			var recorder = null;
			var stopTimer = null;
			var clock = null;
			var voiceTime = voice.querySelector( '[data-ask-voice-time]' );
			var voiceLabel = voice.querySelector( '[data-ask-voice-label]' );
			var askLabel = voiceLabel.textContent;

			// While recording, the button says Stop with the time that has passed.
			var recording = function ( on ) {
				var started = Date.now();

				window.clearInterval( clock );
				voice.classList.toggle( 'is-recording', on );
				voice.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				voice.title = on ? settings.stop : askLabel;
				voiceLabel.textContent = on ? '' : askLabel;
				voiceTime.textContent = on ? settings.stop + ' 0:00' : '';

				if ( on ) {
					clock = window.setInterval( function () {
						var seconds = Math.floor( ( Date.now() - started ) / 1000 );

						voiceTime.textContent = settings.stop + ' ' + Math.floor( seconds / 60 ) + ':' + ( '0' + ( seconds % 60 ) ).slice( -2 );
					}, 500 );
				}
			};

			voice.hidden = false;

			var finish = function ( chunks, type ) {
				var body = new window.FormData();

				body.append( 'action', 'dealroot_ai_listen' );
				body.append( 'nonce', settings.askNonce );
				body.append( 'audio', new window.Blob( chunks, { type: type } ), 'question.' + ( /mp4/.test( type ) ? 'm4a' : 'webm' ) );
				askNote.textContent = settings.listening;
				voice.disabled = true;

				window.fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
					return response.json();
				} ).then( function ( result ) {
					if ( ! result || ! result.success ) {
						throw new Error( result && result.data && result.data.message ? result.data.message : settings.aiFailed );
					}

					question.value = result.data.text;
					askForm.requestSubmit ? askForm.requestSubmit() : askForm.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
				} ).catch( function ( error ) {
					askNote.textContent = error.message || settings.aiFailed;
				} ).then( function () {
					voice.disabled = false;
				} );
			};

			voice.addEventListener( 'click', function () {
				if ( recorder && 'recording' === recorder.state ) {
					recorder.stop();
					return;
				}

				navigator.mediaDevices.getUserMedia( { audio: true } ).then( function ( stream ) {
					var chunks = [];
					var type = window.MediaRecorder.isTypeSupported && window.MediaRecorder.isTypeSupported( 'audio/webm;codecs=opus' ) ? 'audio/webm;codecs=opus' : '';

					recorder = type ? new window.MediaRecorder( stream, { mimeType: type } ) : new window.MediaRecorder( stream );
					recorder.addEventListener( 'dataavailable', function ( event ) {
						if ( event.data && event.data.size ) {
							chunks.push( event.data );
						}
					} );
					recorder.addEventListener( 'stop', function () {
						window.clearTimeout( stopTimer );
						stream.getTracks().forEach( function ( track ) {
							track.stop();
						} );
						recording( false );
						finish( chunks, recorder.mimeType || 'audio/webm' );
					} );

					recorder.start();
					recording( true );
					askNote.textContent = settings.recording;
					stopTimer = window.setTimeout( function () {
						recorder.stop();
					}, 60000 );
				} ).catch( function () {
					askNote.textContent = settings.noMicrophone;
				} );
			} );
		}

		ask.querySelectorAll( '[data-ask-example]' ).forEach( function ( example ) {
			example.addEventListener( 'click', function () {
				question.value = example.textContent.trim();

				// An order is only put into the field, so the name can be changed before it is sent.
				if ( 'fill' === example.getAttribute( 'data-ask-example' ) ) {
					question.focus();
					question.setSelectionRange( question.value.length, question.value.length );
					askNote.textContent = dealrootAdmin.askFill;
					return;
				}

				askForm.requestSubmit ? askForm.requestSubmit() : askForm.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
			} );
		} );
	}

	// Quick replies on a lead: pick a text, change it if needed, send it by email or WhatsApp.
	var reply = document.querySelector( '[data-reply]' );

	if ( reply ) {
		var texts = JSON.parse( reply.querySelector( '[data-reply-texts]' ).getAttribute( 'data-reply-texts' ) || '[]' );
		var subject = reply.querySelector( '[data-reply-subject]' );
		var message = reply.querySelector( '[data-reply-body]' );
		var note = reply.querySelector( '[data-reply-note]' );

		reply.querySelectorAll( '[data-reply-pick]' ).forEach( function ( pick ) {
			pick.addEventListener( 'click', function () {
				var text = texts[ parseInt( pick.getAttribute( 'data-reply-pick' ), 10 ) ];

				reply.querySelectorAll( '[data-reply-pick]' ).forEach( function ( other ) {
					other.classList.toggle( 'is-current', other === pick );
					other.setAttribute( 'aria-pressed', other === pick ? 'true' : 'false' );
				} );

				if ( text ) {
					message.value = text.body;
					if ( subject ) {
						subject.value = text.subject;
					}
				}
			} );
		} );

		// The status bar at the top follows, as if the step had been clicked.
		var markStage = function ( status ) {
			var steps = document.querySelectorAll( '.dealroot-stage__steps li' );
			var reached = false;

			Array.prototype.slice.call( steps ).reverse().forEach( function ( step ) {
				var button = step.querySelector( '.dealroot-stage__step' );
				var current = button && button.value === status;

				step.classList.toggle( 'is-current', current );
				step.classList.toggle( 'is-done', reached );
				if ( button ) {
					button.type = current ? 'button' : 'submit';
					if ( current ) {
						button.setAttribute( 'aria-current', 'step' );
					} else {
						button.removeAttribute( 'aria-current' );
					}
				}
				reached = reached || current;
			} );
		};

		// A hint below the panel, e.g. what customers often take too, becomes what the draft should say.
		reply.querySelectorAll( '[data-hint-add]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var hint = reply.querySelector( '[data-ai-hint]' );

				if ( ! hint ) {
					return;
				}

				hint.value = ( hint.value.trim() ? hint.value.trim() + '; ' : '' ) + button.getAttribute( 'data-hint-add' );
				button.disabled = true;
				hint.focus();
			} );
		} );

		// What was answered goes into the conversation below.
		var thread = document.querySelector( '[data-thread-list]' );
		var addToThread = function ( html ) {
			var empty = document.querySelector( '[data-thread-empty]' );

			if ( thread && html ) {
				thread.insertAdjacentHTML( 'beforeend', html );
			}
			if ( empty ) {
				empty.remove();
			}
		};
		var via = function () {
			return reply.getAttribute( 'data-ai-used' ) ? 'ai' : 'reply';
		};
		var answered = function ( result ) {
			if ( result && result.success ) {
				addToThread( result.data.item );
				if ( 'contacted' === result.data.status && 'new' === reply.getAttribute( 'data-status' ) ) {
					reply.setAttribute( 'data-status', 'contacted' );
					markStage( 'contacted' );
					note.textContent = settings.contacted;
				}
			}
			return result;
		};

		// Written in the email program or on WhatsApp: Dealroot opens it, and notes the text only once the owner says it went out.
		var confirm = reply.querySelector( '[data-reply-confirm]' );
		var pending = null;

		reply.querySelectorAll( '[data-reply-send]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function () {
				var channel = link.getAttribute( 'data-reply-send' );

				if ( 'email' === channel ) {
					link.href = 'mailto:' + reply.getAttribute( 'data-email' ) + '?subject=' + encodeURIComponent( subject ? subject.value : '' ) + '&body=' + encodeURIComponent( message.value );
				} else {
					link.href = reply.getAttribute( 'data-whatsapp' ) + '?text=' + encodeURIComponent( message.value );
				}

				pending = { action: 'dealroot_reply_logged', nonce: settings.nonce, lead: reply.getAttribute( 'data-lead' ), channel: 'email' === channel ? 'mail_app' : 'whatsapp', subject: subject ? subject.value : '', text: message.value, via: via() };

				if ( confirm ) {
					confirm.querySelector( '[data-reply-confirm-text]' ).textContent = 'email' === channel ? settings.sentMail : settings.sentWhatsapp;
					confirm.hidden = false;
				}
			} );
		} );

		if ( confirm ) {
			confirm.querySelector( '[data-reply-confirm-yes]' ).addEventListener( 'click', function () {
				if ( pending ) {
					post( pending ).then( answered ).catch( function () {} );
				}
				pending = null;
				confirm.hidden = true;
			} );
			confirm.querySelector( '[data-reply-confirm-no]' ).addEventListener( 'click', function () {
				pending = null;
				confirm.hidden = true;
			} );
		}

		// An answer noted by mistake leaves the conversation again.
		if ( thread ) {
			thread.addEventListener( 'click', function ( event ) {
				var remove = event.target.closest( '[data-thread-remove]' );

				if ( ! remove ) {
					return;
				}

				remove.disabled = true;
				post( { action: 'dealroot_reply_unlog', nonce: settings.nonce, message: remove.getAttribute( 'data-thread-remove' ) } ).then( function ( result ) {
					if ( result && result.success ) {
						remove.closest( '.dealroot-thread__item' ).remove();
					} else {
						remove.disabled = false;
					}
				} ).catch( function () {
					remove.disabled = false;
				} );
			} );
		}

		// Photos and documents, from the media library or the computer.
		var files = [];
		var fileList = reply.querySelector( '[data-reply-files]' );
		var showFiles = function () {
			fileList.innerHTML = '';
			files.forEach( function ( file, index ) {
				var item = document.createElement( 'li' );
				var remove = document.createElement( 'button' );

				item.textContent = file.name + ' ';
				remove.type = 'button';
				remove.className = 'dealroot-reply__file-remove';
				remove.textContent = '×';
				remove.setAttribute( 'aria-label', settings.removeFile.replace( '%s', file.name ) );
				remove.addEventListener( 'click', function () {
					files.splice( index, 1 );
					showFiles();
				} );
				item.appendChild( remove );
				fileList.appendChild( item );
			} );
		};
		var attach = reply.querySelector( '[data-reply-attach]' );
		var frame = null;

		if ( attach ) {
			// The media library loads after this script.
			window.addEventListener( 'load', function () {
				attach.hidden = ! ( window.wp && window.wp.media );
			} );

			attach.addEventListener( 'click', function () {
				if ( ! ( window.wp && window.wp.media ) ) {
					return;
				}

				if ( ! frame ) {
					frame = window.wp.media( { title: settings.attachTitle, button: { text: settings.attachButton }, multiple: true } );
					frame.on( 'select', function () {
						frame.state().get( 'selection' ).each( function ( attachment ) {
							var data = attachment.toJSON();

							if ( ! files.some( function ( file ) {
								return file.id === data.id;
							} ) ) {
								files.push( { id: data.id, name: data.filename || data.title } );
							}
						} );
						showFiles();
					} );
				}
				frame.open();
			} );
		}

		// Sent by the site, with the files, in the design of its emails.
		var sendEmail = reply.querySelector( '[data-reply-email]' );

		if ( sendEmail ) {
			sendEmail.addEventListener( 'click', function () {
				var data = { action: 'dealroot_reply_email', nonce: settings.nonce, lead: reply.getAttribute( 'data-lead' ), subject: subject ? subject.value : '', text: message.value, via: via() };

				files.forEach( function ( file, index ) {
					data[ 'files[' + index + ']' ] = file.id;
				} );

				sendEmail.disabled = true;
				note.textContent = settings.sending;

				post( data ).then( answered ).then( function ( result ) {
					note.textContent = result && result.data && result.data.message ? result.data.message : settings.aiFailed;
					if ( result && result.success ) {
						files = [];
						if ( fileList ) {
							showFiles();
						}
					}
				} ).catch( function () {
					note.textContent = settings.aiFailed;
				} ).then( function () {
					sendEmail.disabled = false;
				} );
			} );
		}

		// A draft from the AI assistant, written for this lead, in place of the text. It appears
		// word by word as the model writes it; browsers that cannot read a stream get it at once.
		var draft = reply.querySelector( '[data-ai-draft]' );

		if ( draft ) {
			var unpick = function () {
				reply.querySelectorAll( '[data-reply-pick]' ).forEach( function ( other ) {
					other.classList.remove( 'is-current' );
					other.setAttribute( 'aria-pressed', 'false' );
				} );
			};

			var failure = function ( code ) {
				return ( settings.aiErrors && settings.aiErrors[ code ] ) || settings.aiFailed;
			};

			var whole = function ( fields ) {
				return post( Object.assign( { action: 'dealroot_ai_draft' }, fields ) ).then( function ( result ) {
					if ( result && result.success && result.data.draft ) {
						message.value = result.data.draft;
						reply.setAttribute( 'data-ai-used', '1' );
						unpick();
						return true;
					}

					throw new Error( result && result.data && result.data.message ? result.data.message : settings.aiFailed );
				} );
			};

			var streamed = function ( fields ) {
				if ( ! window.fetch || ! window.TextDecoder || ! window.ReadableStream ) {
					return Promise.reject( null );
				}

				return post( Object.assign( { action: 'dealroot_ai_ticket' }, fields ) ).then( function ( result ) {
					if ( ! result || ! result.success ) {
						throw new Error( result && result.data && result.data.message ? result.data.message : settings.aiFailed );
					}

					return window.fetch( result.data.url, {
						method: 'POST',
						body: result.data.ticket,
						headers: { 'Content-Type': 'text/plain' },
						credentials: 'omit',
					} ).catch( function () {
						// The service could not be reached from the browser: no stream.
						throw null;
					} );
				} ).then( function ( response ) {
					if ( ! response.ok || ! response.body ) {
						throw null;
					}

					var reader = response.body.getReader();
					var decoder = new window.TextDecoder();
					var buffer = '';
					var started = false;

					var handle = function ( line ) {
						var event = JSON.parse( line );

						if ( event.error ) {
							// Nothing written yet: the whole draft may still work another way.
							throw started ? new Error( failure( event.error ) ) : ( 'ai_quota' === event.error || 'ai_busy' === event.error ? new Error( failure( event.error ) ) : null );
						}

						if ( 'string' === typeof event.text ) {
							if ( ! started ) {
								started = true;
								message.value = '';
								reply.setAttribute( 'data-ai-used', '1' );
								unpick();
								reply.classList.remove( 'is-writing' );
							}

							message.value += event.text;
							message.scrollTop = message.scrollHeight;
						}

						return !! event.done;
					};

					var read = function () {
						return reader.read().then( function ( chunk ) {
							var done = false;

							buffer += decoder.decode( chunk.value || new Uint8Array(), { stream: ! chunk.done } );

							var lines = buffer.split( '\n' );
							buffer = lines.pop();

							lines.forEach( function ( line ) {
								if ( line.trim() ) {
									done = handle( line ) || done;
								}
							} );

							if ( done ) {
								return true;
							}

							if ( chunk.done ) {
								throw started ? new Error( settings.aiFailed ) : null;
							}

							return read();
						} );
					};

					return read();
				} );
			};

			draft.addEventListener( 'click', function () {
				var hint = reply.querySelector( '[data-ai-hint]' );
				var fields = { nonce: settings.aiNonce, lead: reply.getAttribute( 'data-lead' ), hint: hint ? hint.value : '' };

				draft.disabled = true;
				reply.classList.add( 'is-writing' );
				note.textContent = settings.aiWriting;

				streamed( fields ).catch( function ( error ) {
					if ( error ) {
						throw error;
					}

					return whole( fields );
				} ).then( function () {
					note.textContent = settings.aiDone;
				} ).catch( function ( error ) {
					note.textContent = error && error.message ? error.message : settings.aiFailed;
				} ).then( function () {
					draft.disabled = false;
					reply.classList.remove( 'is-writing' );
				} );
			} );
		}

		reply.querySelector( '[data-reply-copy]' ).addEventListener( 'click', function () {
			var done = function () {
				note.textContent = settings.copied;
			};

			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( message.value ).then( done ).catch( function () {} );
			} else {
				message.select();
				document.execCommand( 'copy' );
				done();
			}
		} );
	}

	// An enquiry in another language, translated for the owner.
	document.querySelectorAll( '[data-translation]' ).forEach( function ( box ) {
		var button = box.querySelector( '[data-translate]' );

		if ( ! button ) {
			return;
		}

		var note = box.querySelector( '[data-translate-note]' );
		var text = box.querySelector( '[data-translate-text]' );

		button.addEventListener( 'click', function () {
			button.disabled = true;
			note.textContent = settings.translating;

			post( { action: 'dealroot_ai_translate', nonce: settings.aiNonce, lead: box.getAttribute( 'data-lead' ) } ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : settings.aiFailed );
				}

				text.textContent = result.data.text;
				text.hidden = false;
				note.textContent = '';
				button.hidden = true;
			} ).catch( function ( error ) {
				note.textContent = error.message || settings.aiFailed;
				button.disabled = false;
			} );
		} );
	} );

	// A request about personal data, started in the privacy tools of WordPress.
	document.querySelectorAll( '[data-privacy]' ).forEach( function ( box ) {
		var button = box.querySelector( '[data-privacy-start]' );

		if ( ! button ) {
			return;
		}

		var note = box.querySelector( '[data-privacy-note]' );

		button.addEventListener( 'click', function () {
			button.disabled = true;

			post( { action: 'dealroot_privacy_request', nonce: box.getAttribute( 'data-nonce' ), lead: box.getAttribute( 'data-lead' ) } ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : settings.aiFailed );
				}

				var link = document.createElement( 'a' );
				link.href = result.data.url;
				link.textContent = settings.privacyTools;
				note.textContent = result.data.message + ' ';
				note.appendChild( link );
				button.hidden = true;
			} ).catch( function ( error ) {
				note.textContent = error.message || settings.aiFailed;
				button.disabled = false;
			} );
		} );
	} );

	// A pasted conversation fills in the form of a new lead.
	document.querySelectorAll( '[data-paste]' ).forEach( function ( box ) {
		var button = box.querySelector( '[data-paste-read]' );
		var note = box.querySelector( '[data-paste-note]' );
		var text = box.querySelector( '[data-paste-text]' );

		button.addEventListener( 'click', function () {
			button.disabled = true;
			note.textContent = settings.aiReading;

			post( { action: 'dealroot_ai_conversation', nonce: box.getAttribute( 'data-nonce' ), text: text.value } ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : settings.aiFailed );
				}

				var fill = { name: result.data.name, email: result.data.email, phone: result.data.phone, source: result.data.source, value: result.data.value, message: result.data.message };

				Object.keys( fill ).forEach( function ( key ) {
					var input = document.getElementById( 'dealroot-' + key );

					if ( input && fill[ key ] && ! input.value ) {
						input.value = fill[ key ];
					}
				} );

				var channel = document.getElementById( 'dealroot-channel' );
				if ( channel && result.data.channel ) {
					channel.value = result.data.channel;
				}

				var summary = document.getElementById( 'dealroot-note' );
				if ( summary && result.data.summary && ! summary.value ) {
					summary.value = result.data.summary;
				}

				note.textContent = settings.aiFilled;
			} ).catch( function ( error ) {
				note.textContent = error.message || settings.aiFailed;
			} ).then( function () {
				button.disabled = false;
			} );
		} );
	} );

	// The own key of a language model provider, in the settings.
	document.querySelectorAll( '[data-own-model]' ).forEach( function ( box ) {
		var note = box.querySelector( '[data-own-note]' );
		var provider = box.querySelector( '[data-own-provider]' );
		var model = box.querySelector( '[data-own-model-name]' );
		var outside = box.querySelector( '[data-own-outside]' );

		var send = function ( fields, button ) {
			button.disabled = true;
			note.textContent = settings.ownChecking;

			post( Object.assign( { action: 'dealroot_own_model', nonce: box.getAttribute( 'data-nonce' ) }, fields ) ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : settings.aiFailed );
				}

				window.location.reload();
			} ).catch( function ( error ) {
				note.textContent = error.message || settings.aiFailed;
				button.disabled = false;
			} );
		};

		if ( provider ) {
			var update = function () {
				var option = provider.options[ provider.selectedIndex ];

				model.placeholder = option.getAttribute( 'data-model' );
				outside.hidden = ! option.getAttribute( 'data-outside' );
			};

			provider.addEventListener( 'change', update );
			update();

			box.querySelector( '[data-own-save]' ).addEventListener( 'click', function ( event ) {
				send( { provider: provider.value, model: model.value, key: box.querySelector( '[data-own-key]' ).value }, event.currentTarget );
			} );
		}

		var remove = box.querySelector( '[data-own-remove]' );

		if ( remove ) {
			remove.addEventListener( 'click', function () {
				send( { remove: 1 }, remove );
			} );
		}
	} );
} )();

// The advice on the overview as tabs: one panel at a time, the last one chosen is kept.
( function () {
	var advice = document.querySelector( '[data-advice]' );

	if ( ! advice ) {
		return;
	}

	var panels = Array.prototype.filter.call( advice.children, function ( child ) {
		return child.classList.contains( 'dealroot-panel' ) && child.querySelector( 'h2' );
	} );

	if ( panels.length < 2 ) {
		return;
	}

	var key = 'dealroot-advice-tab';
	var list = document.createElement( 'div' );
	var tabs = [];
	var saved = '';

	try {
		saved = window.localStorage.getItem( key ) || '';
	} catch ( error ) {
		saved = '';
	}

	list.className = 'dealroot-advice__tabs';
	list.setAttribute( 'role', 'tablist' );
	list.setAttribute( 'aria-label', advice.getAttribute( 'aria-label' ) || '' );

	var show = function ( index, focus ) {
		tabs.forEach( function ( tab, position ) {
			var current = position === index;

			tab.setAttribute( 'aria-selected', current ? 'true' : 'false' );
			tab.tabIndex = current ? 0 : -1;
			panels[ position ].hidden = ! current;
		} );

		if ( focus ) {
			tabs[ index ].focus();
		}

		try {
			window.localStorage.setItem( key, tabs[ index ].getAttribute( 'data-key' ) );
		} catch ( error ) {
			// Kept only while the page is open.
		}
	};

	panels.forEach( function ( panel, index ) {
		var title = panel.querySelector( 'h2' );
		var tab = document.createElement( 'button' );
		var id = panel.id || ( 'dealroot-advice-' + index );

		panel.id = id;
		panel.setAttribute( 'role', 'tabpanel' );
		panel.classList.add( 'dealroot-advice__panel' );

		tab.type = 'button';
		tab.className = 'dealroot-advice__tab';
		tab.id = id + '-tab';
		tab.textContent = title.textContent.trim();
		tab.setAttribute( 'role', 'tab' );
		tab.setAttribute( 'aria-controls', id );
		tab.setAttribute( 'data-key', panel.className.split( ' ' ).filter( function ( name ) {
			return 0 === name.indexOf( 'dealroot-' ) && 'dealroot-panel' !== name && 'dealroot-advice__panel' !== name;
		} )[ 0 ] || id );
		panel.setAttribute( 'aria-labelledby', tab.id );

		tab.addEventListener( 'click', function () {
			show( index, false );
		} );

		tab.addEventListener( 'keydown', function ( event ) {
			var next = { ArrowRight: 1, ArrowLeft: -1 }[ event.key ];

			if ( next ) {
				event.preventDefault();
				show( ( index + next + tabs.length ) % tabs.length, true );
			}
		} );

		tabs.push( tab );
		list.appendChild( tab );
	} );

	advice.insertBefore( list, advice.firstChild );
	advice.classList.add( 'has-tabs' );

	var start = tabs.findIndex( function ( tab ) {
		return tab.getAttribute( 'data-key' ) === saved;
	} );

	// A link to a panel, e.g. #dealroot-pro-ads, or to a part of it opens its tab.
	var linked = function () {
		var target = window.location.hash ? document.getElementById( window.location.hash.slice( 1 ) ) : null;

		return target ? panels.findIndex( function ( panel ) {
			return panel.contains( target );
		} ) : -1;
	};

	if ( linked() >= 0 ) {
		start = linked();
	}

	// A panel that warns about something, e.g. ads that cost money without enquiries, is marked on
	// its tab and opens first.
	panels.forEach( function ( panel, index ) {
		if ( panel.hasAttribute( 'data-alert' ) ) {
			tabs[ index ].classList.add( 'has-alert' );

			if ( ! window.location.hash ) {
				start = index;
			}
		}
	} );

	show( start >= 0 ? start : 0, false );

	// The browser looked for the part while its tab was still hidden.
	if ( linked() >= 0 ) {
		document.getElementById( window.location.hash.slice( 1 ) ).scrollIntoView( { block: 'start' } );
	}

	window.addEventListener( 'hashchange', function () {
		var index = linked();

		if ( index >= 0 ) {
			show( index, false );
			document.getElementById( window.location.hash.slice( 1 ) ).scrollIntoView( { block: 'start' } );
		}
	} );
} )();

// Explanations of column names: shown on hover and on focus, outside tables that scroll.
( function () {
	var tip = null;

	var hide = function () {
		if ( tip ) {
			tip.remove();
			tip = null;
		}
	};

	var show = function ( target ) {
		var box = target.getBoundingClientRect();

		hide();
		tip = document.createElement( 'div' );
		tip.className = 'dealroot-tip-box';
		tip.setAttribute( 'role', 'tooltip' );
		tip.textContent = target.getAttribute( 'data-hint' );
		document.body.appendChild( tip );

		var width = tip.offsetWidth;
		var left = Math.min( Math.max( 8, box.left + box.width / 2 - width / 2 ), document.documentElement.clientWidth - width - 8 );

		tip.style.left = ( left + window.scrollX ) + 'px';
		tip.style.top = ( box.bottom + window.scrollY + 8 ) + 'px';
	};

	[ 'mouseover', 'focusin' ].forEach( function ( type ) {
		document.addEventListener( type, function ( event ) {
			var target = event.target.closest ? event.target.closest( '[data-hint]' ) : null;

			if ( target ) {
				show( target );
			}
		} );
	} );

	[ 'mouseout', 'focusout' ].forEach( function ( type ) {
		document.addEventListener( type, function ( event ) {
			if ( event.target.closest && event.target.closest( '[data-hint]' ) ) {
				hide();
			}
		} );
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key ) {
			hide();
		}
	} );
	window.addEventListener( 'scroll', hide, true );
} )();

// Asks before a lead is deleted for good.
( function () {
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-dealroot-confirm]' );

		if ( button && ! window.confirm( button.getAttribute( 'data-dealroot-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
} )();

// Opens a lead with a click anywhere in its row, not only on the name.
( function () {
	'use strict';

	var skip = 'a, button, input, select, textarea, label, summary, details, .row-actions, .check-column';

	document.addEventListener( 'click', function ( event ) {
		var row = event.target.closest( '.dealroot-leads tbody tr' );

		if ( ! row || event.target.closest( skip ) ) {
			return;
		}

		if ( window.getSelection && '' !== String( window.getSelection() ) ) {
			return;
		}

		var link = row.querySelector( 'a.row-title' );

		if ( ! link ) {
			return;
		}

		if ( event.ctrlKey || event.metaKey || 1 === event.button ) {
			window.open( link.href, '_blank' );
			return;
		}

		window.location.href = link.href;
	} );
} )();
