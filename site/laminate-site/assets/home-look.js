/*
 * Laminate Site: the preset cards on the home page.
 * Tapping a card restyles the whole home page, and the real tour list on it, in this browser only.
 * The home page keeps the look until the tab closes. The live demo opens in it too (same storage as panel.js).
 */
(function () {
	'use strict';
	var P = window.laminateHome;
	var cards = document.querySelectorAll('[data-gs-look]');
	if (!P || !P.presets || !cards.length) {
		return;
	}
	var HOME = 'laminate-home-look';
	var DEMO = 'laminate-demo-look';
	var root = document.documentElement;
	var note = document.querySelector('[data-gs-look-note]');
	var reset = document.querySelector('[data-gs-look-reset]');
	var hint = note ? note.textContent : '';

	/* ---------- Colour maths: text must stay readable in every preset ---------- */
	function rgb(hex) {
		return [1, 3, 5].map(function (i) { return parseInt(hex.substr(i, 2), 16); });
	}
	function lum(c) {
		var l = c.map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
		return 0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2];
	}
	function contrast(a, b) {
		var x = lum(a), y = lum(b);
		return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
	}
	// The ink that reads best on all of these backgrounds, and its worst contrast.
	function ink(backs, p) {
		var best = { c: p.text, r: 0 };
		[p.btn_text, p.bg, p.text, '#0A1033', '#FFFFFF'].forEach(function (c) {
			var r = Math.min.apply(null, backs.map(function (b) { return contrast(rgb(c), b); }));
			if (best.r < 4.5 && r > best.r) { best = { c: c, r: r }; }
		});
		return best;
	}
	function gradientBacks(p) {
		var g = [p.grad1, p.grad2, p.grad3, p.grad4].map(rgb), out = [];
		g.forEach(function (c, i) {
			out.push(c);
			if (g[i + 1]) { out.push(c.map(function (v, k) { return (v + g[i + 1][k]) / 2; })); }
		});
		return out;
	}

	function css(key) {
		var p = P.presets[key].pal, grad = P.presets[key].grad, v = '';
		Object.keys(p).forEach(function (k) { v += '--lamtd-' + k.replace(/_/g, '-') + ':' + p[k] + ';'; });
		// Use the preset's gradient behind text only where the text reads on all of it; otherwise its button colour.
		var on = ink(gradientBacks(p), p), fill = grad;
		if (on.r < 4.5) {
			fill = p.btn_bg;
			on = ink([rgb(p.btn_bg)], p);
		}
		var strip = [];
		[p.grad1, p.grad2, p.grad3, p.grad4, p.accent, p.accent2, p.text, p.muted, p.line].forEach(function (c) {
			if (strip.length < 5 && strip.indexOf(c) < 0) { strip.push(c); }
		});
		var h = '--gs-look-surface:' + p.surface + ';--gs-look-accent:' + p.accent + ';--gs-look-fill:' + fill + ';--gs-look-ink:' + on.c + ';--gs-look-final:' + (lum(rgb(on.c)) > 0.4 ? '#0A1033' : '#FFFFFF') + ';';
		strip.forEach(function (c, i) { h += '--gs-look-s' + (i + 1) + ':' + c + ';'; });
		return 'html body .lamtd,html body .lamtd[class]{' + v + '--lamtd-grad:' + grad + ';}' +
			'body.gs-dark{--gs-demo-bg:' + p.bg + ';--gs-demo-text:' + p.text + ';--gs-demo-muted:' + p.muted + ';--gs-demo-line:' + p.line + ';--gs-demo-grad:' + grad + ';' + h + '}';
	}

	/* ---------- Apply ---------- */
	function paint(key) {
		var own = key === P.start, el = document.getElementById('gs-look');
		if (!el) {
			el = document.createElement('style');
			el.id = 'gs-look';
			document.head.appendChild(el);
		}
		el.textContent = own ? '' : css(key);
		root.classList.toggle('gs-look', !own);
		cards.forEach(function (c) { c.setAttribute('aria-pressed', c.getAttribute('data-gs-look') === key ? 'true' : 'false'); });
		if (note) {
			note.textContent = own ? hint : P.on.replace('%s', P.presets[key].label);
		}
		if (reset) {
			reset.hidden = own;
		}
	}
	function save(key) {
		try {
			if (key === P.start) {
				sessionStorage.removeItem(HOME);
			} else {
				sessionStorage.setItem(HOME, JSON.stringify({ key: key, css: css(key) }));
			}
			// Like the demo's own preset buttons: new colours, but keep any fonts, dates or map style picked there.
			var was = JSON.parse(localStorage.getItem(DEMO) || 'null') || {}, look = { preset: key, colors: {}, mapc: {} };
			['font_head', 'font_body', 'font_btn', 'map_style', 'map_grid', 'date_fmt', 'date_sep', 'date_layout', 'date_dow', 'date_year', 'date_case', 'size_date', 'size_dtext'].forEach(function (f) { if (was[f]) { look[f] = was[f]; } });
			localStorage.setItem(DEMO, JSON.stringify(look));
			localStorage.setItem(DEMO + '-css', JSON.stringify({ css: css(key) }));
		} catch (e) { /* private mode */ }
	}
	var current = P.start;
	function choose(key, from) {
		if (key === current) {
			return;
		}
		current = key;
		save(key);
		var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (still || !document.startViewTransition) {
			paint(key);
			return;
		}
		// The new look spreads out from the card that was tapped.
		var r = from.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2;
		var far = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
		root.classList.add('gs-look-turning');
		var t = document.startViewTransition(function () { paint(key); });
		t.ready.then(function () {
			root.animate(
				{ clipPath: ['circle(0 at ' + x + 'px ' + y + 'px)', 'circle(' + far + 'px at ' + x + 'px ' + y + 'px)'] },
				{ duration: 650, easing: 'cubic-bezier(.4,0,.2,1)', pseudoElement: '::view-transition-new(root)' }
			);
		}).catch(function () { /* another card was tapped first */ });
		var done = function () { if (current === key) { root.classList.remove('gs-look-turning'); } };
		t.finished.then(done, done);
	}

	cards.forEach(function (c) {
		c.addEventListener('click', function () { choose(c.getAttribute('data-gs-look'), c); });
	});
	if (reset) {
		reset.addEventListener('click', function () {
			var own = document.querySelector('[data-gs-look="' + P.start + '"]');
			choose(P.start, reset);
			if (own) { own.focus({ preventScroll: true }); }
		});
	}

	// Coming back to the page in the same tab: the head script has painted it, so just mark the card.
	try {
		var kept = JSON.parse(sessionStorage.getItem(HOME) || 'null');
		if (kept && P.presets[kept.key]) {
			current = kept.key;
		}
	} catch (e) { /* storage blocked */ }
	paint(current);
})();
