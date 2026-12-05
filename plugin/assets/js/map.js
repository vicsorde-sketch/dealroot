/**
 * Map of the overview: where visitors and leads are.
 *
 * Draws the outlines of the countries from assets/data/countries.json and one point per city,
 * or per country where the city is not known. Nothing is loaded from a map service.
 *
 * @package Dealroot
 */
( function () {
	'use strict';

	var box = document.querySelector( '[data-dealroot-map]' );
	var config = window.dealrootMap;

	if ( ! box || ! config || ! window.fetch ) {
		return;
	}

	var SVG = 'http://www.w3.org/2000/svg';
	var points = [];
	var countries = {};
	var zoom = 'main';
	// Zoom and shift chosen on the map itself, on top of the area that fits the points.
	var factor = 1;
	var pan = [ 0, 0 ];
	var nav = document.querySelector( '.dealroot-map__zoom' );
	var tip = null;
	// Where the largest point is on screen, which the zoom buttons zoom towards.
	var anchor = null;

	try {
		points = JSON.parse( box.getAttribute( 'data-dealroot-map' ) || '[]' );
	} catch ( e ) {
		points = [];
	}

	// The live view names the numbers differently: visitors now, filling in a form, sent one.
	var labels = { visits: config.visits, leads: config.leads, won: config.won };
	try {
		labels = Object.assign( labels, JSON.parse( box.getAttribute( 'data-labels' ) || '{}' ) );
	} catch ( e ) {}

	var isLive = box.hasAttribute( 'data-live' );
	// Larger towns as landmarks: name, longitude, latitude, thousands of people, names by language.
	var towns = [];
	var ready = false;

	// Outlines are stored as whole numbers of 1/scale degree, each point as the step from the one before.
	function decode( data ) {
		var scale = data.scale || 20;

		Object.keys( data.countries ).forEach( function ( code ) {
			var rings = data.countries[ code ].map( function ( flat ) {
				var ring = [];
				var x = 0;
				var y = 0;

				for ( var i = 0; i < flat.length; i += 2 ) {
					x += flat[ i ];
					y += flat[ i + 1 ];
					ring.push( [ x / scale, y / scale ] );
				}

				return ring;
			} );

			countries[ code ] = { rings: rings, bounds: bounds( rings ), centre: centre( rings ) };
		} );
	}

	function bounds( rings ) {
		var b = [ 180, 90, -180, -90 ];

		rings.forEach( function ( ring ) {
			ring.forEach( function ( p ) {
				b[ 0 ] = Math.min( b[ 0 ], p[ 0 ] );
				b[ 1 ] = Math.min( b[ 1 ], p[ 1 ] );
				b[ 2 ] = Math.max( b[ 2 ], p[ 0 ] );
				b[ 3 ] = Math.max( b[ 3 ], p[ 1 ] );
			} );
		} );

		return b;
	}

	// Centre of the largest part of a country, e.g. mainland France rather than its islands.
	function centre( rings ) {
		var best = null;
		var largest = 0;

		rings.forEach( function ( ring ) {
			var area = 0;
			var cx = 0;
			var cy = 0;

			for ( var i = 0, j = ring.length - 1; i < ring.length; j = i++ ) {
				var cross = ring[ j ][ 0 ] * ring[ i ][ 1 ] - ring[ i ][ 0 ] * ring[ j ][ 1 ];
				area += cross;
				cx += ( ring[ j ][ 0 ] + ring[ i ][ 0 ] ) * cross;
				cy += ( ring[ j ][ 1 ] + ring[ i ][ 1 ] ) * cross;
			}

			if ( Math.abs( area ) > largest ) {
				largest = Math.abs( area );
				best = [ cx / ( 3 * area ), cy / ( 3 * area ) ];
			}
		} );

		return best;
	}

	// Mercator, cut off near the poles.
	function project( lon, lat ) {
		var clamped = Math.max( -80, Math.min( 84, lat ) ) * Math.PI / 180;

		return [ lon * Math.PI / 180, -Math.log( Math.tan( Math.PI / 4 + clamped / 2 ) ) ];
	}

	function weight( point ) {
		return Math.max( point.v, point.l );
	}

	// The area that holds nine in ten visits, so a single visit from far away does not zoom the
	// map out to the whole world. At least a few hundred kilometres around one city.
	var fixed = null;

	function area( which ) {
		// The live view keeps the area of its first points, so the map does not jump.
		if ( isLive && 'main' === which && fixed ) {
			return fixed;
		}

		var shown = points.filter( function ( p ) {
			return null !== p.lat && undefined !== p.lat && ! p.hidden;
		} );

		if ( ! shown.length ) {
			return [ -168, -56, 190, 78 ];
		}

		if ( 'main' === which ) {
			var total = shown.reduce( function ( sum, p ) {
				return sum + weight( p );
			}, 0 );
			var running = 0;

			shown = shown.filter( function ( p ) {
				var keep = running < total * 0.9;
				running += weight( p );
				return keep;
			} );
		}

		var b = [ 180, 90, -180, -90 ];
		shown.forEach( function ( p ) {
			b[ 0 ] = Math.min( b[ 0 ], p.lon );
			b[ 1 ] = Math.min( b[ 1 ], p.lat );
			b[ 2 ] = Math.max( b[ 2 ], p.lon );
			b[ 3 ] = Math.max( b[ 3 ], p.lat );
		} );

		if ( 'world' === which || b[ 2 ] - b[ 0 ] > 200 ) {
			return [ -168, -56, 190, 78 ];
		}

		var padX = Math.max( ( b[ 2 ] - b[ 0 ] ) * 0.2, 2.5 );
		var padY = Math.max( ( b[ 3 ] - b[ 1 ] ) * 0.2, 1.5 );
		var result = [ b[ 0 ] - padX, b[ 1 ] - padY, b[ 2 ] + padX, b[ 3 ] + padY ];

		if ( isLive && 'main' === which ) {
			fixed = result;
		}

		return result;
	}

	function element( name, attributes ) {
		var node = document.createElementNS( SVG, name );

		Object.keys( attributes || {} ).forEach( function ( key ) {
			node.setAttribute( key, attributes[ key ] );
		} );

		return node;
	}

	// The largest towns that fit without covering each other or the names of the points, more
	// of them the closer the map is.
	function landmarks( xy, width, height, taken ) {
		var group = element( 'g', { class: 'dealroot-map__towns', 'aria-hidden': 'true' } );
		var room = Math.round( width * height / 9000 );
		var used = taken.slice();
		var shown = 0;
		var language = ( config.lang || 'en' ).slice( 0, 2 );

		for ( var i = 0; i < towns.length && shown < room; i++ ) {
			var town = towns[ i ];
			var at = xy( town[ 1 ], town[ 2 ] );

			if ( at[ 0 ] < 4 || at[ 0 ] > width - 60 || at[ 1 ] < 12 || at[ 1 ] > height - 6 ) {
				continue;
			}

			var name = town[ 4 ] && town[ 4 ][ language ] ? town[ 4 ][ language ] : town[ 0 ];
			var spot = [ at[ 0 ] - 3, at[ 1 ] - 9, name.length * 6 + 10, 14 ];

			if ( used.some( function ( r ) {
				return spot[ 0 ] < r[ 0 ] + r[ 2 ] && spot[ 0 ] + spot[ 2 ] > r[ 0 ] && spot[ 1 ] < r[ 1 ] + r[ 3 ] && spot[ 1 ] + spot[ 3 ] > r[ 1 ];
			} ) ) {
				continue;
			}

			used.push( spot );
			shown++;

			group.appendChild( element( 'circle', { cx: at[ 0 ].toFixed( 1 ), cy: at[ 1 ].toFixed( 1 ), r: town[ 3 ] >= 1000 ? 2.6 : 1.8 } ) );
			var label = element( 'text', { x: ( at[ 0 ] + 5 ).toFixed( 1 ), y: ( at[ 1 ] + 3.5 ).toFixed( 1 ), class: town[ 3 ] >= 1000 ? 'is-large' : '' } );
			label.textContent = name;
			group.appendChild( label );
		}

		return group;
	}

	function draw() {
		var width = box.clientWidth || 800;
		var height = box.clientHeight || Math.round( Math.max( 280, Math.min( 460, width * 0.5 ) ) );
		var view = area( zoom );
		var low = project( view[ 0 ], view[ 1 ] );
		var high = project( view[ 2 ], view[ 3 ] );
		var scale = Math.min( width / ( high[ 0 ] - low[ 0 ] ), height / ( low[ 1 ] - high[ 1 ] ) );
		scale *= factor;

		var offsetX = width / 2 - ( low[ 0 ] + high[ 0 ] ) / 2 * scale + pan[ 0 ];
		var offsetY = height / 2 - ( low[ 1 ] + high[ 1 ] ) / 2 * scale + pan[ 1 ];

		function xy( lon, lat ) {
			var p = project( lon, lat );
			return [ p[ 0 ] * scale + offsetX, p[ 1 ] * scale + offsetY ];
		}

		// What the frame shows, in degrees, for leaving out countries outside of it.
		var left = ( -offsetX / scale ) * 180 / Math.PI;
		var right = ( ( width - offsetX ) / scale ) * 180 / Math.PI;

		var svg = element( 'svg', { viewBox: '0 0 ' + width + ' ' + height, width: width, height: height, role: 'img', 'aria-labelledby': 'dealroot-map-title' } );
		var top = -offsetY / scale;
		var bottom = ( height - offsetY ) / scale;
		var land = element( 'g', { class: 'dealroot-map__land' } );
		var visited = {};

		points.forEach( function ( p ) {
			visited[ p.c ] = true;
		} );

		Object.keys( countries ).forEach( function ( code ) {
			var country = countries[ code ];

			var north = project( 0, country.bounds[ 3 ] )[ 1 ];
			var south = project( 0, country.bounds[ 1 ] )[ 1 ];

			if ( country.bounds[ 2 ] < left - 5 || country.bounds[ 0 ] > right + 5 || south < top - 0.1 || north > bottom + 0.1 ) {
				return;
			}

			var d = country.rings.map( function ( ring ) {
				return 'M' + ring.map( function ( p ) {
					var q = xy( p[ 0 ], p[ 1 ] );
					return q[ 0 ].toFixed( 1 ) + ' ' + q[ 1 ].toFixed( 1 );
				} ).join( 'L' ) + 'Z';
			} ).join( '' );

			land.appendChild( element( 'path', { d: d, class: visited[ code ] ? 'is-visited' : '' } ) );
		} );

		svg.appendChild( land );

		var max = Math.max.apply( null, points.map( weight ).concat( [ 1 ] ) );
		var dots = element( 'g', { class: 'dealroot-map__points' } );
		var labels = element( 'g', { class: 'dealroot-map__labels', 'aria-hidden': 'true' } );
		var taken = [];
		var circles = [];

		anchor = null;

		// Large points first, so the small ones stay on top and can be clicked.
		points.slice().sort( function ( a, b ) {
			return weight( b ) - weight( a );
		} ).forEach( function ( p, index ) {
			if ( null === p.lat || p.hidden ) {
				return;
			}

			var at = xy( p.lon, p.lat );
			if ( at[ 0 ] < -30 || at[ 0 ] > width + 30 || at[ 1 ] < -30 || at[ 1 ] > height + 30 ) {
				return;
			}

			var radius = 3.5 + Math.sqrt( weight( p ) / max ) * 10.5;

			circles.push( [ at[ 0 ] - radius - 4, at[ 1 ] - radius - 4, radius * 2 + 8, radius * 2 + 8 ] );

			if ( ! anchor && at[ 0 ] > 0 && at[ 0 ] < width && at[ 1 ] > 0 && at[ 1 ] < height ) {
				anchor = at;
			}
			var tone = p.w > 0 ? 'is-won' : ( p.l > 0 ? 'is-lead' : '' );
			var holder = p.url ? element( 'a', { href: p.url } ) : element( 'g', { tabindex: '0' } );
			var name = p.name + ( p.area ? ', ' + p.area : '' );

			holder.setAttribute( 'class', 'dealroot-map__point ' + tone );
			holder.setAttribute( 'data-place', String( points.indexOf( p ) ) );
			holder.setAttribute( 'aria-label', name + ': ' + labels.visits + ' ' + p.v + ', ' + labels.leads + ' ' + p.l + ( p.w ? ', ' + labels.won + ' ' + p.w : '' ) );
			if ( tone || isLive ) {
				holder.appendChild( element( 'circle', { class: 'dealroot-map__halo', cx: at[ 0 ].toFixed( 1 ), cy: at[ 1 ].toFixed( 1 ), r: ( radius + 3.5 ).toFixed( 1 ) } ) );
			}
			holder.appendChild( element( 'circle', { class: 'dealroot-map__dot', cx: at[ 0 ].toFixed( 1 ), cy: at[ 1 ].toFixed( 1 ), r: radius.toFixed( 1 ) } ) );

			holder.addEventListener( 'mouseenter', function () {
				showTip( p, at, radius );
			} );
			holder.addEventListener( 'focus', function () {
				showTip( p, at, radius );
			} );
			holder.addEventListener( 'mouseleave', hideTip );
			holder.addEventListener( 'blur', hideTip );

			dots.appendChild( holder );

			// Names of the largest places, where they do not overlap.
			var text = p.name;
			var wide = text.length * 6.4 + 14;
			var spot = [ at[ 0 ] + radius + 5, at[ 1 ] - 10, wide, 20 ];

			if ( taken.length < 14 && ( index < 40 || p.l > 0 ) && spot[ 0 ] + wide < width && ! taken.some( function ( r ) {
				return spot[ 0 ] < r[ 0 ] + r[ 2 ] && spot[ 0 ] + spot[ 2 ] > r[ 0 ] && spot[ 1 ] < r[ 1 ] + r[ 3 ] && spot[ 1 ] + spot[ 3 ] > r[ 1 ];
			} ) ) {
				taken.push( spot );
				labels.appendChild( element( 'rect', { x: spot[ 0 ].toFixed( 1 ), y: spot[ 1 ].toFixed( 1 ), width: wide.toFixed( 1 ), height: 20, rx: 10 } ) );
				var label = element( 'text', { x: ( spot[ 0 ] + 7 ).toFixed( 1 ), y: ( at[ 1 ] + 4 ).toFixed( 1 ) } );
				label.textContent = text;
				labels.appendChild( label );
			}
		} );

		svg.appendChild( landmarks( xy, width, height, taken.concat( circles ) ) );
		svg.appendChild( dots );
		svg.appendChild( labels );

		box.textContent = '';
		box.appendChild( svg );
		box.appendChild( controls() );

		tip = document.createElement( 'div' );
		tip.className = 'dealroot-map__tip';
		tip.hidden = true;
		box.appendChild( tip );
	}

	function controls() {
		var group = document.createElement( 'div' );
		group.className = 'dealroot-map__controls';

		[ [ '+', config.zoomIn, 2 ], [ '\u2212', config.zoomOut, 0.5 ] ].forEach( function ( item ) {
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.textContent = item[ 0 ];
			button.setAttribute( 'aria-label', item[ 1 ] );
			button.title = item[ 1 ];
			button.disabled = ( item[ 2 ] > 1 && factor >= 64 ) || ( item[ 2 ] < 1 && factor <= 1 );
			button.addEventListener( 'click', function () {
				var at = anchor && item[ 2 ] > 1 ? anchor : [ box.clientWidth / 2, box.clientHeight / 2 ];
				zoomBy( item[ 2 ], at[ 0 ], at[ 1 ] );
			} );
			group.appendChild( button );
		} );

		return group;
	}

	// Zooms around a point of the frame, which stays where it is.
	function zoomBy( by, x, y ) {
		var next = Math.max( 1, Math.min( 64, factor * by ) );
		var width = box.clientWidth;
		var height = box.querySelector( 'svg' ) ? box.querySelector( 'svg' ).clientHeight : box.clientHeight;
		var real = next / factor;

		pan = [
			( pan[ 0 ] - ( x - width / 2 ) ) * real + ( x - width / 2 ),
			( pan[ 1 ] - ( y - height / 2 ) ) * real + ( y - height / 2 ),
		];
		factor = next;

		if ( 1 === factor ) {
			pan = [ 0, 0 ];
		}

		hideTip();
		draw();
	}

	// Dragging moves the map; it is drawn again once the pointer is let go.
	function setupDrag() {
		var start = null;
		var moved = false;

		box.addEventListener( 'pointerdown', function ( event ) {
			if ( event.target.closest( '.dealroot-map__controls' ) || 0 !== event.button ) {
				return;
			}
			start = [ event.clientX, event.clientY ];
			moved = false;
		} );

		window.addEventListener( 'pointermove', function ( event ) {
			if ( ! start ) {
				return;
			}

			var dx = event.clientX - start[ 0 ];
			var dy = event.clientY - start[ 1 ];

			if ( ! moved && Math.abs( dx ) + Math.abs( dy ) < 4 ) {
				return;
			}

			moved = true;
			hideTip();
			box.classList.add( 'is-dragging' );
			box.querySelectorAll( 'svg > g' ).forEach( function ( group ) {
				group.setAttribute( 'transform', 'translate(' + dx + ' ' + dy + ')' );
			} );
		} );

		window.addEventListener( 'pointerup', function ( event ) {
			if ( ! start ) {
				return;
			}

			if ( moved ) {
				pan = [ pan[ 0 ] + event.clientX - start[ 0 ], pan[ 1 ] + event.clientY - start[ 1 ] ];
				box.classList.remove( 'is-dragging' );
				draw();
			}

			start = null;
		} );

		// A drag that ends on a point is not a click on it.
		box.addEventListener( 'click', function ( event ) {
			if ( moved ) {
				event.preventDefault();
				moved = false;
			}
		}, true );

		// The page scrolls over the map as anywhere else; + and − zoom, and on a phone a pinch.
		var touches = {};
		var pinch = null;

		box.addEventListener( 'pointerdown', function ( event ) {
			if ( 'touch' === event.pointerType ) {
				touches[ event.pointerId ] = [ event.clientX, event.clientY ];
			}
		} );

		box.addEventListener( 'pointermove', function ( event ) {
			if ( ! touches[ event.pointerId ] ) {
				return;
			}

			touches[ event.pointerId ] = [ event.clientX, event.clientY ];
			var ids = Object.keys( touches );

			if ( 2 === ids.length ) {
				var a = touches[ ids[ 0 ] ];
				var b = touches[ ids[ 1 ] ];
				var gap = Math.hypot( a[ 0 ] - b[ 0 ], a[ 1 ] - b[ 1 ] );
				var rect = box.getBoundingClientRect();

				start = null;
				pinch = pinch || { gap: gap, at: [ ( a[ 0 ] + b[ 0 ] ) / 2 - rect.left, ( a[ 1 ] + b[ 1 ] ) / 2 - rect.top ] };
				pinch.ratio = gap / pinch.gap;

				box.querySelectorAll( 'svg > g' ).forEach( function ( group ) {
					group.setAttribute( 'transform', 'translate(' + pinch.at[ 0 ] + ' ' + pinch.at[ 1 ] + ') scale(' + pinch.ratio + ') translate(' + -pinch.at[ 0 ] + ' ' + -pinch.at[ 1 ] + ')' );
				} );
			}
		} );

		function release( event ) {
			delete touches[ event.pointerId ];

			if ( pinch && Object.keys( touches ).length < 2 ) {
				var done = pinch;
				pinch = null;
				zoomBy( done.ratio || 1, done.at[ 0 ], done.at[ 1 ] );
			}
		}

		box.addEventListener( 'pointerup', release );
		box.addEventListener( 'pointercancel', release );
	}

	function showTip( p, at, radius ) {
		tip.textContent = '';

		var title = document.createElement( 'strong' );
		title.textContent = p.name + ( p.area ? ', ' + p.area : '' );
		tip.appendChild( title );

		[ [ labels.visits, p.v ], [ labels.leads, p.l ], [ labels.won, p.w ] ].forEach( function ( row ) {
			if ( row[ 1 ] || row[ 0 ] === labels.visits ) {
				var line = document.createElement( 'span' );
				line.textContent = row[ 0 ] + ': ' + row[ 1 ].toLocaleString();
				tip.appendChild( line );
			}
		} );

		if ( p.url ) {
			var more = document.createElement( 'em' );
			more.textContent = config.open.replace( '%s', p.name );
			tip.appendChild( more );
		}

		tip.hidden = false;

		var x = Math.min( at[ 0 ] + radius + 10, box.clientWidth - tip.offsetWidth - 8 );
		var y = Math.max( 8, Math.min( at[ 1 ] - tip.offsetHeight / 2, box.clientHeight - tip.offsetHeight - 8 ) );
		tip.style.left = Math.max( 8, x ) + 'px';
		tip.style.top = y + 'px';
	}

	function hideTip() {
		if ( tip ) {
			tip.hidden = true;
		}
	}

	// The places with the most visits next to the map; pointing at one shows it on the map.
	function list() {
		var holder = document.querySelector( '.dealroot-map__list' );
		if ( ! holder ) {
			return;
		}

		var top = points.slice( 0, 7 );
		var most = Math.max.apply( null, top.map( weight ).concat( [ 1 ] ) );

		top.forEach( function ( p ) {
			var item = document.createElement( 'li' );
			var link = document.createElement( p.url ? 'a' : 'span' );
			var name = document.createElement( 'span' );
			var numbers = document.createElement( 'span' );
			var bar = document.createElement( 'span' );

			if ( p.url ) {
				link.href = p.url;
			}
			link.className = 'dealroot-map__place' + ( p.w ? ' is-won' : ( p.l ? ' is-lead' : '' ) );
			name.className = 'dealroot-map__place-name';
			var code = document.createElement( 'span' );
			code.className = 'dealroot-map__code';
			code.textContent = p.c;
			name.appendChild( code );
			name.appendChild( document.createTextNode( p.name ) );
			numbers.className = 'dealroot-map__place-numbers';
			numbers.textContent = p.v.toLocaleString() + ( p.l ? ' / ' + p.l.toLocaleString() : '' );
			numbers.title = labels.visits + ' / ' + labels.leads;
			bar.className = 'dealroot-map__place-bar';
			bar.style.setProperty( '--dr-share', Math.round( weight( p ) / most * 100 ) + '%' );

			link.appendChild( name );
			link.appendChild( numbers );
			link.appendChild( bar );
			item.appendChild( link );
			holder.appendChild( item );

			[ 'mouseenter', 'focus' ].forEach( function ( type ) {
				link.addEventListener( type, function () {
					highlight( points.indexOf( p ), true );
				} );
			} );
			[ 'mouseleave', 'blur' ].forEach( function ( type ) {
				link.addEventListener( type, function () {
					highlight( points.indexOf( p ), false );
				} );
			} );
		} );
	}

	function highlight( index, on ) {
		var point = box.querySelector( '[data-place="' + index + '"]' );

		if ( point ) {
			point.classList.toggle( 'is-hot', on );
		}
	}

	// A place without a city sits in the middle of its country. Where cities of that country
	// are known, it would look like a town there, so it is named below the map instead.
	function placeCountries() {
		var withCities = {};

		points.forEach( function ( p ) {
			if ( null !== p.lat && undefined !== p.lat ) {
				withCities[ p.c ] = true;
			}
		} );

		var unplaced = [];

		points.forEach( function ( p ) {
			if ( null !== p.lat && undefined !== p.lat && ! p.middle ) {
				return;
			}

			p.hidden = !! withCities[ p.c ] && ! p.middle;

			if ( p.hidden ) {
				unplaced.push( p.name + ' (' + p.v.toLocaleString() + ')' );
			} else if ( countries[ p.c ] && countries[ p.c ].centre ) {
				p.middle = true;
				p.lon = countries[ p.c ].centre[ 0 ];
				p.lat = countries[ p.c ].centre[ 1 ];
			}
		} );

		var after = box.closest( '.dealroot-map__body' ) || box;
		var note = after.parentNode.querySelector( '.dealroot-map__unplaced' );

		if ( ! note ) {
			note = document.createElement( 'p' );
			note.className = 'dealroot-map__unplaced';
			after.parentNode.insertBefore( note, after.nextSibling );
		}

		note.hidden = ! unplaced.length || ! config.unplaced;
		note.textContent = unplaced.length && config.unplaced ? config.unplaced.replace( '%s', unplaced.join( ', ' ) ) : '';
	}

	// The switch between the main area and the world, when some visitors are outside of it.
	function setupZoom() {
		if ( ! nav ) {
			return;
		}

		var main = area( 'main' );
		var outside = points.some( function ( p ) {
			return null !== p.lat && ( p.lon < main[ 0 ] || p.lon > main[ 2 ] || p.lat < main[ 1 ] || p.lat > main[ 3 ] );
		} );

		if ( ! isLive ) {
			nav.hidden = ! outside || main[ 2 ] - main[ 0 ] > 300;
		}

		nav.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( 'button[data-zoom]' );
			if ( ! button ) {
				return;
			}

			zoom = button.getAttribute( 'data-zoom' );
			factor = 1;
			pan = [ 0, 0 ];
			nav.querySelectorAll( 'button' ).forEach( function ( item ) {
				item.classList.toggle( 'is-active', item === button );
				item.setAttribute( 'aria-pressed', item === button ? 'true' : 'false' );
			} );
			draw();
		} );
	}

	// New points for the live view, keeping what the viewer zoomed to.
	window.dealrootMapUpdate = function ( next ) {
		var first = ! points.length;

		points = next;

		if ( ready ) {
			placeCountries();
			if ( first ) {
				factor = 1;
				pan = [ 0, 0 ];
			}
			draw();
		}
	};

	window.fetch( config.outlines, { credentials: 'same-origin' } ).then( function ( response ) {
		if ( ! response.ok ) {
			throw new Error( 'status' );
		}
		return response.json();
	} ).then( function ( data ) {
		decode( data );
		ready = true;

		// The towns come after the outlines; the map works without them.
		window.fetch( config.towns, { credentials: 'same-origin' } ).then( function ( response ) {
			return response.ok ? response.json() : [];
		} ).then( function ( list ) {
			towns = Array.isArray( list ) ? list : [];
			draw();
		} ).catch( function () {} );
		placeCountries();
		setupZoom();
		setupDrag();
		list();
		draw();

		var timer = 0;
		window.addEventListener( 'resize', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( draw, 150 );
		} );
	} ).catch( function () {
		box.textContent = config.failed;
	} );
} )();
