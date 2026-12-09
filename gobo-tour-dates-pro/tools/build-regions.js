/**
 * Builds the dot maps for every country and continent (assets/data/regions/).
 * Run from a folder with d3-geo, topojson-client, world-atlas, countries-list and
 * i18n-iso-countries installed: node build-regions.js <output folder>
 *
 * Each file holds rows of dots on an evenly spaced, staggered grid:
 * { lat0, lng0, step, r: [ [ row, startCol, count, startCol, count, ... ], ... ], c: [ lat, lng ], f: fitDegrees }
 * A dot's latitude is lat0 - ( row + 0.5 ) * step, and its longitude is
 * lng0 + ( col + ( row odd ? 0.5 : 0 ) ) * step / cos( latitude ).
 */
const fs = require( 'fs' );
const path = require( 'path' );
const d3 = require( 'd3-geo' );
const topo = require( 'topojson-client' );
const iso = require( 'i18n-iso-countries' );
const { countries: info } = require( 'countries-list' );

const OUT = process.argv[ 2 ] || 'regions';
const ONLY = process.argv[ 3 ] || '';
fs.mkdirSync( OUT, { recursive: true } );
const D2R = Math.PI / 180;

// Continent grids are clipped to these boxes: [ west, south, east, north ], longitudes may pass 180.
const CONTINENTS = {
	africa: { name: 'Africa', codes: [ 'AF' ], box: [ -26, -36, 60, 38 ] },
	asia: { name: 'Asia', codes: [ 'AS' ], extra: [ 'RU' ], box: [ 25, -11, 190, 82 ] },
	europe: { name: 'Europe', codes: [ 'EU' ], box: [ -25, 34, 60, 72 ] },
	'north-america': { name: 'North America', codes: [ 'NA' ], box: [ -170, 5, -10, 84 ] },
	'south-america': { name: 'South America', codes: [ 'SA' ], box: [ -93, -56, -33, 13 ] },
	oceania: { name: 'Oceania', codes: [ 'OC' ], box: [ 110, -50, 190, 0 ] },
};

function polygonsOf( f ) {
	const g = f.geometry;
	if ( ! g ) {
		return [];
	}
	const list = g.type === 'Polygon' ? [ g.coordinates ] : g.type === 'MultiPolygon' ? g.coordinates : [];
	// A piece that crosses the 180th meridian: move its western half past 180 so it stays whole.
	return list.map( ( rings ) => {
		const b = bbox( rings );
		return b[ 2 ] - b[ 0 ] > 180 ? rings.map( ( r ) => r.map( ( [ x, y ] ) => [ x < 0 ? x + 360 : x, y ] ) ) : rings;
	} );
}
function bbox( rings ) {
	let w = 1e9, s = 1e9, e = -1e9, n = -1e9;
	rings[ 0 ].forEach( ( [ x, y ] ) => {
		w = Math.min( w, x );
		e = Math.max( e, x );
		s = Math.min( s, y );
		n = Math.max( n, y );
	} );
	return [ w, s, e, n ];
}
function inRing( x, y, ring ) {
	let inside = false;
	for ( let i = 0, j = ring.length - 1; i < ring.length; j = i++ ) {
		const xi = ring[ i ][ 0 ], yi = ring[ i ][ 1 ], xj = ring[ j ][ 0 ], yj = ring[ j ][ 1 ];
		if ( ( yi > y ) !== ( yj > y ) && x < ( xj - xi ) * ( y - yi ) / ( yj - yi ) + xi ) {
			inside = ! inside;
		}
	}
	return inside;
}
function makeTester( polys ) {
	const list = polys.map( ( rings ) => ( { rings, b: bbox( rings ) } ) );
	return ( lng, lat ) => {
		const x0 = ( ( lng + 540 ) % 360 ) - 180;
		for ( const p of list ) {
			for ( const x of [ x0, x0 + 360 ] ) {
				if ( x < p.b[ 0 ] || x > p.b[ 2 ] || lat < p.b[ 1 ] || lat > p.b[ 3 ] ) {
					continue;
				}
				if ( inRing( x, lat, p.rings[ 0 ] ) && ! p.rings.slice( 1 ).some( ( h ) => inRing( x, lat, h ) ) ) {
					return true;
				}
			}
		}
		return false;
	};
}
function unwrap( lng, ref ) {
	while ( lng - ref > 180 ) {
		lng -= 360;
	}
	while ( lng - ref < -180 ) {
		lng += 360;
	}
	return lng;
}
function round( v, n ) {
	const k = Math.pow( 10, n );
	return Math.round( v * k ) / k;
}

