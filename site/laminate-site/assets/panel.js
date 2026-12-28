/*
 * Laminate Site: the live demo's style panel.
 * Restyles the real plugin by changing its CSS variables and style classes in this
 * browser only. Nothing is sent to the site; the look is kept in localStorage so it
 * follows the visitor from page to page.
 */
(function () {
	'use strict';
	var P = window.laminatePanel;
	if (!P || !P.presets || !Object.keys(P.presets).length) {
		return;
	}
	var KEY = 'laminate-demo-look';
	var WEIGHTS = { 'Anton': '400', 'Bebas Neue': '400', 'Space Mono': '400;700', 'IBM Plex Mono': '400;500;700', 'Bodoni Moda': '400..900', 'Playfair Display': '400..900' };
	var SELF = { 'Inter Tight': 1, 'Inter': 1 };
	var COLOURS = [
		['bg', 'Background'], ['surface', 'Cards'], ['text', 'Text'], ['muted', 'Quiet text'], ['line', 'Lines'],
		['accent', 'Accent'], ['accent2', 'Accent 2'], ['btn_bg', 'Button'], ['btn_text', 'Button text'],
		['grad1', 'Gradient 1'], ['grad2', 'Gradient 2'], ['grad3', 'Gradient 3'], ['grad4', 'Gradient 4'],
		['st_on', 'On sale'], ['st_pre', 'Pre-sale'], ['st_soon', 'Coming soon'], ['st_near', 'Nearly sold out'], ['st_stamp', 'Sold out stamp'], ['fest', 'Festival']
	];
	var CHOICES = {
		btn_shape: [['pill', 'Pill'], ['rounded', 'Rounded'], ['square', 'Square']],
		btn_fill: [['solid', 'Solid'], ['gradient', 'Gradient']],
		btn_line: [['gradient', 'Gradient'], ['solid', 'Solid'], ['filled', 'Filled']],
		btn_size: [['s', 'S'], ['m', 'M'], ['l', 'L']],
		btn_case: [['none', 'Aa'], ['upper', 'AA']],
		badge_fill: [['outline', 'Outline'], ['filled', 'Filled']],
		radius: [['round', 'Round'], ['soft', 'Soft'], ['sharp', 'Sharp']],
		head_case: [['none', 'Sentence'], ['upper', 'Capitals']],
		tracking: [['tight', 'Tight'], ['normal', 'Normal'], ['wide', 'Wide']],
		map_grid: [['0', 'Off'], ['1', 'On']]
	};
	var MAPS = {
		btn_shape: { pill: '999px', rounded: '12px', square: '0px' },
		btn_size: { s: '38px', m: '44px', l: '52px' },
		radius: { round: '20px', soft: '10px', sharp: '0px' },
		tracking: { tight: '-.035em', normal: '0', wide: '.04em' }
	};
	var DEF = { btn_shape: 'pill', btn_fill: 'solid', btn_line: 'gradient', btn_size: 'm', btn_case: 'none', badge_fill: 'outline', radius: 'round', head_case: 'none', tracking: 'tight', head_weight: 700, size_date: 34, size_venue: 22, grad_angle: 120, grad_count: 4, font_head: '', font_body: '', font_btn: '', map_style: '', map_grid: '' };
	// Pro tour map terrain styles (LAMTDP_Map::terrains()). Empty = the site's own Tour map setting.
	// Map colours: key => [label, design colour it follows until changed].
	var MAPCOL = [['land', 'Land', 'muted'], ['lit', 'Lit land', 'accent'], ['globe', 'Globe', 'bg'], ['glow', 'City glow', 'accent'], ['label', 'City names', 'text']];
	var TERRAINS = [['dots', 'Dots'], ['round', 'Round dots'], ['lines', 'Scan lines'], ['cross', 'Crosses'], ['solid', 'Solid land'], ['real', 'Realistic']];

	function blank(preset) {
		var s = { preset: preset, colors: {}, mapc: {} };
		Object.keys(DEF).forEach(function (k) { s[k] = DEF[k]; });
		return s;
	}
	var look;
	try { look = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { look = null; }
	var q = new URLSearchParams(location.search).get('look');
	if (q && P.presets[q]) {
		look = blank(q);
	}
	if (!look || !P.presets[look.preset]) {
		look = blank(P.presets[P.start] ? P.start : Object.keys(P.presets)[0]);
	}
	// A preset picked on the home page is saved without the other choices.
	look = Object.assign(blank(look.preset), look);

	function pal() {
		var base = P.presets[look.preset].pal, out = {};
		Object.keys(base).forEach(function (k) { out[k] = look.colors[k] || base[k]; });
		return out;
	}
	function grad(p) {
		var n = Math.max(2, Math.min(4, +look.grad_count || 4)), stops = [];
		for (var i = 1; i <= n; i++) {
			stops.push(p['grad' + (n === 2 && i === 2 ? 4 : i)] + ' ' + Math.round((i - 1) / (n - 1) * 100) + '%');
		}
		return 'linear-gradient(' + (+look.grad_angle % 361) + 'deg,' + stops.join(',') + ')';
	}
	var loaded = {};
	function loadFont(f) {
		if (!f || SELF[f] || loaded[f]) {
			return;
		}
		loaded[f] = 1;
		var l = document.createElement('link');
		l.rel = 'stylesheet';
		if (document.querySelector('link[data-gs-font="' + f + '"]')) {
			return;
		}
		l.setAttribute('data-gs-font', f);
		l.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(f).replace(/%20/g, '+') + ':wght@' + (WEIGHTS[f] || '400..900') + '&display=swap';
		document.head.appendChild(l);
	}

	// The head script (demo-panel.php) may already have painted the saved look before this file loaded.
	var styleEl = document.getElementById('gs-look');
	if (!styleEl) {
		styleEl = document.createElement('style');
		styleEl.id = 'gs-look';
		document.head.appendChild(styleEl);
	}

	function classes(el) {
		['line', 'fill', 'badge'].forEach(function (t) {
			Array.prototype.slice.call(el.classList).forEach(function (c) {
				if (c.indexOf('lamtd--' + t + '-') === 0) {
					el.classList.remove(c);
				}
			});
		});
		el.classList.add('lamtd--line-' + look.btn_line, 'lamtd--fill-' + look.btn_fill, 'lamtd--badge-' + look.badge_fill);
	}

	function apply(save) {
		var p = pal(), v = '';
		Object.keys(p).forEach(function (k) { v += '--lamtd-' + k.replace(/_/g, '-') + ':' + p[k] + ';'; });
		v += '--lamtd-grad:' + grad(p) + ';';
		var mc = look.mapc || {};
		MAPCOL.forEach(function (c) { if (mc[c[0]]) { v += '--lamtdp-' + c[0] + ':' + mc[c[0]] + ';'; } });
		v += '--lamtd-btn-radius:' + MAPS.btn_shape[look.btn_shape] + ';';
		v += '--lamtd-btn-h:' + MAPS.btn_size[look.btn_size] + ';';
		v += '--lamtd-btn-case:' + (look.btn_case === 'upper' ? 'uppercase' : 'none') + ';';
		v += '--lamtd-radius:' + MAPS.radius[look.radius] + ';';
		v += '--lamtd-head-case:' + (look.head_case === 'upper' ? 'uppercase' : 'none') + ';';
		v += '--lamtd-head-weight:' + (+look.head_weight) + ';';
		v += '--lamtd-tracking:' + MAPS.tracking[look.tracking] + ';';
		v += '--lamtd-size-date:' + (+look.size_date) + 'px;--lamtd-size-venue:' + (+look.size_venue) + 'px;';
		['head', 'body', 'btn'].forEach(function (k) {
			var f = look['font_' + k];
			if (f) {
				loadFont(f);
				v += '--lamtd-font-' + k + ":'" + f + "',sans-serif;";
			}
		});
		styleEl.textContent = 'html body .lamtd,html body .lamtd[class]{' + v + '}' +
			'body.gs-dark{--gs-demo-bg:' + p.bg + ';--gs-demo-text:' + p.text + ';--gs-demo-muted:' + p.muted + ';--gs-demo-line:' + p.line + ';--gs-demo-grad:' + grad(p) + '}';
		document.querySelectorAll('.lamtd').forEach(classes);
		if (save) {
			try {
				localStorage.setItem(KEY, JSON.stringify(look));
				// Ready-made CSS for the next page, so it paints in the visitor's colours straight away.
				var fonts = {};
				['head', 'body', 'btn'].forEach(function (k) { var f = look['font_' + k]; if (f && !SELF[f]) { fonts[f] = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(f).replace(/%20/g, '+') + ':wght@' + (WEIGHTS[f] || '400..900') + '&display=swap'; } });
				localStorage.setItem(KEY + '-css', JSON.stringify({ css: styleEl.textContent, cls: ['lamtd--line-' + look.btn_line, 'lamtd--fill-' + look.btn_fill, 'lamtd--badge-' + look.badge_fill], fonts: fonts, map: { style: look.map_style, grid: look.map_grid } }));
			} catch (e) { /* private mode */ }
		}
		mapLook();
		sync();
	}

	// Dynamic Pro views (tabs, sheets) add new .lamtd blocks: give them the look too.
	new MutationObserver(function (ms) {
		ms.forEach(function (m) {
			m.addedNodes.forEach(function (n) {
				if (n.nodeType === 1) {
					if (n.classList.contains('lamtd')) { classes(n); }
					n.querySelectorAll && n.querySelectorAll('.lamtd').forEach(classes);
				}
			});
		});
	}).observe(document.body, { childList: true, subtree: true });

	/* ---------- Tour map (Pro) ---------- */
	function mapBase(m) {
		try { return JSON.parse(m.getAttribute('data-gs-base') || m.getAttribute('data-look') || '{}') || {}; } catch (e) { return {}; }
	}
	function mapWant(m) {
		var b = mapBase(m);
		return { style: look.map_style || b.style || 'dots', grid: look.map_grid === '' ? (+b.grid ? 1 : 0) : +look.map_grid };
	}
	function mapLook() {
		document.querySelectorAll('[data-lamtdp-map]').forEach(function (m) {
			if (!m.hasAttribute('data-gs-base')) { m.setAttribute('data-gs-base', m.getAttribute('data-look') || '{}'); }
			var o = mapWant(m), sig = o.style + o.grid;
			if (m._gsSig === sig) { return; }
			if (typeof m.lamtdpLook === 'function') {
				m._gsSig = sig;
				m.lamtdpLook(o);
			} else {
				// Not started yet: it reads data-look when it starts.
				var cur = mapBase(m);
				cur.style = o.style; cur.grid = o.grid;
				m.setAttribute('data-look', JSON.stringify(cur));
			}
		});
	}
	window.addEventListener('load', function () { mapLook(); setTimeout(mapLook, 1500); });

	/* ---------- Panel UI ---------- */
	function h(tag, attrs, kids) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'text') { el.textContent = attrs[k]; } else { el.setAttribute(k, attrs[k]); }
		});
		(kids || []).forEach(function (c) { if (c) { el.appendChild(c); } });
		return el;
	}
	var panel = h('aside', { 'class': 'gs-panel', id: 'gs-panel', 'aria-label': 'Style panel', hidden: '' });
	var toggle = h('button', { 'class': 'gs-panel-toggle', 'aria-controls': 'gs-panel', 'aria-expanded': 'false' }, [h('span', { 'class': 'gs-panel-toggle__dot' }), h('span', { text: 'Customize' })]);
	var body = h('div', { 'class': 'gs-panel__body' });
	panel.appendChild(h('header', { 'class': 'gs-panel__head' }, [
		h('div', {}, [h('p', { 'class': 'gs-label', text: 'Live style panel' }), h('p', { 'class': 'gs-panel__note', text: 'The same settings artists get in Laminate. Only you see your changes.' })]),
		h('button', { 'class': 'gs-panel__x', 'aria-label': 'Close', text: '×' })
	]));
	panel.appendChild(body);

	function group(title, kids) {
		var d = h('details', { 'class': 'gs-pg' });
		d.appendChild(h('summary', { text: title }));
		kids.forEach(function (k) { d.appendChild(k); });
		return d;
	}

	var presetRow = h('div', { 'class': 'gs-presets', role: 'radiogroup', 'aria-label': 'Presets' });
	Object.keys(P.presets).forEach(function (k) {
		var pr = P.presets[k];
		var b = h('button', { type: 'button', role: 'radio', 'data-preset': k, style: 'background:' + pr.pal.bg + ';color:' + pr.pal.text + ';--g:' + pr.grad }, [h('b', { text: 'Aa' }), h('span', { text: pr.label })]);
		b.addEventListener('click', function () {
			var keep = look;
			look = blank(k);
			['font_head', 'font_body', 'font_btn', 'map_style', 'map_grid'].forEach(function (f) { look[f] = keep[f] === undefined ? '' : keep[f]; });
			apply(true);
		});
		presetRow.appendChild(b);
	});

	var colourInputs = {};
	var colourGrid = h('div', { 'class': 'gs-colours' });
	COLOURS.forEach(function (c) {
		var inp = h('input', { type: 'color', 'aria-label': c[1] });
		inp.addEventListener('input', function () { look.colors[c[0]] = inp.value; apply(true); });
		colourInputs[c[0]] = inp;
		colourGrid.appendChild(h('label', {}, [inp, h('span', { text: c[1] })]));
	});

	var ranges = {};
	function range(key, label, min, max, unit) {
		var inp = h('input', { type: 'range', min: min, max: max, step: 1 });
		var out = h('output', {});
		inp.addEventListener('input', function () { look[key] = +inp.value; apply(true); });
		ranges[key] = [inp, out, unit];
		return h('label', { 'class': 'gs-range' }, [h('span', { text: label }), inp, out]);
	}

	var segs = {};
	function seg(key, label) {
		var wrap = h('div', { 'class': 'gs-seg', role: 'radiogroup', 'aria-label': label });
		CHOICES[key].forEach(function (o) {
			var b = h('button', { type: 'button', role: 'radio', 'data-v': o[0], text: o[1] });
			b.addEventListener('click', function () { look[key] = o[0]; apply(true); });
			wrap.appendChild(b);
		});
		segs[key] = wrap;
		return h('div', { 'class': 'gs-field' }, [h('span', { 'class': 'gs-field__l', text: label }), wrap]);
	}

	var selects = {};
	function fontSel(key, label) {
		var s = h('select', { 'aria-label': label });
		s.appendChild(h('option', { value: '', text: 'Preset font' }));
		P.fonts.forEach(function (f) { s.appendChild(h('option', { value: f, text: f })); });
		s.addEventListener('change', function () { look[key] = s.value; apply(true); });
		selects[key] = s;
		return h('label', { 'class': 'gs-field' }, [h('span', { 'class': 'gs-field__l', text: label }), s]);
	}

	var reset = h('button', { type: 'button', 'class': 'gs-btn gs-btn--line gs-btn--sm', text: 'Reset to Stadium Pop' });
	reset.addEventListener('click', function () { look = blank(P.presets.stadium ? 'stadium' : Object.keys(P.presets)[0]); apply(true); });

	body.appendChild(h('section', { 'class': 'gs-pg gs-pg--open' }, [h('p', { 'class': 'gs-field__l', text: 'Presets' }), presetRow]));
	var g1 = group('Colours', [colourGrid, range('grad_angle', 'Gradient angle', 0, 360, '°'), range('grad_count', 'Gradient colours', 2, 4, '')]);
	g1.open = true;
	body.appendChild(g1);
	body.appendChild(group('Fonts', [fontSel('font_head', 'Headlines'), fontSel('font_body', 'Body'), fontSel('font_btn', 'Buttons'), seg('head_case', 'Headline case'), range('head_weight', 'Headline weight', 400, 900, ''), seg('tracking', 'Letter spacing'), range('size_date', 'Date size', 22, 56, 'px'), range('size_venue', 'Venue size', 15, 34, 'px')]));
	body.appendChild(group('Buttons and badges', [seg('btn_shape', 'Button shape'), seg('btn_fill', 'Tickets button'), seg('btn_line', 'Other buttons'), seg('btn_size', 'Button size'), seg('btn_case', 'Button text'), seg('badge_fill', 'Badges'), seg('radius', 'Card corners')]));
	var mapSel = h('select', { 'aria-label': 'Map style' });
	TERRAINS.forEach(function (t) { mapSel.appendChild(h('option', { value: t[0], text: t[1] })); });
	mapSel.addEventListener('change', function () { look.map_style = mapSel.value; apply(true); });
	var mapInputs = {};
	var mapGrid = h('div', { 'class': 'gs-colours' });
	MAPCOL.forEach(function (c) {
		var inp = h('input', { type: 'color', 'aria-label': c[1] });
		inp.addEventListener('input', function () { look.mapc = look.mapc || {}; look.mapc[c[0]] = inp.value; apply(true); });
		mapInputs[c[0]] = inp;
		mapGrid.appendChild(h('label', {}, [inp, h('span', { text: c[1] })]));
	});
	var mapReset = h('button', { type: 'button', 'class': 'gs-btn gs-btn--line gs-btn--sm', text: 'Match my colours' });
	mapReset.addEventListener('click', function () { look.mapc = {}; apply(true); });
	var gMap = group('Tour map', [h('label', { 'class': 'gs-field' }, [h('span', { 'class': 'gs-field__l', text: 'Map style' }), mapSel]), seg('map_grid', 'Grid lines'), h('p', { 'class': 'gs-field__l', text: 'Map colours' }), mapGrid, mapReset, h('p', { 'class': 'gs-panel__note', text: 'The globe on the Tour dates page. Pro.' })]);
	gMap.classList.add('gs-pg--map');
	body.appendChild(gMap);
	body.appendChild(h('p', { 'class': 'gs-panel__foot' }, [reset]));

	function sync() {
		var p = pal();
		Object.keys(colourInputs).forEach(function (k) { if (p[k]) { colourInputs[k].value = p[k].slice(0, 7); } });
		Object.keys(ranges).forEach(function (k) { ranges[k][0].value = look[k]; ranges[k][1].textContent = look[k] + ranges[k][2]; });
		Object.keys(segs).forEach(function (k) {
			segs[k].querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-v') === String(look[k]) ? 'true' : 'false'); });
		});
		Object.keys(selects).forEach(function (k) { selects[k].value = look[k] || ''; });
		var m0 = document.querySelector('[data-lamtdp-map]'), eff = m0 ? mapWant(m0) : { style: look.map_style || 'dots', grid: +look.map_grid || 0 };
		mapSel.value = eff.style;
		MAPCOL.forEach(function (c) { var v = (look.mapc || {})[c[0]] || p[c[2]]; if (v) { mapInputs[c[0]].value = v.slice(0, 7); } });
		segs.map_grid.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-v') === String(eff.grid) ? 'true' : 'false'); });
		presetRow.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-preset') === look.preset ? 'true' : 'false'); });
	}

	function setOpen(open) {
		panel.hidden = !open;
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		document.body.classList.toggle('gs-panel-open', open);
	}
	toggle.addEventListener('click', function () { setOpen(panel.hidden); });
	panel.querySelector('.gs-panel__x').addEventListener('click', function () { setOpen(false); });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { setOpen(false); toggle.focus(); } });

	document.body.appendChild(panel);
	document.body.appendChild(toggle);
	apply(false);
	if (q || new URLSearchParams(location.search).has('customize')) {
		setOpen(true);
	}
})();
