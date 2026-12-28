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
		if (DATES) { v += DATES.vars(look); }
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
	var g1 = group('Colours', 'line', [colourGrid, range('grad_angle', 'Gradient angle', 0, 360, '°'), range('grad_count', 'Gradient colours', 2, 4, '')]);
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
	body.appendChild(group('Buttons and badges', 'btn_shape', [seg('btn_shape', 'Button shape'), seg('btn_fill', 'Tickets button'), seg('btn_line', 'Other buttons'), seg('btn_size', 'Button size'), seg('btn_case', 'Button text'), seg('badge_fill', 'Badges'), seg('radius', 'Card corners')]));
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

	function setOpen(open) {
		panel.hidden = !open;
		if (open) { place.mini = false; }
		setPlace(open);
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		document.body.classList.toggle('gs-panel-open', open);
	}
	toggle.addEventListener('click', function () { setOpen(panel.hidden); });
	panel.querySelector('.gs-panel__x').addEventListener('click', function () { setOpen(false); });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { setOpen(false); toggle.focus(); } });

	/* ---------- Show what is being changed ----------
	 * Changing a setting, or opening its section, brings the part of the page it affects into view beside
	 * the panel and rings it. Nothing moves when that part can already be seen. */
	var VENUE = '.lamtd-row .lamtd-venue > a, .lamtd-single .lamtd-place, .lamtd h2, .lamtd h3';
	var BUTTON = '.lamtd-acts .lamtd-btn:not(.lamtd-btn--line), .lamtd-btn:not(.lamtd-btn--line)';
	var DATE = '.lamtd-row .lamtd-date, .lamtd-single .lamtd-kicker';
	var MAP = '[data-lamtdp-map]';
	var PARTS = {
		surface: '.lamtd-ddbtn, .lamtd-countdown', text: VENUE, muted: '.lamtd-row .lamtd-meta, .lamtd-times', line: '.lamtd-row, .lamtd-facts li, .lamtd-btn--line',
		accent: '.lamtd-row .lamtd-mon, .lamtd-kicker', accent2: '.lamtd-nt--moment', btn_bg: BUTTON, btn_text: BUTTON,
		st_on: '.lamtd-badge--on', st_pre: '.lamtd-badge--pre', st_soon: '.lamtd-badge--soon', st_near: '.lamtd-badge--near', st_stamp: '.lamtd-stamp', fest: '.is-fest .lamtd-day.is-play, .lamtd-tag--fest',
		grad: '.lamtd--fill-gradient .lamtd-btn:not(.lamtd-btn--line), .lamtd--line-gradient .lamtd-btn--line, .lamtd-going__ic',
		font_head: VENUE, head_case: VENUE, head_weight: VENUE, tracking: VENUE, size_venue: '.lamtd-row .lamtd-venue > a',
		font_body: '.lamtd-row .lamtd-meta, .lamtd-times, .lamtd p', font_btn: BUTTON,
		btn_shape: BUTTON, btn_fill: BUTTON, btn_size: BUTTON, btn_case: BUTTON, btn_line: '.lamtd-btn--line', badge_fill: '.lamtd-badge:not(.lamtd-stamp):not(.lamtd-fill)',
		radius: '.lamtd-merch__photo, .lamtd-nudge, .lamtd'
	};
	['grad1', 'grad2', 'grad3', 'grad4', 'grad_angle', 'grad_count'].forEach(function (k) { PARTS[k] = PARTS.grad; });
	DATE_KEYS.concat('size_date').forEach(function (k) { PARTS[k] = DATE; });
	['style', 'grid'].concat(MAPCOL.map(function (c) { return c[0]; })).forEach(function (k) { PARTS['map_' + k] = MAP; });
	PARTS.date_layout = PARTS.date_year = '.lamtd-row .lamtd-date'; // These two are for the list only.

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
	function findPart(key) {
		var best = null, far = Infinity;
		document.querySelectorAll(PARTS[key]).forEach(function (el) {
			var r = el.getBoundingClientRect();
			if (!r.width || !r.height || panel.contains(el) || getComputedStyle(el).visibility === 'hidden') { return; }
			var band = clearBand(r), soft = Math.min((band[1] - band[0] - r.height) / 2, window.innerHeight * 0.12);
			// Rows fade out near the edges of the screen, so a part that sits there doesn't count as seen.
			var seen = soft >= 0 && r.top >= band[0] + soft - 1 && r.bottom <= band[1] - soft + 1;
			var d = seen ? r.top - 1e6 : Math.abs((r.top + r.bottom) / 2 - (band[0] + band[1]) / 2);
			if (d < far) { far = d; best = { el: el, seen: seen, band: band, r: r }; }
		});
		return best;
	}
	var ring = h('div', { 'class': 'gs-ring', 'aria-hidden': 'true' }), ringTimer = 0, ringEl = null;
	function placeRing() {
		if (!ringEl) { return; }
		// Words get a snug ring around the words themselves, not their whole column.
		var words = ringEl.matches('.lamtd-date, .lamtd-kicker, .lamtd-place, .lamtd-times, .lamtd-meta, .lamtd-venue > a'), box = ringEl, pad = words ? 5 : 8;
		if (words) {
			box = document.createRange();
			box.selectNodeContents(ringEl);
		}
		var r = box.getBoundingClientRect(), o = ring.offsetParent ? ring.offsetParent.getBoundingClientRect() : { left: -scrollX, top: -scrollY };
		ring.style.cssText = 'left:' + (r.left - o.left - pad) + 'px;top:' + (r.top - o.top - pad) + 'px;width:' + (r.width + 2 * pad) + 'px;height:' + (r.height + 2 * pad) + 'px';
		requestAnimationFrame(placeRing);
	}
	function showRing(el) {
		var idle = !ringEl;
		ringEl = el;
		if (!ring.parentNode) { document.body.appendChild(ring); }
		if (idle) { placeRing(); }
		ring.classList.add('is-on');
		clearTimeout(ringTimer);
		ringTimer = setTimeout(function () {
			ring.classList.remove('is-on');
			ringTimer = setTimeout(function () { ringEl = null; }, 400);
		}, 1600);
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
	var last = { key: '', at: 0 };
	function reveal(key, field) {
		if (!PARTS[key] || panel.hidden) { return; }
		// One move for each go at a setting, not one for every step of a slider.
		var now = Date.now(), going = last.key === key && now - last.at < 1200;
		last = { key: key, at: now };
		if (going && ringEl && ringEl.isConnected) {
			showRing(ringEl);
			return;
		}
		var part = findPart(key);
		sayMissing(key, part ? null : field);
		if (!part) { return; }
		if (!part.seen) {
			var tall = part.band[1] - part.band[0], pad = (tall - part.r.height) / 2;
			if (pad < 0 && !part.el.matches(MAP)) { pad = 0; } // Too tall to fit: its top, or the middle of the globe.
			window.scrollBy({ top: part.r.top - part.band[0] - pad, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
		}
		showRing(part.el);
	}
	function touched(e) {
		var field = e.target.closest('[data-key]');
		// A tap on a label's text or on the bar around the choices changes nothing.
		if (field && (e.type !== 'click' || e.target.closest('.gs-seg button'))) { reveal(field.getAttribute('data-key'), field); }
	}
	['input', 'change', 'click'].forEach(function (t) { body.addEventListener(t, touched); });
	body.addEventListener('click', function (e) {
		var d = e.target.closest('summary') && e.target.closest('details');
		// The section opens just after this click.
		if (d && !d.open) { setTimeout(function () { reveal(d.getAttribute('data-shows'), null); }, 60); }
	});

	document.body.appendChild(panel);
	document.body.appendChild(toggle);
	apply(false);
	var asked = new URLSearchParams(location.search).get('customize');
	if (q || asked !== null) {
		setOpen(true);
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
