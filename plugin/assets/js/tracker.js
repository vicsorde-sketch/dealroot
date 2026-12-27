( function () {
	'use strict';

	var config = window.dealrootTracker || {};
	var COOKIE = 'dealroot_attr';
	var JOURNEY = 'dealroot_path';
	var MAX_PAGES = 15;
	var PARAMS = config.params || [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid' ];
	var MAX_VALUE = 200;
	var MAX_URL = 300;

	function trim( value, max ) {
		value = String( value || '' );
		return value.length > max ? value.slice( 0, max ) : value;
	}

	function readCookie( name ) {
		var match = document.cookie.match( new RegExp( '(?:^|; )' + name + '=([^;]*)' ) );
		if ( ! match ) {
			return null;
		}
		try {
			var data = JSON.parse( decodeURIComponent( match[ 1 ] ) );
			return data && data.f ? data : null;
		} catch ( e ) {
			return null;
		}
	}

	function writeCookie( name, data ) {
		var days = parseInt( config.days, 10 ) || 90;
		var expires = new Date( Date.now() + days * 864e5 ).toUTCString();
		var secure = 'https:' === window.location.protocol ? '; Secure' : '';

		document.cookie =
			name + '=' + encodeURIComponent( JSON.stringify( data ) ) +
			'; expires=' + expires + '; path=/; SameSite=Lax' + secure;
	}

	function send( route, data ) {
		if ( ! config.endpoint ) {
			return;
		}

		var url = config.endpoint.replace( /submit\/?$/, route );
		var body = JSON.stringify( data );

		// The live view shows a sent form at once.
		if ( 'submit' === route && config.live && data.form ) {
			window.setTimeout( function () {
				liveState( data.form, 'sent' );
			}, 0 );
		}

		// sendBeacon survives the page being left, e.g. for WhatsApp or the phone app.
		if ( navigator.sendBeacon && navigator.sendBeacon( url, new Blob( [ body ], { type: 'application/json' } ) ) ) {
			return;
		}

		if ( window.fetch ) {
			window.fetch( url, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				headers: { 'Content-Type': 'application/json' },
				body: body,
			} ).catch( function () {} );
		}
	}

	// A visit lasts as long as the browser tab session.
	function startsSession() {
		try {
			if ( window.sessionStorage.getItem( 'dealroot_s' ) ) {
				return false;
			}
			window.sessionStorage.setItem( 'dealroot_s', '1' );
			return true;
		} catch ( e ) {
			return false;
		}
	}

	function externalReferrer() {
		if ( ! document.referrer ) {
			return '';
		}
		try {
			var ref = new URL( document.referrer );
			if ( ref.hostname === window.location.hostname ) {
				return '';
			}
			return trim( ref.hostname + ref.pathname, MAX_URL );
		} catch ( e ) {
			return '';
		}
	}

	function currentTouch() {
		var query = new URLSearchParams( window.location.search );
		var touch = {};
		var hasParams = false;

		PARAMS.forEach( function ( key ) {
			var value = query.get( key );
			if ( value ) {
				touch[ key ] = trim( value, MAX_VALUE );
				hasParams = true;
			}
		} );

		var ref = externalReferrer();
		if ( ref ) {
			touch.ref = ref;
		}

		touch.lp = trim( window.location.pathname + window.location.search, MAX_URL );
		touch.ts = Math.floor( Date.now() / 1000 );

		return { touch: touch, isNew: hasParams || !! ref };
	}

	// The time zone of the browser tells the country when nothing more exact is known.
	function timeZone() {
		try {
			return trim( Intl.DateTimeFormat().resolvedOptions().timeZone || '', 60 );
		} catch ( e ) {
			return '';
		}
	}

	function track() {
		var stored = readCookie( COOKIE );
		var current = currentTouch();
		var newSession = startsSession();
		var zone = timeZone();

		if ( ! stored ) {
			writeCookie( COOKIE, { v: 1, f: current.touch, l: current.touch, z: zone } );
		} else if ( current.isNew || ( zone && stored.z !== zone ) ) {
			if ( current.isNew ) {
				stored.l = current.touch;
				stored.t = ( stored.t || [] ).concat( [ compact( current.touch ) ] ).slice( -6 );
			}
			stored.z = zone;
			writeCookie( COOKIE, stored );
		}

		recordJourney( newSession || current.isNew );
		clarityProject();

		if ( config.visits && ( newSession || current.isNew ) && ! navigator.webdriver ) {
			send( 'visit', { touch: current.isNew ? current.touch : { lp: current.touch.lp, ts: current.touch.ts }, tz: zone } );
		}
	}

	// A later visit with a campaign or from another website, in a few bytes: enough to know its
	// channel, so every visit on the way to an enquiry can get its share.
	function compact( touch ) {
		var short = { ts: touch.ts };

		if ( touch.utm_source ) {
			short.s = trim( touch.utm_source, 60 );
		}
		if ( touch.utm_medium ) {
			short.m = trim( touch.utm_medium, 40 );
		}
		if ( touch.utm_campaign ) {
			short.c = trim( touch.utm_campaign, 60 );
		}
		if ( touch.ref ) {
			short.r = trim( String( touch.ref ).split( '/' )[ 0 ], 60 );
		}

		Object.keys( touch ).some( function ( key ) {
			if ( ! /^(utm_|lp$|ref$|ts$)/.test( key ) ) {
				short.k = key;
				return true;
			}
			return false;
		} );

		return short;
	}

	// Number of visits, first visit and the last pages seen, so each lead shows its path to the enquiry.
	function recordJourney( newVisit ) {
		var now = Math.floor( Date.now() / 1000 );
		var journey = readCookie( JOURNEY ) || { v: 1, n: 0, f: now, p: [] };

		if ( newVisit || ! journey.n ) {
			journey.n = ( parseInt( journey.n, 10 ) || 0 ) + 1;
		}

		journey.p = ( journey.p || [] ).concat( [ [ trim( window.location.pathname, 80 ), now ] ] ).slice( -MAX_PAGES );
		writeCookie( JOURNEY, journey );
	}

	function hasConsent() {
		switch ( config.consent ) {
			case 'wp_consent_api':
				return bannerConsent();
			case 'custom':
				return true === window.dealrootConsent;
			case 'cookieless':
				return false;
			default:
				return true;
		}
	}

	// Marketing consent from the cookie banner, however it tells: the WP Consent API, Cookiebot,
	// CookieYes, Complianz, or Google Consent Mode v2 set by any banner, e.g. through Google Tag
	// Manager.
	function bannerConsent() {
		if ( 'function' === typeof window.wp_has_consent && window.wp_has_consent( 'marketing' ) ) {
			return true;
		}

		if ( window.Cookiebot && window.Cookiebot.consent && true === window.Cookiebot.consent.marketing ) {
			return true;
		}

		try {
			var cky = 'function' === typeof window.getCkyConsent ? window.getCkyConsent() : null;

			if ( cky && cky.categories && true === cky.categories.advertisement ) {
				return true;
			}
		} catch ( e ) {}

		if ( /(?:^|;\s*)cookieyes-consent=[^;]*advertisement:yes/.test( document.cookie ) || /(?:^|;\s*)cmplz_marketing=allow/.test( document.cookie ) ) {
			return true;
		}

		return 'granted' === googleConsent();
	}

	// The last ad_storage a banner set with gtag( 'consent', 'default' or 'update', … ).
	function googleConsent() {
		var layer = window.dataLayer || [];
		var state = '';

		for ( var i = 0; i < layer.length; i++ ) {
			var entry = layer[ i ];

			if ( entry && 'consent' === entry[ 0 ] && ( 'default' === entry[ 1 ] || 'update' === entry[ 1 ] ) && entry[ 2 ] && entry[ 2 ].ad_storage ) {
				state = String( entry[ 2 ].ad_storage );
			}
		}

		return state;
	}

	/*
	 * Microsoft Clarity: the project ID in a session cookie lets each lead link to the recording
	 * of its visit. Clarity keeps the visitor and session IDs in its own cookies.
	 */
	function clarityProject() {
		var tag = document.querySelector( 'script[src*="clarity.ms/tag/"]' );
		var match = tag && /clarity\.ms\/tag\/([a-z0-9]+)/i.exec( tag.src );

		if ( match ) {
			document.cookie = 'dealroot_clarity=' + match[ 1 ] + '; path=/; SameSite=Lax' + ( 'https:' === window.location.protocol ? '; Secure' : '' );
		}

		return 'function' === typeof window.clarity;
	}

	// Marks the visit in Clarity and keeps its recording, e.g. "dealroot_form_sent".
	function clarityMark( name ) {
		if ( done && clarityProject() ) {
			window.clarity( 'event', name );
			window.clarity( 'upgrade', name );
		}
	}

	var done = false;
	function run() {
		if ( done || ! hasConsent() ) {
			return;
		}
		done = true;
		track();
		startLive();

		try {
			document.dispatchEvent( new CustomEvent( 'dealroot:tracking' ) );
		} catch ( e ) {}
	}

	/*
	 * Without consent, or with the setting for no cookies, nothing is kept on the visitor's
	 * device. The source of the page the form is on, its campaign parameters and the website
	 * that linked to it, then goes with the form itself, in a hidden field, so a form on the
	 * landing page of an ad still knows the ad.
	 */
	function pageSource( form ) {
		if ( done || ! form || 'FORM' !== form.tagName || form.querySelector( 'input[name="dealroot_touch"]' ) ) {
			return;
		}

		var current = currentTouch();

		if ( ! current.isNew ) {
			return;
		}

		var input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = 'dealroot_touch';
		input.value = JSON.stringify( current.touch );
		form.appendChild( input );
	}

	if ( false !== config.pageSource ) {
		document.addEventListener( 'focusin', function ( event ) {
			pageSource( event.target && event.target.closest ? event.target.closest( 'form' ) : null );
		}, true );
		document.addEventListener( 'submit', function ( event ) {
			pageSource( event.target );
		}, true );
	}

	/*
	 * Live view: while the page is in front, the site learns every 20 seconds which page it is
	 * and which form is being filled in, never what is typed. A random key, kept for this tab
	 * only, tells the pages of one visitor apart.
	 */
	var live = { model: '', form: '', state: '', nudge: '', nudged: '', active: Date.now(), opened: Date.now(), reported: false, section: '', fast: false, timer: 0, sent: 0 };

	function liveKey() {
		try {
			var key = window.sessionStorage.getItem( 'dealroot_l' );

			if ( ! /^[a-f0-9]{32}$/.test( key || '' ) ) {
				var bytes = new Uint8Array( 16 );
				window.crypto.getRandomValues( bytes );
				key = Array.prototype.map.call( bytes, function ( byte ) {
					return ( '0' + byte.toString( 16 ) ).slice( -2 );
				} ).join( '' );
				window.sessionStorage.setItem( 'dealroot_l', key );
			}

			return key;
		} catch ( e ) {
			return '';
		}
	}

	// The model of the device, which Android browsers no longer put in the user agent but tell
	// scripts that ask, e.g. "SM-S921B" for a Galaxy S24, so the live screen can name it. An iPad
	// presents itself as a Mac, and only its touch screen gives it away. Asked once per tab.
	function liveModel() {
		try {
			var known = window.sessionStorage.getItem( 'dealroot_m' );

			if ( null !== known ) {
				live.model = known;
				return;
			}
		} catch ( e ) {}

		function keep( model ) {
			live.model = trim( String( model || '' ), 40 );

			try {
				window.sessionStorage.setItem( 'dealroot_m', live.model );
			} catch ( e ) {}
		}

		if ( /Macintosh/.test( navigator.userAgent ) && navigator.maxTouchPoints > 1 ) {
			keep( 'iPad' );
		} else if ( /Android/.test( navigator.userAgent ) && navigator.userAgentData && navigator.userAgentData.getHighEntropyValues ) {
			navigator.userAgentData.getHighEntropyValues( [ 'model' ] ).then( function ( values ) {
				keep( values.model );
			} ).catch( function () {} );
		}
	}

	function livePing() {
		var key = liveKey();

		// A page in a background tab does not report, except once when it has just opened, e.g.
		// after a click on a link and a quick switch to another tab: the live screen then knows
		// that the visitor is on it, not gone.
		if ( ! key || ( 'hidden' === document.visibilityState && live.reported ) || Date.now() - live.active > 30 * 60000 ) {
			return;
		}

		live.sent = Date.now();
		live.reported = true;

		var data = { id: key, page: trim( window.location.pathname, 191 ), title: trim( document.title, 191 ), form: trim( live.form, 191 ), state: live.state, nudge: trim( live.nudge, 100 ), nudge_state: live.nudged, open: Math.round( ( Date.now() - live.opened ) / 1000 ), section: trim( live.section, 100 ), staff: config.staff ? 1 : 0, model: live.model };

		// The answer can hold a message sent from the live screen, and tells whether someone
		// watches it, which makes the page report more often.
		if ( ! window.fetch ) {
			send( 'live', data );
			return;
		}

		window.fetch( config.endpoint.replace( /submit\/?$/, 'live' ), {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: true,
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( data ),
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( answer ) {
			if ( ! answer ) {
				return;
			}
			if ( answer.push ) {
				document.dispatchEvent( new CustomEvent( 'dealroot:push', { detail: { id: answer.push } } ) );
			}
			if ( answer.follow ) {
				document.dispatchEvent( new CustomEvent( 'dealroot:follow' ) );
			}
			rememberWatched( !! answer.fast );
			if ( !! answer.fast !== live.fast ) {
				live.fast = !! answer.fast;
				schedule();
			}
		} ).catch( function () {} );
	}

	// Whether the live screen was watched when the last page of this tab reported, in the last two minutes.
	function watchedBefore() {
		try {
			return Date.now() - Number( window.sessionStorage.getItem( 'dealroot_w' ) || 0 ) < 120000;
		} catch ( e ) {
			return false;
		}
	}

	function rememberWatched( watched ) {
		try {
			if ( watched ) {
				window.sessionStorage.setItem( 'dealroot_w', String( Date.now() ) );
			} else {
				window.sessionStorage.removeItem( 'dealroot_w' );
			}
		} catch ( e ) {}
	}

	function schedule() {
		window.clearInterval( live.timer );
		live.timer = window.setInterval( livePing, live.fast ? 5000 : 90000 );
	}

	// For scripts that show something to the visitor, e.g. the nudges of Dealroot Pro: what
	// the visitor saw, for the live screen.
	window.dealroot = window.dealroot || {};
	window.dealroot.liveNudge = function ( name, state ) {
		if ( config.live && ( 'shown' === state || 'clicked' === state ) ) {
			live.nudge = String( name || '' );
			live.nudged = state;
			livePing();
		}
	};

	// The tab in which a form is filled in, for the server: a lead it stores then shows on the
	// live screen as sent, whichever form plugin took it.
	function liveCookie() {
		var key = liveKey();

		if ( key ) {
			document.cookie = 'dealroot_live=' + key + '; path=/; SameSite=Lax' + ( 'https:' === window.location.protocol ? '; Secure' : '' );
		}
	}

	// The part of a long page the visitor is at, e.g. "Hochzeit" on a one-page site whose menu
	// leads to parts of the front page: a part is a <section> with an ID, or the target of a link
	// on the page. Named after the menu link that leads to it, else after its heading.
	function liveSection() {
		if ( ( window.scrollY || 0 ) < window.innerHeight * 0.5 ) {
			return '';
		}

		var parts = document.querySelectorAll( 'section[id], main [id]:not(section)' );
		var line = window.innerHeight * 0.35;
		var found = null;

		for ( var i = 0; i < parts.length; i++ ) {
			var box = parts[ i ].getBoundingClientRect();

			if ( box.height > 120 && box.top <= line && box.bottom > line && /^[A-Za-z][\w-]{0,60}$/.test( parts[ i ].id ) && ( 'SECTION' === parts[ i ].tagName || document.querySelector( 'a[href$="#' + parts[ i ].id + '"]' ) ) ) {
				found = parts[ i ];
			}
		}

		if ( ! found ) {
			return '';
		}

		var link = document.querySelector( 'a[href$="#' + found.id + '"]' );
		var name = link ? link.textContent.replace( /\s+/g, ' ' ).trim() : '';

		if ( ! name || name.length > 40 ) {
			var heading = found.querySelector( 'h1, h2, h3' );
			name = heading ? heading.textContent.replace( /\s+/g, ' ' ).trim() : '';
		}

		return name.slice( 0, 100 );
	}

	function watchSections() {
		var waiting = 0;

		function check() {
			waiting = 0;

			var section = liveSection();

			if ( section !== live.section ) {
				live.section = section;

				// Shown on the live screen at once while someone watches it.
				if ( live.fast ) {
					window.clearTimeout( live.soon );
					live.soon = window.setTimeout( livePing, Math.max( 0, 700 - ( Date.now() - live.sent ) ) );
				}
			}
		}

		[ 'scroll', 'hashchange' ].forEach( function ( type ) {
			window.addEventListener( type, function () {
				if ( ! waiting ) {
					waiting = window.setTimeout( check, 'hashchange' === type ? 50 : 400 );
				}
			}, { passive: true } );
		} );
	}

	function liveState( form, state ) {
		if ( live.form !== form || live.state !== state ) {
			live.form = form;
			live.state = state;
			livePing();
		}
	}

	// The form a field belongs to, with or without <form>, if it is one that leads come from.
	function liveForm( field ) {
		if ( ! field || ! field.matches || ! field.matches( FILLABLE ) ) {
			return '';
		}

		var form = field.form || field.closest( 'form' );

		if ( ! form ) {
			for ( var element = field.parentElement, depth = 0; element && element !== document.body && depth < 8; element = element.parentElement, depth++ ) {
				if ( element.querySelector( 'button, [role="button"], input[type="submit"]' ) ) {
					form = element;
					break;
				}
			}
		}

		if ( ! form || matchesAny( form, NOT_ENQUIRIES ) || isAccountForm( form ) || ! form.querySelector( 'input[type="email"], input[type="tel"], textarea' ) ) {
			return '';
		}

		return 'FORM' === form.tagName ? formName( form ) : foundName( form );
	}

	function startLive() {
		if ( ! config.live || ! config.endpoint || navigator.webdriver ) {
			return;
		}

		// The first sign comes after a few seconds: someone clicking through a shop quickly would
		// otherwise cost the site one more request for each page. While someone watches the live
		// screen, the new page shows there at once.
		live.fast = watchedBefore();
		live.sent = Date.now();
		watchSections();
		liveModel();
		window.setTimeout( function () {
			livePing();
			schedule();
		}, live.fast ? 0 : 1500 );

		// The page is closed or left: the live screen knows within seconds. When it was another
		// page of the site, that page reports itself before and the visitor stays.
		window.addEventListener( 'pagehide', function () {
			var key = liveKey();

			if ( key && navigator.sendBeacon ) {
				navigator.sendBeacon( config.endpoint.replace( /submit\/?$/, 'live' ), new Blob( [ JSON.stringify( { id: key, bye: 1, fast: live.fast ? 1 : 0, page: trim( window.location.pathname, 191 ), open: Math.round( ( Date.now() - live.opened ) / 1000 ) } ) ], { type: 'application/json' } ) );
			}
		} );

		// A page shown again from the browser's cache with the back button runs no script anew.
		window.addEventListener( 'pageshow', function ( event ) {
			if ( event.persisted ) {
				live.opened = Date.now();
				live.active = live.opened;
				live.reported = false;
				livePing();
			}
		} );

		document.addEventListener( 'visibilitychange', function () {
			if ( 'visible' === document.visibilityState ) {
				live.active = Date.now();

				// Back after a while in the background: the live screen should know it at once.
				if ( live.active - live.sent > 45000 ) {
					livePing();
				}
			}
		} );

		// An idle page reports every 90 seconds; one being read at most every 45 seconds, and
		// every 5 seconds only while someone watches the live screen. A tab in the background
		// does not report at all.
		[ 'pointerdown', 'pointermove', 'keydown', 'scroll' ].forEach( function ( type ) {
			document.addEventListener( type, function () {
				live.active = Date.now();

				if ( ! live.fast && live.active - live.sent > 45000 ) {
					livePing();
				}
			}, { passive: true, capture: true } );
		} );

		document.addEventListener( 'focusin', function ( event ) {
			var form = liveForm( event.target );

			if ( form && 'sent' !== live.state ) {
				liveCookie();
				liveState( form, 'filling' );
			}
		}, true );
	}

	window.dealroot = window.dealroot || {};

	// For add-ons, e.g. the recordings of Dealroot Pro: whether the tracking runs, and the random
	// key of this browser tab that the live view knows it by.
	window.dealroot.tracking = function () {
		return done;
	};
	window.dealroot.tabKey = liveKey;

	// Whether someone watches the live screen just now, so an add-on can report more often.
	window.dealroot.watched = function () {
		return live.fast;
	};

	window.dealroot.grantConsent = function () {
		window.dealrootConsent = true;
		run();
	};

	document.addEventListener( 'wp_listen_for_consent_change', function ( event ) {
		if ( event.detail && 'allow' === event.detail.marketing ) {
			run();
		}
	} );
	document.addEventListener( 'dealroot:consent', window.dealroot.grantConsent );

	// The banners' own events, and Google Consent Mode, which only shows in the dataLayer.
	if ( 'wp_consent_api' === config.consent ) {
		[ 'CookiebotOnAccept', 'CookiebotOnConsentReady' ].forEach( function ( type ) {
			window.addEventListener( type, run );
		} );
		[ 'cookieyes_consent_update', 'cmplz_status_change', 'cmplz_enable_category' ].forEach( function ( type ) {
			document.addEventListener( type, function () {
				window.setTimeout( run, 0 );
			} );
		} );

		var checks = 0;
		var watching = window.setInterval( function () {
			run();

			if ( done || ++checks >= 300 ) {
				window.clearInterval( watching );
			}
		}, 1000 );
	}

	run();

	/*
	 * Clicks on phone, WhatsApp, email and messenger links count as contact attempts.
	 */
	function clickType( href ) {
		var h = href.toLowerCase();

		if ( 0 === h.indexOf( 'tel:' ) ) {
			return 'phone';
		}
		if ( 0 === h.indexOf( 'sms:' ) ) {
			return 'sms';
		}
		if ( 0 === h.indexOf( 'mailto:' ) ) {
			return 'email';
		}
		if ( 0 === h.indexOf( 'whatsapp:' ) || /^https?:\/\/(wa\.me|(api|web)\.whatsapp\.com|chat\.whatsapp\.com)\//.test( h ) ) {
			return 'whatsapp';
		}
		if ( 0 === h.indexOf( 'tg:' ) || /^https?:\/\/(t\.me|telegram\.me)\//.test( h ) ) {
			return 'telegram';
		}
		if ( 0 === h.indexOf( 'viber:' ) ) {
			return 'viber';
		}
		if ( /^https?:\/\/(maps\.app\.goo\.gl|goo\.gl\/maps|(www\.)?google\.[a-z.]+\/maps|maps\.google\.|maps\.apple\.com|waze\.com)/.test( h ) ) {
			return 'directions';
		}

		return '';
	}

	function clickTarget( type, href ) {
		var value = href.replace( /^(tel|sms|mailto|whatsapp|tg|viber):(\/\/)?/i, '' ).replace( /^https?:\/\/(www\.)?/i, '' ).split( /[?#]/ )[ 0 ];
		try {
			value = decodeURIComponent( value );
		} catch ( e ) {}

		// wa.me/4930123 and api.whatsapp.com/send?phone=4930123 both become +4930123.
		if ( 'whatsapp' === type ) {
			var phone = /[?&]phone=(\d+)/.exec( href ) || /wa\.me\/(\d+)/.exec( href );
			value = phone ? '+' + phone[ 1 ] : value;
		}

		return trim( value, 191 );
	}

	if ( config.endpoint && config.clicks ) {
		document.addEventListener( 'click', function ( event ) {
			var link = event.target && event.target.closest ? event.target.closest( 'a[href]' ) : null;
			if ( ! link ) {
				return;
			}

			var href = link.getAttribute( 'href' ) || '';
			var type = clickType( href );
			if ( ! type ) {
				return;
			}

			send( 'click', { type: type, target: clickTarget( type, href ), page: trim( window.location.pathname, 255 ) } );
			clarityMark( 'dealroot_contact_click' );
		}, true );
	}

	/*
	 * Forms without a dedicated integration: <form data-dealroot="Quote request"> or the CSS selector from the settings.
	 */
	var HANDLED = '.wpcf7-form, .elementor-form, .wpforms-form, .gform_wrapper form, .frm-show-form, .frm-fluent-form, .fluent_form, .ff-el-form, .nf-form-cont form, .forminator-custom-form, .jet-form-builder, .everest-form, .wsf-form, .srfm-form, .metform-form-content, form[id^="happyforms-form-"], .jetpack-contact-form__form, .kb-form, .kb-advanced-form, .uagb-forms-main-form, .otter-form__container, .et_pb_contact_form, .brxe-form, .fl-module-contact-form form, .thrv_lead_generation form, .mc4wp-form, .mailpoet_form, .um-register form, form.checkout, form.woocommerce-cart-form';
	var SKIP_TYPES = [ 'password', 'file', 'submit', 'button', 'reset', 'image' ];

	function labelFor( field, form ) {
		var label = '';
		var type = ( field.type || '' ).toLowerCase();

		// For checkbox and radio groups the question is in the legend, not in each option's label.
		if ( ( 'checkbox' === type || 'radio' === type ) && field.closest( 'fieldset' ) && field.closest( 'fieldset' ).querySelector( 'legend' ) ) {
			label = field.closest( 'fieldset' ).querySelector( 'legend' ).textContent;
		} else if ( 'checkbox' === type || 'radio' === type ) {
			label = field.name.replace( /\[\]$/, '' ).replace( /[-_]+/g, ' ' );
		}
		if ( ! label && field.id ) {
			var el = form.querySelector( 'label[for="' + field.id.replace( /"/g, '\\"' ) + '"]' );
			label = el ? el.textContent : '';
		}
		if ( ! label && field.closest( 'label' ) ) {
			label = field.closest( 'label' ).textContent;
		}
		if ( ! label ) {
			label = groupLabel( field, form );
		}
		label = label || field.getAttribute( 'aria-label' ) || field.getAttribute( 'placeholder' ) || field.name;
		return trim( label.replace( /\s+/g, ' ' ).replace( /\s*\*\s*$/, '' ).trim(), 200 );
	}

	// A label in the same group as the field but not tied to it, e.g. <label for=""> in a
	// Bootstrap form-group, as long as the group holds no other field.
	function groupLabel( field, form ) {
		var group = field.parentElement;

		for ( var depth = 0; group && group !== form && depth < 2; depth++ ) {
			var labels = group.querySelectorAll( 'label' );
			var fields = group.querySelectorAll( 'input:not([type="hidden"]), select, textarea' );

			if ( 1 === labels.length && 1 === fields.length && ! labels[ 0 ].control ) {
				return labels[ 0 ].textContent;
			}
			group = group.parentElement;
		}

		return '';
	}

	// Hidden fields that say what the enquiry is about, such as the product of an order
	// request, are kept. Technical ones, tokens and plain flags are not.
	function usefulHidden( field ) {
		var name = field.name || '';
		var value = ( field.value || '' ).replace( /\s+/g, ' ' ).trim();

		if ( /nonce|token|captcha|honeypot|secur|hash|sign|key|referr?er|redirect|action|submit|send|lang|utm_|clid|^wp|^dealroot_|form_?id|post_?id|page_?id|_id$|^id$/i.test( name ) ) {
			return false;
		}

		return value.length > 1 && value.length <= 2000 && ! /^[\d.,]+$/.test( value ) && ! /^(true|false|yes|no|on|off)$/i.test( value ) && ! /^\S{24,}$/.test( value ) && ! /^https?:\/\//i.test( value );
	}

	// "contact-productdescription" becomes "Productdescription".
	function hiddenLabel( name ) {
		var label = name.replace( /\[\]$/, '' ).replace( /^(contact|form|your|field|input|data|hidden)[-_]+/i, '' ).replace( /[-_]+/g, ' ' ).trim();

		return label ? label.charAt( 0 ).toUpperCase() + label.slice( 1 ) : name;
	}

	function collect( form ) {
		var fields = [];
		var seen = {};

		// A form built without <form> has no elements list, and its fields often no name.
		var elements = form.elements || form.querySelectorAll( 'input, select, textarea' );

		Array.prototype.forEach.call( elements, function ( field ) {
			var type = ( field.type || '' ).toLowerCase();
			var name = field.name || ( form.elements ? '' : ( field.id || field.getAttribute( 'aria-label' ) || field.getAttribute( 'placeholder' ) || type ).replace( /[^\w-]+/g, '_' ).slice( 0, 60 ) );

			if ( ! name || field.disabled || -1 !== SKIP_TYPES.indexOf( type ) || 0 === name.indexOf( '_' ) ) {
				return;
			}
			if ( 'hidden' === type ) {
				if ( usefulHidden( field ) && ! seen[ name ] ) {
					seen[ name ] = { name: name, label: trim( hiddenLabel( name ), 200 ), type: 'hidden', value: trim( field.value.replace( /\s+/g, ' ' ).trim(), 2000 ) };
					fields.push( seen[ name ] );
				}
				return;
			}
			if ( /nonce|token|captcha|honeypot/i.test( name ) ) {
				return;
			}
			if ( ( 'checkbox' === type || 'radio' === type ) && ! field.checked ) {
				return;
			}

			var value = 'select-multiple' === type
				? Array.prototype.filter.call( field.options, function ( o ) { return o.selected; } ).map( function ( o ) { return o.value; } ).join( ', ' )
				: field.value;

			if ( seen[ name ] ) {
				seen[ name ].value += ', ' + value;
				return;
			}

			seen[ name ] = { name: name, label: labelFor( field, form ), type: 'select-multiple' === type ? 'select' : type, value: value };
			fields.push( seen[ name ] );
		} );

		return fields;
	}

	// A selector list is dropped as a whole when one part is not understood, e.g. :has() in an
	// old browser, so the parts are tried one by one then.
	function matchesAny( element, list ) {
		try {
			return element.matches( list );
		} catch ( e ) {}

		return list.split( ',' ).some( function ( part ) {
			try {
				return element.matches( part );
			} catch ( e ) {
				return false;
			}
		} );
	}

	// A picked selector may name the form itself or an element around it, such as a pop-up.
	function inSelection( form, list ) {
		if ( ! list ) {
			return false;
		}
		if ( matchesAny( form, list ) ) {
			return true;
		}

		return list.split( ',' ).some( function ( part ) {
			try {
				return !! ( form.parentElement && form.parentElement.closest( part ) );
			} catch ( e ) {
				return false;
			}
		} );
	}

	function formName( form ) {
		var title = form.querySelector( '.wpforms-title, .gform_title, .frm_form_title, legend' );
		var names = config.names || [];

		// Forms picked on the Forms screen keep the name they were given there.
		for ( var i = 0; i < names.length; i++ ) {
			try {
				if ( form.matches( names[ i ][ 0 ] ) || ( form.parentElement && form.parentElement.closest( names[ i ][ 0 ] ) ) ) {
					return names[ i ][ 1 ];
				}
			} catch ( e ) {}
		}

		return form.getAttribute( 'data-dealroot' ) || form.getAttribute( 'aria-label' ) || form.getAttribute( 'name' ) || ( title && title.textContent.trim() ) || foundName( form );
	}

	var sent = [];

	// A form sent by a submit event and then again from script counts once.
	function sentRecently( form ) {
		var now = Date.now();

		sent = sent.filter( function ( item ) {
			return now - item.time < 3000;
		} );

		if ( sent.some( function ( item ) {
			return item.form === form;
		} ) ) {
			return true;
		}

		sent.push( { form: form, time: now } );
		return false;
	}

	// Each submission gets a random key, so an order reported right after it marks this lead as
	// won instead of saving a second one.
	function submissionKey() {
		var bytes = new Uint8Array( 16 );
		var key = '';

		if ( window.crypto && window.crypto.getRandomValues ) {
			window.crypto.getRandomValues( bytes );
		} else {
			for ( var i = 0; i < 16; i++ ) {
				bytes[ i ] = Math.floor( Math.random() * 256 );
			}
		}

		for ( var j = 0; j < 16; j++ ) {
			key += ( '0' + bytes[ j ].toString( 16 ) ).slice( -2 );
		}

		try {
			window.localStorage.setItem( 'dealroot_k', JSON.stringify( { k: key, t: Date.now() } ) );
		} catch ( e ) {}

		return key;
	}

	function lastKey() {
		try {
			var saved = JSON.parse( window.localStorage.getItem( 'dealroot_k' ) || 'null' );
			return saved && Date.now() - saved.t < 864e5 ? saved.k : '';
		} catch ( e ) {
			return '';
		}
	}

	function hasEntry( fields ) {
		return fields.some( function ( field ) {
			return 'hidden' !== field.type;
		} );
	}

	/*
	 * A checkout is no enquiry: when a card is declined or the buyer goes to PayPal, the form is
	 * sent without an order. Its contact is kept for the order that may follow, never as a lead.
	 * Known by a payment field or widget in it, or by an address field on a cart or checkout page.
	 */
	var PAYMENT = 'iframe[src*="js.stripe.com"], iframe[name^="__privateStripeFrame"], .StripeElement, iframe[src*="paypal.com"], [id*="paypal-button" i], [class*="paypal-button" i], [id*="payment-element" i], [id*="card-element" i], input[autocomplete="cc-number"], input[autocomplete="cc-csc"], input[name*="cardnumber" i], input[name*="card_number" i], input[name="payment_method"], input[name*="zahlungsart" i]';
	var ADDRESS = 'input[autocomplete^="shipping"], input[autocomplete^="billing"], input[autocomplete="street-address"], input[autocomplete="address-line1"], input[autocomplete="postal-code"], input[name*="address" i], input[name*="adresse" i], input[name*="strasse" i], input[name*="street" i], input[name*="plz" i], input[name*="postcode" i], input[name*="zip" i]';
	var CHECKOUT_PAGE = /\/(checkout|kasse|warenkorb|cart|bezahlen|zahlung|payment|caisse|panier|carrito|pago|cassa|carrello|afrekenen|winkelwagen|koszyk|kasa|korzina|oformlenie-zakaza)(\/|$)/i;

	function isCheckout( form ) {
		try {
			if ( form.matches( 'form.checkout, form.woocommerce-checkout, .wc-block-checkout form' ) || form.querySelector( PAYMENT ) ) {
				return true;
			}

			return CHECKOUT_PAGE.test( decodeURIComponent( location.pathname ) ) && !! ( document.querySelector( PAYMENT ) || form.querySelector( ADDRESS ) );
		} catch ( e ) {
			return false;
		}
	}

	/*
	 * Forms of an account, never an enquiry: log in, register, forgotten or new password, edit the
	 * account or an address, a coupon. Told by their markup, the names of their fields and the
	 * words on their button, in the languages of Dealroot, so it works in any theme or plugin.
	 */
	var ACCOUNT_FORMS = '#loginform, #registerform, #lostpasswordform, #resetpassform, .login-form, .post-password-form, .woocommerce-form-login, .woocommerce-form-register, .woocommerce-ResetPassword, .lost_reset_password, .woocommerce-EditAccountForm, .edit-account, .woocommerce-address-fields, .checkout_coupon, .woocommerce-form-coupon, .um-login, .um-password, .um-register, .bbp-login-form, .elementor-login, .tml, .pmpro_form, .rcp_form, .mepr-signup-form, .mepr-login-form, form[name="loginform"], form[name="registerform"], form[name="lostpasswordform"], form[name="resetpassform"], form[action*="wp-login.php"], form[action*="lostpassword"], form[action*="lost-password"], form[action*="resetpass"], form[action*="reset-password"], form[action*="/login"], form[action*="/register"], form[action*="/my-account"]';
	var ACCOUNT_FIELDS = /^(user_login|log|pwd|pass[12]?|password\d?|user_pass(word)?|rp_key|new_?password|confirm_?password|password_?confirm(ation)?|current_?password|login|username|user_?name|coupon_code|account_\w+)$/i;
	var ACCOUNT_WORDS = /(password|passwort|kennwort|mot de passe|contraseña|wachtwoord|hasło|пароль|\blog ?in\b|sign ?in|einloggen|connexion|iniciar sesión|accedi|inloggen|zaloguj|увійти|войти|reset|forgot|vergessen|oublié|olvidad|dimenticat|vergeten|zapomnia|забули|забыли)/i;

	function isAccountForm( form ) {
		if ( ! form || ! form.querySelector ) {
			return false;
		}

		if ( matchesAny( form, ACCOUNT_FORMS ) || form.querySelector( 'input[type="password"]' ) ) {
			return true;
		}

		var named = Array.prototype.some.call( form.querySelectorAll( 'input[name]' ), function ( field ) {
			return 'hidden' !== ( field.type || '' ).toLowerCase() && ACCOUNT_FIELDS.test( field.name );
		} );

		if ( named ) {
			return true;
		}

		// Only the button: a heading "Contact us about your account" is still an enquiry.
		var button = form.querySelector( 'button[type="submit"], input[type="submit"], button:not([type])' );

		return !! button && ! form.querySelector( 'textarea' ) && ACCOUNT_WORDS.test( button.value || button.textContent || '' );
	}

	function captureForm( form ) {
		try {
			if ( ! form || ! form.matches || form.matches( HANDLED ) || isAccountForm( form ) ) {
				return;
			}
			if ( isCheckout( form ) ) {
				leaveCheckout();
				return;
			}
			if ( ! config.forms || ! inSelection( form, config.forms ) ) {
				foundForm( form );
				return;
			}
		} catch ( e ) {
			return; // Invalid selector in the settings.
		}

		// Hidden fields alone are no enquiry.
		var fields = collect( form );
		if ( ! hasEntry( fields ) || sentRecently( form ) ) {
			return;
		}

		var data = { form: trim( formName( form ), 191 ), fields: fields, key: submissionKey() };
		var touch = form.querySelector( 'input[name="dealroot_touch"]' );

		if ( touch && ! done ) {
			data.touch = touch.value;
		}

		send( 'submit', data );
	}

	/*
	 * Forms the scan did not find: a checkout that only appears with a full cart, a form a script
	 * draws into the page. A form with an email address, phone number or message field is
	 * saved from its first submission when the setting is on; otherwise, and for newsletter
	 * sign-ups, only its name and selector are sent, so it can be switched on later.
	 */
	var NOT_ENQUIRIES = '[role="search"], .search-form, .searchform, #searchform, .wp-block-search, .comment-form, #commentform, #loginform, .login-form, .post-password-form, form[action*="wp-login.php"], form[action*="wp-comments-post.php"], form.cart, .variations_form';
	var NEWSLETTER_FORMS = '.tnp-subscription, .tnp-form, [id^="sib_signup_form"], .sib_signup_form, .newsletter-form, .klaviyo-form, .ml-block-form, form[id*="newsletter" i], form[class*="newsletter" i], form[action*="newsletter" i], form[id*="subscribe" i], form[action*="subscribe" i]';
	var FILLABLE = 'input:not([type]), input[type="text"], input[type="email"], input[type="tel"], input[type="number"], input[type="url"], input[type="date"], textarea, select';

	function fillable( form ) {
		return Array.prototype.filter.call( form.querySelectorAll( FILLABLE ), function ( field ) {
			return ! field.disabled;
		} );
	}

	function isNewsletter( form ) {
		return matchesAny( form, NEWSLETTER_FORMS ) || ( fillable( form ).length <= 2 && !! form.querySelector( 'input[type="email"]' ) && ! form.querySelector( 'textarea, input[type="tel"]' ) );
	}

	function quoted( text ) {
		return /^[\w\-\[\]\.\/:]{1,80}$/.test( text ) ? '"' + text + '"' : '';
	}

	// Data attributes a theme gives a form, e.g. data-inquiry-form, without those that
	// frameworks and scripts add on their own.
	var OWN_DATA = /^data-[a-z][a-z0-9]*(?:-[a-z0-9]+){0,5}$/;
	var TOOL_DATA = /^data-(?:v-|astro-|react|turbo|hs-|gtm|aos|wow|elementor|settings|nonce|ajax|id$|index|key$|dealroot|select2|parsley|validate|bound|initiali[sz]ed|loaded|processed)/;

	function dataSelectors( form, tag ) {
		var list = [];

		tag = tag || 'form';

		Array.prototype.forEach.call( form.attributes, function ( attribute ) {
			var name = attribute.name;

			if ( list.length >= 6 || name.length > 45 || ! OWN_DATA.test( name ) || TOOL_DATA.test( name ) || /\d{3,}/.test( name ) ) {
				return;
			}

			list.push( tag + '[' + name + ']' );
			if ( attribute.value && ! /\d{4,}/.test( attribute.value ) && quoted( attribute.value ) ) {
				list.push( tag + '[' + name + '=' + quoted( attribute.value ) + ']' );
			}
		} );

		return list;
	}

	function fieldSelector( form, count ) {
		var names = [];

		fillable( form ).forEach( function ( input ) {
			var name = quoted( input.getAttribute( 'name' ) || '' );
			if ( name && names.length < count && -1 === names.indexOf( name ) ) {
				names.push( name );
			}
		} );

		return names.length ? 'form' + names.map( function ( name ) {
			return ':has([name=' + name + '])';
		} ).join( '' ) : '';
	}

	// The names of a form's fields, which tell two copies of one form from two forms.
	function fieldNames( form ) {
		return fillable( form ).map( function ( input ) {
			return input.getAttribute( 'name' ) || input.type;
		} ).sort().join( ' ' );
	}

	// A selector that matches more than this form is still of use when the others are copies of
	// it, e.g. one form in the page and the same in a pop-up.
	function copiesOnly( form, selector ) {
		var names = fieldNames( form );

		try {
			return Array.prototype.every.call( document.querySelectorAll( selector ), function ( other ) {
				return fieldNames( other ) === names;
			} );
		} catch ( e ) {
			return false;
		}
	}

	// The most stable selector that finds this form and no other on the page, or only copies of
	// it when the same form is on the page twice.
	function formSelector( form ) {
		var candidates = [];
		var name = form.getAttribute( 'name' ) || '';
		var action = ( form.getAttribute( 'action' ) || '' ).replace( /^https?:\/\/[^/]+/i, '' ).split( /[?#]/ )[ 0 ];
		var fields = fieldSelector( form, 3 );

		if ( form.id && /^[A-Za-z][\w-]{0,60}$/.test( form.id ) && ! /\d{4,}/.test( form.id ) ) {
			candidates.push( 'form#' + form.id );
		}
		if ( quoted( name ) ) {
			candidates.push( 'form[name=' + quoted( name ) + ']' );
		}

		candidates = candidates.concat( dataSelectors( form ) );

		if ( action && '/' !== action && quoted( action ) ) {
			candidates.push( 'form[action$=' + quoted( action ) + ']' );
		}

		var classes = Array.prototype.filter.call( form.classList, function ( item ) {
			return /^[A-Za-z][\w-]{2,40}$/.test( item ) && ! /\d{3,}/.test( item );
		} ).slice( 0, 2 );
		if ( classes.length ) {
			candidates.push( 'form.' + classes.join( '.' ) );
		}
		if ( fields ) {
			candidates.push( fieldSelector( form, 1 ), fields );
		}

		var fallback = '';
		for ( var i = 0; i < candidates.length; i++ ) {
			try {
				if ( form.matches( candidates[ i ] ) ) {
					if ( 1 === document.querySelectorAll( candidates[ i ] ).length ) {
						return candidates[ i ];
					}
					if ( ! fallback && copiesOnly( form, candidates[ i ] ) ) {
						fallback = candidates[ i ];
					}
				}
			} catch ( e ) {}
		}

		return fallback;
	}

	// The button that sends a form; in a form without <form>, any button.
	function submitButtons( form ) {
		return 'FORM' === form.tagName ? 'button[type="submit"], input[type="submit"], button:not([type])' : 'button, [role="button"], input[type="button"], input[type="submit"]';
	}

	// A section with a form, or with the fields of a form without <form>, has headings of its own.
	var OTHER_FORM = 'form, input[type="email"], input[type="tel"], textarea';

	// The heading right before the form, e.g. "Kasse". A section that holds another form ends
	// the search: its heading belongs to that form.

	function before( form, depths ) {
		var element = form;

		for ( var depth = 0; element && depth < depths; depth++ ) {
			for ( var sibling = element.previousElementSibling; sibling; sibling = sibling.previousElementSibling ) {
				if ( sibling.matches( OTHER_FORM ) || sibling.querySelector( OTHER_FORM ) ) {
					return '';
				}

				var found = sibling.matches( 'h1, h2, h3, h4' ) ? sibling : sibling.querySelector( 'h1, h2, h3, h4' );
				if ( found ) {
					return found.textContent;
				}
			}
			element = element.parentElement;
		}

		return '';
	}

	// A sign-up's name is often the label of its email field, e.g. "Blumige Neuigkeiten".
	function emailLabel( form ) {
		var field = form.querySelector( 'input[type="email"]' );
		var label = field && field.id ? form.querySelector( 'label[for="' + field.id.replace( /"/g, '\\"' ) + '"]' ) : null;

		return label && ! /^\s*e-?mail/i.test( label.textContent ) ? label.textContent : '';
	}

	// A heading that an attribute around the form repeats, e.g. data-produkt-name="Brautstrauß",
	// names the product the page is about, not the form.
	function repeated( form, text ) {
		var wanted = String( text ).replace( /\s+/g, ' ' ).trim().toLowerCase();

		for ( var element = form, depth = 0; element && depth < 5; element = element.parentElement, depth++ ) {
			for ( var i = 0; i < element.attributes.length; i++ ) {
				if ( 'class' !== element.attributes[ i ].name && element.attributes[ i ].value.replace( /\s+/g, ' ' ).trim().toLowerCase() === wanted ) {
					return true;
				}
			}
		}

		return false;
	}

	function foundName( form ) {
		var named = form.getAttribute( 'data-dealroot' ) || form.getAttribute( 'aria-label' ) || form.getAttribute( 'data-name' ) || form.getAttribute( 'name' ) || '';
		var inside = form.querySelector( 'legend, h1, h2, h3, h4' );
		var submit = form.querySelector( submitButtons( form ) );
		var heading = before( form, 1 ) || ( inside && inside.textContent ) || ( isNewsletter( form ) && emailLabel( form ) ) || before( form, 3 );

		if ( heading && repeated( form, heading ) ) {
			heading = '';
		}

		var text = named || heading || ( submit && ( submit.value || submit.textContent ) ) || form.id || document.title;

		return trim( String( text ).replace( /\s+/g, ' ' ).trim(), 80 );
	}

	function foundForm( form ) {
		if ( matchesAny( form, NOT_ENQUIRIES ) || isAccountForm( form ) || ! form.querySelector( 'input[type="email"], input[type="tel"], textarea' ) ) {
			return;
		}
		if ( config.declined && inSelection( form, config.declined ) ) {
			return;
		}

		var selector = formSelector( form );
		var fields = collect( form );

		if ( ! selector || ! hasEntry( fields ) || sentRecently( form ) ) {
			return;
		}

		if ( config.auto && ! isNewsletter( form ) ) {
			send( 'submit', { form: foundName( form ), fields: fields, found: selector, title: trim( document.title, 120 ), key: submissionKey() } );
			return;
		}

		send( 'found', { selector: selector, form: foundName( form ), newsletter: isNewsletter( form ), title: trim( document.title, 120 ) } );
	}

	if ( config.endpoint ) {
		document.addEventListener( 'submit', function ( event ) {
			captureForm( event.target );
		}, true );
	}

	/*
	 * Forms built without <form>: fields and a button whose script sends what was typed. Such a
	 * form counts as sent when, right after a click on its button or Enter in one of its fields,
	 * the page sends a request that holds the email address or phone number typed into it.
	 */
	var CONTAINERS = [ 'div', 'section', 'aside', 'article', 'fieldset', 'li', 'dialog' ];
	var BUTTONS = 'button, [role="button"], input[type="button"], input[type="submit"], a';
	var SEND_BUTTONS = 'button, [role="button"], input[type="button"], input[type="submit"]';
	var typed = [];
	var intent = null;

	function outsideForm( field ) {
		return !! field && !! field.matches && ! field.form && field.matches( FILLABLE ) && ! field.closest( 'form' );
	}

	// The element that holds the button and the fields filled in, e.g. the box of a pop-up.
	// From a clicked button, the first one around it with a filled field; from a field, the
	// first one that also holds a button.
	function containerOf( start, clicked ) {
		for ( var element = start.parentElement, depth = 0; element && element !== document.body && depth < 8; element = element.parentElement, depth++ ) {
			var filled = typed.some( function ( field ) {
				return field.value && element.contains( field );
			} );

			if ( filled && ( clicked || element.querySelector( SEND_BUTTONS ) ) ) {
				return element;
			}
		}

		return null;
	}

	function contactValues( box ) {
		return fillable( box ).map( function ( field ) {
			return ( field.value || '' ).trim().toLowerCase();
		} ).filter( function ( value ) {
			return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value ) || ( /^[+\d][\d\s()./-]{5,}$/.test( value ) && value.replace( /\D/g, '' ).length >= 6 );
		} );
	}

	function bodyText( body ) {
		if ( ! body ) {
			return '';
		}
		if ( 'string' === typeof body ) {
			return body;
		}
		if ( window.URLSearchParams && body instanceof window.URLSearchParams ) {
			return body.toString();
		}
		if ( window.FormData && body instanceof window.FormData ) {
			var parts = [];
			body.forEach( function ( value, key ) {
				if ( 'string' === typeof value ) {
					parts.push( key + '=' + value );
				}
			} );
			return parts.join( '&' );
		}

		return '';
	}

	function holdsContact( text, box ) {
		var plain = text.toLowerCase();
		var decoded = plain;
		var digits = text.replace( /\D/g, '' );

		try {
			decoded = decodeURIComponent( plain.replace( /\+/g, ' ' ) );
		} catch ( e ) {}

		return contactValues( box ).some( function ( value ) {
			if ( -1 !== value.indexOf( '@' ) ) {
				return -1 !== plain.indexOf( value ) || -1 !== decoded.indexOf( value ) || -1 !== plain.indexOf( value.replace( '@', '\\u0040' ) );
			}

			return -1 !== digits.indexOf( value.replace( /\D/g, '' ) );
		} );
	}

	function watchRequest( url, body ) {
		if ( -1 !== String( url || '' ).indexOf( '/dealroot/v1/' ) ) {
			return;
		}

		var text = bodyText( body );

		pressedForms( 4000 ).forEach( function ( state ) {
			if ( text && holdsContact( text, state.form ) ) {
				formSent( state.form );
			}
		} );

		if ( ! intent || Date.now() - intent.time > 4000 ) {
			return;
		}

		if ( text && holdsContact( text, intent.box ) ) {
			var box = intent.box;
			intent = null;
			formlessSent( box );
		}
	}

	function containerSelector( box ) {
		var tag = box.tagName.toLowerCase();
		var candidates = [];

		if ( -1 === CONTAINERS.indexOf( tag ) ) {
			return '';
		}
		if ( box.id && /^[A-Za-z][\w-]{0,60}$/.test( box.id ) && ! /\d{4,}/.test( box.id ) ) {
			candidates.push( tag + '#' + box.id );
		}

		candidates = candidates.concat( dataSelectors( box, tag ) );

		var classes = Array.prototype.filter.call( box.classList, function ( item ) {
			return /^[A-Za-z][\w-]{2,40}$/.test( item ) && ! /\d{3,}/.test( item );
		} ).slice( 0, 2 );
		if ( classes.length ) {
			candidates.push( tag + '.' + classes.join( '.' ) );
		}

		for ( var i = 0; i < candidates.length; i++ ) {
			try {
				var all = document.querySelectorAll( candidates[ i ] );
				if ( box.matches( candidates[ i ] ) && ( 1 === all.length || copiesOnly( box, candidates[ i ] ) ) ) {
					return candidates[ i ];
				}
			} catch ( e ) {}
		}

		return '';
	}

	function formlessSent( box ) {
		if ( isCheckout( box ) ) {
			leaveCheckout();
			return;
		}

		var fields = collect( box );

		if ( ! hasEntry( fields ) || sentRecently( box ) ) {
			return;
		}
		if ( config.forms && inSelection( box, config.forms ) ) {
			send( 'submit', { form: trim( formName( box ), 191 ), fields: fields, key: submissionKey() } );
			formSent( box );
			return;
		}
		if ( config.declined && inSelection( box, config.declined ) ) {
			return;
		}

		var selector = containerSelector( box );
		if ( ! selector ) {
			return;
		}

		if ( config.auto && ! isNewsletter( box ) ) {
			send( 'submit', { form: foundName( box ), fields: fields, found: selector, title: trim( document.title, 120 ), key: submissionKey() } );
			return;
		}

		send( 'found', { selector: selector, form: foundName( box ), newsletter: isNewsletter( box ), title: trim( document.title, 120 ) } );
	}

	if ( config.endpoint ) {
		document.addEventListener( 'input', function ( event ) {
			if ( outsideForm( event.target ) && -1 === typed.indexOf( event.target ) ) {
				typed.push( event.target );
			}
		}, true );

		document.addEventListener( 'click', function ( event ) {
			var button = event.target && event.target.closest ? event.target.closest( BUTTONS ) : null;
			var box = button && ! button.closest( 'form' ) && typed.length ? containerOf( button, true ) : null;

			if ( box ) {
				intent = { box: box, time: Date.now() };
			}
		}, true );

		document.addEventListener( 'keydown', function ( event ) {
			var box = 'Enter' === event.key && outsideForm( event.target ) ? containerOf( event.target ) : null;

			if ( box ) {
				intent = { box: box, time: Date.now() };
			}
		}, true );

		// The page's own requests are only looked at, never changed or held up.
		if ( window.fetch ) {
			var nativeFetch = window.fetch;

			window.fetch = function ( input, init ) {
				try {
					watchRequest( 'string' === typeof input ? input : ( input && input.url ) || '', init && init.body );
				} catch ( e ) {}

				return nativeFetch.apply( this, arguments );
			};
		}

		if ( window.XMLHttpRequest ) {
			var nativeOpen = window.XMLHttpRequest.prototype.open;
			var nativeSend = window.XMLHttpRequest.prototype.send;

			window.XMLHttpRequest.prototype.open = function ( method, url ) {
				this.dealrootUrl = url;
				return nativeOpen.apply( this, arguments );
			};

			window.XMLHttpRequest.prototype.send = function ( body ) {
				try {
					watchRequest( this.dealrootUrl, body );
				} catch ( e ) {}

				return nativeSend.apply( this, arguments );
			};
		}
	}

	/*
	 * Orders the shop reports to Google Analytics or Google Ads as a "purchase", through gtag or
	 * Google Tag Manager, become won deals with their number and amount. Each order counts once.
	 */
	// The customer paid the delivery too. It is added only when the value is plainly the sum of
	// the products, as Google asks for; many shops send the whole total as the value already.
	function withShipping( order ) {
		var value = parseFloat( order.value );
		var shipping = parseFloat( order.shipping );
		var items = Array.isArray( order.items ) ? order.items : [];
		var sum = 0;
		var priced = items.length > 0;

		items.forEach( function ( item ) {
			var price = item ? parseFloat( item.price ) : NaN;
			var quantity = item && item.quantity ? parseFloat( item.quantity ) : 1;

			if ( isNaN( price ) ) {
				priced = false;
			} else {
				sum += price * ( quantity > 0 ? quantity : 1 );
			}
		} );

		if ( value > 0 && shipping > 0 && priced && Math.abs( sum - value ) < 0.01 ) {
			return Math.round( ( value + shipping ) * 100 ) / 100;
		}

		return order.value;
	}

	function purchaseOf( entry ) {
		if ( ! entry || 'object' !== typeof entry ) {
			return null;
		}

		// gtag( 'event', 'purchase', { transaction_id, value, currency, items } )
		if ( 'event' === entry[ 0 ] && 'purchase' === entry[ 1 ] && entry[ 2 ] && 'object' === typeof entry[ 2 ] ) {
			return { number: entry[ 2 ].transaction_id, value: withShipping( entry[ 2 ] ), currency: entry[ 2 ].currency, items: entry[ 2 ].items };
		}

		var ecommerce = entry.ecommerce;
		if ( ! ecommerce || 'object' !== typeof ecommerce ) {
			return null;
		}

		// Google Analytics 4 through Google Tag Manager.
		if ( 'purchase' === entry.event && ecommerce.transaction_id ) {
			return { number: ecommerce.transaction_id, value: withShipping( ecommerce ), currency: ecommerce.currency, items: ecommerce.items };
		}

		// Universal Analytics enhanced ecommerce.
		var purchase = ecommerce.purchase;
		if ( purchase && purchase.actionField && purchase.actionField.id ) {
			return { number: purchase.actionField.id, value: purchase.actionField.revenue, currency: ecommerce.currencyCode, items: purchase.products };
		}

		return null;
	}

	function reported( number ) {
		try {
			var list = JSON.parse( window.localStorage.getItem( 'dealroot_o' ) || '[]' );

			if ( -1 !== list.indexOf( number ) ) {
				return true;
			}

			list.push( number );
			window.localStorage.setItem( 'dealroot_o', JSON.stringify( list.slice( -20 ) ) );
		} catch ( e ) {}

		return false;
	}

	/*
	 * Who bought. A shop that tells Google Ads who the buyer is (enhanced conversions) tells it
	 * here too, and a checkout left for the payment, e.g. at PayPal, is read when it is left.
	 * Only the name, email address and phone number go, kept for a day for the order that may
	 * follow and never saved as an enquiry.
	 */
	var buyer = null;
	var CHECKOUT = /(checkout|kasse|warenkorb|bestell|zahlung|payment|commande|caisse|panier|pedido|pago|carrito|ordine|cassa|carrello|afrekenen|winkelwagen|zamowienie|koszyk|oformlen|zakaz|korzin)/i;
	var CONTACT_NAME = /(name|vorname|nachname|prénom|nombre|nome|imię|imie|voornaam|naam|имя|фамил|прізв|mail|phone|tel|mobil|handy|телефон)/i;

	function userData( data ) {
		if ( ! data || 'object' !== typeof data ) {
			return null;
		}

		var address = Array.isArray( data.address ) ? data.address[ 0 ] : data.address;
		var name = address ? [ address.first_name, address.last_name ].filter( Boolean ).join( ' ' ) : ( data.name || '' );
		var email = Array.isArray( data.email ) ? data.email[ 0 ] : ( data.email || data.email_address || '' );
		var phone = Array.isArray( data.phone_number ) ? data.phone_number[ 0 ] : ( data.phone_number || data.phone || '' );

		return email || phone ? { name: trim( name, 191 ), email: trim( email, 191 ), phone: trim( phone, 64 ) } : null;
	}

	function noteBuyer( entry ) {
		if ( ! entry || 'object' !== typeof entry ) {
			return;
		}

		// gtag( 'set', 'user_data', { email, phone_number, address } )
		var found = 'set' === entry[ 0 ] && 'user_data' === entry[ 1 ] ? userData( entry[ 2 ] ) : null;

		found = found || userData( entry.user_data ) || userData( entry.ecommerce && entry.ecommerce.customer );

		if ( ! found && 'event' === entry[ 0 ] && entry[ 2 ] && 'object' === typeof entry[ 2 ] ) {
			found = userData( entry[ 2 ].user_data );
		}

		if ( found ) {
			buyer = found;
		}
	}

	// The contact fields of a checkout on the page, filled in and not sent yet.
	function checkoutContact() {
		var page = CHECKOUT.test( location.pathname );
		var result = null;

		Array.prototype.forEach.call( document.forms, function ( form ) {
			if ( result || ( ! page && ! CHECKOUT.test( formName( form ) ) ) || sentRecently( form ) ) {
				return;
			}

			var fields = collect( form ).filter( function ( field ) {
				return '' !== String( field.value ).trim() && 'hidden' !== field.type && ( 'email' === field.type || 'tel' === field.type || CONTACT_NAME.test( field.name + ' ' + field.label ) );
			} ).slice( 0, 8 );

			if ( fields.some( function ( field ) {
				return 'email' === field.type || 'tel' === field.type || /@/.test( field.value );
			} ) ) {
				result = fields;
			}
		} );

		return result;
	}

	var left = '';

	function leaveCheckout() {
		var fields = checkoutContact();
		var sign = fields ? JSON.stringify( fields ) : '';

		if ( fields && sign !== left ) {
			left = sign;
			send( 'contact', { fields: fields, key: submissionKey() } );
		}
	}

	function reportPurchase( entry ) {
		noteBuyer( entry );

		var order = purchaseOf( entry );
		var number = order ? trim( order.number, 64 ) : '';
		var value = order ? parseFloat( order.value ) : 0;

		if ( ! number || ! ( value > 0 ) ) {
			return;
		}

		paid();

		if ( reported( number ) ) {
			return;
		}

		var items = ( Array.isArray( order.items ) ? order.items : [] ).slice( 0, 20 ).map( function ( item ) {
			var name = item && ( item.item_name || item.name || item.item_id || item.id );
			var quantity = item && parseInt( item.quantity, 10 );

			return trim( ( quantity > 1 ? quantity + ' × ' : '' ) + ( name || '' ), 200 );
		} ).filter( Boolean );

		send( 'order', { number: number, value: value, currency: trim( order.currency, 3 ), items: items, key: lastKey(), customer: buyer || {}, fields: checkoutContact() || [] } );
	}

	function watchPurchases() {
		var layer = window.dataLayer = window.dataLayer || [];
		var checked = 0;

		function check() {
			for ( ; checked < layer.length; checked++ ) {
				try {
					reportPurchase( layer[ checked ] );
				} catch ( e ) {}
			}
		}

		check();

		// Tag managers replace dataLayer.push with their own, so the list is also looked at
		// for a while after the page loaded.
		var rounds = 0;
		var timer = window.setInterval( function () {
			check();
			if ( ++rounds >= 30 ) {
				window.clearInterval( timer );
			}
		}, 1000 );

		window.addEventListener( 'pagehide', check );

		// Left for the payment: another page, or the window of PayPal or Klarna over it.
		window.addEventListener( 'pagehide', leaveCheckout );
		window.addEventListener( 'blur', function () {
			window.setTimeout( function () {
				if ( document.activeElement && 'IFRAME' === document.activeElement.tagName ) {
					leaveCheckout();
				}
			}, 0 );
		} );
	}

	if ( config.endpoint && config.orders ) {
		watchPurchases();
	}

	// The thank-you page of WooCommerce, which needs no purchase event for this.
	if ( config.endpoint && config.stats && document.body && document.body.classList.contains( 'woocommerce-order-received' ) ) {
		paid();
	}

	/*
	 * Forms embedded from other services tell the page when they were sent. Only messages from
	 * the service's own address are accepted.
	 */
	var EMBED_HOSTS = {
		hubspot: /(^|\.)(hsforms\.(com|net)|hubspot\.com|hubspotusercontent[\w-]*\.net)$/,
		tally: /^tally\.so$/,
		typeform: /(^|\.)typeform\.com$/,
		calendly: /^calendly\.com$/,
		jotform: /(^|\.)jotform\.(com|eu)$/,
	};

	function fromHost( origin, provider ) {
		try {
			return EMBED_HOSTS[ provider ].test( new URL( origin ).hostname );
		} catch ( e ) {
			return false;
		}
	}

	function sendEmbed( provider, id, name, fields ) {
		fields = fields.filter( function ( field ) {
			return '' !== field.value;
		} );

		if ( fields.length ) {
			send( 'submit', { embed: provider, id: trim( id, 64 ), form: trim( name, 191 ), fields: fields.slice( 0, 50 ) } );
		}
	}

	// Without the cookie, the source is the one of this page, as with any other form.
	function embedTouch( data ) {
		var current = done || false === config.pageSource ? null : currentTouch();

		if ( current && current.isNew ) {
			data.touch = JSON.stringify( current.touch );
		}

		return data;
	}

	/*
	 * Jotform sends the answers to the site from its own servers. When a visitor clicks into one
	 * of its forms, the site keeps the source of the visit until they arrive.
	 */
	var jotforms = {};

	function jotformStarted() {
		var frame = document.activeElement;

		if ( ! frame || 'IFRAME' !== frame.tagName ) {
			return;
		}

		// Loaded later or by a script, the frame may have no address of its own but the ID
		// Jotform gives it, e.g. "JotFormIFrame-221036084847052".
		var address = frame.src || frame.getAttribute( 'data-src' ) || '';

		if ( ! /^jotform/i.test( frame.id ) && ! fromHost( address, 'jotform' ) ) {
			return;
		}

		var id = ( /\d{10,20}/.exec( frame.id + ' ' + address ) || [ '' ] )[ 0 ];

		if ( ! jotforms[ id || '-' ] ) {
			jotforms[ id || '-' ] = true;
			send( 'started', embedTouch( { embed: 'jotform', id: id } ) );
		}
	}

	function jotformSent( data ) {
		if ( 'string' === typeof data && -1 !== data.indexOf( 'submission-completed' ) ) {
			try {
				data = JSON.parse( data );
			} catch ( e ) {
				return;
			}
		}

		if ( data && 'submission-completed' === data.action && data.formID ) {
			send( 'submit', embedTouch( { embed: 'jotform', id: trim( String( data.formID ), 64 ), form: 'Jotform', fields: [ embedField( 'submission', 'Jotform', 'sent' ) ] } ) );
		}
	}

	function embedField( name, label, value ) {
		value = Array.isArray( value ) ? value.join( ', ' ) : value;

		return { name: trim( name, 191 ), label: trim( label || name, 200 ), type: /e-?mail/i.test( name ) ? 'email' : '', value: trim( null === value || undefined === value ? '' : value, 5000 ) };
	}

	/*
	 * Live chats. A visitor who starts a chat counts as a contact with the source of the visit,
	 * like a click on the phone number; one who leaves a name, an email address or a phone
	 * number in the chat becomes a lead. Only the contact fields and the message of an offline
	 * form are sent, never the conversation. Each chat is looked for until it has loaded.
	 */
	var chats = { started: {}, sent: {}, hooked: {} };

	function chatStarted( provider, label ) {
		if ( chats.started[ provider ] || ! config.clicks ) {
			return;
		}

		chats.started[ provider ] = true;
		send( 'click', { type: 'chat', target: label, page: trim( window.location.pathname, 255 ) } );
	}

	// Name, email address, phone and message from what a chat passes: an object, or a list of
	// questions with their answers as in pre-chat forms.
	function chatDetails( data ) {
		var details = {};
		var keys = { name: /name|nickname/i, email: /e-?mail/i, phone: /phone|tel/i, message: /message|question|frage|nachricht/i };

		function take( label, value ) {
			if ( 'string' !== typeof value || '' === value.trim() ) {
				return;
			}

			Object.keys( keys ).forEach( function ( key ) {
				if ( ! details[ key ] && keys[ key ].test( label ) ) {
					details[ key ] = value.trim();
				}
			} );
		}

		( Array.isArray( data ) ? data : [ data ] ).forEach( function ( item ) {
			if ( ! item || 'object' !== typeof item ) {
				return;
			}

			if ( undefined !== item.answer || undefined !== item.value ) {
				take( String( item.label || item.name || '' ), String( undefined !== item.answer ? item.answer : item.value ) );
				return;
			}

			Object.keys( item ).forEach( function ( key ) {
				if ( item[ key ] && 'object' === typeof item[ key ] && ! Array.isArray( item[ key ] ) ) {
					Object.keys( item[ key ] ).forEach( function ( inner ) {
						take( inner, item[ key ][ inner ] );
					} );
				} else {
					take( key, item[ key ] );
				}
			} );
		} );

		return details;
	}

	function chatContact( provider, label, details ) {
		var labels = { name: 'Name', email: 'Email', phone: 'Phone', message: 'Message', visitor: label + ' visitor ID' };
		var fields = Object.keys( labels ).filter( function ( key ) {
			return details[ key ];
		} ).map( function ( key ) {
			return embedField( key, labels[ key ], details[ key ] );
		} );
		var key = provider + '|' + JSON.stringify( details );

		if ( ! fields.length || chats.sent[ key ] ) {
			return;
		}

		chats.sent[ key ] = true;
		chatStarted( provider, label );
		sendEmbed( provider, 'chat', label + ' chat', fields );
	}

	// Wraps a callback a chat calls by name, keeping the one the site may have set itself.
	function chatCallback( owner, name, callback ) {
		var previous = owner[ name ];

		owner[ name ] = function () {
			try {
				if ( 'function' === typeof previous ) {
					previous.apply( this, arguments );
				}
			} catch ( e ) {}

			callback.apply( this, arguments );
		};
	}

	var CHATS = {
		tawkto: function () {
			var api = window.Tawk_API;

			if ( ! api || 'object' !== typeof api ) {
				return false;
			}

			chatCallback( api, 'onChatStarted', function () {
				chatStarted( 'tawkto', 'tawk.to' );
			} );
			chatCallback( api, 'onPrechatSubmit', function ( data ) {
				chatContact( 'tawkto', 'tawk.to', chatDetails( data ) );
			} );
			chatCallback( api, 'onOfflineSubmit', function ( data ) {
				chatContact( 'tawkto', 'tawk.to', chatDetails( data ) );
			} );
			return true;
		},
		tidio: function () {
			var api = window.tidioChatApi;

			if ( ! api || 'function' !== typeof api.on ) {
				return false;
			}

			api.on( 'conversationStart', function () {
				chatStarted( 'tidio', 'Tidio' );
			} );
			api.on( 'messageFromVisitor', function () {
				chatStarted( 'tidio', 'Tidio' );
			} );
			api.on( 'preFormFilled', function ( data ) {
				chatContact( 'tidio', 'Tidio', chatDetails( data ) );
			} );
			return true;
		},
		crisp: function () {
			var api = window.$crisp;

			if ( ! api || 'function' !== typeof api.push ) {
				return false;
			}

			api.push( [ 'on', 'message:sent', function () {
				chatStarted( 'crisp', 'Crisp' );
			} ] );
			[ 'user:email:changed', 'user:phone:changed', 'user:nickname:changed' ].forEach( function ( event ) {
				api.push( [ 'on', event, function () {
					var details = {};

					try {
						details = { name: api.get( 'user:nickname' ) || '', email: api.get( 'user:email' ) || '', phone: api.get( 'user:phone' ) || '' };
					} catch ( e ) {}

					// A name alone is often a placeholder of the chat itself; it waits for more.
					if ( details.email || details.phone ) {
						chatContact( 'crisp', 'Crisp', details );
					}
				} ] );
			} );
			return true;
		},
		livechat: function () {
			var api = window.LiveChatWidget;

			if ( ! api || 'function' !== typeof api.on ) {
				return false;
			}

			api.on( 'new_event', function ( event ) {
				if ( event && event.author && 'customer' === event.author.type ) {
					chatStarted( 'livechat', 'LiveChat' );
				}
			} );
			api.on( 'form_submitted', function () {
				try {
					var customer = api.get( 'customer_data' ) || {};
					chatContact( 'livechat', 'LiveChat', { name: customer.name || '', email: customer.email || '' } );
				} catch ( e ) {}
			} );
			return true;
		},
		drift: function () {
			var api = window.drift;

			if ( ! api || 'function' !== typeof api.on ) {
				return false;
			}

			api.on( 'ready', function () {
				api.on( 'startConversation', function () {
					chatStarted( 'drift', 'Drift' );
				} );
				api.on( 'emailCapture', function ( event ) {
					chatContact( 'drift', 'Drift', { email: event && event.data && event.data.email ? String( event.data.email ) : '' } );
				} );
			} );
			return true;
		},
		intercom: function () {
			var api = window.Intercom;

			if ( 'function' !== typeof api ) {
				return false;
			}

			// Intercom does not share the address it was given, only that there is one: the lead
			// carries the ID of the visitor in Intercom.
			api( 'onUserEmailSupplied', function () {
				var visitor = '';

				try {
					visitor = String( api( 'getVisitorId' ) || '' );
				} catch ( e ) {}

				chatContact( 'intercom', 'Intercom', { visitor: visitor || 'yes' } );
			} );
			return true;
		},
		hubspot: function () {
			var api = window.HubSpotConversations;

			if ( ! api || 'function' !== typeof api.on ) {
				return false;
			}

			api.on( 'conversationStarted', function () {
				chatStarted( 'hubspot', 'HubSpot' );
			} );
			return true;
		},
	};

	function listenToChats() {
		var tries = 0;

		function look() {
			Object.keys( CHATS ).forEach( function ( provider ) {
				if ( ! chats.hooked[ provider ] ) {
					try {
						chats.hooked[ provider ] = CHATS[ provider ]();
					} catch ( e ) {
						chats.hooked[ provider ] = true;
					}
				}
			} );

			if ( ++tries < 30 && Object.keys( CHATS ).some( function ( provider ) {
				return ! chats.hooked[ provider ];
			} ) ) {
				window.setTimeout( look, 2000 );
			}
		}

		document.addEventListener( 'tidioChat-ready', look );
		look();
	}

	function listenToEmbeds() {
		window.addEventListener( 'message', function ( event ) {
			var data = event.data;

			// HubSpot forms (classic embed code) run in the page or in a HubSpot frame.
			if ( data && 'hsFormCallback' === data.type && 'onFormSubmitted' === data.eventName && ( event.origin === window.location.origin || fromHost( event.origin, 'hubspot' ) ) ) {
				var values = ( data.data && data.data.submissionValues ) || {};
				sendEmbed( 'hubspot', data.id, 'HubSpot', Object.keys( values ).map( function ( key ) {
					return embedField( key, key, values[ key ] );
				} ) );
				return;
			}

			if ( 'string' === typeof data && -1 !== data.indexOf( 'Tally.FormSubmitted' ) && fromHost( event.origin, 'tally' ) ) {
				var tally;
				try {
					tally = JSON.parse( data ).payload || {};
				} catch ( e ) {
					return;
				}
				sendEmbed( 'tally', tally.formId, tally.formName || 'Tally', ( tally.fields || [] ).map( function ( field ) {
					var answer = field.answer && 'object' === typeof field.answer ? field.answer.value : field.answer;
					return embedField( field.id || '', field.title, answer );
				} ) );
				return;
			}

			// Typeform and Calendly do not share the answers with the page, only that there is one.
			if ( data && 'form-submit' === data.type && data.responseId && fromHost( event.origin, 'typeform' ) ) {
				sendEmbed( 'typeform', data.formId, 'Typeform', [ embedField( 'response_id', 'Typeform response', data.responseId ) ] );
				return;
			}

			if ( data && 'calendly.event_scheduled' === data.event && fromHost( event.origin, 'calendly' ) ) {
				var invitee = data.payload && data.payload.invitee && data.payload.invitee.uri;
				sendEmbed( 'calendly', '', 'Calendly', [ embedField( 'booking', 'Calendly booking', invitee || 'booked' ) ] );
				return;
			}

			if ( fromHost( event.origin, 'jotform' ) ) {
				jotformStarted();
				jotformSent( data );
			}
		} );

		// The page loses the focus to the frame when a visitor clicks into the form; from one frame
		// to another it does not, so a message of the form is a reason to look, too.
		window.addEventListener( 'blur', function () {
			window.setTimeout( jotformStarted, 0 );
		} );

		// HubSpot forms (new embed code).
		window.addEventListener( 'hs-form-event:on-submission:success', function ( event ) {
			var api = window.HubSpotFormsV4;
			var hubspot = api && api.getFormFromEvent ? api.getFormFromEvent( event ) : null;

			if ( ! hubspot || ! hubspot.getFormFieldValues ) {
				return;
			}

			Promise.resolve( hubspot.getFormFieldValues() ).then( function ( values ) {
				sendEmbed( 'hubspot', event.detail && event.detail.formId, 'HubSpot', ( values || [] ).map( function ( item ) {
					var name = String( item.name || '' ).replace( /^\d+-\d+\//, '' );
					return embedField( name, name, item.value );
				} ) );
			} ).catch( function () {} );
		} );
	}

	/*
	 * Form analytics: how many visitors start a form, how many send it, and the field they were
	 * at when they left. Only the form name and field labels are sent, never what was typed.
	 */
	var NOT_LEAD_FORMS = '[role="search"], .search-form, .comment-form, #commentform, #loginform, .woocommerce-form-login, form.checkout, form.woocommerce-cart-form';
	var started = [];

	// Counting forms needs no consent: only the form's name, the label of the field and whether
	// it was sent are sent, without cookies or an ID of the visitor.
	function counting() {
		return done || !! config.stats || !! config.dataLayer;
	}

	function isLeadForm( form ) {
		try {
			if ( form.matches( NOT_LEAD_FORMS ) || isAccountForm( form ) ) {
				return false;
			}
			if ( form.matches( HANDLED ) || inSelection( form, config.forms ) ) {
				return true;
			}
		} catch ( e ) {}

		return !! form.querySelector( 'input[type="email"], input[type="tel"], textarea' );
	}

	function formState( form, create ) {
		for ( var i = 0; i < started.length; i++ ) {
			if ( started[ i ].form === form ) {
				return started[ i ];
			}
		}

		if ( ! create || ! isLeadForm( form ) ) {
			return null;
		}

		started.push( { form: form, field: '', reported: false } );
		return started[ started.length - 1 ];
	}

	// The form the visitor started last and has not sent, with the field they were at, for the
	// help next to a form in Dealroot Pro.
	window.dealroot = window.dealroot || {};
	window.dealroot.stuckForm = function () {
		for ( var i = started.length - 1; i >= 0; i-- ) {
			if ( ! started[ i ].reported && started[ i ].form.isConnected ) {
				return { form: trim( formName( started[ i ].form ), 191 ), field: started[ i ].field };
			}
		}

		return null;
	};

	// Form plugin and form ID, so the form appears under the title it has in the plugin: the
	// plugin's form selector, then where its ID is, as an attribute or the name of a hidden input.
	var FORM_PLUGINS = [
		[ 'cf7', '.wpcf7-form', 'input:_wpcf7' ],
		[ 'wpforms', '.wpforms-form', 'data-formid' ],
		[ 'gravityforms', '.gform_wrapper form', 'input:gform_submit' ],
		[ 'formidable', '.frm-show-form', 'input:form_id' ],
		[ 'forminator', '.forminator-custom-form', 'data-form-id' ],
		[ 'jetformbuilder', '.jet-form-builder', 'data-form-id' ],
		[ 'everestforms', '.everest-form', 'data-formid' ],
		[ 'wsform', '.wsf-form', 'data-id' ],
		[ 'sureforms', '.srfm-form', 'form-id' ],
		[ 'happyforms', 'form[id^="happyforms-form-"]', 'input:happyforms_form_id' ],
		[ 'kadence', '.kb-advanced-form', 'input:_kb_adv_form_post_id' ],
		[ 'mc4wp', '.mc4wp-form', 'data-id' ],
		[ 'mailpoet', '.mailpoet_form', 'input:data[form_id]' ],
		[ 'ultimatemember', '.um-register form', 'input:form_id' ],
	];

	function formSource( form ) {
		for ( var i = 0; i < FORM_PLUGINS.length; i++ ) {
			if ( form.matches( FORM_PLUGINS[ i ][ 1 ] ) ) {
				var where = FORM_PLUGINS[ i ][ 2 ];
				var input = 0 === where.indexOf( 'input:' ) ? form.querySelector( 'input[name="' + where.slice( 6 ) + '"]' ) : null;
				var id = input ? input.value : form.getAttribute( where ) || '';

				return /^\d+$/.test( id ) ? FORM_PLUGINS[ i ][ 0 ] + ':' + id : '';
			}
		}

		return '';
	}

	// Forms whose button was pressed in the last moments and that are not counted as sent yet.
	// A shop's checkout or a form sent from script raises no submit event: such a form is sent
	// when, right after the press, the page sends what was typed or goes to the next page.
	function pressedForms( within ) {
		var now = Date.now();

		return started.filter( function ( state ) {
			return ! state.reported && state.pressed && now - state.pressed <= within;
		} );
	}

	function press( form ) {
		var state = form ? formState( form, true ) : null;

		// A press that the browser stopped because a required field is empty sends nothing.
		if ( state && ! ( form.checkValidity && ! form.checkValidity() ) ) {
			state.pressed = Date.now();
		}
	}

	function report( form, data ) {
		data.form = trim( formName( form ), 191 );
		data.source = formSource( form );
		send( 'form', data );
	}

	function formSent( form ) {
		var state = formState( form, true );

		if ( ! state || state.reported ) {
			return;
		}

		state.reported = true;
		clarityMark( 'dealroot_form_sent' );
		pushLead( form );

		if ( ! config.stats ) {
			return;
		}

		// A checkout is sent only when the order follows: until then it counts as left at the
		// payment, and the order page turns it into a sent one.
		if ( config.checkout && isCheckout( form ) ) {
			var name = trim( formName( form ), 191 );
			var field = trim( config.payment || 'Payment', 191 );

			send( 'form', { form: name, source: formSource( form ), sent: false, field: field } );
			holdForPayment( form, field );
			return;
		}

		report( form, { sent: true } );
	}

	// Remembers a checkout counted as left, for the order page of this tab.
	function holdForPayment( form, field ) {
		try {
			window.sessionStorage.setItem( 'dealroot_pay', JSON.stringify( { form: trim( formName( form ), 191 ), source: formSource( form ), field: field, at: Date.now() } ) );
		} catch ( e ) {}
	}

	// The order of a checkout sent on this tab: the form counts as sent after all.
	function paid() {
		var pending = null;

		try {
			pending = JSON.parse( window.sessionStorage.getItem( 'dealroot_pay' ) || 'null' );
			window.sessionStorage.removeItem( 'dealroot_pay' );
		} catch ( e ) {}

		if ( pending && pending.form && Date.now() - pending.at < 86400000 ) {
			send( 'form', { form: pending.form, source: pending.source || '', sent: true, paid: true, field: pending.field || '' } );
		}
	}

	/*
	 * Tag managers: a sent enquiry form as the generate_lead event of Google Analytics 4 in the
	 * dataLayer, with where the visitor came from, so Google Tag Manager can start any tag with
	 * it. The source is only added once the visitor agreed to the tracking.
	 */
	function pushLead( form ) {
		if ( ! config.dataLayer ) {
			return;
		}

		var stored = done ? readCookie( COOKIE ) : null;
		var first = stored && stored.f ? stored.f : {};
		var last = stored && stored.l ? stored.l : first;
		var click = [ 'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat_id' ].filter( function ( key ) {
			return last[ key ] || first[ key ];
		} )[ 0 ] || '';
		var referrer = last.ref ? String( last.ref ).replace( /^https?:\/\//, '' ).split( '/' )[ 0 ] : '';
		var layer = window.dataLayer = window.dataLayer || [];

		layer.push( {
			event: 'generate_lead',
			lead_source: done ? ( last.utm_source || referrer || 'direct' ) : '',
			dealroot: {
				form: trim( formName( form ), 191 ),
				form_id: formSource( form ),
				source: last.utm_source || referrer,
				medium: last.utm_medium || '',
				campaign: last.utm_campaign || '',
				keyword: last.utm_term || '',
				click_id: click,
				first_source: first.utm_source || ( first.ref ? String( first.ref ).replace( /^https?:\/\//, '' ).split( '/' )[ 0 ] : '' ),
				landing_page: first.lp || '',
			},
		} );
	}

	// Contact Form 7 reports separately whether the submission passed validation.
	function cf7Sent( event ) {
		var target = event.target;
		var form = target && ( 'FORM' === target.tagName ? target : target.querySelector && target.querySelector( 'form' ) );

		if ( counting() && form ) {
			formSent( form );
		}
	}

	if ( config.endpoint ) {
		document.addEventListener( 'focusin', function ( event ) {
			var field = event.target;
			var form = field && field.form;

			if ( ! counting() || ! form || ! field.name || -1 !== SKIP_TYPES.indexOf( ( field.type || '' ).toLowerCase() ) ) {
				return;
			}

			var state = formState( form, true );
			if ( state ) {
				state.field = labelFor( field, form );
			}
		} );

		document.addEventListener( 'submit', function ( event ) {
			var form = event.target;

			if ( counting() && form && form.closest && ! form.closest( '.wpcf7' ) ) {
				formSent( form );
			}
		}, true );

		document.addEventListener( 'click', function ( event ) {
			var button = counting() && event.target && event.target.closest ? event.target.closest( SEND_BUTTONS ) : null;

			if ( button && 'reset' !== ( button.type || '' ).toLowerCase() ) {
				press( button.form || button.closest( 'form' ) );
			}
		}, true );

		document.addEventListener( 'keydown', function ( event ) {
			var field = event.target;

			if ( counting() && 'Enter' === event.key && field && field.form && 'TEXTAREA' !== field.tagName ) {
				press( field.form );
			}
		}, true );

		document.addEventListener( 'wpcf7mailsent', cf7Sent );

		listenToEmbeds();
		listenToChats();
		document.addEventListener( 'wpcf7mailfailed', cf7Sent );

		// Themes that send a form from script with form.submit() raise no submit event, so the
		// call itself is watched. The form is always sent as before.
		if ( window.HTMLFormElement && 'function' === typeof window.HTMLFormElement.prototype.submit ) {
			var nativeSubmit = window.HTMLFormElement.prototype.submit;

			window.HTMLFormElement.prototype.submit = function () {
				try {
					captureForm( this );
					if ( counting() && ! ( this.closest && this.closest( '.wpcf7' ) ) ) {
						formSent( this );
					}
				} catch ( e ) {}

				return nativeSubmit.apply( this, arguments );
			};
		}

		window.addEventListener( 'pagehide', function () {
			if ( ! config.stats ) {
				return;
			}

			// A page left right after pressing the button went on with what was sent, e.g. to
			// the payment or the thank-you page.
			pressedForms( 10000 ).forEach( function ( state ) {
				formSent( state.form );
			} );

			started.forEach( function ( state ) {
				if ( ! state.reported ) {
					state.reported = true;
					report( state.form, { sent: false, field: trim( state.field, 191 ) } );

					// A checkout paid with a button the page does not see, e.g. PayPal's in its own
					// frame, is left for the payment: the order that follows makes it a sent one.
					if ( config.checkout && isCheckout( state.form ) ) {
						holdForPayment( state.form, trim( state.field, 191 ) );
					}
				}
			} );
		} );
	}
} )();