// Lay the grid over a box, keep the points inside the land, and pack them into runs.
function grid( test, box, step ) {
	const lat0 = round( box[ 3 ] + step * 0.5, 4 ), lng0 = round( box[ 0 ] - step, 4 );
	step = round( step, 5 );
	const rows = [];
	const pts = [];
	for ( let r = 0; ; r++ ) {
		const lat = lat0 - ( r + 0.5 ) * step;
		if ( lat < box[ 1 ] - step ) {
			break;
		}
		if ( Math.abs( lat ) > 89.5 ) {
			continue;
		}
		const ls = step / Math.cos( lat * D2R ), off = ( r & 1 ) * 0.5;
		const cols = Math.ceil( ( box[ 2 ] - lng0 + step ) / ls );
		const runs = [];
		let start = -1;
		for ( let c = 0; c <= cols + 1; c++ ) {
			const lng = lng0 + ( c + off ) * ls;
			const hit = c <= cols && lng <= box[ 2 ] + ls && test( lng, lat );
			if ( hit ) {
				pts.push( [ lat, lng ] );
				if ( start < 0 ) {
					start = c;
				}
			} else if ( start >= 0 ) {
				runs.push( start, c - start );
				start = -1;
			}
		}
		if ( runs.length ) {
			rows.push( [ r ].concat( runs ) );
		}
	}
	return { lat0, lng0, step, rows, pts };
}
// Centre (mean direction) and how far out the land reaches (97th percentile), for framing.
function frame( pts ) {
	let x = 0, y = 0, z = 0;
	const v = pts.map( ( [ la, ln ] ) => {
		const p = la * D2R, l = ln * D2R, c = Math.cos( p );
		const u = [ c * Math.cos( l ), c * Math.sin( l ), Math.sin( p ) ];
		x += u[ 0 ];
		y += u[ 1 ];
		z += u[ 2 ];
		return u;
	} );
	const n = Math.hypot( x, y, z ) || 1;
	const c = [ x / n, y / n, z / n ];
	const d = v.map( ( u ) => Math.acos( Math.max( -1, Math.min( 1, u[ 0 ] * c[ 0 ] + u[ 1 ] * c[ 1 ] + u[ 2 ] * c[ 2 ] ) ) ) / D2R ).sort( ( a, b ) => a - b );
	return { c: [ round( Math.asin( c[ 2 ] ) / D2R, 3 ), round( Math.atan2( c[ 1 ], c[ 0 ] ) / D2R, 3 ) ], f: round( d[ Math.floor( d.length * 0.97 ) ] || 1, 3 ) };
}
function save( id, g ) {
	const fr = frame( g.pts );
	const data = { lat0: g.lat0, lng0: g.lng0, step: g.step, r: g.rows, c: fr.c, f: fr.f };
	fs.writeFileSync( path.join( OUT, id + '.json' ), JSON.stringify( data ) );
	return g.pts.length;
}

const index = { continents: [], countries: [] };

