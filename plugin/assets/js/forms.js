/**
 * Form scan: opens the pages of the site without cookies, like a first-time visitor, and
 * reports the forms it finds on them.
 */
( function () {
	'use strict';

	var config = window.dealrootForms || {};
	var button = document.getElementById( 'dealroot-scan' );

	// Select all checkbox in the table header.
	var all = document.getElementById( 'dealroot-forms-all' );
	if ( all ) {
		var boxes = document.querySelectorAll( '.dealroot-forms-list tbody input[type="checkbox"]:not(:disabled)' );
		var sync = function () {
			var on = Array.prototype.filter.call( boxes, function ( box ) {
				return box.checked;
			} ).length;

			all.checked = boxes.length > 0 && on === boxes.length;
			all.indeterminate = on > 0 && on < boxes.length;
		};

		all.addEventListener( 'change', function () {
			boxes.forEach( function ( box ) {
				box.checked = all.checked;
			} );
		} );
		boxes.forEach( function ( box ) {
			box.addEventListener( 'change', sync );
		} );
		sync();
	}

	if ( ! button || ! config.urls ) {
		return;
	}

	var PLUGINS = [
		{ key: 'cf7', form: 'form.wpcf7-form', id: function ( f ) { return value( f, 'input[name="_wpcf7"]' ); } },
		{ key: 'wpforms', form: 'form.wpforms-form', id: function ( f ) { return f.getAttribute( 'data-formid' ) || match( f.id, /^wpforms-form-(\d+)$/ ); } },
		{ key: 'gravityforms', form: '.gform_wrapper form, form[id^="gform_"]', id: function ( f ) { return value( f, 'input[name="gform_submit"]' ) || match( f.id, /^gform_(\d+)$/ ); } },
		{ key: 'fluentforms', form: 'form.frm-fluent-form', id: function ( f ) { return f.getAttribute( 'data-form_id' ) || match( f.id, /^fluentform_(\d+)$/ ); } },
		{ key: 'ninjaforms', form: '.nf-form-cont form', id: function ( f ) { var box = f.closest( '.nf-form-cont' ); return box ? match( box.id, /^nf-form-(\d+)-cont$/ ) : ''; } },
		{ key: 'formidable', form: 'form.frm-show-form', id: function ( f ) { return value( f, 'input[name="form_id"]' ); } },
		{ key: 'forminator', form: 'form.forminator-custom-form', id: function ( f ) { return f.getAttribute( 'data-form-id' ) || match( f.id, /^forminator-module-(\d+)$/ ); } },
		{ key: 'jetformbuilder', form: 'form.jet-form-builder', id: function ( f ) { return f.getAttribute( 'data-form-id' ); } },
		{ key: 'elementor', form: 'form.elementor-form', id: function ( f ) { return value( f, 'input[name="form_id"]' ); } },
		{ key: 'everestforms', form: 'form.everest-form', id: function ( f ) { return f.getAttribute( 'data-formid' ) || value( f, 'input[name="everest_forms[id]"]' ); } },
		{ key: 'wsform', form: 'form.wsf-form', id: function ( f ) { return f.getAttribute( 'data-id' ); } },
		{ key: 'sureforms', form: 'form.srfm-form', id: function ( f ) { return f.getAttribute( 'form-id' ) || value( f, 'input[name="form-id"]' ); } },
		{ key: 'metform', form: 'form.metform-form-content', id: function ( f ) { var box = f.closest( '.mf-form-wrapper[data-form-id]' ); return box ? box.getAttribute( 'data-form-id' ) : ''; } },
		{ key: 'happyforms', form: 'form[id^="happyforms-form-"]', id: function ( f ) { return value( f, 'input[name="happyforms_form_id"]' ); } },
		{ key: 'jetpack', form: 'form.jetpack-contact-form__form, form.contact-form', id: function ( f ) { return value( f, 'input[name="contact-form-id"]' ); } },
		{ key: 'kadence', form: 'form.kb-advanced-form', id: function ( f ) { return value( f, 'input[name="_kb_adv_form_post_id"]' ); } },
		{ key: 'kadence', form: 'form.kb-form', id: function ( f ) { var page = value( f, 'input[name="_kb_form_post_id"]' ), block = value( f, 'input[name="_kb_form_id"]' ); return page && block ? ( page + '-' + block ).replace( /[^\w-]/g, '' ).slice( 0, 64 ) : ''; } },
		{ key: 'spectra', form: 'form.uagb-forms-main-form', id: function ( f ) { return ( f.getAttribute( 'name' ) || '' ).replace( /^uagb-form-/, '' ); } },
		{ key: 'otter', form: 'form.otter-form__container', id: function ( f ) { var box = f.closest( '[id^="wp-block-themeisle-blocks-form-"]' ); return box ? box.id.replace( 'wp-block-themeisle-blocks-form-', '' ) : ''; } },
		{ key: 'divi', form: 'form.et_pb_contact_form', auto: true, id: function ( f ) { var box = f.closest( '.et_pb_contact_form_container' ); return box ? box.getAttribute( 'data-form_unique_id' ) : ''; } },
		{ key: 'bricks', form: 'form.brxe-form', auto: true, id: function ( f ) { return f.getAttribute( 'data-element-id' ) || ( f.id || '' ).replace( /^brxe-/, '' ); } },
		{ key: 'beaverbuilder', form: '.fl-module-contact-form form', auto: true, id: function ( f ) { var module = f.closest( '[data-node]' ); return module ? module.getAttribute( 'data-node' ) : ''; } },
		{ key: 'thrive', form: '.thrv_lead_generation form', auto: true, id: function ( f ) { return value( f, 'input[name="_tcb_id"]' ); } },
		{ key: 'mc4wp', form: 'form.mc4wp-form', id: function ( f ) { return f.getAttribute( 'data-id' ); } },
		{ key: 'mailpoet', form: 'form.mailpoet_form', id: function ( f ) { return value( f, 'input[name="data[form_id]"]' ); } },
		{ key: 'ultimatemember', form: '.um-register form', id: function ( f ) { return value( f, 'input[name="form_id"]' ); } },
	];

	// Searches, logins, comments and shop forms are never enquiries.
	var TECHNICAL = '[role="search"], .search-form, .searchform, #searchform, .woocommerce-product-search, .wp-block-search, .comment-form, #commentform, #loginform, .login-form, .woocommerce-form-login, .woocommerce-form-register, .woocommerce-ResetPassword, .lost_reset_password, .post-password-form, form.cart, form.checkout, .woocommerce-cart-form, .woocommerce-ordering, .variations_form, form[action*="wp-login.php"], form[action*="wp-comments-post.php"]';

	// Tools that only logged-in users see on the site, e.g. the toolbar and the WPForms Themes Editor;
	// the rendered scan runs logged in, so their fields are no forms of the site.
	var LOGGED_IN_UI = '#wpadminbar, #wpforms-themes-editor, #query-monitor-main, #qm';

	var NEWSLETTER = '.mc4wp-form, .mailpoet_form, .tnp-subscription, .tnp-form, [id^="sib_signup_form"], .sib_signup_form, .newsletter-form, .klaviyo-form, .ml-block-form, form[id*="newsletter" i], form[class*="newsletter" i], form[action*="newsletter" i], form[id*="subscribe" i], form[action*="subscribe" i]';

	var EMBEDS = [
		[ /(^|\.)calendly\.com$/, 'Calendly' ],
		[ /(^|\.)typeform\.com$/, 'Typeform' ],
		[ /(^|\.)(hsforms\.com|hsforms\.net|hubspot\.com)$/, 'HubSpot' ],
		[ /^forms\.(office|microsoft)\.com$/, 'Microsoft Forms' ],
		[ /^docs\.google\.com$/, 'Google Forms', /^\/forms\// ],
		[ /^forms\.gle$/, 'Google Forms' ],
		[ /(^|\.)tally\.so$/, 'Tally' ],
		[ /(^|\.)jotform\.(com|eu)$/, 'Jotform' ],
		[ /(^|\.)zohopublic\.(com|eu|in)$|^forms\.zoho\./, 'Zoho Forms' ],
		[ /(^|\.)cognitoforms\.com$/, 'Cognito Forms' ],
		[ /(^|\.)fillout\.com$/, 'Fillout' ],
		[ /(^|\.)paperform\.co$/, 'Paperform' ],
		[ /(^|\.)cal\.com$/, 'Cal.com' ],
		[ /(^|\.)acuityscheduling\.com$/, 'Acuity Scheduling' ],
		[ /(^|\.)tidycal\.com$/, 'TidyCal' ],
		[ /(^|\.)airtable\.com$/, 'Airtable' ],
	];

	// Pages looked at as a browser shows them, with their scripts run.
	var RENDERED = 20;
	// Most pages the scan adds from links, one of each kind such as /produkt/… or /event/….
	var LINKED = 25;

	var FILLABLE = 'input:not([type]), input[type="text"], input[type="email"], input[type="tel"], input[type="number"], input[type="url"], input[type="date"], textarea, select';

	function value( form, selector ) {
		var input = form.querySelector( selector );
		return input ? input.value : '';
	}

	function match( text, pattern ) {
		var found = ( text || '' ).match( pattern );
		return found ? found[ 1 ] : '';
	}

	function clean( text, max ) {
		text = ( text || '' ).replace( /\s+/g, ' ' ).trim();
		return text.length > max ? text.slice( 0, max - 1 ) + '…' : text;
	}

	function matches( element, selector ) {
		try {
			return element.matches( selector );
		} catch ( e ) {
			return false;
		}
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
				if ( matches( sibling, OTHER_FORM ) || sibling.querySelector( OTHER_FORM ) ) {
					return '';
				}

				var found = matches( sibling, 'h1, h2, h3, h4' ) ? sibling : sibling.querySelector( 'h1, h2, h3, h4' );
				if ( found ) {
					return headingText( found );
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

	// The heading right before the form, else one inside it, else further up the page.
	function heading( form ) {
		var inside = form.querySelector( 'h1, h2, h3, h4, legend' );

		return before( form, 1 ) || ( inside ? headingText( inside ) : '' ) || ( isNewsletter( form ) ? emailLabel( form ) : '' ) || before( form, 4 );
	}

	// The heading's own words, without what a page fills into it: one pop-up that serves many
	// products, titled "Bestellanfrage für <span>Ring</span>", is named "Bestellanfrage".
	function headingText( element ) {
		var own = Array.prototype.filter.call( element.childNodes, function ( node ) {
			return 3 === node.nodeType;
		} ).map( function ( node ) {
			return node.textContent;
		} ).join( ' ' ).replace( /\s+/g, ' ' ).trim();

		if ( own && own !== element.textContent.replace( /\s+/g, ' ' ).trim() ) {
			own = withoutConnector( own );

			if ( own.length >= 3 ) {
				return own;
			}
		}

		return element.textContent;
	}

	// "Bestellanfrage für" becomes "Bestellanfrage".
	function withoutConnector( text ) {
		return text.replace( /\s+(for|für|zu|zum|zur|de|du|des|pour|per|para|por|voor|van|dla|na|o|для|на|о|про)$/i, '' ).replace( /[\s:–—-]+$/, '' );
	}

	// One form on many pages whose title names the page, e.g. "Bestellanfrage für Ring" and
	// "Bestellanfrage für Armreif", is named by what the titles share: "Bestellanfrage".
	function sharedName( a, b ) {
		var first = a.split( ' ' );
		var second = b.split( ' ' );
		var words = [];

		for ( var i = 0; i < first.length && first[ i ] === second[ i ]; i++ ) {
			words.push( first[ i ] );
		}

		var shared = withoutConnector( words.join( ' ' ) );
		return shared.length >= 3 ? shared : '';
	}

	// The words on the button, e.g. "Jetzt anfragen".
	function submitText( form ) {
		var submit = form.querySelector( submitButtons( form ) );

		return submit ? clean( submit.value || submit.textContent, 80 ) : '';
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

	function formName( form, doc ) {
		var named = form.getAttribute( 'aria-label' ) || form.getAttribute( 'data-name' ) || form.getAttribute( 'name' ) || '';
		var title = form.querySelector( '.wpforms-title, .gform_title, .frm_form_title' );
		var submit = form.querySelector( submitButtons( form ) );

		if ( named && ! /^(form|contact|wpcf7-f\d+.*)$/i.test( named ) ) {
			return clean( named, 80 );
		}

		var text = ( title && title.textContent ) || heading( form );
		if ( text && repeated( form, text ) ) {
			text = '';
		}

		return clean( text || ( submit && ( submit.value || submit.textContent ) ) || named || doc.title, 80 );
	}

	function fillable( form ) {
		return Array.prototype.filter.call( form.querySelectorAll( FILLABLE ), function ( field ) {
			return 'hidden' !== ( field.getAttribute( 'type' ) || '' ).toLowerCase();
		} );
	}

	// Forms of an account: log in, register, forgotten password, edit the account, a coupon. The
	// same test as in the tracker, by markup, field names and the words on the button.
	var ACCOUNT = '#registerform, #lostpasswordform, #resetpassform, .woocommerce-EditAccountForm, .edit-account, .woocommerce-address-fields, .checkout_coupon, .woocommerce-form-coupon, .um-login, .um-password, .um-register, .bbp-login-form, .elementor-login, .tml, .pmpro_form, .rcp_form, .mepr-signup-form, .mepr-login-form, form[name="loginform"], form[name="registerform"], form[name="lostpasswordform"], form[name="resetpassform"], form[action*="lostpassword"], form[action*="lost-password"], form[action*="resetpass"], form[action*="reset-password"], form[action*="/login"], form[action*="/register"], form[action*="/my-account"]';
	var ACCOUNT_FIELDS = /^(user_login|log|pwd|pass[12]?|password\d?|user_pass(word)?|rp_key|new_?password|confirm_?password|password_?confirm(ation)?|current_?password|login|username|user_?name|coupon_code|account_\w+)$/i;
	var ACCOUNT_WORDS = /(password|passwort|kennwort|mot de passe|contraseña|wachtwoord|hasło|пароль|\blog ?in\b|sign ?in|einloggen|connexion|iniciar sesión|accedi|inloggen|zaloguj|увійти|войти|reset|forgot|vergessen|oublié|olvidad|dimenticat|vergeten|zapomnia|забули|забыли)/i;

	function isAccount( form ) {
		if ( matches( form, ACCOUNT ) ) {
			return true;
		}

		var named = Array.prototype.some.call( form.querySelectorAll( 'input[name]' ), function ( field ) {
			return 'hidden' !== ( field.getAttribute( 'type' ) || '' ).toLowerCase() && ACCOUNT_FIELDS.test( field.getAttribute( 'name' ) );
		} );

		if ( named ) {
			return true;
		}

		var button = form.querySelector( submitButtons( form ) );

		return !! button && ! form.querySelector( 'textarea' ) && ACCOUNT_WORDS.test( button.value || button.textContent || '' );
	}

	function isTechnical( form ) {
		var fields = fillable( form );

		if ( matches( form, TECHNICAL ) || form.querySelector( 'input[type="password"]' ) || ! fields.length || isAccount( form ) ) {
			return true;
		}

		// A single search box, e.g. a theme's own search form.
		return 1 === fields.length && /^(s|q|search|query)$/i.test( fields[ 0 ].getAttribute( 'name' ) || '' );
	}

	function isNewsletter( form ) {
		var fields = fillable( form );

		return matches( form, NEWSLETTER ) || ( fields.length <= 2 && !! form.querySelector( 'input[type="email"]' ) && ! form.querySelector( 'textarea, input[type="tel"]' ) );
	}

	function quoted( text ) {
		return /^[\w\-\[\]\.\/:]{1,80}$/.test( text ) ? '"' + text + '"' : '';
	}

	// Data attributes a theme gives a form, e.g. data-inquiry-form. Those that frameworks and
	// scripts add on their own are left out, since they change from build to build.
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

	// The form by up to three of its fields, for a form without an ID or a name of its own.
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
	function copiesOnly( form, selector, doc ) {
		var names = fieldNames( form );

		try {
			return Array.prototype.every.call( doc.querySelectorAll( selector ), function ( other ) {
				return fieldNames( other ) === names;
			} );
		} catch ( e ) {
			return false;
		}
	}

	// A selector that finds this form again on every page, preferring the most stable one.
	function selectorFor( form, doc ) {
		var candidates = [];
		var name = form.getAttribute( 'name' ) || '';
		var action = form.getAttribute( 'action' ) || '';

		if ( form.id && /^[A-Za-z][\w-]{0,60}$/.test( form.id ) && ! /\d{4,}/.test( form.id ) ) {
			candidates.push( 'form#' + form.id );
		}
		if ( quoted( name ) ) {
			candidates.push( 'form[name=' + quoted( name ) + ']' );
		}

		candidates = candidates.concat( dataSelectors( form ) );

		action = action.replace( /^https?:\/\/[^/]+/i, '' ).split( /[?#]/ )[ 0 ];
		if ( action && '/' !== action && quoted( action ) ) {
			candidates.push( 'form[action$=' + quoted( action ) + ']' );
		}

		var classes = Array.prototype.filter.call( form.classList, function ( item ) {
			return /^[A-Za-z][\w-]{2,40}$/.test( item ) && ! /\d{3,}/.test( item );
		} ).slice( 0, 2 );
		if ( classes.length ) {
			candidates.push( 'form.' + classes.join( '.' ) );
		}

		var fields = fieldSelector( form, 3 );
		if ( fields ) {
			candidates.push( fieldSelector( form, 1 ), fields );
		}

		var fallback = '';
		for ( var i = 0; i < candidates.length; i++ ) {
			try {
				if ( form.matches( candidates[ i ] ) ) {
					if ( 1 === doc.querySelectorAll( candidates[ i ] ).length ) {
						return candidates[ i ];
					}
					if ( ! fallback && copiesOnly( form, candidates[ i ], doc ) ) {
						fallback = candidates[ i ];
					}
				}
			} catch ( e ) {}
		}

		return fallback;
	}

	// A selector for the element around the fields of a form without <form>.
	function boxSelector( box, doc ) {
		var tag = box.tagName.toLowerCase();
		var candidates = [];

		if ( -1 === [ 'div', 'section', 'aside', 'article', 'fieldset', 'li', 'dialog' ].indexOf( tag ) ) {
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
				if ( box.matches( candidates[ i ] ) && ( 1 === doc.querySelectorAll( candidates[ i ] ).length || copiesOnly( box, candidates[ i ], doc ) ) ) {
					return candidates[ i ];
				}
			} catch ( e ) {}
		}

		return '';
	}

	// The form itself or an element around it, such as a pop-up, matches the selector.
	function within( form, selector ) {
		return matches( form, selector ) || !! ( form.parentElement && closest( form.parentElement, selector ) );
	}

	function closest( element, selector ) {
		try {
			return element.closest( selector );
		} catch ( e ) {
			return null;
		}
	}

	// Why a form is always saved: data-dealroot in the theme, or a selector in the settings.
	function codedBy( form ) {
		if ( within( form, '[data-dealroot]' ) ) {
			return 'attribute';
		}

		var manual = config.manual || [];
		for ( var i = 0; i < manual.length; i++ ) {
			if ( within( form, manual[ i ] ) ) {
				return manual[ i ];
			}
		}

		return '';
	}

	function markedName( form ) {
		var marked = matches( form, '[data-dealroot]' ) ? form : closest( form, '[data-dealroot]' );
		return marked ? marked.getAttribute( 'data-dealroot' ) : '';
	}

	// A form picked or switched off on this screen before is reported under the selector it was
	// saved with, so a scan that would build another selector for it keeps the choice.
	function picked( form ) {
		var selectors = ( config.picked || [] ).concat( config.declined || [] );

		for ( var i = 0; i < selectors.length; i++ ) {
			if ( within( form, selectors[ i ] ) ) {
				return selectors[ i ];
			}
		}

		return '';
	}

	function embedProvider( url ) {
		var link;

		try {
			link = new URL( url, window.location.href );
		} catch ( e ) {
			return '';
		}

		for ( var i = 0; i < EMBEDS.length; i++ ) {
			if ( EMBEDS[ i ][ 1 ] && EMBEDS[ i ][ 0 ].test( link.hostname ) && ( ! EMBEDS[ i ][ 2 ] || EMBEDS[ i ][ 2 ].test( link.pathname ) ) ) {
				return EMBEDS[ i ][ 1 ];
			}
		}

		return '';
	}

	function find( doc ) {
		var found = [];

		doc.querySelectorAll( 'form' ).forEach( function ( form ) {
			if ( closest( form, LOGGED_IN_UI ) ) {
				return;
			}

			var via = codedBy( form );
			if ( via ) {
				found.push( { kind: 'coded', via: via, selector: selectorFor( form, doc ), name: clean( markedName( form ) || formName( form, doc ), 80 ) } );
				return;
			}

			// Log in, register or a forgotten password, also when a form plugin built it.
			if ( isAccount( form ) || form.querySelector( 'input[type="password"]' ) ) {
				return;
			}

			for ( var i = 0; i < PLUGINS.length; i++ ) {
				if ( matches( form, PLUGINS[ i ].form ) ) {
					var id = String( PLUGINS[ i ].id( form ) || '' );

					if ( /^[\w-]{1,64}$/.test( id ) ) {
						found.push( { kind: 'plugin', plugin: PLUGINS[ i ].key, id: id, name: formName( form, doc ) } );
						return;
					}

					// Page builders whose forms carry no ID in the page are still saved by their integration.
					if ( PLUGINS[ i ].auto ) {
						found.push( { kind: 'auto', plugin: PLUGINS[ i ].key, name: formName( form, doc ) } );
						return;
					}
				}
			}

			var own = picked( form );
			if ( own ) {
				found.push( { kind: 'custom', selector: own, name: formName( form, doc ), button: submitText( form ), tag: isNewsletter( form ) ? 'newsletter' : '' } );
				return;
			}

			if ( isTechnical( form ) ) {
				return;
			}

			var selector = selectorFor( form, doc );
			if ( selector ) {
				found.push( { kind: 'custom', selector: selector, name: formName( form, doc ), button: submitText( form ), tag: isNewsletter( form ) ? 'newsletter' : '' } );
			}
		} );

		// Forms built without <form>: the element around an email, phone or message field that
		// also holds a button, e.g. a pop-up whose script sends what was typed.
		var boxes = [];
		doc.querySelectorAll( 'input[type="email"], input[type="tel"], textarea' ).forEach( function ( field ) {
			if ( closest( field, 'form' ) || closest( field, LOGGED_IN_UI ) ) {
				return;
			}

			for ( var element = field.parentElement, depth = 0; element && element !== doc.body && depth < 8; element = element.parentElement, depth++ ) {
				if ( element.querySelector( 'button, [role="button"], input[type="button"], input[type="submit"]' ) ) {
					if ( -1 === boxes.indexOf( element ) ) {
						boxes.push( element );
					}
					return;
				}
			}
		} );

		boxes.forEach( function ( box ) {
			var selector = boxSelector( box, doc );
			var own = picked( box );

			if ( own || selector ) {
				found.push( { kind: 'custom', selector: own || selector, name: formName( box, doc ), button: submitText( box ), tag: isNewsletter( box ) ? 'newsletter' : '' } );
			}
		} );

		// Ninja Forms and MetForm draw their forms with JavaScript, only the container is in the page.
		doc.querySelectorAll( '.nf-form-cont[id^="nf-form-"]' ).forEach( function ( box ) {
			var id = match( box.id, /^nf-form-(\d+)-cont$/ );
			if ( id ) {
				found.push( { kind: 'plugin', plugin: 'ninjaforms', id: id, name: '' } );
			}
		} );
		doc.querySelectorAll( '.mf-form-wrapper[data-form-id]' ).forEach( function ( box ) {
			var id = box.getAttribute( 'data-form-id' );
			if ( /^\d+$/.test( id ) ) {
				found.push( { kind: 'plugin', plugin: 'metform', id: id, name: '' } );
			}
		} );

		var sources = [];
		doc.querySelectorAll( 'iframe[src], iframe[data-src], [data-url].calendly-inline-widget, script[src]' ).forEach( function ( element ) {
			sources.push( element.getAttribute( 'src' ) || element.getAttribute( 'data-src' ) || element.getAttribute( 'data-url' ) || '' );
		} );
		if ( doc.querySelector( '[data-tf-widget], [data-tf-live], [data-tf-popup], [data-tf-slider]' ) ) {
			sources.push( 'https://form.typeform.com/' );
		}
		doc.querySelectorAll( 'script:not([src])' ).forEach( function ( script ) {
			if ( /hbspt\.forms\.create/.test( script.textContent ) ) {
				sources.push( 'https://share.hsforms.com/' );
			}
		} );

		sources.forEach( function ( source ) {
			var provider = embedProvider( source );
			// Scripts alone, e.g. a tracking code, are not a form.
			if ( provider && ( ! /\.js(\?|$)/.test( source ) || /hsforms|calendly\.com\/assets|embed\.typeform/.test( source ) ) ) {
				found.push( { kind: 'embed', provider: provider } );
			}
		} );

		return found;
	}

	function keyOf( item ) {
		switch ( item.kind ) {
			case 'plugin':
				return item.plugin + ':' + item.id;
			case 'custom':
				return 'custom:' + item.selector;
			case 'embed':
				return 'embed:' + item.provider;
			case 'auto':
				return 'auto:' + item.plugin;
			default:
				return 'coded:' + ( item.selector || item.name );
		}
	}

	// The site's own address as this screen uses it: the scan fails in the browser when the
	// site's settings say http:// or leave out www. and the admin screens use https://www.
	function ownUrl( url ) {
		try {
			var link = new URL( url, window.location.href );
			var here = window.location;

			if ( link.hostname.replace( /^www\./, '' ) === here.hostname.replace( /^www\./, '' ) ) {
				link.protocol = here.protocol;
				link.host = here.host;
			}

			return link.href;
		} catch ( e ) {
			return url;
		}
	}

	function load( url, credentials ) {
		var controller = window.AbortController ? new window.AbortController() : null;
		var timer = controller ? window.setTimeout( function () {
			controller.abort();
		}, 20000 ) : 0;

		return window.fetch( url, {
			credentials: credentials,
			cache: 'no-store',
			redirect: 'follow',
			signal: controller ? controller.signal : undefined,
		} ).then( function ( response ) {
			window.clearTimeout( timer );

			if ( ! response.ok || ! /text\/html/i.test( response.headers.get( 'content-type' ) || '' ) ) {
				throw new Error( 'status' );
			}

			return response.text();
		} );
	}

	// As a visitor first; logged in when the site only shows itself to logged-in users.
	function fetchPage( url ) {
		return load( ownUrl( url ), 'omit' ).catch( function () {
			return load( ownUrl( url ), 'same-origin' );
		} );
	}

	// The page as a browser shows it, with its scripts run, for forms that a script puts into
	// the page. It loads hidden, without the toolbar and without Dealroot counting a visit.
	function renderPage( url ) {
		return new Promise( function ( resolve ) {
			var frame = document.createElement( 'iframe' );
			var address = new URL( ownUrl( url ) );
			var timer = 0;

			function finish( result ) {
				window.clearTimeout( timer );
				if ( frame.parentNode ) {
					frame.parentNode.removeChild( frame );
				}
				resolve( result );
			}

			address.searchParams.set( 'dealroot_scan', '1' );

			frame.setAttribute( 'sandbox', 'allow-same-origin allow-scripts allow-forms' );
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.setAttribute( 'tabindex', '-1' );
			frame.style.cssText = 'position:absolute;left:-10000px;top:0;width:1280px;height:900px;border:0;visibility:hidden;';

			frame.addEventListener( 'load', function () {
				window.setTimeout( function () {
					var result = null;

					try {
						var doc = frame.contentDocument;

						if ( doc && doc.body && 'about:blank' !== doc.location.href ) {
							result = { forms: find( doc ), title: clean( doc.title, 120 ) };
						}
					} catch ( e ) {}

					finish( result );
				}, 2500 );
			} );

			timer = window.setTimeout( function () {
				finish( null );
			}, 15000 );

			frame.src = address.href;
			document.body.appendChild( frame );
		} );
	}

	var pageButton = document.getElementById( 'dealroot-scan-page' );
	var pageField = document.getElementById( 'dealroot-scan-url' );

	function showError( text ) {
		var box = document.querySelector( '.dealroot-scan__error' );
		if ( box ) {
			box.querySelector( 'p' ).textContent = text;
			box.hidden = false;
		}
		button.disabled = false;
		if ( pageButton ) {
			pageButton.disabled = false;
		}
	}

	button.addEventListener( 'click', function () {
		scan( config.urls.slice(), false );
	} );

	// A list from an earlier version lacks details; it is brought up to date once, by itself.
	if ( config.outdated ) {
		scan( config.urls.slice(), false, config.updating );
	}

	// One more page, e.g. a product page with a form in a pop-up. Its forms are added to the list.
	if ( pageButton && pageField ) {
		pageButton.addEventListener( 'click', function () {
			var url;

			try {
				url = new URL( pageField.value.trim(), config.home );
			} catch ( e ) {
				url = null;
			}

			if ( ! url || url.origin !== new URL( config.home ).origin ) {
				pageField.setCustomValidity( config.ownPage );
				pageField.reportValidity();
				return;
			}

			pageField.setCustomValidity( '' );
			scan( [ url.href ], true );
		} );

		pageField.addEventListener( 'input', function () {
			pageField.setCustomValidity( '' );
		} );

		pageField.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				pageButton.click();
			}
		} );
	}

	function sameSite( link ) {
		var home = new URL( config.home );

		return /^https?:$/.test( link.protocol ) && link.hostname.replace( /^www\./, '' ) === home.hostname.replace( /^www\./, '' );
	}

	// The kind of a page by its folder, e.g. "produkt" for /produkt/brautstrauss/. Pages at the
	// top level are on the list already, and so are pages of WordPress itself.
	function kindOf( url ) {
		var link;

		try {
			link = new URL( url, config.home );
		} catch ( e ) {
			return '';
		}

		if ( ! sameSite( link ) || link.search || /\/(wp-admin|wp-login\.php|wp-json|wp-content|wp-includes|feed|xmlrpc\.php)(\/|$)/.test( link.pathname ) || /\.(?!html?$|php$)[a-z0-9]{2,5}$/i.test( link.pathname ) ) {
			return '';
		}

		var parts = link.pathname.split( '/' ).filter( Boolean );
		if ( parts.length > 2 && 'page' === parts[ parts.length - 2 ] && /^\d+$/.test( parts[ parts.length - 1 ] ) ) {
			parts = parts.slice( 0, -2 );
		}

		return parts.length > 1 ? parts.slice( 0, -1 ).map( function ( part ) {
			return /^\d+$/.test( part ) ? '#' : part.toLowerCase();
		} ).join( '/' ) : '';
	}

	function scan( urls, merge, message ) {
		var first = urls[ 0 ];
		var total = urls.length;
		var done = 0;
		var failed = 0;
		var forms = {};
		// The first pages, home page first, are also looked at as a browser shows them.
		var shown = urls.slice( 0, RENDERED );
		// Pages of a kind the list lacks, such as products of a shop the theme builds itself,
		// are added from the links of the pages scanned.
		var kinds = {};
		var linked = 0;
		var progress = document.querySelector( '.dealroot-scan__progress' );
		var bar = progress.querySelector( 'progress' );
		var status = progress.querySelector( '.dealroot-scan__status' );
		var error = document.querySelector( '.dealroot-scan__error' );

		button.disabled = true;
		if ( pageButton ) {
			pageButton.disabled = true;
		}
		progress.hidden = false;
		if ( error ) {
			error.hidden = true;
		}
		bar.max = total;

		function step() {
			bar.value = done;
			status.textContent = ( message || config.progress ).replace( '%1$s', Math.min( done + 1, total ) ).replace( '%2$s', total );
		}

		function add( items, url, title ) {
			items.forEach( function ( item ) {
				var key = keyOf( item );

				if ( ! forms[ key ] ) {
					item.pages = [];
					forms[ key ] = item;
				}
				if ( ! forms[ key ].name && item.name ) {
					forms[ key ].name = item.name;
				} else if ( item.name && forms[ key ].name !== item.name && 'plugin' !== item.kind ) {
					// One form in the template of many pages, headed by the name of each product:
					// the words they share, or else the words on its button.
					forms[ key ].name = sharedName( forms[ key ].name, item.name ) || forms[ key ].button || forms[ key ].name;
				}
				if ( forms[ key ].pages.length < 20 && ! forms[ key ].pages.some( function ( page ) {
					return page.url === url;
				} ) ) {
					forms[ key ].pages.push( { url: url, title: title } );
				}
			} );
		}

		urls.forEach( function ( url ) {
			kinds[ kindOf( url ) ] = true;
		} );

		function follow( doc, url ) {
			doc.querySelectorAll( 'a[href]' ).forEach( function ( anchor ) {
				var link;

				if ( merge || linked >= LINKED ) {
					return;
				}

				try {
					link = new URL( anchor.getAttribute( 'href' ), url );
				} catch ( e ) {
					return;
				}

				link.hash = '';
				var kind = kindOf( link.href );

				if ( kind && ! kinds[ kind ] ) {
					kinds[ kind ] = true;
					linked++;
					urls.push( link.href );
					total++;
					bar.max = total;
				}
			} );
		}

		function scanPage( url ) {
			var rendered = -1 !== shown.indexOf( url );

			return fetchPage( url ).then( function ( html ) {
				if ( html.length > 4000000 ) {
					return true;
				}

				var doc = new window.DOMParser().parseFromString( html, 'text/html' );

				add( find( doc ), url, clean( doc.title, 120 ) );
				follow( doc, url );
				return true;
			} ).catch( function () {
				return false;
			} ).then( function ( opened ) {
				if ( ! rendered ) {
					return opened;
				}

				return renderPage( url ).then( function ( result ) {
					if ( result ) {
						add( result.forms, url, result.title );
						return true;
					}

					return opened;
				} );
			} ).then( function ( opened ) {
				if ( ! opened ) {
					failed++;
				}
				done++;
				step();
			} );
		}

		function worker() {
			var url = urls.shift();
			return url ? scanPage( url ).then( worker ) : Promise.resolve();
		}

		step();

		Promise.all( [ worker(), worker(), worker() ] ).then( function () {
			if ( failed === total ) {
				showError( config.failed );
				progress.hidden = true;
				return;
			}

			status.textContent = config.saving;

			var body = new URLSearchParams();
			body.append( 'action', 'dealroot_form_scan' );
			body.append( 'nonce', config.nonce );
			body.append( 'merge', merge ? '1' : '' );
			if ( merge ) {
				body.append( 'page', first );
			}
			body.append( 'results', JSON.stringify( {
				pages: total - failed,
				failed: failed,
				forms: Object.keys( forms ).map( function ( key ) {
					return forms[ key ];
				} ),
			} ) );

			return window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
				return response.json();
			} ).then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( 'save' );
				}
				window.location.href = config.done + ( merge ? '&one=1' : '' );
			} );
		} ).catch( function () {
			progress.hidden = true;
			showError( config.error );
		} );
	}
} )();
