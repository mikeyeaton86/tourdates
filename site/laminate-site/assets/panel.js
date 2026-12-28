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
	var DATES = P.dates && window.laminateDates; // Not there with a plugin from before date formats.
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
		map_grid: [['0', 'Off'], ['1', 'On']],
		date_layout: [['auto', 'Auto'], ['stack', 'Month first'], ['stack_dm', 'Day first'], ['line', 'Above venue'], ['col', 'Own column']],
		date_sep: [['dot', '29.09'], ['slash', '29/09'], ['dash', '29-09'], ['space', '29 09']],
		date_dow: [['auto', 'Auto'], ['short', 'Tue'], ['full', 'Tuesday'], ['off', 'Off']],
		date_year: [['auto', 'Auto'], ['on', 'On'], ['off', 'Off']],
		date_case: [['none', 'Aa'], ['upper', 'AA'], ['lower', 'aa']]
	};
	var MAPS = {
		btn_shape: { pill: '999px', rounded: '12px', square: '0px' },
		btn_size: { s: '38px', m: '44px', l: '52px' },
		radius: { round: '20px', soft: '10px', sharp: '0px' },
		tracking: { tight: '-.035em', normal: '0', wide: '.04em' }
	};
	var DEF = { btn_shape: 'pill', btn_fill: 'solid', btn_line: 'gradient', btn_size: 'm', btn_case: 'none', badge_fill: 'outline', radius: 'round', head_case: 'none', tracking: 'tight', head_weight: 700, size_date: 34, size_venue: 22, grad_angle: 120, grad_count: 4, font_head: '', font_body: '', font_btn: '', map_style: '', map_grid: '' };
	var DATE_KEYS = DATES ? Object.keys(P.dates) : [];
	DATE_KEYS.forEach(function (k) { DEF[k] = P.dates[k]; });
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

	// `l` is a look: the visitor's own, unless another is given.
	function pal(l) {
		l = l || look;
		var base = P.presets[l.preset].pal, out = {};
		Object.keys(base).forEach(function (k) { out[k] = l.colors[k] || base[k]; });
		return out;
	}
	function grad(p, l) {
		var n = Math.max(2, Math.min(4, +l.grad_count || 4)), stops = [];
		for (var i = 1; i <= n; i++) {
			stops.push(p['grad' + (n === 2 && i === 2 ? 4 : i)] + ' ' + Math.round((i - 1) / (n - 1) * 100) + '%');
		}
		return 'linear-gradient(' + (+l.grad_angle % 361) + 'deg,' + stops.join(',') + ')';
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

	function classes(el, l) {
		l = l && l.preset ? l : look; // Also called by forEach, which passes a number.
		['line', 'fill', 'badge'].forEach(function (t) {
			Array.prototype.slice.call(el.classList).forEach(function (c) {
				if (c.indexOf('lamtd--' + t + '-') === 0) {
					el.classList.remove(c);
				}
			});
		});
		el.classList.add('lamtd--line-' + l.btn_line, 'lamtd--fill-' + l.btn_fill, 'lamtd--badge-' + l.badge_fill);
	}

	/* ---------- Dates ---------- */
	function datesChanged() {
		return DATE_KEYS.some(function (k) { return k.indexOf('date_') === 0 && look[k] !== DEF[k]; });
	}
	var written = DEF, dateSig = null; // The style the show page's dates are written in now.
	function dates(root) {
		var sig = DATE_KEYS.map(function (k) { return look[k]; }).join('|');
		if (!DATES || (!root && sig === dateSig)) {
			return;
		}
		// As the site wrote them: nothing to do until the visitor changes something.
		if (dateSig !== null || datesChanged()) {
			(root || document).querySelectorAll('.lamtd-row').forEach(function (r) { DATES.row(r, look); });
			if (!root) {
				DATES.show(P.show, look, written);
				written = Object.assign({}, look);
			}
		}
		if (!root) { dateSig = sig; }
	}

	function cssFor(l) {
		var p = pal(l), v = '';
		Object.keys(p).forEach(function (k) { v += '--lamtd-' + k.replace(/_/g, '-') + ':' + p[k] + ';'; });
		v += '--lamtd-grad:' + grad(p, l) + ';';
		var mc = l.mapc || {};
		MAPCOL.forEach(function (c) { if (mc[c[0]]) { v += '--lamtdp-' + c[0] + ':' + mc[c[0]] + ';'; } });
		v += '--lamtd-btn-radius:' + MAPS.btn_shape[l.btn_shape] + ';';
		v += '--lamtd-btn-h:' + MAPS.btn_size[l.btn_size] + ';';
		v += '--lamtd-btn-case:' + (l.btn_case === 'upper' ? 'uppercase' : 'none') + ';';
		v += '--lamtd-radius:' + MAPS.radius[l.radius] + ';';
		v += '--lamtd-head-case:' + (l.head_case === 'upper' ? 'uppercase' : 'none') + ';';
		v += '--lamtd-head-weight:' + (+l.head_weight) + ';';
		v += '--lamtd-tracking:' + MAPS.tracking[l.tracking] + ';';
		v += '--lamtd-size-date:' + (+l.size_date) + 'px;--lamtd-size-venue:' + (+l.size_venue) + 'px;';
		if (DATES) { v += DATES.vars(l); }
		['head', 'body', 'btn'].forEach(function (k) {
			var f = l['font_' + k];
			if (f) {
				v += '--lamtd-font-' + k + ":'" + f + "',sans-serif;";
			}
		});
		return 'html body .lamtd,html body .lamtd[class]{' + v + '}' +
			'body.gs-dark{--gs-demo-bg:' + p.bg + ';--gs-demo-text:' + p.text + ';--gs-demo-muted:' + p.muted + ';--gs-demo-line:' + p.line + ';--gs-demo-grad:' + grad(p, l) + '}';
	}

	function apply(save) {
		['font_head', 'font_body', 'font_btn'].forEach(function (k) { loadFont(look[k]); });
		styleEl.textContent = cssFor(look);
		document.querySelectorAll('.lamtd').forEach(classes);
		if (save) {
			try {
				localStorage.setItem(KEY, JSON.stringify(look));
				// Ready-made CSS for the next page, so it paints in the visitor's colours straight away.
				var fonts = {};
				['head', 'body', 'btn'].forEach(function (k) { var f = look['font_' + k]; if (f && !SELF[f]) { fonts[f] = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(f).replace(/%20/g, '+') + ':wght@' + (WEIGHTS[f] || '400..900') + '&display=swap'; } });
				localStorage.setItem(KEY + '-css', JSON.stringify({ css: styleEl.textContent, cls: ['lamtd--line-' + look.btn_line, 'lamtd--fill-' + look.btn_fill, 'lamtd--badge-' + look.badge_fill], fonts: fonts, dates: datesChanged(), map: { style: look.map_style, grid: look.map_grid } }));
			} catch (e) { /* private mode */ }
		}
		dates();
		document.documentElement.classList.remove('gs-dates-wait');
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
					if (n.classList.contains('lamtd-row') || (n.querySelector && n.querySelector('.lamtd-row'))) { dates(n.parentNode || n); }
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
	// The dates on the map's labels and in its "Next show" line (Pro 0.1.21 and later).
	function mapDates() {
		if (!DATES || !datesChanged()) {
			if (!mapDates.on) { return; }
		}
		mapDates.on = true;
		document.querySelectorAll('[data-lamtdp-map]').forEach(function (m) {
			if (typeof m.lamtdpDates === 'function') { m.lamtdpDates(function (ymd) { return DATES.short(ymd, look); }); }
		});
	}
	function mapLook() {
		mapDates();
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
	var grip = h('button', { type: 'button', 'class': 'gs-panel__grip', title: 'Drag to move' });
	var mini = h('button', { type: 'button', 'class': 'gs-panel__mini', 'aria-controls': 'gs-panel-body' });
	var head = h('header', { 'class': 'gs-panel__head' }, [
		grip,
		h('p', { 'class': 'gs-label', text: 'Live style panel' }),
		mini,
		h('button', { type: 'button', 'class': 'gs-panel__x', 'aria-label': 'Close', text: '×' })
	]);
	body.id = 'gs-panel-body';
	panel.appendChild(head);
	panel.appendChild(body);
	body.appendChild(h('p', { 'class': 'gs-panel__note gs-panel__intro', text: 'The same settings artists get in Laminate. Only you see your changes.' }));

	function group(title, shows, kids) {
		// `shows`: the setting whose part of the page comes into view when this section is opened.
		var d = h('details', { 'class': 'gs-pg', 'data-shows': shows });
		d.appendChild(h('summary', { text: title }));
		kids.forEach(function (k) { if (k) { d.appendChild(k); } });
		return d;
	}

	var presetRow = h('div', { 'class': 'gs-presets', role: 'radiogroup', 'aria-label': 'Presets' });
	Object.keys(P.presets).forEach(function (k) {
		var pr = P.presets[k];
		var b = h('button', { type: 'button', role: 'radio', 'data-preset': k, style: 'background:' + pr.pal.bg + ';color:' + pr.pal.text + ';--g:' + pr.grad }, [h('b', { text: 'Aa' }), h('span', { text: pr.label })]);
		b.addEventListener('click', function () {
			var keep = look;
			look = blank(k);
			['font_head', 'font_body', 'font_btn', 'map_style', 'map_grid'].concat(DATE_KEYS).forEach(function (f) { look[f] = keep[f] === undefined ? '' : keep[f]; });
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
		colourGrid.appendChild(h('label', { 'data-key': c[0] }, [inp, h('span', { text: c[1] })]));
	});

	var ranges = {};
	function range(key, label, min, max, unit) {
		var inp = h('input', { type: 'range', min: min, max: max, step: 1 });
		var out = h('output', {});
		inp.addEventListener('input', function () { look[key] = +inp.value; apply(true); });
		ranges[key] = [inp, out, unit];
		return h('label', { 'class': 'gs-range', 'data-key': key }, [h('span', { text: label }), inp, out]);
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
		return h('div', { 'class': 'gs-field', 'data-key': key }, [h('span', { 'class': 'gs-field__l', text: label }), wrap]);
	}

	var selects = {};
	function fontSel(key, label) {
		var s = h('select', { 'aria-label': label });
		s.appendChild(h('option', { value: '', text: 'Preset font' }));
		P.fonts.forEach(function (f) { s.appendChild(h('option', { value: f, text: f })); });
		s.addEventListener('change', function () { look[key] = s.value; apply(true); });
		selects[key] = s;
		return h('label', { 'class': 'gs-field', 'data-key': key }, [h('span', { 'class': 'gs-field__l', text: label }), s]);
	}

	var reset = h('button', { type: 'button', 'class': 'gs-btn gs-btn--line gs-btn--sm', text: 'Reset to Stadium Pop' });
	reset.addEventListener('click', function () { look = blank(P.presets.stadium ? 'stadium' : Object.keys(P.presets)[0]); apply(true); });

	body.appendChild(h('section', { 'class': 'gs-pg gs-pg--open' }, [h('p', { 'class': 'gs-field__l', text: 'Presets' }), presetRow]));
	var g1 = group('Colours', '', [colourGrid, range('grad_angle', 'Gradient angle', 0, 360, '°'), range('grad_count', 'Gradient colours', 2, 4, '')]);
	g1.open = true;
	body.appendChild(g1);
	var dateFmt = h('select', { 'aria-label': 'Date format' }), gDates = null;
	if (DATES) {
		DATES.formats.concat(DEF.date_fmt === 'custom' ? ['custom'] : []).forEach(function (k) { dateFmt.appendChild(h('option', { value: k })); });
		dateFmt.addEventListener('change', function () { look.date_fmt = dateFmt.value; apply(true); });
		var layoutSeg = seg('date_layout', 'Layout in the tour list');
		layoutSeg.classList.add('gs-field--wrap');
		gDates = group('Dates', 'date_fmt', [
			h('label', { 'class': 'gs-field', 'data-key': 'date_fmt' }, [h('span', { 'class': 'gs-field__l', text: 'Date format' }), dateFmt]),
			seg('date_sep', 'Between the numbers'), layoutSeg,
			range('size_date', 'Date size', 20, 72, 'px'), range('size_dtext', 'Date size', 11, 48, 'px'),
			seg('date_dow', 'Weekday'), seg('date_year', 'Year in the tour list'), seg('date_case', 'Date letters'),
			h('p', { 'class': 'gs-panel__note', text: 'Changes the tour list and show pages. In Laminate you can also write your own format.' })
		]);
		body.appendChild(gDates);
	}
	body.appendChild(group('Fonts', 'font_head', [fontSel('font_head', 'Headlines'), fontSel('font_body', 'Body'), fontSel('font_btn', 'Buttons'), seg('head_case', 'Headline case'), range('head_weight', 'Headline weight', 400, 900, ''), seg('tracking', 'Letter spacing'), DATES ? null : range('size_date', 'Date size', 22, 56, 'px'), range('size_venue', 'Venue size', 15, 34, 'px')]));
	body.appendChild(group('Buttons and badges', 'btn_fill', [seg('btn_shape', 'Button shape'), seg('btn_fill', 'Tickets button'), seg('btn_line', 'Other buttons'), seg('btn_size', 'Button size'), seg('btn_case', 'Button text'), seg('badge_fill', 'Badges'), seg('radius', 'Card corners')]));
	var mapSel = h('select', { 'aria-label': 'Map style' });
	TERRAINS.forEach(function (t) { mapSel.appendChild(h('option', { value: t[0], text: t[1] })); });
	mapSel.addEventListener('change', function () { look.map_style = mapSel.value; apply(true); });
	var mapInputs = {};
	var mapGrid = h('div', { 'class': 'gs-colours' });
	MAPCOL.forEach(function (c) {
		var inp = h('input', { type: 'color', 'aria-label': c[1] });
		inp.addEventListener('input', function () { look.mapc = look.mapc || {}; look.mapc[c[0]] = inp.value; apply(true); });
		mapInputs[c[0]] = inp;
		mapGrid.appendChild(h('label', { 'data-key': 'map_' + c[0] }, [inp, h('span', { text: c[1] })]));
	});
	var mapReset = h('button', { type: 'button', 'class': 'gs-btn gs-btn--line gs-btn--sm', text: 'Match my colours' });
	mapReset.addEventListener('click', function () { look.mapc = {}; apply(true); });
	var gMap = group('Tour map', 'map_style', [h('label', { 'class': 'gs-field', 'data-key': 'map_style' }, [h('span', { 'class': 'gs-field__l', text: 'Map style' }), mapSel]), seg('map_grid', 'Grid lines'), h('p', { 'class': 'gs-field__l', text: 'Map colours' }), mapGrid, mapReset, h('p', { 'class': 'gs-panel__note', text: 'The globe on the Tour dates page. Pro.' })]);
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
		if (gDates) {
			Array.prototype.forEach.call(dateFmt.options, function (o) {
				var hint = { dmy_num: 'day first', mdy_num: 'month first', dmy_num4: 'day first', mdy_num4: 'month first', ymd_num: 'year first' }[o.value];
				var t = o.value === 'std' ? 'Laminate standard' : o.value === 'custom' ? 'Custom format' : DATES.sample(o.value, look.date_sep) + (hint ? ' (' + hint + ')' : '');
				if (o.textContent !== t) { o.textContent = t; }
			});
			dateFmt.value = look.date_fmt;
			gDates.querySelector('[data-key="date_sep"]').hidden = !DATES.isNumeric(look);
			// Stacked and written-out dates each have their own size: show the one in use.
			gDates.querySelector('[data-key="size_date"]').hidden = DATES.isWritten(look);
			gDates.querySelector('[data-key="size_dtext"]').hidden = !DATES.isWritten(look);
		}
		var m0 = document.querySelector('[data-lamtdp-map]'), eff = m0 ? mapWant(m0) : { style: look.map_style || 'dots', grid: +look.map_grid || 0 };
		mapSel.value = eff.style;
		MAPCOL.forEach(function (c) { var v = (look.mapc || {})[c[0]] || p[c[2]]; if (v) { mapInputs[c[0]].value = v.slice(0, 7); } });
		segs.map_grid.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-v') === String(eff.grid) ? 'true' : 'false'); });
		presetRow.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-preset') === look.preset ? 'true' : 'false'); });
	}

	/* ---------- Moving the panel ----------
	 * Tablets and computers: drag the header to put the panel anywhere on screen.
	 * Phones: the panel is a sheet, and dragging its header makes it taller or shorter.
	 * Either way it can shrink to just its header. The place is kept while the tab is open. */
	var PLACE = 'laminate-panel-place';
	var sheet = window.matchMedia('(max-width: 639px)');
	var EDGE = 8;
	var place = { x: null, y: null, h: null, mini: false };
	try { place = Object.assign(place, JSON.parse(sessionStorage.getItem(PLACE) || '{}')); } catch (e) { /* storage blocked */ }

	function between(n, lo, hi) { return Math.max(lo, Math.min(n, hi)); }
	function tallest() { return Math.round(window.innerHeight * 0.88); }
	function setPlace(save) {
		var phone = sheet.matches, moved = !phone && place.x !== null, st = panel.style;
		panel.classList.toggle('is-mini', place.mini);
		panel.classList.toggle('is-moved', moved);
		document.body.classList.toggle('gs-panel-moved', moved || (!phone && place.mini));
		st.height = phone && !place.mini && place.h ? Math.min(place.h, tallest()) + 'px' : '';
		if (moved && !panel.hidden) {
			// Always wholly on screen, also after the tablet is turned. The chosen spot itself is kept.
			st.left = between(place.x, EDGE, Math.max(EDGE, document.documentElement.clientWidth - panel.offsetWidth - EDGE)) + 'px';
			st.top = between(place.y, EDGE, Math.max(EDGE, window.innerHeight - panel.offsetHeight - EDGE)) + 'px';
		} else if (!moved) {
			st.left = st.top = '';
		}
		mini.setAttribute('aria-expanded', place.mini ? 'false' : 'true');
		mini.setAttribute('aria-label', place.mini ? 'Show the settings' : 'Shrink the panel');
		grip.setAttribute('aria-label', phone ? 'Resize the panel. Use the up and down arrow keys.' : 'Move the panel. Use the arrow keys.');
		if (save) {
			try { sessionStorage.setItem(PLACE, JSON.stringify(place)); } catch (e) { /* storage blocked */ }
		}
	}
	function setMini(on) {
		place.mini = on;
		setPlace(true);
	}
	mini.addEventListener('click', function () { setMini(!place.mini); });

	var drag = null;
	head.addEventListener('pointerdown', function (e) {
		if (drag || (e.pointerType === 'mouse' && e.button !== 0) || e.target.closest('.gs-panel__mini, .gs-panel__x')) {
			return;
		}
		if (moving) { moving.stop(); }
		var r = panel.getBoundingClientRect();
		drag = { id: e.pointerId, x: e.clientX, y: e.clientY, left: r.left, top: r.top, h: r.height, on: false };
		head.setPointerCapture(e.pointerId);
	});
	head.addEventListener('pointermove', function (e) {
		if (!drag || e.pointerId !== drag.id) {
			return;
		}
		var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
		if (!drag.on) {
			if (Math.abs(dx) + Math.abs(dy) < 5) { return; } // A tap, not a drag.
			drag.on = true;
			panel.classList.add('is-dragging');
		}
		if (sheet.matches) {
			place.mini = false;
			place.h = between(drag.h - dy, head.offsetHeight, tallest());
		} else {
			place.x = drag.left + dx;
			place.y = drag.top + dy;
		}
		setPlace(false);
	});
	function drop(e) {
		if (!drag || e.pointerId !== drag.id) {
			return;
		}
		var was = drag;
		drag = null;
		panel.classList.remove('is-dragging');
		if (!was.on) {
			if (e.type === 'pointerup' && place.mini) { setMini(false); }
			return;
		}
		if (sheet.matches) {
			// Pulled almost all the way down: leave just the header. It opens at its usual height next time.
			if (place.h < head.offsetHeight + 90) { place.mini = true; place.h = null; }
		} else {
			var r = panel.getBoundingClientRect();
			place.x = r.left;
			place.y = r.top;
		}
		setPlace(true);
	}
	head.addEventListener('pointerup', drop);
	head.addEventListener('pointercancel', drop);
	grip.addEventListener('keydown', function (e) {
		var to = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key], r = panel.getBoundingClientRect();
		if (!to) {
			return;
		}
		e.preventDefault();
		if (sheet.matches) {
			place.mini = false;
			place.h = between(r.height - to[1] * 40, 180, tallest());
		} else {
			place.x = r.left + to[0] * 24;
			place.y = r.top + to[1] * 24;
			setPlace(false);
			r = panel.getBoundingClientRect();
			place.x = r.left;
			place.y = r.top;
		}
		setPlace(true);
	});
	window.addEventListener('resize', function () { setPlace(false); });
	// Opening a section can make the panel taller: keep its foot on screen.
	panel.addEventListener('toggle', function () { setPlace(false); }, true);

	/* The panel grows out of the Customize button, and folds back into it. */
	var moving = null;
	function morph(open, done) {
		var t = toggle.getBoundingClientRect(), p = panel.getBoundingClientRect();
		var small = {
			transform: 'translate(' + (t.right - p.right) + 'px,' + (t.bottom - p.bottom) + 'px)',
			clipPath: 'inset(' + Math.max(0, p.height - t.height) + 'px 0px 0px ' + Math.max(0, p.width - t.width) + 'px round ' + t.height / 2 + 'px)'
		};
		var full = { transform: 'translate(0,0)', clipPath: 'inset(0px 0px 0px 0px round 22px)' };
		var time = { duration: open ? 520 : 300, easing: open ? 'cubic-bezier(.2,.9,.2,1)' : 'cubic-bezier(.5,0,.3,1)', fill: 'both' };
		var all = [panel.animate(open ? [small, full] : [full, small], time)];
		// The button's rainbow washes over the panel and clears.
		all.push(wash.animate({ opacity: open ? [1, 0.85, 0] : [0, 1] }, { duration: open ? 460 : 260, easing: 'ease-out', fill: 'both' }));
		if (open) {
			Array.prototype.slice.call(body.children, 0, 8).forEach(function (k, i) {
				all.push(k.animate([{ opacity: 0, transform: 'translateY(22px)' }, { opacity: 1, transform: 'none' }], { duration: 420, delay: 130 + i * 45, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'backwards' }));
			});
		}
		var run = { stop: function () { moving = null; all.forEach(function (a) { a.cancel(); }); panel.classList.remove('is-morphing'); } };
		moving = run;
		panel.classList.add('is-morphing');
		all[0].onfinish = function () {
			if (moving !== run) { return; }
			if (done) { done(); }
			run.stop();
		};
	}
	function setOpen(open, quick) {
		if (moving) { moving.stop(); }
		quick = quick || calm.matches || !panel.animate;
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		body.inert = !open;
		if (open) {
			panel.hidden = false;
			place.mini = false;
			setPlace(true);
			if (!quick) { morph(true); }
			document.body.classList.add('gs-panel-open');
			return;
		}
		until = 0; // Any marks still showing dissolve with it.
		if (missing) { missing.remove(); missing = null; }
		var shut = function () {
			panel.hidden = true;
			document.body.classList.remove('gs-panel-open');
			setPlace(false);
		};
		if (quick) { shut(); } else { morph(false, shut); }
	}
	toggle.addEventListener('click', function () { setOpen(panel.hidden || body.inert); });
	panel.querySelector('.gs-panel__x').addEventListener('click', function () { setOpen(false); });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { setOpen(false); toggle.focus(); } });

	/* ---------- Show what is being changed ----------
	 * Changing a setting brings what it affects into view beside the panel and marks it.
	 * Nothing here lists which setting affects what: `affected` tries the setting at another value for an
	 * instant (never painted) and compares how everything on the page is drawn, so the marks are always true. */
	var MAP = '[data-lamtdp-map]:not([data-mini])';
	var DATE_PARTS = {
		row: '.lamtd-row .lamtd-date', play: '[data-lamtd-playdate]', was: '.lamtd-nt__was',
		head: '.lamtd-single .lamtd-kicker > span:last-child', times: P.show && P.show.play ? '.lamtd-single .lamtd-times' : ''
	};
	function datePart(key) {
		var d = DATE_PARTS, only = { date_layout: 1, date_year: 1, size_date: 1, size_dtext: 1 }[key];
		return only ? d.row : [d.row, d.play, d.head, d.times, key === 'date_dow' ? '' : d.was].filter(Boolean).join(',');
	}
	// The same look with this one setting at another value.
	function otherValue(key) {
		var l = JSON.parse(JSON.stringify(look)), p = pal();
		if (p[key]) {
			l.colors[key] = p[key].toLowerCase().indexOf('#12b76a') === 0 ? '#e11d48' : '#12b76a';
		} else if (ranges[key]) {
			var lo = +ranges[key][0].min, hi = +ranges[key][0].max;
			l[key] = +look[key] > (lo + hi) / 2 ? lo : hi;
		} else if (CHOICES[key]) {
			l[key] = CHOICES[key].filter(function (o) { return o[0] !== String(look[key]); })[0][0];
		} else if (selects[key]) {
			l[key] = look[key] === 'Courier New' ? 'Georgia' : 'Courier New';
		} else {
			return null;
		}
		return l;
	}
	var TEXT = ['color', 'fontFamily', 'fontSize', 'fontWeight', 'letterSpacing', 'textTransform'];
	var SIDES = ['Top', 'Right', 'Bottom', 'Left'];
	function clear(c) { return !c || c === 'transparent' || /[,/] ?0\)$/.test(c); }
	function hasWords(el) {
		for (var n = el.firstChild; n; n = n.nextSibling) {
			if (n.nodeType === 3 && n.nodeValue.trim()) { return true; }
		}
		return /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName);
	}
	function lettering(el, cs) {
		var t = el.textContent.trim();
		return TEXT.map(function (k) {
			// Spacing does nothing to a single character, nor capitals to words without small letters.
			return (k === 'letterSpacing' && t.length < 2) || (k === 'textTransform' && t === t.toUpperCase()) ? '' : cs[k];
		}).join('|');
	}
	// How a box is drawn, leaving out what can't be seen (a border with no width, a clear background).
	var pageBg = '';
	function boxOf(cs, control) {
		var line = SIDES.map(function (s) {
			return parseFloat(cs['border' + s + 'Width']) && cs['border' + s + 'Style'] !== 'none' && !clear(cs['border' + s + 'Color']) ? cs['border' + s + 'Color'] : '';
		});
		var bg = clear(cs.backgroundColor) ? '' : cs.backgroundColor, img = cs.backgroundImage === 'none' ? '' : cs.backgroundImage;
		// A box in the page's own colour has no edges to see.
		var painted = (bg && bg !== pageBg) || img || line.filter(Boolean).length > 1;
		return {
			fill: bg + '|' + img + '|' + (cs.boxShadow === 'none' ? '' : cs.boxShadow),
			line: line.join('|'),
			// Past half the height, more rounding looks the same.
			shape: painted ? Math.min(parseFloat(cs.borderTopLeftRadius) || 0, (parseFloat(cs.height) || 999) / 2) : '',
			size: control && painted ? cs.height : ''
		};
	}
	function drawn(el) {
		var cs = getComputedStyle(el), out = {}, svg = el.namespaceURI !== 'http://www.w3.org/1999/xhtml';
		if (svg) {
			out.words = clear(cs.fill) || cs.fill === 'none' ? '' : cs.fill;
			out.words += '|' + (cs.stroke === 'none' ? '' : cs.stroke);
			return out;
		}
		var control = /^(A|BUTTON|INPUT|SELECT)$/.test(el.tagName) || el.classList.contains('lamtd-badge');
		out.box = boxOf(cs, control);
		out.words = hasWords(el) ? lettering(el, cs) : '';
		out.round = cs.overflow !== 'visible' ? cs.borderTopLeftRadius : '';
		['::before', '::after'].forEach(function (ps) {
			var pc = getComputedStyle(el, ps);
			if (pc.content !== 'none' && pc.content !== 'normal' && pc.display !== 'none' && pc.opacity !== '0') {
				var b = boxOf(pc, false);
				out[ps] = b.fill + b.line + (/[\w\u2013]/.test(pc.content.replace(/["']/g, '')) ? pc.color : '');
			}
		});
		return out;
	}
	function showing(el) {
		var r = el.getBoundingClientRect();
		if (r.width < 3 || r.height < 3 || r.right < 4 || r.left > window.innerWidth - 4 || panel.contains(el)) { return false; }
		if (el.closest('.lamtd-swipe-act, .screen-reader-text, .lamtdp-map__sr')) { return false; }
		// Rows that haven't faded in yet still count, so opacity is left out.
		return el.checkVisibility ? el.checkVisibility({ visibilityProperty: true }) : getComputedStyle(el).visibility !== 'hidden';
	}
	// Not scrolled or folded away inside a box that hides what doesn't fit.
	function unclipped(f) {
		var r = f.el.getBoundingClientRect(), x = (r.left + r.right) / 2, y = (r.top + r.bottom) / 2;
		for (var up = f.el.parentElement; up && up !== document.body; up = up.parentElement) {
			if (getComputedStyle(up).overflow === 'visible') { continue; }
			var b = up.getBoundingClientRect();
			if (x < b.left || x > b.right || y < b.top || y > b.bottom) { return false; }
		}
		return true;
	}
	// Everything this setting changes: [{ el, words }], where `words` means only the lettering changes.
	function compare(list, key) {
		var root = document.documentElement, all = document.querySelectorAll('.lamtd'), l = otherValue(key), out = [];
		if (!l) { return out; }
		root.classList.add('gs-measuring'); // No transitions, so every style can be read straight away.
		pageBg = getComputedStyle(document.body).backgroundColor;
		var before = list.map(drawn);
		styleEl.textContent = cssFor(l);
		all.forEach(function (el) { classes(el, l); });
		var after = list.map(drawn);
		styleEl.textContent = cssFor(look);
		all.forEach(function (el) { classes(el); });
		list.forEach(function (el, i) {
			var a = before[i], b = after[i], box = a.box || {}, box2 = b.box || {};
			var solid = box.fill !== box2.fill || box.shape !== box2.shape || box.size !== box2.size || a.round !== b.round || a['::before'] !== b['::before'] || a['::after'] !== b['::after'];
			// A single rule between two rows is not a box around them.
			var edges = (box.line || '').split('|').filter(Boolean).length;
			var line = box.line !== box2.line;
			if (solid || line || a.words !== b.words) {
				out.push({ el: el, words: !solid && !line, rule: line && !solid && edges === 1 });
			}
		});
		void root.offsetHeight;
		root.classList.remove('gs-measuring');
		return out.filter(unclipped);
	}
	var CONTROL = '.lamtd-btn, .lamtd-badge, .lamtd-chip, .lamtd-ddbtn, button';
	// From single styles to things a visitor would point at: whole buttons, whole lines of words, no box inside a box.
	function tidy(found) {
		var big = window.innerHeight * 0.45, small = found.filter(function (f) { return f.el.getBoundingClientRect().height < big; });
		found = small.length ? small : found;
		var marks = new Map(), lines = new Map();
		found.forEach(function (f) {
			var c = f.words && f.el.closest(CONTROL);
			if (!f.words || c) {
				marks.set(c || f.el, { el: c || f.el, words: false, rule: f.rule });
				return;
			}
			var up = f.el.parentElement;
			if (!lines.has(up)) { lines.set(up, []); }
			lines.get(up).push(f);
		});
		lines.forEach(function (list, up) {
			// Words side by side in one short line get one mark.
			if (list.length > 1 && up.offsetHeight < 60) { list = [{ el: up, words: true }]; }
			list.forEach(function (f) { if (!marks.has(f.el)) { marks.set(f.el, f); } });
		});
		return Array.from(marks.values()).filter(function (f) {
			for (var up = f.el.parentElement; up && up !== document.body; up = up.parentElement) {
				if (marks.has(up) && !marks.get(up).rule && up.offsetHeight < 90) { return false; }
			}
			return true;
		});
	}
	// Settings that touch most of the page have no one part to point at.
	var WIDE = ['bg', 'text', 'font_body'];
	function isWide(found) {
		var kinds = {};
		found.forEach(function (f) {
			kinds[f.el.matches(CONTROL) ? 'control' : (f.el.getAttribute('class') || f.el.tagName + ' ' + f.el.parentElement.className).split(' ').slice(0, 2).join('.')] = 1;
		});
		return Object.keys(kinds).length > 6;
	}
	function affected(key) {
		if (key.indexOf('map_') === 0 || DATE_KEYS.indexOf(key) >= 0) {
			return Array.prototype.filter.call(document.querySelectorAll(key.indexOf('map_') === 0 ? MAP : datePart(key)), showing).map(function (el) {
				return { el: el, words: key.indexOf('map_') !== 0 };
			});
		}
		var all = Array.prototype.filter.call(document.querySelectorAll('.lamtd, .lamtd *, .gs-main *'), function (el) { return !el.closest('[data-stage]') && !el.matches('path, g, circle, rect, use, line, option'); });
		var near = [], far = [], vh = window.innerHeight;
		all.forEach(function (el) {
			var r = el.getBoundingClientRect();
			(r.bottom > -vh && r.top < 2 * vh ? near : far).push(el);
		});
		// What is close by first: a long tour has thousands of elements.
		var found = tidy(compare(near.filter(showing), key));
		return found.length ? found : tidy(compare(far.filter(showing), key));
	}

	// The bottom of whatever is stuck to the top of the screen: the admin bar, the site header and the demo menu.
	function topEdge() {
		var y = 0;
		document.querySelectorAll('#wpadminbar, .gs-head, .gs-demonav').forEach(function (el) {
			var cs = getComputedStyle(el);
			if (cs.position === 'fixed') {
				y = Math.max(y, el.offsetHeight);
			} else if (cs.position === 'sticky') {
				y = Math.max(y, (parseFloat(cs.top) || 0) + el.offsetHeight);
			}
		});
		return y;
	}
	// The stretch of screen where this element can be seen: all of it, or the larger gap above or below the panel.
	function clearBand(r) {
		var p = panel.getBoundingClientRect(), top = topEdge() + 12, foot = window.innerHeight - 12;
		var hidden = Math.min(r.right, p.right) - Math.max(r.left, p.left);
		if (panel.hidden || hidden < r.width / 2) { return [top, foot]; }
		return p.top - top >= foot - p.bottom ? [top, p.top - 12] : [p.bottom + 12, foot];
	}
	// Is one of these already in plain sight? If not, the nearest one and how far to scroll for it.
	function findSpot(marks) {
		var best = null, far = Infinity;
		marks.forEach(function (m) {
			var r = m.el.getBoundingClientRect(), band = clearBand(r), tall = band[1] - band[0];
			// Rows fade out near the edges of the screen, so a part that sits there doesn't count as seen.
			var soft = Math.min((tall - r.height) / 2, window.innerHeight * 0.12);
			var seen = soft >= 0 && r.top >= band[0] + soft - 1 && r.bottom <= band[1] - soft + 1;
			var pad = (tall - r.height) / 2;
			if (pad < 0 && !m.el.matches(MAP)) { pad = 0; } // Too tall to fit: its top, or the middle of the globe.
			var d = seen ? -1 : Math.abs((r.top + r.bottom) / 2 - (band[0] + band[1]) / 2);
			if (d < far) { far = d; best = { by: seen ? 0 : r.top - band[0] - pad }; }
		});
		return best;
	}

	/* ---------- The marker ----------
	 * A line in the Laminate rainbow draws itself around each part, glides on to the next when another setting
	 * is changed, and breaks into beads that drift off. For the whole page it runs around the screen. */
	var NS = 'http://www.w3.org/2000/svg', STAY = 1700, MOST = 14;
	var calm = window.matchMedia('(prefers-reduced-motion: reduce)');
	function svgEl(tag, attrs, up) {
		var el = document.createElementNS(NS, tag);
		Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
		if (up) { up.appendChild(el); }
		return el;
	}
	function layer(id) {
		var svg = svgEl('svg', { 'class': 'gs-marks gs-marks--' + id, 'aria-hidden': 'true', width: 1, height: 1 }, document.body);
		var g = svgEl('linearGradient', { id: 'gs-rainbow-' + id }, svgEl('defs', {}, svg));
		[['0', '#FF6B6B'], ['.3', '#FFC93C'], ['.55', '#7AE582'], ['.78', '#4CC9F0'], ['1', '#7B3FD6']].forEach(function (c) { svgEl('stop', { offset: c[0], 'stop-color': c[1] }, g); });
		return { svg: svg, grad: g, id: id };
	}
	var layers = null, rings = [], marks = [], until = 0, ticking = false;
	function ease(t) { return 1 - Math.pow(1 - t, 3); }
	function ring(on, now, wait) {
		var g = svgEl('g', { fill: 'none', 'stroke-linecap': 'round' }, on.svg), paint = 'url(#gs-rainbow-' + on.id + ')';
		return {
			g: g, mark: null, from: null, box: null, born: now + wait, moved: 0, gone: 0,
			lines: [
				svgEl('path', { 'class': 'gs-marks__back', 'stroke-width': 7 }, g),
				svgEl('path', { stroke: paint, 'stroke-width': 13, opacity: 0.2 }, g),
				svgEl('path', { stroke: paint, 'stroke-width': 3.5 }, g)
			],
			head: svgEl('path', { stroke: '#fff', 'stroke-width': 4 }, g)
		};
	}
	function outline(b) {
		var x = b.x, y = b.y, w = b.w, h2 = b.h, c = Math.min(b.r, w / 2, h2 / 2), a = 'a' + c + ' ' + c + ' 0 0 1 ';
		return {
			d: 'M' + (x + c) + ' ' + y + 'h' + (w - 2 * c) + a + c + ' ' + c + 'v' + (h2 - 2 * c) + a + -c + ' ' + c + 'h' + -(w - 2 * c) + a + -c + ' ' + -c + 'v' + -(h2 - 2 * c) + a + c + ' ' + -c + 'z',
			len: 2 * (w + h2) - 8 * c + 2 * Math.PI * c
		};
	}
	// Where a mark sits now, in the page's own coordinates so it moves with the page.
	function boxFor(m, o) {
		if (m.page) { return { x: 7, y: 7, w: window.innerWidth - 14, h: window.innerHeight - 14, r: 22 }; }
		var t = m.el, pad = m.words ? 6 : 5;
		if (m.words) {
			t = document.createRange();
			t.selectNodeContents(m.el);
		}
		var r = t.getBoundingClientRect(), wide = document.documentElement.clientWidth;
		var x = Math.max(r.left - pad, 3), right = Math.min(r.right + pad, wide - 3);
		if (m.rule) {
			// A single line between two rows: a slim marker along it.
			var foot = parseFloat(getComputedStyle(m.el).borderBottomWidth) > 0;
			return { x: x - o.left, y: (foot ? r.bottom : r.top) - 5 - o.top, w: right - x, h: 10, r: 5 };
		}
		// The same corners as the part itself, a little wider.
		if (m.round === undefined || m.roundAt !== styleEl.textContent) {
			m.roundAt = styleEl.textContent;
			m.round = m.words ? 11 : Math.min(parseFloat(getComputedStyle(m.el).borderTopLeftRadius) || 0, 60);
		}
		return { x: x - o.left, y: r.top - pad - o.top, w: Math.max(right - x, 12), h: r.height + 2 * pad, r: m.words ? 11 : Math.max(m.round + pad, 6) };
	}
	function inSight(m) {
		if (m.page) { return true; }
		if (!m.el.isConnected) { return false; }
		var r = m.el.getBoundingClientRect(), p = panel.getBoundingClientRect(), mid = (r.top + r.bottom) / 2;
		var under = Math.max(0, Math.min(r.right, p.right) - Math.max(r.left, p.left)) * Math.max(0, Math.min(r.bottom, p.bottom) - Math.max(r.top, p.top));
		var tall = r.height > window.innerHeight * 0.45;
		if (!r.width || (tall ? r.bottom < 0 || r.top > window.innerHeight : mid < topEdge.y || mid > window.innerHeight - 6)) { return false; }
		return tall || panel.hidden || under < r.width * r.height * 0.3;
	}
	function draw(q, now, o) {
		var still = calm.matches, t = Math.min(1, Math.max(0, (now - q.born) / (still ? 1 : 560))), e = ease(t), out = 0;
		if (q.mark && (q.mark.page || q.mark.el.isConnected)) {
			var to = boxFor(q.mark, o), k = q.from ? Math.min(1, (now - q.moved) / 420) : 1;
			if (k < 1) {
				var f = q.from, g = ease(k);
				to = { x: f.x + (to.x - f.x) * g, y: f.y + (to.y - f.y) * g, w: f.w + (to.w - f.w) * g, h: f.h + (to.h - f.h) * g, r: f.r + (to.r - f.r) * g };
			} else {
				q.from = null;
			}
			q.box = to;
		}
		if (q.gone) {
			out = Math.min(1, (now - q.gone) / (still ? 200 : 520));
			if (out >= 1) { return false; }
		}
		if (!q.box || t <= 0) { return true; }
		var grow = still ? 0 : (1 - e) * 10 + ease(out) * 9, b = q.box;
		if (q.mark && q.mark.page) { grow = -grow; } // Around the screen there is only room to go inwards.
		var path = outline({ x: b.x - grow, y: b.y - grow, w: b.w + 2 * grow, h: b.h + 2 * grow, r: b.r + Math.max(grow, 0) }), len = path.len, dash = '', off = 0;
		if (!still && out) {
			var bead = len / Math.max(8, Math.round(len / 15));
			dash = bead * Math.pow(1 - out, 2) * 0.7 + ' ' + bead * (1 - Math.pow(1 - out, 2) * 0.7);
			off = -out * bead * 1.5;
		} else if (t < 1) {
			dash = len * e + ' ' + len;
			off = -len * 0.3 * e;
		}
		q.lines.concat(q.head).forEach(function (l) {
			l.setAttribute('d', path.d);
			l.setAttribute('stroke-dasharray', dash);
			l.setAttribute('stroke-dashoffset', off);
		});
		// A spark leads the line while it draws.
		if (t < 1 && !still) {
			var at = (0.3 * e + e) % 1 * len;
			q.head.setAttribute('stroke-dasharray', '10 ' + (len - 10));
			q.head.setAttribute('stroke-dashoffset', 10 - at);
			q.head.setAttribute('opacity', Math.min(1, (1 - t) * 3));
		} else {
			q.head.setAttribute('opacity', 0);
		}
		q.g.setAttribute('opacity', still ? 1 - out : Math.min(1, t * 5) * (1 - out * out));
		return true;
	}
	function tick() {
		var now = performance.now(), o = layers.on.svg.getBoundingClientRect(), done = now > until;
		topEdge.y = topEdge();
		var show = done ? [] : marks.filter(inSight).slice(0, MOST), spare = [], fresh = [];
		rings.forEach(function (q) { if (!q.gone && show.indexOf(q.mark) < 0) { spare.push(q); } });
		show.forEach(function (m) {
			if (!rings.some(function (q) { return q.mark === m && !q.gone; })) { fresh.push(m); }
		});
		fresh.forEach(function (m, i) {
			// A ring that has nothing left to mark glides over; otherwise a new one draws itself, one after another.
			var q = spare.filter(function (s) { return !!s.mark.page === !!m.page && s.mark.set !== m.set && s.box; })[0];
			if (q && !calm.matches) {
				spare.splice(spare.indexOf(q), 1);
				q.from = q.box;
				q.moved = now;
				q.mark = m;
			} else {
				q = ring(m.page ? layers.page : layers.on, now, calm.matches ? 0 : i * 55);
				q.mark = m;
				rings.push(q);
			}
		});
		spare.forEach(function (q, i) { q.gone = now + (done && !calm.matches ? i * 30 : 0); });
		rings = rings.filter(function (q) {
			if (draw(q, now, q.mark.page ? { left: 0, top: 0 } : o)) { return true; }
			q.g.remove();
			return false;
		});
		[layers.on, layers.page].forEach(function (l) { l.grad.setAttribute('gradientTransform', 'rotate(' + (calm.matches ? 0 : now / 9 % 360) + ' .5 .5)'); });
		ticking = rings.length > 0 || !done;
		if (ticking) { requestAnimationFrame(tick); }
	}
	var sets = 0;
	function mark(list) {
		if (!layers) { layers = { on: layer('on'), page: layer('page') }; }
		sets++;
		marks = list.map(function (m) {
			// The same part again keeps its ring, so nothing is drawn twice.
			var had = marks.filter(function (q) { return m.page ? q.page : q.el === m.el && q.words === m.words; })[0];
			had = had || m;
			had.set = sets;
			return had;
		});
		until = performance.now() + STAY;
		if (!ticking) {
			ticking = true;
			requestAnimationFrame(tick);
		}
	}
	function markPage() {
		if (missing) { missing.remove(); missing = null; }
		mark([{ page: true }]);
	}
	var missing = null;
	function sayMissing(key, field) {
		if (missing) { missing.remove(); missing = null; }
		if (!field) { return; }
		missing = h('p', { 'class': 'gs-panel__note gs-panel__missing', role: 'status', text: 'Nothing on this page uses this. ' });
		if (P.demo && location.pathname !== new URL(P.demo, location.href).pathname) {
			missing.appendChild(h('a', { href: P.demo + (P.demo.indexOf('?') < 0 ? '?' : '&') + 'customize=' + key, text: 'See it on Tour dates' }));
		}
		// Colours sit two to a row, so the note goes under the whole grid.
		(field.closest('.gs-colours') || field).insertAdjacentElement('afterend', missing);
	}
	var last = { key: '', at: 0, found: false };
	function reveal(key, field) {
		if (panel.hidden || body.inert) { return; }
		// One go at a setting is one mark, not one for every step of a slider.
		var now = Date.now(), going = last.key === key && last.found && now - last.at < 1500;
		last = { key: key, at: now, found: true };
		if (going) {
			until = performance.now() + STAY;
			if (!ticking) { mark(marks); }
			return;
		}
		var found = WIDE.indexOf(key) >= 0 ? null : affected(key);
		if (found && !found.length) {
			last.found = false;
			until = 0;
			sayMissing(key, field);
			return;
		}
		sayMissing(key, null);
		if (!found || isWide(found)) {
			markPage();
			return;
		}
		var spot = findSpot(found);
		if (Math.abs(spot.by) > 2) {
			window.scrollBy({ top: spot.by, behavior: calm.matches ? 'auto' : 'smooth' });
		}
		mark(found);
	}
	function touched(e) {
		var field = e.target.closest('[data-key]');
		// A tap on a label's text or on the bar around the choices changes nothing.
		if (field && (e.type !== 'click' || e.target.closest('.gs-seg button'))) { reveal(field.getAttribute('data-key'), field); }
		if (e.type === 'click' && (e.target.closest('[data-preset]') || e.target === reset)) { markPage(); }
	}
	['input', 'change', 'click'].forEach(function (t) { body.addEventListener(t, touched); });
	body.addEventListener('click', function (e) {
		var d = e.target.closest('summary') && e.target.closest('details');
		// The section opens just after this click.
		if (d && !d.open) { setTimeout(function () { if (d.getAttribute('data-shows')) { reveal(d.getAttribute('data-shows'), null); } }, 60); }
	});

	var wash = h('div', { 'class': 'gs-panel__wash', 'aria-hidden': 'true' });
	panel.appendChild(wash);
	document.body.appendChild(panel);
	document.body.appendChild(toggle);
	apply(false);
	var asked = new URLSearchParams(location.search).get('customize');
	if (q || asked !== null) {
		setOpen(true, true);
	}
	// A link from another demo page: open that setting's section and show what it changes.
	var linked = asked && /^\w+$/.test(asked) ? body.querySelector('[data-key="' + asked + '"]') : null;
	if (linked) {
		if (linked.closest('details')) { linked.closest('details').open = true; }
		setPlace(false);
		body.scrollTop += linked.getBoundingClientRect().top - body.getBoundingClientRect().top - 12;
		window.addEventListener('load', function () { setTimeout(function () { reveal(asked, linked); }, 400); });
	}
})();