// Countries, from the most detailed outlines.
const w10 = JSON.parse( fs.readFileSync( require.resolve( 'world-atlas/countries-10m.json' ) ) );
const feats = topo.feature( w10, w10.objects.countries ).features;
const TARGET = 3600;
for ( const f of feats ) {
	const a2 = f.id ? iso.numericToAlpha2( f.id ) : null;
	if ( ! a2 || ( ONLY && ONLY !== a2 ) ) {
		continue;
	}
	// Leave out far-flung territories (French Guiana on a map of France, Hawaii on the US):
	// keep the largest piece, then any piece within 6 degrees of something already kept.
	const parts = polygonsOf( f ).map( ( rings ) => {
		const ft = { type: 'Feature', geometry: { type: 'Polygon', coordinates: rings } };
		return { rings, area: d3.geoArea( ft ), cen: d3.geoCentroid( ft ) };
	} ).sort( ( a, b ) => b.area - a.area );
	if ( ! parts.length ) {
		continue;
	}
	const ref = parts[ 0 ].cen[ 0 ];
	parts.forEach( ( p ) => {
		const b = bbox( p.rings );
		const shift = unwrap( p.cen[ 0 ], ref ) - p.cen[ 0 ];
		p.box = [ b[ 0 ] + shift, b[ 1 ], b[ 2 ] + shift, b[ 3 ] ];
	} );
	const kept = [ parts[ 0 ] ];
	let grew = true;
	while ( grew ) {
		grew = false;
		for ( const p of parts ) {
			if ( kept.includes( p ) ) {
				continue;
			}
			const near = kept.some( ( k ) => {
				const lat = ( p.box[ 1 ] + p.box[ 3 ] ) / 2;
				const gx = Math.max( 0, k.box[ 0 ] - p.box[ 2 ], p.box[ 0 ] - k.box[ 2 ] ) * Math.cos( lat * D2R );
				const gy = Math.max( 0, k.box[ 1 ] - p.box[ 3 ], p.box[ 1 ] - k.box[ 3 ] );
				return Math.hypot( gx, gy ) < 6;
			} );
			if ( near ) {
				kept.push( p );
				grew = true;
			}
		}
	}
	const box = kept.reduce( ( b, p ) => [ Math.min( b[ 0 ], p.box[ 0 ] ), Math.min( b[ 1 ], p.box[ 1 ] ), Math.max( b[ 2 ], p.box[ 2 ] ), Math.max( b[ 3 ], p.box[ 3 ] ) ], [ 1e9, 1e9, -1e9, -1e9 ] );
	const area = kept.reduce( ( s, p ) => s + p.area, 0 ) / ( D2R * D2R );
	let step = Math.max( 0.012, Math.min( 0.9, Math.sqrt( area / TARGET ) ) );
	const test = makeTester( kept.map( ( p ) => p.rings ) );
	let g = grid( test, box, step );
	// Very small or thin countries: tighten the grid until there is something to draw.
	while ( g.pts.length < 400 && step > 0.004 ) {
		step *= 0.7;
		g = grid( test, box, step );
	}
	if ( g.pts.length < 30 ) {
		continue;
	}
	const n = save( a2, g );
	const cont = info[ a2 ] ? info[ a2 ].continent : '';
	index.countries.push( [ a2, iso.getName( a2, 'en' ) || f.properties.name, cont ] );
	process.stdout.write( a2 + ':' + n + ' ' );
}

// Continents, from the medium outlines.
if ( ! ONLY ) {
	const w50 = JSON.parse( fs.readFileSync( require.resolve( 'world-atlas/countries-50m.json' ) ) );
	const f50 = topo.feature( w50, w50.objects.countries ).features;
	for ( const id of Object.keys( CONTINENTS ) ) {
		const C = CONTINENTS[ id ];
		const polys = [];
		f50.forEach( ( f ) => {
			const a2 = f.id ? iso.numericToAlpha2( f.id ) : null;
			const cont = a2 && info[ a2 ] ? info[ a2 ].continent : '';
			if ( C.codes.includes( cont ) || ( C.extra || [] ).includes( a2 ) ) {
				polygonsOf( f ).forEach( ( r ) => polys.push( r ) );
			}
		} );
		const test = makeTester( polys );
		const b = C.box;
		const area = ( b[ 2 ] - b[ 0 ] ) * ( b[ 3 ] - b[ 1 ] ) * Math.cos( ( ( b[ 1 ] + b[ 3 ] ) / 2 ) * D2R ) * 0.35;
		const g = grid( test, b, Math.max( 0.2, Math.sqrt( area / 9000 ) ) );
		const n = save( id, g );
		index.continents.push( [ id, C.name ] );
		process.stdout.write( id + ':' + n + ' ' );
	}
	index.countries.sort( ( a, b ) => a[ 1 ].localeCompare( b[ 1 ] ) );
	fs.writeFileSync( path.join( OUT, 'index.json' ), JSON.stringify( index ) );
}
console.log( '\ndone', index.countries.length );
