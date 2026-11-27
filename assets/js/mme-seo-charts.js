/*!
 * MME SEO Charts – tiny dependency-free SVG line chart (bundled, no CDN).
 * Single series per chart (small multiples), crosshair + tooltip on hover,
 * optional inverted y-axis (search position: lower is better).
 * License: GPL-2.0-or-later.
 */
( function ( global ) {
	'use strict';

	var SVG_NS = 'http://www.w3.org/2000/svg';

	function el( name, attrs, parent ) {
		var node = document.createElementNS( SVG_NS, name );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		if ( parent ) {
			parent.appendChild( node );
		}
		return node;
	}

	function niceStep( range, count ) {
		var raw = range / Math.max( count, 1 );
		var mag = Math.pow( 10, Math.floor( Math.log10( raw || 1 ) ) );
		var norm = raw / mag;
		var step = norm <= 1 ? 1 : norm <= 2 ? 2 : norm <= 2.5 ? 2.5 : norm <= 5 ? 5 : 10;
		return step * mag;
	}

	function niceScale( min, max, ticks ) {
		if ( min === max ) {
			max = min + 1;
		}
		var step = niceStep( max - min, ticks );
		var lo = Math.floor( min / step ) * step;
		var hi = Math.ceil( max / step ) * step;
		var out = [];
		for ( var v = lo; v <= hi + step / 2; v += step ) {
			out.push( Math.round( v * 1000 ) / 1000 );
		}
		return { min: lo, max: hi, ticks: out };
	}

	function fmt( v, decimals ) {
		if ( v === null || v === undefined || isNaN( v ) ) {
			return '–';
		}
		return Number( v ).toLocaleString( 'vi-VN', {
			minimumFractionDigits: 0,
			maximumFractionDigits: decimals === undefined ? 0 : decimals,
		} );
	}

	function shortDate( iso ) {
		var p = String( iso ).split( '-' );
		return p.length === 3 ? p[ 2 ] + '/' + p[ 1 ] : iso;
	}

	/**
	 * Draw a line chart.
	 *
	 * @param {HTMLElement} container
	 * @param {{x: string, y: number|null}[]} points  x = ISO date.
	 * @param {{label?: string, decimals?: number, invert?: boolean, zero?: boolean, height?: number}} opts
	 */
	function line( container, points, opts ) {
		opts = opts || {};
		var height = opts.height || 180;
		var pad = { top: 12, right: 14, bottom: 26, left: 40 };

		function render() {
			container.innerHTML = '';
			container.style.position = 'relative';
			var width = Math.max( container.clientWidth, 240 );
			var w = width - pad.left - pad.right;
			var h = height - pad.top - pad.bottom;

			var values = points.map( function ( p ) {
				return p.y;
			} ).filter( function ( v ) {
				return v !== null && v !== undefined && ! isNaN( v );
			} );
			if ( ! values.length ) {
				container.textContent = opts.emptyText || '';
				return;
			}
			var vmin = Math.min.apply( null, values );
			var vmax = Math.max.apply( null, values );
			if ( opts.zero !== false && ! opts.invert ) {
				vmin = Math.min( 0, vmin );
			}
			var scale = niceScale( vmin, vmax, 3 );
			if ( opts.invert && scale.min < 1 ) {
				scale.min = Math.max( 0, scale.min );
			}

			var n = points.length;
			var xAt = function ( i ) {
				return pad.left + ( n <= 1 ? w / 2 : ( i / ( n - 1 ) ) * w );
			};
			var yAt = function ( v ) {
				var t = ( v - scale.min ) / ( scale.max - scale.min || 1 );
				return opts.invert ? pad.top + t * h : pad.top + h - t * h;
			};

			var svg = el( 'svg', {
				width: width,
				height: height,
				viewBox: '0 0 ' + width + ' ' + height,
				role: 'img',
				'aria-label': opts.label || '',
				class: 'mme-chart-svg',
			}, container );

			// Grid + y labels.
			scale.ticks.forEach( function ( t ) {
				var y = yAt( t );
				el( 'line', { x1: pad.left, x2: pad.left + w, y1: y, y2: y, class: 'mme-chart-grid' }, svg );
				var label = el( 'text', { x: pad.left - 6, y: y + 4, 'text-anchor': 'end', class: 'mme-chart-axis' }, svg );
				label.textContent = fmt( t, opts.decimals );
			} );

			// X labels: first, evenly spaced, last – never closer than ~52px apart.
			var minGap = 52;
			var maxLabels = Math.max( 2, Math.floor( w / minGap ) + 1 );
			var every = Math.max( 1, Math.ceil( ( n - 1 ) / ( maxLabels - 1 ) ) );
			points.forEach( function ( p, i ) {
				if ( i % every !== 0 && i !== n - 1 ) {
					return;
				}
				if ( i !== n - 1 && i !== 0 && xAt( n - 1 ) - xAt( i ) < minGap ) {
					return;
				}
				var t = el( 'text', {
					x: xAt( i ),
					y: height - 8,
					'text-anchor': i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle',
					class: 'mme-chart-axis',
				}, svg );
				t.textContent = shortDate( p.x );
			} );

			// Line path (gaps on null).
			var d = '';
			var pen = false;
			points.forEach( function ( p, i ) {
				if ( p.y === null || p.y === undefined || isNaN( p.y ) ) {
					pen = false;
					return;
				}
				d += ( pen ? 'L' : 'M' ) + xAt( i ).toFixed( 1 ) + ' ' + yAt( p.y ).toFixed( 1 );
				pen = true;
			} );
			el( 'path', { d: d, class: 'mme-chart-line' }, svg );

			// Hover layer.
			var cross = el( 'line', { y1: pad.top, y2: pad.top + h, class: 'mme-chart-cross', visibility: 'hidden' }, svg );
			var dot = el( 'circle', { r: 4.5, class: 'mme-chart-dot', visibility: 'hidden' }, svg );
			var tip = document.createElement( 'div' );
			tip.className = 'mme-chart-tip';
			tip.hidden = true;
			container.appendChild( tip );

			var hit = el( 'rect', { x: pad.left - 6, y: 0, width: w + 12, height: height, fill: 'transparent' }, svg );
			function show( evt ) {
				var rect = svg.getBoundingClientRect();
				var cx = ( evt.touches ? evt.touches[ 0 ].clientX : evt.clientX ) - rect.left;
				var i = n <= 1 ? 0 : Math.round( ( ( cx - pad.left ) / w ) * ( n - 1 ) );
				i = Math.max( 0, Math.min( n - 1, i ) );
				var p = points[ i ];
				var x = xAt( i );
				cross.setAttribute( 'x1', x );
				cross.setAttribute( 'x2', x );
				cross.setAttribute( 'visibility', 'visible' );
				if ( p.y !== null && p.y !== undefined ) {
					dot.setAttribute( 'cx', x );
					dot.setAttribute( 'cy', yAt( p.y ) );
					dot.setAttribute( 'visibility', 'visible' );
				} else {
					dot.setAttribute( 'visibility', 'hidden' );
				}
				tip.innerHTML = '';
				var dt = document.createElement( 'div' );
				dt.className = 'mme-chart-tip-date';
				dt.textContent = shortDate( p.x ) + '/' + String( p.x ).slice( 0, 4 );
				var val = document.createElement( 'div' );
				val.textContent = ( opts.label ? opts.label + ': ' : '' ) + fmt( p.y, opts.decimals );
				tip.appendChild( dt );
				tip.appendChild( val );
				tip.hidden = false;
				var left = x + 12;
				if ( left + tip.offsetWidth > width ) {
					left = x - tip.offsetWidth - 12;
				}
				tip.style.left = left + 'px';
				tip.style.top = pad.top + 'px';
			}
			function hide() {
				cross.setAttribute( 'visibility', 'hidden' );
				dot.setAttribute( 'visibility', 'hidden' );
				tip.hidden = true;
			}
			hit.addEventListener( 'mousemove', show );
			hit.addEventListener( 'touchstart', show, { passive: true } );
			hit.addEventListener( 'touchmove', show, { passive: true } );
			hit.addEventListener( 'mouseleave', hide );
			hit.addEventListener( 'touchend', hide );
		}

		render();
		var timer;
		global.addEventListener( 'resize', function () {
			clearTimeout( timer );
			timer = setTimeout( render, 120 );
		} );
	}

	/**
	 * Draw a vertical bar chart (one bar per category, e.g. month).
	 *
	 * @param {HTMLElement} container
	 * @param {{x: string, y: number|null, highlight?: boolean, note?: string}[]} points
	 * @param {{label?: string, decimals?: number, height?: number}} opts
	 */
	function bars( container, points, opts ) {
		opts = opts || {};
		var height = opts.height || 180;
		var pad = { top: 12, right: 8, bottom: 26, left: 44 };

		function render() {
			container.innerHTML = '';
			container.style.position = 'relative';
			var width = Math.max( container.clientWidth, 240 );
			var w = width - pad.left - pad.right;
			var h = height - pad.top - pad.bottom;
			var values = points.map( function ( p ) {
				return p.y || 0;
			} );
			var scale = niceScale( 0, Math.max.apply( null, values.concat( [ 1 ] ) ), 3 );
			var n = points.length;
			var slot = w / Math.max( n, 1 );
			var bw = Math.max( 6, Math.min( 48, slot * 0.6 ) );
			var yAt = function ( v ) {
				return pad.top + h - ( ( v - scale.min ) / ( scale.max - scale.min || 1 ) ) * h;
			};
			var svg = el( 'svg', { width: width, height: height, viewBox: '0 0 ' + width + ' ' + height, role: 'img', 'aria-label': opts.label || '', class: 'mme-chart-svg' }, container );
			scale.ticks.forEach( function ( t ) {
				var y = yAt( t );
				el( 'line', { x1: pad.left, x2: pad.left + w, y1: y, y2: y, class: 'mme-chart-grid' }, svg );
				var label = el( 'text', { x: pad.left - 6, y: y + 4, 'text-anchor': 'end', class: 'mme-chart-axis' }, svg );
				label.textContent = fmt( t, opts.decimals );
			} );
			var tip = document.createElement( 'div' );
			tip.className = 'mme-chart-tip';
			tip.hidden = true;
			container.appendChild( tip );
			var labelEvery = Math.max( 1, Math.ceil( 44 / slot ) );
			points.forEach( function ( p, i ) {
				var cx = pad.left + slot * i + slot / 2;
				var v = p.y || 0;
				var y = yAt( v );
				var bh = Math.max( 0, pad.top + h - y );
				var r = Math.min( 4, bw / 2, bh );
				// Rounded top, square base.
				var x0 = cx - bw / 2;
				var d = 'M' + x0 + ' ' + ( pad.top + h ) + 'V' + ( y + r ) + 'Q' + x0 + ' ' + y + ' ' + ( x0 + r ) + ' ' + y +
					'H' + ( x0 + bw - r ) + 'Q' + ( x0 + bw ) + ' ' + y + ' ' + ( x0 + bw ) + ' ' + ( y + r ) + 'V' + ( pad.top + h ) + 'Z';
				el( 'path', { d: d, class: 'mme-chart-bar' + ( p.highlight ? ' is-current' : '' ) }, svg );
				if ( i % labelEvery === 0 || i === n - 1 ) {
					var t = el( 'text', { x: cx, y: height - 8, 'text-anchor': 'middle', class: 'mme-chart-axis' + ( p.highlight ? ' is-current' : '' ) }, svg );
					t.textContent = p.x;
				}
				var hit = el( 'rect', { x: cx - slot / 2, y: pad.top, width: slot, height: h, fill: 'transparent' }, svg );
				function show() {
					tip.innerHTML = '';
					var a = document.createElement( 'div' );
					a.className = 'mme-chart-tip-date';
					a.textContent = p.note || p.x;
					var b = document.createElement( 'div' );
					b.textContent = ( opts.label ? opts.label + ': ' : '' ) + fmt( p.y, opts.decimals );
					tip.appendChild( a );
					tip.appendChild( b );
					tip.hidden = false;
					var left = cx + bw / 2 + 8;
					if ( left + tip.offsetWidth > width ) {
						left = cx - bw / 2 - tip.offsetWidth - 8;
					}
					tip.style.left = Math.max( 0, left ) + 'px';
					tip.style.top = pad.top + 'px';
				}
				hit.addEventListener( 'mouseenter', show );
				hit.addEventListener( 'touchstart', show, { passive: true } );
				hit.addEventListener( 'mouseleave', function () {
					tip.hidden = true;
				} );
			} );
		}

		render();
		var timer;
		global.addEventListener( 'resize', function () {
			clearTimeout( timer );
			timer = setTimeout( render, 120 );
		} );
	}

	global.MMESeoCharts = { line: line, bars: bars, format: fmt };
} )( window );
