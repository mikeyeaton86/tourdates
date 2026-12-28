/**
 * Laminate Tour Dates: shows what a setting in the Customize panel changes.
 *
 * Nothing here lists which setting affects what. It tries the setting at another value for an instant
 * (never painted) and compares how everything in the tour dates is drawn, so the marks are always true.
 * A rainbow line then draws itself around each part, glides on to the next when another setting is
 * changed, and breaks into beads that drift off.
 */
( function () {
	'use strict';

	var NS = 'http://www.w3.org/2000/svg', STAY = 1700, MOST = 14;
	var RAINBOW = [ [ '0', '#FF6B6B' ], [ '.3', '#FFC93C' ], [ '.55', '#7AE582' ], [ '.78', '#4CC9F0' ], [ '1', '#7B3FD6' ] ];
	var TEXT = [ 'color', 'fontFamily', 'fontSize', 'fontWeight', 'letterSpacing', 'textTransform' ];
	var SIDES = [ 'Top', 'Right', 'Bottom', 'Left' ];
	var CONTROL = '.lamtd-btn, .lamtd-badge, .lamtd-chip, .lamtd-ddbtn, button';
	var SKIP = 'path, g, circle, rect, use, line, option, script, style';
	var calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );

	function ease( t ) {
		return 1 - Math.pow( 1 - t, 3 );
	}

	/* ---------- How things are drawn ---------- */
	function clear( c ) {
		return ! c || c === 'transparent' || /[,/] ?0\)$/.test( c );
	}
	function hasWords( el ) {
		for ( var n = el.firstChild; n; n = n.nextSibling ) {
			if ( n.nodeType === 3 && n.nodeValue.trim() ) {
				return true;
			}
		}
		return /^(INPUT|SELECT|TEXTAREA)$/.test( el.tagName );
	}
	function lettering( el, cs ) {
		var t = el.textContent.trim();
		return TEXT.map( function ( k ) {
			// Spacing does nothing to a single character, nor capitals to words without small letters.
			return ( k === 'letterSpacing' && t.length < 2 ) || ( k === 'textTransform' && t === t.toUpperCase() ) ? '' : cs[ k ];
		} ).join( '|' );
	}
	// How a box is drawn, leaving out what can't be seen (a border with no width, a clear background).
	function boxOf( cs, control, behind ) {
		var line = SIDES.map( function ( s ) {
			return parseFloat( cs[ 'border' + s + 'Width' ] ) && cs[ 'border' + s + 'Style' ] !== 'none' && ! clear( cs[ 'border' + s + 'Color' ] ) ? cs[ 'border' + s + 'Color' ] : '';
		} );
		var bg = clear( cs.backgroundColor ) ? '' : cs.backgroundColor, img = cs.backgroundImage === 'none' ? '' : cs.backgroundImage;
		// A box in the colour behind it has no edges to see.
		var painted = ( bg && bg !== behind ) || img || line.filter( Boolean ).length > 1;
		return {
			fill: bg + '|' + img + '|' + ( cs.boxShadow === 'none' ? '' : cs.boxShadow ),
			line: line.join( '|' ),
			// Past half the height, more rounding looks the same.
			shape: painted ? Math.min( parseFloat( cs.borderTopLeftRadius ) || 0, ( parseFloat( cs.height ) || 999 ) / 2 ) : '',
			size: control && painted ? cs.height + ( /^(BUTTON|A)$/.test( control ) ? cs.minWidth : '' ) : ''
		};
	}
	function drawn( el, behind ) {
		var cs = getComputedStyle( el ), out = {};
		if ( el.namespaceURI !== 'http://www.w3.org/1999/xhtml' ) {
			out.words = clear( cs.fill ) || cs.fill === 'none' ? '' : cs.fill;
			out.words += '|' + ( cs.stroke === 'none' ? '' : cs.stroke );
			return out;
		}
		var control = /^(A|BUTTON|INPUT|SELECT)$/.test( el.tagName ) || el.classList.contains( 'lamtd-badge' ) ? el.tagName : '';
		out.box = boxOf( cs, control, behind );
		out.words = hasWords( el ) ? lettering( el, cs ) : '';
		out.round = cs.overflow !== 'visible' ? cs.borderTopLeftRadius : '';
		[ '::before', '::after' ].forEach( function ( ps ) {
			var pc = getComputedStyle( el, ps );
			if ( pc.content !== 'none' && pc.content !== 'normal' && pc.display !== 'none' && pc.opacity !== '0' ) {
				var b = boxOf( pc, '', behind );
				out[ ps ] = b.fill + b.line + ( /[\w\u2013]/.test( pc.content.replace( /["']/g, '' ) ) ? pc.color : '' );
			}
		} );
		return out;
	}
	function showing( el ) {
		var r = el.getBoundingClientRect();
		if ( r.width < 3 || r.height < 3 || r.right < 4 || r.left > window.innerWidth - 4 || el.closest( '.lamtd-swipe-act, .screen-reader-text, .lamtdp-map__sr' ) ) {
			return false;
		}
		// Rows that haven't faded in yet still count, so opacity is left out.
		return el.checkVisibility ? el.checkVisibility( { visibilityProperty: true } ) : getComputedStyle( el ).visibility !== 'hidden';
	}
	// Not scrolled or folded away inside a box that hides what doesn't fit.
	function unclipped( f ) {
		var r = f.el.getBoundingClientRect(), x = ( r.left + r.right ) / 2, y = ( r.top + r.bottom ) / 2;
		for ( var up = f.el.parentElement; up && up !== document.body; up = up.parentElement ) {
			if ( getComputedStyle( up ).overflow === 'visible' ) {
				continue;
			}
			var b = up.getBoundingClientRect();
			if ( x < b.left || x > b.right || y < b.top || y > b.bottom ) {
				return false;
			}
		}
		return true;
	}
	// From single styles to things a person would point at: whole buttons, whole lines of words, no box inside a box.
	function tidy( found ) {
		var big = window.innerHeight * 0.45, small = found.filter( function ( f ) {
			return f.el.getBoundingClientRect().height < big;
		} );
		found = small.length ? small : found;
		var marks = new Map(), lines = new Map();
		found.forEach( function ( f ) {
			var c = f.words && f.el.closest( CONTROL );
			if ( ! f.words || c ) {
				marks.set( c || f.el, { el: c || f.el, words: false, rule: f.rule } );
				return;
			}
			var up = f.el.parentElement;
			if ( ! lines.has( up ) ) {
				lines.set( up, [] );
			}
			lines.get( up ).push( f );
		} );
		lines.forEach( function ( list, up ) {
			// Words side by side in one short line get one mark.
			if ( list.length > 1 && up.offsetHeight < 60 ) {
				list = [ { el: up, words: true } ];
			}
			list.forEach( function ( f ) {
				if ( ! marks.has( f.el ) ) {
					marks.set( f.el, f );
				}
			} );
		} );
		return Array.from( marks.values() ).filter( function ( f ) {
			for ( var up = f.el.parentElement; up && up !== document.body; up = up.parentElement ) {
				if ( marks.has( up ) && ! marks.get( up ).rule && up.offsetHeight < 90 ) {
					return false;
				}
			}
			return true;
		} );
	}
	// Settings that touch most of the tour dates have no one part to point at.
	function isWide( found ) {
		var kinds = {};
		found.forEach( function ( f ) {
			kinds[ f.el.matches( CONTROL ) ? 'control' : ( f.el.getAttribute( 'class' ) || f.el.tagName + ' ' + f.el.parentElement.className ).split( ' ' ).slice( 0, 2 ).join( '.' ) ] = 1;
		} );
		return Object.keys( kinds ).length > 6;
	}

	/* ---------- The line around things ---------- */
	function svgEl( tag, attrs, up ) {
		var el = document.createElementNS( NS, tag );
		Object.keys( attrs ).forEach( function ( k ) {
			el.setAttribute( k, attrs[ k ] );
		} );
		if ( up ) {
			up.appendChild( el );
		}
		return el;
	}
	function layer( id, fixed ) {
		// Themes often style every svg on the page, so what matters is set here and can't be overruled.
		var svg = svgEl( 'svg', {
			'aria-hidden': 'true', width: 1, height: 1, 'data-lamtd-marks': '',
			style: [ 'position:' + ( fixed ? 'fixed' : 'absolute' ), 'left:0', 'top:0', 'width:1px', 'height:1px', 'min-width:0', 'max-width:none', 'margin:0', 'padding:0', 'border:0', 'display:block', 'overflow:visible', 'pointer-events:none', 'transform:none', 'opacity:1', 'z-index:99970' ].join( '!important;' ) + '!important'
		}, document.body );
		var g = svgEl( 'linearGradient', { id: 'lamtd-rainbow-' + id }, svgEl( 'defs', {}, svg ) );
		RAINBOW.forEach( function ( c ) {
			svgEl( 'stop', { offset: c[ 0 ], 'stop-color': c[ 1 ] }, g );
		} );
		return { svg: svg, grad: g, id: id };
	}
	function ring( on, born ) {
		var g = svgEl( 'g', { fill: 'none', 'stroke-linecap': 'round' }, on.svg ), paint = 'url(#lamtd-rainbow-' + on.id + ')';
		return {
			g: g, mark: null, from: null, box: null, born: born, moved: 0, gone: 0,
			lines: [
				svgEl( 'path', { stroke: '#0A1033', 'stroke-opacity': 0.55, 'stroke-width': 7 }, g ),
				svgEl( 'path', { stroke: paint, 'stroke-width': 13, opacity: 0.2 }, g ),
				svgEl( 'path', { stroke: paint, 'stroke-width': 3.5 }, g )
			],
			head: svgEl( 'path', { stroke: '#fff', 'stroke-width': 4 }, g )
		};
	}
	function outline( b ) {
		var w = Math.max( b.w, 2 ), h = Math.max( b.h, 2 ), c = Math.min( b.r, w / 2, h / 2 ), a = 'a' + c + ' ' + c + ' 0 0 1 ';
		return {
			d: 'M' + ( b.x + c ) + ' ' + b.y + 'h' + ( w - 2 * c ) + a + c + ' ' + c + 'v' + ( h - 2 * c ) + a + -c + ' ' + c + 'h' + -( w - 2 * c ) + a + -c + ' ' + -c + 'v' + -( h - 2 * c ) + a + c + ' ' + -c + 'z',
			len: 2 * ( w + h ) - 8 * c + 2 * Math.PI * c
		};
	}

	/**
	 * @param {Object} o
	 *   blocks()     the tour dates blocks the current style belongs to
	 *   panel()      where the panel is on screen, or null
	 *   tryOn(v)     draw the page with other values, without painting; null puts it back
	 */
	window.lamtdMarker = function ( o ) {
		var layers = null, rings = [], marks = [], until = 0, ticking = false, sets = 0, last = { key: '', at: 0 };

		// Everything these values change: [{ el, words }], where `words` means only the lettering changes.
		function compare( list, values ) {
			var root = document.documentElement, out = [], behind = {}, quiet = document.createElement( 'style' );
			// No transitions, so every style can be read straight away.
			quiet.textContent = '.lamtd,.lamtd *,.lamtd *::before,.lamtd *::after{transition:none!important}';
			document.head.appendChild( quiet );
			function look() {
				var body = getComputedStyle( document.body ).backgroundColor;
				return list.map( function ( el ) {
					return drawn( el, el.classList.contains( 'lamtd' ) ? '' : body );
				} );
			}
			behind = look();
			o.tryOn( values );
			var after = look();
			o.tryOn( null );
			list.forEach( function ( el, i ) {
				var a = behind[ i ], b = after[ i ], box = a.box || {}, box2 = b.box || {};
				var solid = box.fill !== box2.fill || box.shape !== box2.shape || box.size !== box2.size || a.round !== b.round || a[ '::before' ] !== b[ '::before' ] || a[ '::after' ] !== b[ '::after' ];
				// A single rule between two rows is not a box around them.
				var edges = ( box.line || '' ).split( '|' ).filter( Boolean ).length, line = box.line !== box2.line;
				if ( solid || line || a.words !== b.words ) {
					out.push( { el: el, words: ! solid && ! line, rule: line && ! solid && edges === 1 } );
				}
			} );
			void root.offsetHeight;
			quiet.remove();
			return out.filter( unclipped );
		}
		function affected( values ) {
			var near = [], far = [], vh = window.innerHeight, seen = new Set();
			o.blocks().forEach( function ( block ) {
				[ block ].concat( Array.prototype.slice.call( block.querySelectorAll( '*' ) ) ).forEach( function ( el ) {
					if ( seen.has( el ) || el.matches( SKIP ) || el.closest( '[data-stage]' ) ) {
						return;
					}
					seen.add( el );
					var r = el.getBoundingClientRect();
					( r.bottom > -vh && r.top < 2 * vh ? near : far ).push( el );
				} );
			} );
			// What is close by first: a long tour has thousands of elements.
			var found = tidy( compare( near.filter( showing ), values ) );
			return found.length ? found : tidy( compare( far.filter( showing ), values ) );
		}

		// The bottom of whatever the theme keeps stuck to the top of the screen. Looked up a few times a second at most.
		var edge = { y: 0, at: -1e9 };
		function topEdge() {
			if ( performance.now() - edge.at < 250 ) {
				return edge.y;
			}
			var y = 0, x = window.innerWidth * 0.3, bar = document.getElementById( 'wpadminbar' );
			if ( bar && getComputedStyle( bar ).position === 'fixed' ) {
				y = bar.offsetHeight;
			}
			for ( var i = 0; i < 3; i++ ) {
				var next = y;
				document.elementsFromPoint( x, y + 3 ).forEach( function ( el ) {
					for ( ; el && el !== document.body && el !== document.documentElement; el = el.parentElement ) {
						var pos = getComputedStyle( el ).position;
						if ( pos === 'fixed' || pos === 'sticky' ) {
							var r = el.getBoundingClientRect();
							if ( r.top <= y + 3 && r.height < window.innerHeight * 0.35 && r.width > window.innerWidth * 0.5 && ! el.closest( '.lamtd' ) ) {
								next = Math.max( next, r.bottom );
							}
							return;
						}
					}
				} );
				if ( next <= y ) {
					break;
				}
				y = next;
			}
			edge = { y: y, at: performance.now() };
			return y;
		}
		// The stretch of screen where this element can be seen: all of it, or the larger gap above or below the panel.
		function clearBand( r ) {
			var p = o.panel(), top = topEdge() + 12, foot = window.innerHeight - 12;
			if ( ! p || Math.min( r.right, p.right ) - Math.max( r.left, p.left ) < r.width / 2 ) {
				return [ top, foot ];
			}
			return p.top - top >= foot - p.bottom ? [ top, p.top - 12 ] : [ p.bottom + 12, foot ];
		}
		// Is one of these already in plain sight? If not, how far to scroll for the nearest one.
		function scrollFor( list ) {
			var best = 0, far = Infinity;
			list.forEach( function ( m ) {
				var r = m.el.getBoundingClientRect(), band = clearBand( r ), tall = band[ 1 ] - band[ 0 ];
				// Rows fade out near the edges of the screen, so a part that sits there doesn't count as seen.
				var soft = Math.min( ( tall - r.height ) / 2, window.innerHeight * 0.12 );
				var seen = soft >= 0 && r.top >= band[ 0 ] + soft - 1 && r.bottom <= band[ 1 ] - soft + 1;
				var d = seen ? -1 : Math.abs( ( r.top + r.bottom ) / 2 - ( band[ 0 ] + band[ 1 ] ) / 2 );
				if ( d < far ) {
					far = d;
					// Too tall to fit: its top.
					best = seen ? 0 : r.top - band[ 0 ] - Math.max( 0, ( tall - r.height ) / 2 );
				}
			} );
			return best;
		}

		// Where a mark sits now, in the page's own coordinates so it moves with the page.
		function boxFor( m, at ) {
			var wide = document.documentElement.clientWidth, r;
			if ( m.block ) {
				// A whole block of tour dates: the part of it that is on screen.
				r = m.el.getBoundingClientRect();
				var x1 = Math.max( r.left - 6, 7 ), y1 = Math.max( r.top - 6, topEdge() + 7 );
				return { x: x1, y: y1, w: Math.min( r.right + 6, wide - 7 ) - x1, h: Math.min( r.bottom + 6, window.innerHeight - 7 ) - y1, r: 22 };
			}
			var t = m.el, pad = m.words ? 6 : 5;
			if ( m.words ) {
				t = document.createRange();
				t.selectNodeContents( m.el );
			}
			r = t.getBoundingClientRect();
			var x = Math.max( r.left - pad, 3 ), right = Math.min( r.right + pad, wide - 3 );
			if ( m.rule ) {
				// A single line between two rows: a slim marker along it.
				var foot = parseFloat( getComputedStyle( m.el ).borderBottomWidth ) > 0;
				return { x: x - at.left, y: ( foot ? r.bottom : r.top ) - 5 - at.top, w: right - x, h: 10, r: 5 };
			}
			// The same corners as the part itself, a little wider.
			var round = m.words ? 11 : Math.max( Math.min( parseFloat( getComputedStyle( m.el ).borderTopLeftRadius ) || 0, 60 ) + pad, 6 );
			return { x: x - at.left, y: r.top - pad - at.top, w: Math.max( right - x, 12 ), h: r.height + 2 * pad, r: round };
		}
		function inSight( m ) {
			if ( ! m.el.isConnected ) {
				return false;
			}
			var r = m.el.getBoundingClientRect(), p = o.panel(), mid = ( r.top + r.bottom ) / 2, vh = window.innerHeight;
			if ( m.block ) {
				return r.width > 0 && r.bottom > topEdge() + 40 && r.top < vh - 40;
			}
			var tall = r.height > vh * 0.45;
			if ( ! r.width || ( tall ? r.bottom < 0 || r.top > vh : mid < topEdge() || mid > vh - 6 ) ) {
				return false;
			}
			var under = p ? Math.max( 0, Math.min( r.right, p.right ) - Math.max( r.left, p.left ) ) * Math.max( 0, Math.min( r.bottom, p.bottom ) - Math.max( r.top, p.top ) ) : 0;
			return tall || under < r.width * r.height * 0.3;
		}
		function draw( q, now, at ) {
			var still = calm.matches, t = Math.min( 1, Math.max( 0, ( now - q.born ) / ( still ? 1 : 560 ) ) ), e = ease( t ), out = 0;
			if ( q.mark && q.mark.el.isConnected ) {
				var to = boxFor( q.mark, at ), k = q.from ? Math.min( 1, ( now - q.moved ) / 420 ) : 1;
				if ( k < 1 ) {
					var f = q.from, g = ease( k ), mid = {};
					Object.keys( to ).forEach( function ( n ) {
						mid[ n ] = f[ n ] + ( to[ n ] - f[ n ] ) * g;
					} );
					to = mid;
				} else {
					q.from = null;
				}
				q.box = to;
			}
			if ( q.gone ) {
				out = Math.min( 1, Math.max( 0, ( now - q.gone ) / ( still ? 200 : 520 ) ) );
				if ( out >= 1 ) {
					return false;
				}
			}
			if ( ! q.box || t <= 0 ) {
				return true;
			}
			var grow = still ? 0 : ( 1 - e ) * 10 + ease( out ) * 9, b = q.box;
			if ( q.mark && q.mark.block ) {
				grow = -grow; // There may only be room to go inwards.
			}
			var path = outline( { x: b.x - grow, y: b.y - grow, w: b.w + 2 * grow, h: b.h + 2 * grow, r: b.r + Math.max( grow, 0 ) } ), len = path.len, dash = '', off = 0;
			if ( ! still && out ) {
				var bead = len / Math.max( 8, Math.round( len / 15 ) ), left = Math.pow( 1 - out, 2 ) * 0.7;
				dash = bead * left + ' ' + bead * ( 1 - left );
				off = -out * bead * 1.5;
			} else if ( t < 1 ) {
				dash = len * e + ' ' + len;
				off = -len * 0.3 * e;
			}
			q.lines.concat( q.head ).forEach( function ( l ) {
				l.setAttribute( 'd', path.d );
				l.setAttribute( 'stroke-dasharray', dash );
				l.setAttribute( 'stroke-dashoffset', off );
			} );
			// A spark leads the line while it draws.
			if ( t < 1 && ! still ) {
				q.head.setAttribute( 'stroke-dasharray', '10 ' + Math.max( 1, len - 10 ) );
				q.head.setAttribute( 'stroke-dashoffset', 10 - ( 0.3 * e + e ) % 1 * len );
				q.head.setAttribute( 'opacity', Math.min( 1, ( 1 - t ) * 3 ) );
			} else {
				q.head.setAttribute( 'opacity', 0 );
			}
			q.g.setAttribute( 'opacity', still ? 1 - out : Math.min( 1, t * 5 ) * ( 1 - out * out ) );
			return true;
		}
		function tick() {
			var now = performance.now(), at = layers.on.svg.getBoundingClientRect(), done = now > until;
			var show = done ? [] : marks.filter( inSight ).slice( 0, MOST ), spare = [], fresh = [];
			rings.forEach( function ( q ) {
				if ( ! q.gone && show.indexOf( q.mark ) < 0 ) {
					spare.push( q );
				}
			} );
			show.forEach( function ( m ) {
				if ( ! rings.some( function ( q ) { return q.mark === m && ! q.gone; } ) ) {
					fresh.push( m );
				}
			} );
			fresh.forEach( function ( m, i ) {
				// A ring that has nothing left to mark glides over; otherwise a new one draws itself, one after another.
				var q = spare.filter( function ( s ) {
					return !! s.mark.block === !! m.block && s.mark.set !== m.set && s.box;
				} )[ 0 ];
				if ( q && ! calm.matches ) {
					spare.splice( spare.indexOf( q ), 1 );
					q.from = q.box;
					q.moved = now;
				} else {
					q = ring( m.block ? layers.screen : layers.on, now + ( calm.matches ? 0 : i * 55 ) );
					rings.push( q );
				}
				q.mark = m;
			} );
			spare.forEach( function ( q, i ) {
				q.gone = now + ( done && ! calm.matches ? i * 30 : 0 );
			} );
			rings = rings.filter( function ( q ) {
				if ( draw( q, now, at ) ) {
					return true;
				}
				q.g.remove();
				return false;
			} );
			[ layers.on, layers.screen ].forEach( function ( l ) {
				l.grad.setAttribute( 'gradientTransform', 'rotate(' + ( calm.matches ? 0 : now / 9 % 360 ) + ' .5 .5)' );
			} );
			ticking = rings.length > 0 || ! done;
			if ( ticking ) {
				requestAnimationFrame( tick );
			}
		}
		function mark( list ) {
			if ( ! layers ) {
				layers = { on: layer( 'on' ), screen: layer( 'screen', true ) };
			}
			sets++;
			marks = list.map( function ( m ) {
				// The same part again keeps its ring, so nothing is drawn twice.
				var had = marks.filter( function ( q ) {
					return q.el === m.el && !! q.words === !! m.words && !! q.block === !! m.block;
				} )[ 0 ] || m;
				had.set = sets;
				return had;
			} );
			until = performance.now() + STAY;
			if ( ! ticking ) {
				ticking = true;
				requestAnimationFrame( tick );
			}
		}
		function go( list ) {
			var by = scrollFor( list );
			if ( Math.abs( by ) > 2 ) {
				window.scrollBy( { top: by, behavior: calm.matches ? 'auto' : 'smooth' } );
			}
			mark( list );
		}

		return {
			/**
			 * Bring what a setting changes into view and mark it.
			 *
			 * @param {string} key    The setting.
			 * @param {string} sel    The parts it changes, when that is known; otherwise '' to measure it.
			 * @param {Object} values The current values with this setting changed, for measuring.
			 * @return {boolean} Whether anything on this page uses it.
			 */
			reveal: function ( key, sel, values ) {
				// One go at a setting is one mark, not one for every step of a slider.
				var now = Date.now(), going = last.key === key && now - last.at < 1500;
				last = { key: key, at: now };
				if ( going ) {
					until = performance.now() + STAY;
					if ( ! ticking ) {
						mark( marks );
					}
					return true;
				}
				var found = [];
				if ( sel ) {
					document.querySelectorAll( sel ).forEach( function ( el ) {
						if ( o.owns( el ) && showing( el ) ) {
							found.push( { el: el, words: ! el.matches( '[data-lamtdp-map], ' + CONTROL ) } );
						}
					} );
				} else if ( values ) {
					found = affected( values );
				}
				if ( ! found.length ) {
					last.key = '';
					until = 0;
					return false;
				}
				if ( isWide( found ) ) {
					this.blocks();
				} else {
					go( found );
				}
				return true;
			},
			// Mark the tour dates as a whole.
			blocks: function () {
				var list = o.blocks().filter( function ( el ) {
					return showing( el ) && ! el.parentElement.closest( '.lamtd' );
				} ).map( function ( el ) {
					return { el: el, block: true };
				} );
				if ( list.length && ! list.some( inSight ) ) {
					go( list );
				} else {
					mark( list );
				}
			},
			// Any marks still showing dissolve.
			stop: function () {
				until = 0;
			}
		};
	};
}() );
