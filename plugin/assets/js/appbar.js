( function () {
	'use strict';

	var bar = document.querySelector( '.dealroot-appbar' );
	var list = bar ? bar.querySelector( '.dealroot-appbar__screens' ) : null;

	if ( ! list ) {
		return;
	}

	var items = Array.prototype.slice.call( list.children );
	var more = document.createElement( 'li' );
	var box = document.createElement( 'details' );
	var toggle = document.createElement( 'summary' );
	var menu = document.createElement( 'ul' );

	more.className = 'dealroot-appbar__more';
	menu.className = 'dealroot-appbar__menu';
	toggle.textContent = bar.getAttribute( 'data-more' ) || 'More';
	box.appendChild( toggle );
	box.appendChild( menu );
	more.appendChild( box );
	list.appendChild( more );

	function fits() {
		return list.scrollWidth <= list.clientWidth + 1;
	}

	// Screens that do not fit in the bar go into the menu, from the end; the current one stays.
	function fit() {
		items.forEach( function ( item ) {
			list.insertBefore( item, more );
		} );

		more.hidden = true;

		if ( fits() ) {
			return;
		}

		more.hidden = false;

		for ( var i = items.length - 1; i >= 0 && ! fits(); i-- ) {
			if ( ! items[ i ].querySelector( '.is-current' ) ) {
				menu.insertBefore( items[ i ], menu.firstChild );
			}
		}
	}

	var frame = 0;

	function refit() {
		window.cancelAnimationFrame( frame );
		frame = window.requestAnimationFrame( function () {
			box.open = false;
			fit();
		} );
	}

	fit();
	window.addEventListener( 'resize', refit );

	if ( document.fonts && document.fonts.ready ) {
		document.fonts.ready.then( refit );
	}

	document.addEventListener( 'click', function ( event ) {
		if ( box.open && ! box.contains( event.target ) ) {
			box.open = false;
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && box.open ) {
			box.open = false;
			toggle.focus();
		}
	} );
}() );
