/**
 * Live screen: visitors on the site now, refreshed every few seconds.
 *
 * @package Dealroot
 */
( function () {
	'use strict';

	var root = document.querySelector( '[data-dealroot-live]' );
	var config = window.dealrootLive;

	if ( ! root || ! config || ! window.fetch ) {
		return;
	}

	var text = config.strings;
	var known = null;
	var seenLeads = {};
	var events = [];
	var failures = 0;
	var timer = 0;
	var busy = false;
	var nonce = config.nonce;

	function el( name, className, content ) {
		var node = document.createElement( name );

		if ( className ) {
			node.className = className;
		}
		if ( undefined !== content ) {
			node.textContent = content;
		}

		return node;
	}

	function format( pattern ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var index = 0;

		return pattern.replace( /%(\d)\$s|%s|%d/g, function ( match, position ) {
			return String( position ? args[ position - 1 ] : args[ index++ ] );
		} );
	}

	function ago( seconds ) {
		return seconds < 60 ? text.justNow : format( text.minutes, Math.floor( seconds / 60 ) );
	}

	function arrival( visitor ) {
		return 'direct' === visitor.channel || ! visitor.channel ? format( text.opened, who( visitor ), visitor.title ) : format( text.arrived, who( visitor ), visitor.way, visitor.title );
	}

	function who( visitor ) {
		return visitor.where ? format( text.from, visitor.where ) : text.someone;
	}

	// What changed since the last update, as lines of the feed.
	function compare( visitors, leads ) {
		var now = {};

		visitors.forEach( function ( visitor ) {
			var before = known && known[ visitor.id ];

			now[ visitor.id ] = visitor;

			// On the first update, how the people already here arrived, at the time they did.
			if ( ! known ) {
				add( 'arrived', arrival( visitor ), '', Date.now() - visitor.since * 1000 );
				if ( visitor.state ) {
					add( visitor.state, format( 'sent' === visitor.state ? text.sent : text.fills, who( visitor ), visitor.form ) );
				}
				return;
			}

			if ( ! before ) {
				add( 'arrived', arrival( visitor ) );
			} else if ( visitor.state !== before.state && 'filling' === visitor.state ) {
				add( 'filling', format( text.fills, who( visitor ), visitor.form ) );
			} else if ( visitor.state !== before.state && 'sent' === visitor.state ) {
				add( 'sent', format( text.sent, who( visitor ), visitor.form ) );
			} else if ( visitor.page !== before.page ) {
				add( 'moved', format( text.moved, who( visitor ), visitor.title ) );
			} else if ( visitor.section && visitor.section !== before.section ) {
				add( 'moved', format( text.scrolled, who( visitor ), visitor.section ) );
			}

			if ( before && visitor.nudged && ( visitor.nudged !== before.nudged || visitor.nudge !== before.nudge ) ) {
				add( 'clicked' === visitor.nudged ? 'sent' : 'nudge', format( 'clicked' === visitor.nudged ? text.clicked : text.saw, who( visitor ), visitor.nudge ) );
			}
		} );

		if ( known ) {
			Object.keys( known ).forEach( function ( id ) {
				if ( ! now[ id ] ) {
					add( 'left', format( text.left, who( known[ id ] ) ) );
				}
			} );
		}

		leads.slice().reverse().forEach( function ( lead ) {
			if ( ! seenLeads[ lead.id ] ) {
				seenLeads[ lead.id ] = true;
				add( 'lead', format( text.lead, lead.name, lead.form ) + ( lead.place ? ' (' + lead.place + ')' : '' ), lead.url, Date.now() - lead.since * 1000 );
			}
		} );

		known = now;
	}

	function add( kind, line, url, time ) {
		events.unshift( { kind: kind, line: line, url: url || '', time: time || Date.now() } );
		events.sort( function ( a, b ) {
			return b.time - a.time;
		} );
		events = events.slice( 0, 40 );
	}

	function renderFeed() {
		var list = root.querySelector( '[data-live-events]' );

		list.textContent = '';

		if ( ! events.length ) {
			list.appendChild( el( 'li', 'dealroot-live__event is-quiet', text.nothing ) );
			return;
		}

		events.forEach( function ( event, index ) {
			var item = el( 'li', 'dealroot-live__event is-' + event.kind + ( 0 === index && Date.now() - event.time < config.refresh + 2000 ? ' is-new' : '' ) );
			var time = el( 'time', '', ago( Math.round( ( Date.now() - event.time ) / 1000 ) ) );
			var line = el( 'span', 'dealroot-live__line', event.line );

			item.appendChild( el( 'span', 'dealroot-live__marker' ) );
			item.appendChild( line );

			if ( event.url ) {
				var link = el( 'a', '', text.openLead );
				link.href = event.url;
				item.appendChild( link );
			}

			item.appendChild( time );
			list.appendChild( item );
		} );
	}

	// Small pictures of the device and of the way the visitor came. Fixed markup, no data in it.
	var ICONS = {
		desktop: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="7" y="4" width="26" height="18" rx="2"/><rect x="10" y="7" width="20" height="12" rx="1" class="is-screen"/><path d="M3 25h34l-2.5 3h-29z"/></svg>',
		tablet: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="9" y="2" width="22" height="28" rx="3"/><rect x="11.5" y="5" width="17" height="21" rx="1" class="is-screen"/><circle cx="20" cy="28" r="1"/></svg>',
		mobile: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="13" y="1" width="14" height="30" rx="3"/><rect x="15" y="5" width="10" height="21" rx="1" class="is-screen"/><circle cx="20" cy="28.5" r="1"/></svg>',
		iphone: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="13" y="1" width="14" height="30" rx="3.6"/><rect x="14.2" y="2.2" width="11.6" height="27.6" rx="2.6" class="is-screen"/><rect x="18" y="3.6" width="4" height="1.5" rx="0.75"/></svg>',
		android: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="13" y="1" width="14" height="30" rx="2.2"/><rect x="14" y="2" width="12" height="28" rx="1.4" class="is-screen"/><circle cx="20" cy="4" r="0.8"/></svg>',
		ipad: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="9" y="2" width="22" height="28" rx="2.6"/><rect x="10.6" y="3.6" width="18.8" height="24.8" rx="1.4" class="is-screen"/></svg>',
		mac: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="6" y="3" width="28" height="19.4" rx="1.6"/><rect x="7.2" y="4.2" width="25.6" height="17" rx="0.6" class="is-screen"/><rect x="18" y="4.2" width="4" height="1.3" rx="0.5"/><path d="M2 23.2h36v0.6a2.4 2.4 0 0 1-2.4 2.4H4.4A2.4 2.4 0 0 1 2 23.8z"/><rect x="17" y="23.2" width="6" height="0.9" rx="0.45" class="is-cut"/></svg>',
		laptop: '<svg viewBox="0 0 40 32" aria-hidden="true"><rect x="6" y="3" width="28" height="19.4" rx="1.2"/><rect x="7.8" y="4.8" width="24.4" height="15.4" rx="0.4" class="is-screen"/><path d="M1.5 23.2h37l-2 3.2H3.5z"/></svg>',
		search: '<svg viewBox="0 0 16 16" aria-hidden="true"><circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5 14 14"/></svg>',
		social: '<svg viewBox="0 0 16 16" aria-hidden="true"><circle cx="4" cy="8" r="2"/><circle cx="12" cy="4" r="2"/><circle cx="12" cy="12" r="2"/><path d="m5.8 7 4.4-2M5.8 9l4.4 2"/></svg>',
		ad: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M2 6.5v3h2.5L10 13V3L4.5 6.5z"/><path d="M12.5 6a3 3 0 0 1 0 4"/></svg>',
		email: '<svg viewBox="0 0 16 16" aria-hidden="true"><rect x="2" y="3.5" width="12" height="9" rx="1.5"/><path d="m2.5 4.5 5.5 4 5.5-4"/></svg>',
		link: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M6.5 9.5 9.5 6.5M7 4.5l1.3-1.3a2.5 2.5 0 0 1 3.5 3.5L10.5 8M9 11.5l-1.3 1.3a2.5 2.5 0 0 1-3.5-3.5L5.5 8"/></svg>',
		direct: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8.5 4.5 12 8l-3.5 3.5"/></svg>',
		ai: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.5 9.3 6.7 13.5 8l-4.2 1.3L8 13.5 6.7 9.3 2.5 8l4.2-1.3z"/></svg>',
	};

	function icon( name, className ) {
		var node = el( 'span', className );
		node.innerHTML = ICONS[ name ] || ICONS.desktop;
		return node;
	}

	function wayIcon( visitor ) {
		if ( visitor.paid ) {
			return 'ad';
		}

		return {
			organic_search: 'search',
			organic_social: 'social',
			email: 'email',
			referral: 'link',
			affiliate: 'link',
			ai_assistant: 'ai',
		}[ visitor.channel ] || 'direct';
	}

	// The time as a clock, 0:07 or 12:40, or 1:02:15 after an hour.
	function clock( seconds ) {
		var s = Math.max( 0, Math.floor( seconds ) );
		var h = Math.floor( s / 3600 );
		var m = Math.floor( s / 60 ) % 60;
		var rest = ( s % 60 < 10 ? '0' : '' ) + ( s % 60 );

		return h ? h + ':' + ( m < 10 ? '0' : '' ) + m + ':' + rest : m + ':' + rest;
	}

	// What this screen learned about each visitor while it is open: when they opened the
	// page they are on, and the pages before it.
	var paths = {};

	function follow( visitor ) {
		var path = paths[ visitor.id ];
		var now = Date.now();

		if ( ! path ) {
			// Only a visitor on their first page tells when they opened it.
			path = paths[ visitor.id ] = {
				page: visitor.page,
				at: visitor.pages <= 1 ? now - visitor.since * 1000 : 0,
				arrived: now - visitor.since * 1000,
				trail: [],
				seen: visitor.seen,
				fast: false,
			};
		} else if ( path.page !== visitor.page ) {
			path.trail.unshift( path.title );
			path.trail = path.trail.slice( 0, 3 );
			path.page = visitor.page;
			// The page reported itself when it opened, that many seconds ago.
			path.at = now - visitor.seen * 1000;
		}

		// The server knows when the page was opened, also for visitors who were here before
		// this screen opened. Kept once known, so the clock does not jump between updates.
		if ( visitor.onPage >= 0 && ( ! path.at || path.known !== visitor.page ) ) {
			path.at = now - visitor.onPage * 1000;
			path.known = visitor.page;
		}

		// A page that reported since this screen opened knows it is watched, and from then on
		// reports every few seconds while it is in front.
		if ( visitor.seen < path.seen ) {
			path.fast = true;
		}

		path.seen = visitor.seen;
		path.title = visitor.title;

		return path;
	}

	// What the visitor does now, in one word or two. A page in a background tab does not
	// report: one that is watched goes quiet within seconds, any other after a minute and a half.
	function status( visitor, path ) {
		if ( 'sent' === visitor.state ) {
			return { key: 'sent', label: text.done };
		}
		if ( visitor.seen > ( path.fast ? 20 : 100 ) ) {
			return { key: 'away', label: text.away };
		}
		if ( 'filling' === visitor.state ) {
			return { key: 'filling', label: text.writing };
		}

		return { key: 'reading', label: text.reading };
	}

	function renderList( visitors ) {
		var list = root.querySelector( '[data-live-list]' );
		var empty = root.querySelector( '[data-live-empty]' );
		var ids = {};
		var shown = {};

		// Cards stay as they are while nothing on them changes, so an open menu, the focus
		// and the pointer over a button are not lost with each update.
		Array.prototype.forEach.call( list.children, function ( card ) {
			shown[ card.getAttribute( 'data-id' ) ] = card;
		} );

		empty.hidden = visitors.length > 0;

		if ( ! empty.firstChild ) {
			var open = el( 'a', '', text.look );

			open.href = text.site;
			open.target = '_blank';
			open.rel = 'noopener';
			empty.appendChild( document.createTextNode( text.nobody + ' ' ) );
			empty.appendChild( open );
		}

		visitors.forEach( function ( visitor ) {
			var path = follow( visitor );
			var now = status( visitor, path );
			var sign = JSON.stringify( [ now.key, visitor.staff, visitor.c, visitor.where, visitor.title, visitor.section, visitor.page, visitor.form, visitor.way, visitor.paid, visitor.pages, visitor.kind, visitor.browser, visitor.device, visitor.look, visitor.nudged, visitor.nudge, visitor.recording || '', path.at, path.trail ] );

			ids[ visitor.id ] = true;

			if ( shown[ visitor.id ] && shown[ visitor.id ].getAttribute( 'data-sign' ) === sign ) {
				list.appendChild( shown[ visitor.id ] );
				delete shown[ visitor.id ];
				return;
			}

			var item = el( 'li', 'dealroot-live__visitor is-' + now.key + ( visitor.staff ? ' is-staff' : '' ) );
			var device = el( 'div', 'dealroot-live__device' );
			var body = el( 'div', 'dealroot-live__body' );

			item.setAttribute( 'data-id', visitor.id );
			item.setAttribute( 'data-sign', sign );

			device.appendChild( icon( visitor.look || visitor.device, 'dealroot-live__device-icon' ) );
			device.appendChild( el( 'span', 'dealroot-live__device-name', visitor.kind || '' ) );
			device.title = [ visitor.kind, visitor.browser ].filter( Boolean ).join( ', ' );
			item.appendChild( device );

			var head = el( 'div', 'dealroot-live__visitor-head' );
			var place = el( 'strong', 'dealroot-live__place' );

			if ( visitor.c ) {
				place.appendChild( el( 'span', 'dealroot-map__code', visitor.c ) );
			}
			place.appendChild( document.createTextNode( visitor.where || text.someone ) );
			head.appendChild( place );

			if ( visitor.staff ) {
				var you = el( 'span', 'dealroot-live__you', text.you );
				you.title = text.youTitle;
				head.appendChild( you );
			}

			var pill = el( 'span', 'dealroot-live__status is-' + now.key );
			pill.appendChild( el( 'span', 'dealroot-live__dot' ) );
			pill.appendChild( document.createTextNode( now.label ) );
			head.appendChild( pill );
			body.appendChild( head );

			var page = el( 'p', 'dealroot-live__page' );
			if ( visitor.state ) {
				page.textContent = visitor.form || visitor.title;
				page.title = visitor.title;
			} else {
				page.textContent = visitor.title;
				page.title = visitor.page;
			}
			body.appendChild( page );

			if ( visitor.section && ! visitor.state ) {
				body.appendChild( el( 'p', 'dealroot-live__section', format( text.section, visitor.section ) ) );
			}

			var where = el( 'p', 'dealroot-live__path' );
			where.appendChild( el( 'span', 'dealroot-live__url', visitor.page ) );
			if ( path.at ) {
				var onPage = el( 'span', 'dealroot-live__tick' );
				onPage.setAttribute( 'data-from', String( path.at ) );
				onPage.setAttribute( 'data-pattern', text.onPage );
				where.appendChild( onPage );
			}
			body.appendChild( where );

			if ( path.trail.length ) {
				body.appendChild( el( 'p', 'dealroot-live__trail', format( text.before, path.trail.join( ' ← ' ) ) ) );
			}

			var facts = el( 'div', 'dealroot-live__chips' );
			var way = el( 'span', 'dealroot-live__chip' + ( visitor.paid ? ' is-paid' : '' ) );
			way.appendChild( icon( wayIcon( visitor ), 'dealroot-live__chip-icon' ) );
			way.appendChild( document.createTextNode( visitor.way ) );
			facts.appendChild( way );

			var onSite = el( 'span', 'dealroot-live__chip dealroot-live__tick' );
			onSite.setAttribute( 'data-from', String( path.arrived ) );
			onSite.setAttribute( 'data-pattern', text.onSite );
			facts.appendChild( onSite );

			if ( visitor.pages > 1 ) {
				facts.appendChild( el( 'span', 'dealroot-live__chip', format( text.pages, visitor.pages ) ) );
			}
			body.appendChild( facts );

			if ( visitor.nudged ) {
				var nudge = el( 'p', 'dealroot-live__nudge is-' + visitor.nudged );
				nudge.appendChild( el( 'span', 'dealroot-live__badge', 'clicked' === visitor.nudged ? text.clickedShort : text.sawShort ) );
				nudge.appendChild( document.createTextNode( ' ' + visitor.nudge ) );
				body.appendChild( nudge );
			}

			var actions = el( 'div', 'dealroot-live__actions' );
			if ( config.pushes && config.pushes.length ) {
				actions.appendChild( sender( visitor ) );
			}
			body.appendChild( actions );
			item.appendChild( body );

			if ( shown[ visitor.id ] ) {
				list.replaceChild( item, shown[ visitor.id ] );
				delete shown[ visitor.id ];
			}
			list.appendChild( item );

			// Add-ons add their own actions to a visitor, e.g. watching the recording.
			document.dispatchEvent( new CustomEvent( 'dealroot:live-visitor', { detail: { item: item, visitor: visitor } } ) );
		} );

		Object.keys( shown ).forEach( function ( id ) {
			list.removeChild( shown[ id ] );
		} );

		tick();
	}

	// The clocks of the cards go on every second between two updates.
	function tick() {
		var now = Date.now();

		root.querySelectorAll( '.dealroot-live__tick[data-from]' ).forEach( function ( node ) {
			node.textContent = format( node.getAttribute( 'data-pattern' ), clock( ( now - Number( node.getAttribute( 'data-from' ) ) ) / 1000 ) );
		} );
	}

	window.setInterval( tick, 1000 );

	// A message to this visitor, e.g. a nudge of Dealroot Pro, shown on their screen within
	// a few seconds.
	var open = '';

	function sender( visitor ) {
		var box = el( 'div', 'dealroot-live__send' );
		var toggle = el( 'button', 'button-link', text.send );
		var menu = el( 'div', 'dealroot-live__menu' );

		toggle.type = 'button';
		toggle.setAttribute( 'aria-expanded', open === visitor.id ? 'true' : 'false' );
		menu.hidden = open !== visitor.id;

		toggle.addEventListener( 'click', function () {
			open = open === visitor.id ? '' : visitor.id;
			menu.hidden = open !== visitor.id;
			toggle.setAttribute( 'aria-expanded', menu.hidden ? 'false' : 'true' );
		} );

		config.pushes.forEach( function ( push ) {
			var choice = el( 'button', 'dealroot-live__choice', push.label );
			choice.type = 'button';
			choice.addEventListener( 'click', function () {
				var body = new URLSearchParams();
				body.append( 'action', 'dealroot_live_push' );
				body.append( 'nonce', config.nonce );
				body.append( 'visitor', visitor.id );
				body.append( 'push', push.id );
				open = '';
				menu.hidden = true;

				window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
					return response.json();
				} ).then( function ( result ) {
					add( result && result.success ? 'pushed' : 'left', result && result.success ? format( text.pushed, push.label, who( visitor ) ) : text.notSent );
					renderFeed();
				} ).catch( function () {} );
			} );
			menu.appendChild( choice );
		} );

		box.appendChild( toggle );
		box.appendChild( menu );

		return box;
	}

	function renderFacts( visitors ) {
		var count = visitors.length;

		root.querySelector( '[data-live-count]' ).textContent = count.toLocaleString();

		// The number next to "Live" in the menu of Dealroot.
		document.querySelectorAll( '[data-dealroot-live-count]' ).forEach( function ( badge ) {
			badge.textContent = count.toLocaleString();
			badge.hidden = 0 === count;
		} );
		root.querySelector( '[data-live-now]' ).textContent = text.now;
		root.querySelector( '[data-live-filling]' ).textContent = visitors.filter( function ( v ) {
			return 'filling' === v.state;
		} ).length;
		root.querySelector( '[data-live-ads]' ).textContent = visitors.filter( function ( v ) {
			return v.paid;
		} ).length;
		root.querySelector( '[data-live-mobile]' ).textContent = visitors.filter( function ( v ) {
			return 'mobile' === v.device;
		} ).length;
		root.classList.toggle( 'is-empty', 0 === count );
	}

	// One point per place: visitors now, how many fill in a form, how many sent one.
	function renderMap( visitors ) {
		if ( ! window.dealrootMapUpdate ) {
			return;
		}

		var places = {};

		visitors.forEach( function ( visitor ) {
			var key = visitor.c + '|' + visitor.city;

			if ( ! visitor.c ) {
				return;
			}

			if ( ! places[ key ] ) {
				places[ key ] = { c: visitor.c, name: visitor.where, area: visitor.city ? visitor.place.replace( visitor.city + ', ', '' ) : '', lat: visitor.lat, lon: visitor.lon, v: 0, l: 0, w: 0, url: '' };
			}

			places[ key ].v++;
			places[ key ].l += 'filling' === visitor.state ? 1 : 0;
			places[ key ].w += 'sent' === visitor.state ? 1 : 0;
		} );

		window.dealrootMapUpdate( Object.keys( places ).map( function ( key ) {
			return places[ key ];
		} ).sort( function ( a, b ) {
			return b.v - a.v;
		} ) );
	}

	// The visitors still there. A closed page says so as it closes, and its last sign is then set
	// back to just before the end, so it leaves within two seconds, while a next page of the
	// site has time to load. A page that reports every few seconds and has been quiet for three
	// quarters of a minute was closed without a word.
	function present( all ) {
		var ids = {};

		all.forEach( function ( visitor ) {
			ids[ visitor.id ] = true;
		} );
		Object.keys( paths ).forEach( function ( id ) {
			if ( ! ids[ id ] ) {
				delete paths[ id ];
			}
		} );

		return all.filter( function ( visitor ) {
			var path = paths[ visitor.id ];

			return visitor.seen < 147 && ! ( path && path.fast && visitor.seen > 45 && visitor.seen < 140 );
		} );
	}

	function post( action, data ) {
		var body = new URLSearchParams();

		body.append( 'action', action );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } );
	}

	// A screen left open overnight outlives its nonce; it gets a new one and goes on, instead of
	// staying empty until the page is opened again.
	function renew() {
		return post( 'dealroot_live_nonce', {} ).then( function ( response ) {
			return response.json();
		} ).then( function ( result ) {
			if ( ! result || ! result.success ) {
				throw new Error( 'live' );
			}
			nonce = result.data.nonce;
		} );
	}

	function ask( retry ) {
		return post( 'dealroot_live', { nonce: nonce } ).then( function ( response ) {
			if ( 403 === response.status && retry ) {
				return renew().then( function () {
					return ask( false );
				} );
			}

			return response.json();
		} );
	}

	function update() {
		if ( busy ) {
			return;
		}

		busy = true;
		window.clearTimeout( timer );

		ask( true ).then( function ( result ) {
			if ( ! result || ! result.success ) {
				throw new Error( 'live' );
			}

			failures = 0;
			root.classList.remove( 'is-offline' );

			var visitors = present( result.data.visitors || [] );

			compare( visitors, result.data.leads || [] );
			renderFacts( visitors );
			renderList( visitors );
			renderMap( visitors );
			renderFeed();
		} ).catch( function () {
			failures++;
			root.classList.add( 'is-offline' );
			root.querySelector( '[data-live-now]' ).textContent = text.offline;
		} ).then( function () {
			// Slower while the tab is in the background or the connection fails.
			var wait = 'hidden' === document.visibilityState ? config.refresh * 4 : config.refresh * Math.min( 8, 1 + failures );

			busy = false;
			timer = window.setTimeout( update, wait );
		} );
	}

	// The browser slows the timer of a tab in the background down to once a minute or less; back
	// in front, the screen is brought up to date at once.
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) {
			update();
		}
	} );

	update();
} )();
