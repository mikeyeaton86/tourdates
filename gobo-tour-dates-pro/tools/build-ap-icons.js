/**
 * Builds the little globe icons the map area picker shows for the world and each continent.
 * Run from a folder with d3-geo, topojson-client, world-atlas, countries-list and
 * i18n-iso-countries installed: node build-ap-icons.js <area-picker.js>
 * It rewrites the block between the GOBOTDP-ICONS markers in the picker script.
 *
 * Each icon is a 48x48 orthographic globe turned to face its continent: the rest of the
 * land as one path ("l") and the continent itself as another ("h").
 */
const fs = require( 'fs' );
const d3 = require( 'd3-geo' );
const topo = require( 'topojson-client' );
const iso = require( 'i18n-iso-countries' );
const { countries: info } = require( 'countries-list' );

const FILE = process.argv[ 2 ];
// Keep in step with build-land.js.
const CONTINENTS = {
	world: { rotate: [ 20, -22 ] },
	africa: { codes: [ 'AF' ], rotate: [ -18, -4 ] },
	asia: { codes: [ 'AS' ], extra: [ 'RU' ], rotate: [ -92, -36 ] },
	europe: { codes: [ 'EU' ], rotate: [ -14, -48 ] },
	'north-america': { codes: [ 'NA' ], rotate: [ 98, -40 ] },
	'south-america': { codes: [ 'SA' ], rotate: [ 62, 16 ] },
	oceania: { codes: [ 'OC' ], rotate: [ -146, 22 ] },
};

const w = JSON.parse( fs.readFileSync( require.resolve( 'world-atlas/countries-110m.json' ) ) );
const geoms = w.objects.countries.geometries;
geoms.forEach( ( g ) => {
	const a2 = g.id ? iso.numericToAlpha2( g.id ) || '' : '';
	g.properties = { a2, c: a2 && info[ a2 ] ? info[ a2 ].continent : '' };
} );

// Paths with one decimal place, skipping points under a pixel apart, and no specks.
function svgPath( path, feature ) {
	let d = '', ring = [];
	const r = ( v ) => Math.round( v * 10 ) / 10;
	const flush = () => {
		if ( ring.length > 3 ) {
			let a = 0;
			for ( let i = 0; i < ring.length; i++ ) {
				const p = ring[ i ], q = ring[ ( i + 1 ) % ring.length ];
				a += p[ 0 ] * q[ 1 ] - q[ 0 ] * p[ 1 ];
			}
			if ( Math.abs( a ) > 1.2 ) {
				d += 'M' + ring.map( ( p ) => r( p[ 0 ] ) + ' ' + r( p[ 1 ] ) ).join( 'L' ) + 'Z';
			}
		}
		ring = [];
	};
	const ctx = {
		moveTo( x, y ) {
			flush();
			ring.push( [ x, y ] );
		},
		lineTo( x, y ) {
			const p = ring[ ring.length - 1 ];
			if ( ! p || Math.hypot( x - p[ 0 ], y - p[ 1 ] ) >= 1 ) {
				ring.push( [ x, y ] );
			}
		},
		closePath() {
			flush();
		},
		arc() {},
	};
	path.context( ctx )( feature );
	flush();
	return d.replace( /L/g, ' ' ).replace( /M/g, 'M' );
}

const out = {};
for ( const id of Object.keys( CONTINENTS ) ) {
	const C = CONTINENTS[ id ];
	const proj = d3.geoOrthographic().scale( 22 ).translate( [ 24, 24 ] ).rotate( C.rotate ).clipAngle( 90 ).precision( 0.6 );
	const path = d3.geoPath( proj );
	const isIn = ( g ) => C.codes && ( C.codes.includes( g.properties.c ) || ( C.extra || [] ).includes( g.properties.a2 ) );
	const rest = topo.merge( w, geoms.filter( ( g ) => ! isIn( g ) ) );
	const mine = C.codes ? topo.merge( w, geoms.filter( isIn ) ) : null;
	out[ id ] = { l: svgPath( path, rest ), h: mine ? svgPath( path, mine ) : '' };
}

const block = '\t// GOBOTDP-ICONS (made by tools/build-ap-icons.js)\n\tvar ICONS = ' + JSON.stringify( out ) + ';\n\t// /GOBOTDP-ICONS';
const src = fs.readFileSync( FILE, 'utf8' );
const next = src.replace( /\t\/\/ GOBOTDP-ICONS[\s\S]*?\/\/ \/GOBOTDP-ICONS/, block );
if ( next === src && ! src.includes( block ) ) {
	throw new Error( 'No GOBOTDP-ICONS block in ' + FILE );
}
fs.writeFileSync( FILE, next );
console.log( 'icons', Object.keys( out ).length, block.length, 'bytes' );
