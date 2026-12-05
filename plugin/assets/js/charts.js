/**
 * Dealroot charts: the numbers of a mark in a small box when the pointer or the keyboard is on it.
 *
 * The charts are drawn on the server; each mark carries its numbers in data-tip as
 * {"t": title, "r": [[colour, label, value], …]}.
 */
( function () {
	'use strict';

	var box = null;

	function tooltip() {
		if ( ! box ) {
			box = document.createElement( 'div' );
			box.className = 'dealroot-tip';
			box.setAttribute( 'role', 'status' );
			box.hidden = true;
			document.body.appendChild( box );
		}

		return box;
	}

	function fill( data ) {
		var tip = tooltip();
		var title = document.createElement( 'strong' );

		tip.textContent = '';
		title.textContent = data.t || '';
		tip.appendChild( title );

		( data.r || [] ).forEach( function ( row ) {
			var line = document.createElement( 'span' );
			var swatch = document.createElement( 'i' );
			var label = document.createElement( 'span' );
			var value = document.createElement( 'b' );

			line.className = 'dealroot-tip__row';
			swatch.style.background = row[ 0 ];
			label.textContent = row[ 1 ];
			value.textContent = row[ 2 ];
			line.appendChild( swatch );
			line.appendChild( label );
			line.appendChild( value );
			tip.appendChild( line );
		} );
	}

	function place( x, y ) {
		var tip = tooltip();
		var gap = 14;
		var width = tip.offsetWidth;
		var height = tip.offsetHeight;
		var left = x + gap + width > window.innerWidth - 8 ? x - gap - width : x + gap;
		var top = Math.max( 8, Math.min( y - height / 2, window.innerHeight - height - 8 ) );

		tip.style.left = Math.max( 8, left ) + 'px';
		tip.style.top = top + 'px';
	}

	function show( mark, x, y ) {
		var data;

		try {
			data = JSON.parse( mark.getAttribute( 'data-tip' ) );
		} catch ( e ) {
			return;
		}

		fill( data );
		tooltip().hidden = false;
		place( x, y );
		cross( mark );

		var chart = mark.closest( '.dealroot-chart' );
		if ( chart ) {
			chart.classList.add( 'is-pointing' );
			chart.querySelectorAll( '.is-active' ).forEach( function ( el ) {
				el.classList.remove( 'is-active' );
			} );
		}
		( mark.closest( '.dealroot-chart__mark' ) || mark ).classList.add( 'is-active' );
	}

	function hide() {
		if ( box ) {
			box.hidden = true;
		}

		document.querySelectorAll( '.dealroot-chart.is-pointing' ).forEach( function ( chart ) {
			chart.classList.remove( 'is-pointing' );
			chart.querySelectorAll( '.is-active' ).forEach( function ( el ) {
				el.classList.remove( 'is-active' );
			} );
			var line = chart.querySelector( '[data-chart-cross]' );
			if ( line ) {
				line.classList.remove( 'is-shown' );
			}
		} );
	}

	// The line from top to bottom at the day under the pointer.
	function cross( mark ) {
		var chart = mark.closest( '.dealroot-chart' );
		var line = chart && chart.querySelector( '[data-chart-cross]' );
		var x = mark.getAttribute( 'data-x' );

		if ( ! line || null === x ) {
			return;
		}

		line.setAttribute( 'x1', x );
		line.setAttribute( 'x2', x );
		line.classList.add( 'is-shown' );
	}

	function markOf( target ) {
		return target && target.closest ? target.closest( '.dealroot-chart [data-tip]' ) : null;
	}

	document.addEventListener( 'pointermove', function ( event ) {
		var mark = markOf( event.target );

		if ( mark ) {
			show( mark, event.clientX, event.clientY );
		} else if ( box && ! box.hidden ) {
			hide();
		}
	} );

	document.addEventListener( 'focusin', function ( event ) {
		var mark = markOf( event.target );

		if ( mark ) {
			var rect = mark.getBoundingClientRect();
			show( mark, rect.left + rect.width / 2, rect.top + rect.height / 2 );
		}
	} );

	// A wide chart starts at its newest days, on the right.
	document.querySelectorAll( '.dealroot-chart__scroll.is-wide' ).forEach( function ( box ) {
		box.scrollLeft = box.scrollWidth;
	} );

	document.addEventListener( 'focusout', hide );
	document.addEventListener( 'scroll', hide, { passive: true } );
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key ) {
			hide();
		}
	} );
}() );
