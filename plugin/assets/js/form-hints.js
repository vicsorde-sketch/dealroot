/**
 * Hints below the message of a form: what enquiries of this site usually lack, such as the date.
 * Checked here in the browser; nothing that is typed is sent anywhere for it.
 *
 * @package Dealroot
 */
( function () {
	'use strict';

	var config = window.dealrootHints;

	if ( ! config || ! config.order || ! config.order.length || ! document.addEventListener ) {
		return;
	}

	var MONTHS = 'jan|feb|m[aä]r|apr|ma[iy]|jun|jul|aug|sep|o[ck]t|nov|de[cz]|janv|f[eé]v|avr|juil|ao[uû]t|d[eé]c|ene|abr|ago|dic|gen|giu|lug|ott|sty|lut|kwi|maj|cze|lip|sie|wrz|pa[zź]|lis|gru|січ|лют|бер|кві|тра|чер|лип|сер|вер|жов|лис|гру|янв|фев|мар|апр|мая|июн|июл|авг|сен|окт|ноя|дек';
	var DAYS = 'heute|morgen|übermorgen|nächst|kommend|woche|wochenende|montag|dienstag|mittwoch|donnerstag|freitag|samstag|sonntag|today|tomorrow|tonight|next|weekend|week|monday|tuesday|wednesday|thursday|friday|saturday|sunday|asap|sofort|dringend|urgent|demain|semaine|lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche|mañana|semana|lunes|martes|miércoles|jueves|viernes|sábado|domingo|domani|settimana|lunedì|martedì|mercoledì|giovedì|venerdì|sabato|domenica|jutro|tydzie|poniedział|wtorek|środa|czwartek|piątek|sobota|niedziel|завтра|тижн|тиждень|недел|понеділ|вівтор|серед|четвер|пʼятниц|п\'ятниц|субот|неділ|понедельн|вторник|сред|пятниц|воскрес';

	var CHECKS = {
		when: [
			/\d{1,2}\s*[.\/-]\s*\d{1,2}(\s*[.\/-]\s*\d{2,4})?/,
			/\d{4}-\d{2}-\d{2}/,
			new RegExp( '(^|[^\\p{L}])(' + MONTHS + ')', 'iu' ),
			new RegExp( '(^|[^\\p{L}])(' + DAYS + ')', 'iu' ),
		],
		place: [
			/(^|\D)\d{5}(\D|$)/,
			/(^|\D)\d{4}\s?[a-z]{2}(\W|$)/i,
			/(^|\D)\d{2}-\d{3}(\D|$)/,
			/(stra(ß|ss)e|str\.|weg\b|platz|allee|gasse|street|road|avenue|\brue\b|calle|\bvia\b|ulica|\bul\.|вулиц|улиц)/i,
			/(^|[\s,(])(in|bei|nach|near|à|en|a|w|у|в)\s+\p{Lu}\p{Ll}{2,}/u,
		],
		quantity: [
			/\d+\s*(stück|stk|personen|pers\.?|gäste|leute|kinder|m²|m2|qm|quadratmeter|meter|\bm\b|cm|kg|liter|zimmer|räume|pieces|pcs|people|guests|persons|rooms|personnes|invités|pièces|personas|invitados|piezas|persone|ospiti|pezzi|stuks|gasten|osób|gości|sztuk|осіб|гостей|штук|людей|человек)/iu,
			/(für|for|pour|para|per|voor|dla|для)\s+\d+/iu,
		],
	};

	// A form that asks for the detail in a field of its own needs no hint for it.
	var FIELDS = {
		when: /date|datum|termin|wann|when|fecha|\bgiorno\b|дата|\bday\b/i,
		place: /\bort\b|plz|postcode|postal|zip|city|stadt|address|adresse|street|straße|town|ville|ciudad|città|miasto|місто|город|адрес/i,
		quantity: /anzahl|menge|quantity|how many|number of|nombre|cantidad|quantità|aantal|ilość|кількість|количество|personen|gäste|guests/i,
	};

	function asked( form, detail ) {
		var fields = form ? form.querySelectorAll( 'input, select' ) : [];

		for ( var i = 0; i < fields.length; i++ ) {
			var field = fields[ i ];

			if ( 'hidden' === field.type || 'checkbox' === field.type || 'radio' === field.type || 'submit' === field.type ) {
				continue;
			}

			var label = field.labels && field.labels[ 0 ] ? field.labels[ 0 ].textContent : '';

			if ( 'date' === field.type || 'datetime-local' === field.type || FIELDS[ detail ].test( ( field.name || '' ) + ' ' + ( field.placeholder || '' ) + ' ' + label ) ) {
				return true;
			}
		}

		return false;
	}

	function says( text, detail ) {
		return CHECKS[ detail ].some( function ( check ) {
			return check.test( text );
		} );
	}

	function hintFor( area ) {
		var hint = area.nextElementSibling;

		if ( hint && hint.classList.contains( 'dealroot-hint' ) ) {
			return hint;
		}

		hint = document.createElement( 'p' );
		hint.className = 'dealroot-hint';
		hint.setAttribute( 'role', 'status' );
		hint.style.cssText = 'margin:.35em 0 0;font-size:.875em;line-height:1.4;opacity:.8;';
		hint.hidden = true;
		area.insertAdjacentElement( 'afterend', hint );

		return hint;
	}

	var timer = 0;

	document.addEventListener( 'input', function ( event ) {
		var area = event.target;

		if ( ! area || 'TEXTAREA' !== area.tagName ) {
			return;
		}

		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			var text = area.value || '';
			var form = area.form || area.closest( 'form' );
			var hint = hintFor( area );
			var show = '';

			// Only once something is written, and only the most needed hint, to stay calm.
			if ( text.trim().length >= 30 ) {
				for ( var i = 0; i < config.order.length && ! show; i++ ) {
					var detail = config.order[ i ];

					if ( config.hints[ detail ] && ! asked( form, detail ) && ! says( text, detail ) ) {
						show = config.hints[ detail ];
					}
				}
			}

			hint.textContent = show;
			hint.hidden = ! show;
		}, 700 );
	} );
} )();
