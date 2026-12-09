// Builds assets/data/world-dots.json: evenly spaced dots on land for the 3D globe.
// Run from a folder with world-atlas, topojson-client and d3-geo installed:
//   node build-dots.js > world-dots.json
const topo = require('topojson-client');
const { geoContains } = require('d3-geo');
const t = require('world-atlas/land-110m.json');
const land = topo.feature(t, t.objects.land);
const STEP = +(process.argv[2] || 0.9);
const out = [];
for (let lat = -56; lat <= 80; lat += STEP) {
	const n = Math.max(1, Math.round(360 * Math.cos(lat * Math.PI / 180) / STEP));
	const off = (Math.round(lat / STEP) % 2) * 0.5; // stagger rows for a softer grid
	for (let i = 0; i < n; i++) {
		const lng = -180 + (i + off) * 360 / n;
		if (geoContains(land, [lng, lat])) out.push(Math.round(lat * 10), Math.round(lng * 10));
	}
}
process.stdout.write(JSON.stringify({ step: STEP, d: out }));
