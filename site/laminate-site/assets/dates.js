/*
 * Laminate Site: writes the demo's dates in the format a visitor picks in the Customize panel.
 * The browser version of the plugin's LAMTD_Dates class, for the English demo. Keep the two in step.
 * The dates come from data-gs-* attributes on each tour list row and laminatePanel.show on show pages.
 */
window.laminateDates = (function () {
	'use strict';
	var MONTHS = 'January February March April May June July August September October November December'.split(' ');
	var DAYS = 'Sunday Monday Tuesday Wednesday Thursday Friday Saturday'.split(' ');
	var SEPS = { dot: '.', slash: '/', dash: '-', space: ' ' };
	var FORMATS = {
		std: '', dmy_long: 'j F Y', mdy_long: 'F j, Y', dmy_ord: 'jS F Y', mdy_ord: 'F jS, Y',
		dmy_short: 'j M Y', mdy_short: 'M j, Y', dmy_yy: 'j M y',
		dmy_num: 'd.m.y', mdy_num: 'm.d.y', dmy_num4: 'd.m.Y', mdy_num4: 'm.d.Y', ymd_num: 'Y.m.d'
	};
	var LAYOUTS = ['stack', 'stack_dm', 'col', 'line'];
	var CASES = ['none', 'upper', 'lower'];

	function parse(ymd) {
		var p = String(ymd).split('-');
		return new Date(+p[0], p[1] - 1, +p[2]);
	}
	function two(n) { return (n < 10 ? '0' : '') + n; }
	function ordinal(n) {
		var t = n % 100;
		return t > 10 && t < 14 ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' })[n % 10] || 'th';
	}
	function php(fmt, d) {
		var day = d.getDate(), m = d.getMonth(), y = d.getFullYear(), w = DAYS[d.getDay()];
		var map = { j: day, d: two(day), S: ordinal(day), n: m + 1, m: two(m + 1), F: MONTHS[m], M: MONTHS[m].slice(0, 3), y: String(y).slice(2), Y: y, D: w.slice(0, 3), l: w };
		return fmt.replace(/[jdSnmFMyYDl]/g, function (c) { return map[c]; });
	}
	function esc(t) { return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;'); }

	function isNumeric(st) { return st.date_fmt.indexOf('_num') > 0; }
	function format(st) {
		var f = st.date_fmt === 'custom' ? String(st.date_custom || '').trim() : FORMATS[st.date_fmt] || '';
		return isNumeric(st) ? f.replace(/\./g, SEPS[st.date_sep] || '.') : f;
	}
	function noYear(f) { return f.replace(/[\s,.\/\-]*[Yy]/g, '').replace(/^[\s,.\/\-]+/, ''); }
	function put(f, d, st) {
		var out = php(f, d);
		if (st.date_fmt !== 'std' && f.indexOf('M') >= 0) { out = out.replace(/\bSep\b/g, 'Sept'); }
		return st.date_case === 'upper' ? out.toUpperCase() : st.date_case === 'lower' ? out.toLowerCase() : out;
	}
	function weekday(own, st) {
		return !own || st.date_dow === 'off' ? '' : ({ short: 'D', full: 'l' })[st.date_dow] || own;
	}
	function withDay(w, f) {
		return !w || /[Dl]/.test(f) ? f : w + (/^[FM]/.test(f) ? ', ' : ' ') + f;
	}
	function sameMonth(a, b) { return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth(); }

	function text(d, std, st) {
		var own = (/^[Dl]/.exec(std) || [''])[0], f = format(st);
		if (!f) {
			f = std.replace(/^[Dl],? /, '');
		} else if (!/[Yy]/.test(std)) {
			f = noYear(f);
		}
		return put(withDay(weekday(own, st), f), d, st);
	}
	function range(a, b, dow, year, st) {
		var f = format(st) || 'j M Y', w = weekday(dow ? 'D' : '', st) ? 'D' : '', last = year ? f : noYear(f), m;
		var first = year && (a.getFullYear() !== b.getFullYear() || !/[Yy]$/.test(f)) ? f : noYear(f);
		if (st.date_fmt !== 'std' && sameMonth(a, b)) {
			if ((m = /^(jS?) ([FM])( [Yy])?$/.exec(last))) {
				var tail = ' ' + m[2] + (m[3] || '');
				return w ? put('D ' + m[1], a, st) + ' – ' + put('D ' + m[1] + tail, b, st) : put(m[1], a, st) + '–' + put(m[1] + tail, b, st);
			}
			if (!w && (m = /^([FM]) (jS?)(, [Yy])?$/.exec(last))) {
				return put(m[1] + ' ' + m[2], a, st) + '–' + put(m[2] + (m[3] || ''), b, st);
			}
		}
		return put(withDay(w, first), a, st) + ' – ' + put(withDay(w, last), b, st);
	}
	function playDays(list, st) {
		var f = format(st);
		f = f ? noYear(f) : 'j M';
		var w = /[Dl]/.test(f) ? '' : weekday('D', st);
		var parts = list.map(function (d, i) {
			var g = f, m = /^(jS?) [FM]$/.exec(f);
			if (m && list[i + 1] && sameMonth(d, list[i + 1])) { g = m[1]; }
			return (w ? '<b>' + esc(put(w, d, st)) + '</b> ' : '') + esc(put(g, d, st));
		});
		var end = parts.pop();
		return parts.length ? parts.join(', ') + ' &amp; ' + end : end;
	}

	function layout(st) {
		return st.date_layout !== 'auto' ? st.date_layout : format(st) ? 'line' : 'stack';
	}
	function isWritten(st) { return layout(st) === 'line' || layout(st) === 'col'; }
	function written(t) {
		return '<span class="lamtd-dtext"><span>' + esc(t).replace(' – ', ' –</span> <span>') + '</span></span>';
	}
	function span(cls, t) { return '<span class="' + cls + '">' + t + '</span>'; }
	function block(a, b, st) {
		var L = layout(st), year = st.date_year === 'on' || (st.date_year === 'auto' && isWritten(st));
		if (L === 'line') {
			return written(b ? range(a, b, true, year, st) : text(a, year ? 'D j M Y' : 'D j M', st));
		}
		var w = weekday('D', st);
		w = w && b ? put('D', a, st) + '–' + put('D', b, st) : w ? put(w, a, st) : '';
		w = w ? span('lamtd-dow', w) : '';
		if (L === 'col') {
			return written(b ? range(a, b, false, year, st) : text(a, year ? 'j M Y' : 'j M', st)) + (/[Dl]/.test(format(st)) ? '' : w);
		}
		var mon = put('M', a, st);
		if (b && a.getMonth() !== b.getMonth()) { mon += '–' + put('M', b, st); }
		mon = span('lamtd-mon', mon);
		var num = span('lamtd-dnum', a.getDate()) + (b ? span('lamtd-dnum lamtd-dnum--to', '<i>–</i>' + b.getDate()) : '');
		return (L === 'stack_dm' ? num + mon : mon + num) + w + (year ? span('lamtd-dow lamtd-dyear', (b || a).getFullYear()) : '');
	}

	/* CSS variables: the written date's size, and a column wide enough for the longest month. */
	function vars(st) {
		var css = '--lamtd-size-dtext:' + (+st.size_dtext) + 'px;', n = 0;
		if (layout(st) === 'col') {
			for (var i = 0; i < 12; i++) {
				n = Math.max(n, text(new Date(2026, i, 28), st.date_year === 'off' ? 'j M' : 'j M Y', st).length);
			}
			css += '--lamtd-date-w:' + Math.ceil(Math.max(60, n * (st.date_case === 'upper' && !isNumeric(st) ? 0.7 : 0.58) * st.size_dtext)) + 'px;';
		}
		return css;
	}

	/* ---------- On the page ---------- */
	function swap(el, cls, on) { if (el.classList.contains(cls) !== on) { el.classList.toggle(cls, on); } }
	function fill(el, html) { if (el && el.innerHTML !== html) { el.innerHTML = html; } }
	function moved(root, was, now, st) {
		var old = root.querySelector('.lamtd-nt__was del'), next = root.querySelector('.lamtd-nt__was b');
		if (!was || !old || !next) { return; }
		was = parse(was);
		var f = was.getFullYear() === now.getFullYear() ? 'j M' : 'j M Y';
		fill(old, esc(text(was, f, st)));
		fill(next, esc(text(now, f, st)));
	}
	function row(r, st) {
		var el = r.querySelector('.lamtd-date'), a = r.getAttribute('data-gs-date'), b = r.getAttribute('data-gs-end'), L = layout(st);
		if (!el || !a) { return; }
		a = parse(a);
		swap(r, 'lamtd-row--dline', L === 'line');
		swap(r, 'lamtd-row--dcol', L === 'col');
		LAYOUTS.forEach(function (c) { swap(el, 'lamtd-date--' + c, c === L); });
		CASES.forEach(function (c) { swap(el, 'lamtd-date--' + c, c === st.date_case); });
		fill(el, block(a, b ? parse(b) : null, st));
		var play = r.getAttribute('data-gs-play');
		if (play) { fill(r.querySelector('[data-lamtd-playdate]'), playDays(play.split(' ').map(parse), st)); }
		moved(r, r.getAttribute('data-gs-was'), a, st);
	}
	// Show pages: the heading line and a festival's "plays Saturday 26 June". `was` is the style they are written in now.
	function show(s, st, was) {
		var root = document.querySelector('.lamtd-single'), a, days;
		if (!root || !s || !s.date) { return; }
		a = parse(s.date);
		var kick = root.querySelector('.lamtd-kicker > span:last-child');
		if (kick) { fill(kick, esc(s.end ? range(a, parse(s.end), true, true, st) : text(a, 'l j F Y', st))); }
		if (s.play) {
			days = s.play.split(' ').map(parse);
			root.querySelectorAll('[data-lamtd-playdate]').forEach(function (p) { fill(p, playDays(days, st)); });
			var times = root.querySelector('.lamtd-times');
			if (times) {
				var line = function (o) {
					var n = days.map(function (d) { return text(d, 'l j F', o); }), end = n.pop();
					return (n.length ? n.join(', ') + ' & ' : '') + end;
				};
				times.textContent = times.textContent.replace(line(was), function () { return line(st); });
			}
		}
		moved(root, s.was, a, st);
	}

	return {
		formats: Object.keys(FORMATS),
		sample: function (fmt, sep) {
			var st = { date_fmt: fmt, date_sep: sep, date_case: 'none' };
			return put(format(st), new Date(2026, 8, 29), st);
		},
		isNumeric: isNumeric,
		isWritten: isWritten,
		vars: vars,
		block: block,
		range: range,
		text: text,
		playDays: playDays,
		// A day without its year, as the tour map writes it.
		short: function (ymd, st) { return text(parse(ymd), 'j M', st); },
		row: row,
		show: show
	};
})();
