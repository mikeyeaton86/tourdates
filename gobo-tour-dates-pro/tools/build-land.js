/**
 * Builds the outlines for the Solid and Realistic map styles (assets/data/land.json).
 * Run from a folder with d3-geo, topojson-client, world-atlas, countries-list and
 * i18n-iso-countries installed: node build-land.js <output file>
 *
 * The file holds:
 * - topo: the Natural Earth 1:50m countries as TopoJSON, each country's id its ISO alpha-2 code
 *   and properties.c its continent code;
 * - cont: each continent's land as a GeoJSON MultiPolygon, cut to the same box the dot maps use.
 */
const fs = require( 'fs' );
const d3 = require( 'd3-geo' );
const topo = require( 'topojson-client' );
const iso = require( 'i18n-iso-countries' );
const { countries: info } = require( 'countries-list' );

const OUT = process.argv[ 2 ] || 'land.json';
// Keep in step with build-regions.js.
const CONTINENTS = {
	africa: { codes: [ 'AF' ], box: [ -26, -36, 60, 38 ] },
	asia: { codes: [ 'AS' ], extra: [ 'RU' ], box: [ 25, -11, 190, 82 ] },
	europe: { codes: [ 'EU' ], box: [ -25, 34, 60, 72 ] },
	'north-america': { codes: [ 'NA' ], box: [ -170, 5, -10, 84 ] },
	'south-america': { codes: [ 'SA' ], box: [ -93, -56, -33, 13 ] },
	oceania: { codes: [ 'OC' ], box: [ 110, -50, 190, 0 ] },
};

const w = JSON.parse( fs.readFileSync( require.resolve( 'world-atlas/countries-50m.json' ) ) );
w.objects.countries.geometries.forEach( ( g ) => {
	const a2 = g.id ? iso.numericToAlpha2( g.id ) || '' : '';
	g.id = a2;
	g.properties = { c: a2 && info[ a2 ] ? info[ a2 ].continent : '' };
} );
delete w.objects.land;

const r2 = ( v ) => Math.round( v * 50 ) / 50;
const cont = {};
for ( const id of Object.keys( CONTINENTS ) ) {
	const C = CONTINENTS[ id ];
	const geoms = w.objects.countries.geometries.filter( ( g ) => C.codes.includes( g.properties.c ) || ( C.extra || [] ).includes( g.id ) );
	const land = topo.merge( w, geoms );
	// Cut to the box on a flat map turned to the box's middle, so boxes past 180 degrees work too.
	const b = C.box, mid = ( b[ 0 ] + b[ 2 ] ) / 2;
	const pr = d3.geoEquirectangular().scale( 180 / Math.PI ).translate( [ 0, 0 ] ).rotate( [ -mid, 0 ] ).precision( 0 )
		.clipExtent( [ [ b[ 0 ] - mid, -b[ 3 ] ], [ b[ 2 ] - mid, -b[ 1 ] ] ] );
	const rings = [];
	let cur = null;
	d3.geoPath( pr, {
		moveTo( x, y ) {
			cur = [ [ r2( x + mid ), r2( -y ) ] ];
			rings.push( cur );
		},
		lineTo( x, y ) {
			const p = [ r2( x + mid ), r2( -y ) ], l = cur[ cur.length - 1 ];
			if ( p[ 0 ] !== l[ 0 ] || p[ 1 ] !== l[ 1 ] ) {
				cur.push( p );
			}
		},
		closePath() {
			cur.push( cur[ 0 ] );
		},
		arc() {},
	} )( land );
	// Rings come out in the flat map's winding; put each hole with the outer ring around it.
	const area = ( r ) => r.reduce( ( s, p, i ) => {
		const q = r[ ( i + 1 ) % r.length ];
		return s + ( p[ 0 ] * q[ 1 ] - q[ 0 ] * p[ 1 ] );
	}, 0 );
	const kept = rings.filter( ( r ) => r.length > 3 );
	const outer = kept.filter( ( r ) => area( r ) < 0 ), holes = kept.filter( ( r ) => area( r ) >= 0 );
	const polys = outer.map( ( r ) => [ r ] );
	holes.forEach( ( h ) => {
		const p = polys.find( ( q ) => d3.geoContains( { type: 'Polygon', coordinates: [ q[ 0 ] ] }, h[ 0 ] ) );
		if ( p ) {
			p.push( h );
		}
	} );
	// GeoJSON on a sphere wants outer rings clockwise as seen on the map, which is what d3 drew.
	cont[ id ] = polys;
	process.stdout.write( id + ':' + polys.length + ' ' );
}
fs.writeFileSync( OUT, JSON.stringify( { topo: w, cont } ) );
process.stdout.write( '\n' + fs.statSync( OUT ).size + ' bytes\n' );
