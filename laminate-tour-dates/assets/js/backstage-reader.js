/* Reads tour dates out of ordinary text. Runs entirely in the browser: nothing is sent anywhere.
   lamtdRead(text, { today:'2026-12-28', order:'dmy'|'mdy', country:'GB', shows:[{date,venue,city,cc}] })
   returns { shows:[{date, venue, city, region, cc, doors, time, status, onsale, price, url, age, support, notice, type, end, ask:[], marks:[], src}], ignored:[], order } */
var lamtdRead = (function () {
	'use strict';
	var fold = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ø/g, 'o').replace(/ß/g, 'ss').replace(/[’‘`]/g, "'").toLowerCase().replace(/[.']/g, '').replace(/\s+/g, ' ').trim(); };
	var esc = function (s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); };
	var pad = function (n) { return (n < 10 ? '0' : '') + n; };

	/* Places */
	var CITY = {}, BYCC = {};
	var NICK = { 'new york': 'new york city', nyc: 'new york city', 'ny': 'new york city', la: 'los angeles', sf: 'san francisco', 'san fran': 'san francisco', nola: 'new orleans', atl: 'atlanta', philadephia: 'philadelphia', brum: 'birmingham', manny: 'manchester', 'nyc ny': 'new york city', philly: 'philadelphia', vegas: 'las vegas', 'washington dc': 'washington', dc: 'washington', 'mexico city': 'mexico city', cologne: 'koeln', munich: 'munich', milan: 'milano', 'st louis': 'st louis', newcastle: 'newcastle upon tyne', hull: 'hull', munchen: 'munich', koln: 'cologne', wien: 'vienna', roma: 'rome', firenze: 'florence', napoli: 'naples', torino: 'turin', lisboa: 'lisbon', praha: 'prague', kobenhavn: 'copenhagen', bruxelles: 'brussels', brussel: 'brussels', warszawa: 'warsaw', geneve: 'geneva', lisbonne: 'lisbon' };
	var SAY = { 'new york city': 'New York', 'newcastle upon tyne': 'Newcastle' };
	var EXTRA = 'Brooklyn|US|NY|2600~Mexico City|MX||12294~Morrison|US|CO|1~George|US|WA|1~Cologne|DE||1000~Milan|IT||1236~Reykjavik|IS||118~Brixton|GB|ENG|80~Camden|GB|ENG|220~Bangor|GB|NIR|60';
	(lamtdCities + '~' + EXTRA).split('~').forEach(function (r) {
		var p = r.replace(', D.C.', '').split('|'), k = fold(p[0]), c = { name: SAY[k] || p[0], cc: p[1], ad: p[2], pop: +p[3] };
		(CITY[k] = CITY[k] || []).push(c);
	});
	Object.keys(CITY).forEach(function (k) { CITY[k].sort(function (a, b) { return b.pop - a.pop; }); });
	var CC = {}, names = null;
	try { names = new Intl.DisplayNames(['en'], { type: 'region' }); } catch (e) {}
	Object.keys(CITY).forEach(function (k) { CITY[k].forEach(function (c) { BYCC[c.cc] = 1; }); });
	Object.keys(BYCC).forEach(function (cc) { if (names) { CC[fold(names.of(cc))] = cc; } });
	var also = { uk: 'GB', gb: 'GB', 'great britain': 'GB', england: 'GB', scotland: 'GB', wales: 'GB', 'northern ireland': 'GB', usa: 'US', us: 'US', america: 'US', 'united states of america': 'US', holland: 'NL', czechia: 'CZ', 'czech republic': 'CZ', turkey: 'TR', korea: 'KR', 'south korea': 'KR', deutschland: 'DE', espana: 'ES', italia: 'IT', brasil: 'BR', uae: 'AE', ireland: 'IE' };
	Object.keys(also).forEach(function (k) { CC[k] = also[k]; });
	var CODES = {}; Object.keys(BYCC).forEach(function (c) { CODES[c] = c; }); CODES.UK = 'GB'; CODES.USA = 'US'; CODES.GER = 'DE'; CODES.ESP = 'ES'; CODES.ITA = 'IT'; CODES.FRA = 'FR'; CODES.NED = 'NL'; CODES.AUS = 'AU';
	var ST = {}, STN = {};
	'AL Alabama,AK Alaska,AZ Arizona,AR Arkansas,CA California,CO Colorado,CT Connecticut,DE Delaware,DC District of Columbia,FL Florida,GA Georgia,HI Hawaii,ID Idaho,IL Illinois,IN Indiana,IA Iowa,KS Kansas,KY Kentucky,LA Louisiana,ME Maine,MD Maryland,MA Massachusetts,MI Michigan,MN Minnesota,MS Mississippi,MO Missouri,MT Montana,NE Nebraska,NV Nevada,NH New Hampshire,NJ New Jersey,NM New Mexico,NY New York,NC North Carolina,ND North Dakota,OH Ohio,OK Oklahoma,OR Oregon,PA Pennsylvania,RI Rhode Island,SC South Carolina,SD South Dakota,TN Tennessee,TX Texas,UT Utah,VT Vermont,VA Virginia,WA Washington,WV West Virginia,WI Wisconsin,WY Wyoming'.split(',').forEach(function (x) { var c = x.slice(0, 2); ST[c] = ['US', c]; STN[fold(x.slice(3))] = ['US', c]; });
	[['AB', 'Alberta', '01'], ['BC', 'British Columbia', '02'], ['MB', 'Manitoba', '03'], ['NB', 'New Brunswick', '04'], ['NL', 'Newfoundland', '05'], ['NS', 'Nova Scotia', '07'], ['ON', 'Ontario', '08'], ['PE', 'Prince Edward Island', '09'], ['QC', 'Quebec', '10'], ['SK', 'Saskatchewan', '11']].forEach(function (p) { ST[p[0]] = ['CA', p[2]]; STN[fold(p[1])] = ['CA', p[2]]; });
	delete STN['new york']; delete STN.washington; delete STN.georgia; delete STN.quebec;

	/* Words */
	var MON = { jan: 1, january: 1, feb: 2, february: 2, febuary: 2, mar: 3, march: 3, apr: 4, april: 4, may: 5, jun: 6, june: 6, jul: 7, july: 7, aug: 8, august: 8, sep: 9, sept: 9, september: 9, oct: 10, october: 10, nov: 11, november: 11, dec: 12, december: 12 };
	var M = '(' + Object.keys(MON).sort(function (a, b) { return b.length - a.length; }).join('|') + ')\\.?(?![a-z])';
	var WD = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
	var W = '(?:(sun|mon|tue|wed|thu|fri|sat)(?:day|s|sday|nesday|rs|rsday|urday)?\\b\\.?,?\\s+(?:the\\s+)?)?';
	var N = '(\\d{1,2})(?:st|nd|rd|th)?', Y = "(?:,?\\s*'?(20\\d\\d|\\d\\d(?![\\d:.]|\\s*(?:am|pm|h\\b))))?";
	var J = '((?:\\s*(?:,|&|\\+|and|/)\\s*\\d{1,2}(?:st|nd|rd|th)?(?![\\d:.]))*)', R = '(?:\\s*(?:-|–|—|to)\\s*(\\d{1,2})(?:st|nd|rd|th)?(?![\\d:.]))?';
	var GENERIC = /^(arena|academy|apollo|palace|stadium|theatre|theater|hall|ballroom|opera house|city hall|civic|corn exchange|guildhall|empire|hippodrome|forum|pavilion|coliseum|music hall|town hall|playhouse|dome|centre|center|castle|racecourse|park|university|institute|o2.*|academy \d|underworld|music festival|festival|fest)\b/i;
	var VENUE = /\b(arena|academy|apollo|palace|stadium|theatre|theater|hall|ballroom|opera|forum|pavilion|coliseum|club|dome|centre|center|amphitheat\w+|garden|gardens|park|house|room|lounge|bar|pub|tavern|church|cathedral|castle|festival|fest|live|roundhouse|warehouse|factory|works|social|cafe|inn|hotel|union|exchange|institute|auditorium)\b/i;
	var FEST = /\b(festival|fest|open air|weekender|rock am ring|glastonbury|coachella|lollapalooza|bonnaroo|primavera|latitude|download|isle of wight)\b/i;

	function iso(y, m, d) { var t = new Date(y, m - 1, d, 12); return t.getMonth() === m - 1 && t.getDate() === d ? y + '-' + pad(m) + '-' + pad(d) : ''; }
	function when(s) { var p = s.split('-'); return new Date(+p[0], p[1] - 1, +p[2], 12); }
	function shift(s, n) { var t = when(s); t.setDate(t.getDate() + n); return iso(t.getFullYear(), t.getMonth() + 1, t.getDate()); }
	function clock(h, m, ap, hint) {
		h = +h; m = m ? +m : 0; if (h > 24 || m > 59) { return ''; }
		if (/p/i.test(ap || '')) { h = h % 12 + 12; } else if (/a/i.test(ap || '')) { h = h % 12; } else if (h < 12 && h > 0 && hint !== 'exact') { h += 12; }
		return pad(h % 24) + ':' + pad(m);
	}

	/* Every date in a line, with where it sits */
	function dates(line, order) {
		var out = [], m, re, taken = function (a, b) { return out.some(function (o) { return a < o.at + o.len && b > o.at; }); };
		var add = function (m, o) { if (!taken(m.index, m.index + m[0].length)) { o.at = m.index; o.len = m[0].replace(/\s+$/, '').length; out.push(o); } };
		re = /\b(20\d\d)[-/.](\d{1,2})[-/.](\d{1,2})\b/g; while ((m = re.exec(line))) { add(m, { y: +m[1], m: +m[2], d: +m[3], more: [] }); }
		re = new RegExp('(?:^|[^\\w£$€.:])' + W + '(\\d{1,2})([/.-])(\\d{1,2})(?:\\3(20\\d\\d|\\d\\d))?(?![\\d:]|\\s*(?:am|pm)|\\3\\d)', 'gi');
		while ((m = re.exec(line))) {
			var a = +m[2], b = +m[4], dot = m[3] !== '/';
			if (dot && !m[5] && !(m[1] && m[3] === '.') && !(m[3] === '.' && line.slice(0, m.index).trim() === '' && b <= 12 && m[4].length <= 2 && !(m[4] === '30' || m[4] === '00'))) { continue; }
			if ((a > 12 && b > 12) || !a || !b) { continue; }
			var lead = m[0].match(/^[^\w]/) && !/^\d/.test(m[0]) && !/^[a-z]/i.test(m[0]) ? 1 : 0;
			var o = { num: [a, b], y: m[5] ? +m[5] + (m[5].length < 3 ? 2000 : 0) : 0, wd: m[1], more: [] };
			if (!taken(m.index, m.index + m[0].length)) { o.at = m.index + lead; o.len = m[0].length - lead; out.push(o); }
			if (a > 12) { order.d++; } else if (b > 12) { order.m++; }
		}
		re = new RegExp('\\b' + W + N + J + R + '\\s*(?:of\\s+)?-?' + M + Y, 'gi');
		while ((m = re.exec(line))) { add(m, { wd: m[1], d: +m[2], more: (m[3].match(/\d+/g) || []).map(Number), to: m[4] ? +m[4] : 0, m: MON[m[5].toLowerCase()], y: m[6] ? +m[6] + (m[6].length < 3 ? 2000 : 0) : 0 }); }
		re = new RegExp('\\b' + W + M + '\\s*' + N + '(?!\\d|:|\\s*(?:am|pm))' + J + R + Y, 'gi');
		while ((m = re.exec(line))) { add(m, { wd: m[1], m: MON[m[2].toLowerCase()], d: +m[3], more: (m[4].match(/\d+/g) || []).map(Number), to: m[5] ? +m[5] : 0, y: m[6] ? +m[6] + (m[6].length < 3 ? 2000 : 0) : 0 }); }
		re = /\b(tonight|today|tomorrow|tmrw|(?:next|this)\s+(sun|mon|tue|wed|thu|fri|sat)[a-z]*)\b/gi;
		while ((m = re.exec(line))) { add(m, { rel: m[1].toLowerCase(), wd2: m[2], more: [] }); }
		return out.sort(function (a, b) { return a.at - b.at; });
	}
	/* "on sale 5 Jan 10am" is not the show's date */
	function takeOnsale(line) {
		var m = line.match(new RegExp('\\b(?:tickets\\s+)?(?:go(?:es)?\\s+)?on[- ]sale\\s*(?:from|at|:)?\\s*((?:(?:sun|mon|tue|wed|thu|fri|sat)[a-z]*\\.?,?\\s+)?(?:\\d{1,2}(?:st|nd|rd|th)?\\s+' + M + '|' + M + '\\s+\\d{1,2}(?:st|nd|rd|th)?(?!\\d)|\\d{1,2}/\\d{1,2}(?:/\\d{2,4})?|(?:sun|mon|tues?|wed(?:nes)?|thu(?:rs)?|fri|sat(?:ur)?)(?:day)?\\b|tomorrow))\\s*(?:at|,|@)?\\s*(\\d{1,2}(?:[:.]\\d\\d)?\\s*(?:am|pm)|\\d{1,2}[:.]\\d\\d|noon)?', 'i'));
		return m ? { text: m[0], date: m[1], time: m[4] || '', at: m.index } : null;
	}
	var isCountry = function (t) { return CC[fold(t)] || (/^[A-Z]{2,3}$/.test(t.trim()) && CODES[t.trim()]) || ''; };

	function read(text, opt) {
		opt = opt || {};
		var now = opt.today || iso(new Date().getFullYear(), new Date().getMonth() + 1, new Date().getDate());
		var own = {}; (opt.shows || []).forEach(function (s) { if (s.venue) { own[fold(s.venue)] = s; } });
		var ownKeys = Object.keys(own).sort(function (a, b) { return b.length - a.length; });
		var order = { d: 0, m: 0 }, ignored = [], all = {}, blocks = [], heading = '', headCC = '', headYear = 0, cur = null;

		/* 1. Which text belongs to which date */
		text.replace(/\r/g, '').replace(/\u00a0/g, ' ').replace(/\t/g, ' | ').split(/\n|;/).forEach(function (raw) {
			var line = raw.replace(/^[\s*•·>\-–—]+/, '').replace(/^\d{1,2}[.)]\s+(?=[a-z])/i, '').trim();
			if (!line) { if (cur && cur.rest) { cur.done = true; } return; }
			var sale = takeOnsale(line), hid = line;
			if (sale) { hid = line.replace(sale.text, function (x) { return x.replace(/[^\s]/g, '\u0001'); }); }
			var ds = dates(hid, order);
			if (!ds.length) {
				var cc = isCountry(line.replace(/[:\s]+$/, '')), yr = line.match(/^(?:tour\s+)?(20\d\d)\s*:?$/i);
				if (cc) { headCC = cc; cur = null; return; }
				if (yr) { headYear = +yr[1]; cur = null; return; }
				if (/^(all|every|each)\b/i.test(line)) { all.line = (all.line ? all.line + ' ' : '') + line.replace(/^(all|every|each)\s+(shows?|nights?|dates?|gigs?)?\s*:?/i, ''); return; }
				if (cur && !cur.done) { cur.text += (cur.rest ? ' | ' : ' ') + line; cur.rest = true; cur.src += '\n' + raw.trim(); return; }
				ignored.push(line); cur = null; return;
			}
			ds.forEach(function (d, i) {
				var before = i ? '' : line.slice(0, d.at), after = line.slice(d.at + d.len, ds[i + 1] ? ds[i + 1].at : undefined);
				// "Paris 14 May, London 16 May": the words before each date belong to it
				if (ds.length > 1 && line.slice(0, ds[0].at).trim() && !line.slice(ds[ds.length - 1].at + ds[ds.length - 1].len).replace(/[\s,.|]/g, '')) { before = line.slice(i ? ds[i - 1].at + ds[i - 1].len : 0, d.at); after = ''; }
				var t = (before + ' | ' + after).trim();
				cur = { d: d, text: t, rest: !!t.replace(/[\s|,.:\-–—]/g, ''), src: ds.length > 1 ? (before + line.slice(d.at, d.at + d.len) + after).trim() : raw.trim(), cc: headCC, hy: headYear, written: line.slice(d.at, d.at + d.len).trim() };
				blocks.push(cur);
			});
		});
		// "14 May, 16 May Rogers Arena": dates with no words borrow the next one's
		for (var b = blocks.length - 2; b >= 0; b--) { if (!blocks[b].text.replace(/[\s|,.&+:\-–—]|and/gi, '') && blocks[b].src !== blocks[b + 1].src && blocks[b + 1].text) { blocks[b].text = blocks[b + 1].text; } }

		var dmy = order.d === order.m ? (opt.order || 'dmy') !== 'mdy' : order.d > order.m, unsure = false, last = '', shows = [];
		function resolve(d, hy, base) {
			if (d.rel) {
				if (/^(tonight|today)/.test(d.rel)) { return now; }
				if (/^t/.test(d.rel) && !/^this/.test(d.rel)) { return shift(now, 1); }
				var w = WD.indexOf(d.wd2.toLowerCase()), n = (w - when(now).getDay() + 7) % 7 || 7; return shift(now, n);
			}
			if (d.num) {
				var flip = d.num[0] > 12 ? true : d.num[1] > 12 ? false : dmy;
				d.d = flip ? d.num[0] : d.num[1]; d.m = flip ? d.num[1] : d.num[0];
				if (d.num[0] <= 12 && d.num[1] <= 12 && d.num[0] !== d.num[1] && !order.d && !order.m) { d.either = true; }
			}
			var y = d.y || hy; if (y) { return iso(y, d.m, d.d); }
			var y0 = +now.slice(0, 4), first = '', i, t;
			for (i = 0; i < 3; i++) { t = iso(y0 + i, d.m, d.d); if (t && t >= (base && base > now ? shift(base, -60) : now)) { if (!first) { first = t; } if (!d.wd || WD[when(t).getDay()] === d.wd.toLowerCase()) { return t; } } }
			return first;
		}

		/* 2. What the words around each date say */
		blocks.forEach(function (bl) {
			var s = { venue: '', city: '', region: '', cc: '', doors: '', time: '', status: 'on', said: false, onsale: '', price: '', url: '', age: '', support: '', notice: '', type: 'show', end: '', ask: [], src: bl.src, written: bl.written }, d = bl.d;
			s.date = resolve(d, bl.hy, last); if (!s.date) { s.ask.push({ k: 'date', q: '“' + bl.written + '” isn’t a real date. Which day is it?' }); }
			if (s.date && d.wd && WD[when(s.date).getDay()] !== d.wd.toLowerCase()) { s.ask.push({ k: 'weekday', q: 'weekday', wd: d.wd.toLowerCase() }); }
			if (s.date && d.y && s.date < now) { s.past = true; }
			if (d.either) { unsure = true; s.either = d.num; }
			if (s.date) { last = s.date; }
			var t = ' ' + bl.text + ' ', take = function (re, fn) { t = t.replace(re, function () { var r = fn.apply(null, arguments); return r === false ? arguments[0] : ' | '; }); };
			var sale = takeOnsale(t);
			if (sale) { var od = dates(/^(?:sun|mon|tue|wed|thu|fri|sat)[a-z]*$/i.test(sale.date.trim()) ? 'next ' + sale.date.trim() : sale.date, { d: 0, m: 0 })[0], tt = sale.time.match(/(\d{1,2})(?:[:.](\d\d))?\s*(am|pm)?/i); if (od) { s.onsale = resolve(od, 0, '') + (tt ? ' ' + clock(tt[1], tt[2], tt[3], 'exact') : /noon/i.test(sale.time) ? ' 12:00' : ''); s.status = 'soon'; s.said = true; } t = t.replace(sale.text, ' | '); }
			if (all.line) { t += ' | ' + all.line; }
			take(/https?:\/\/[^\s|]+|\bwww\.[^\s|]+/gi, function (x) { s.url = s.url || x.replace(/[).,]+$/, ''); });
			var T = '(\\d{1,2})(?:[:.h](\\d\\d))?\\s*(am|pm)?(?![\\d%+])';
			take(new RegExp('\\b(?:doors?|dr)\\s*(?:open|at|:|@)?\\s*' + T, 'gi'), function (x, h, m, ap) { s.doors = s.doors || clock(h, m, ap); });
			take(new RegExp('\\b' + T.replace('?(?![', '(?![').replace('(am|pm)', '(am|pm)?') + '\\s*doors?\\b', 'gi'), function (x, h, m, ap) { s.doors = s.doors || clock(h, m, ap); });
			take(new RegExp('\\b(?:shows?|starts?|on ?stage|stage time|music|set)\\s*(?:at|:|@|time)?\\s*' + T, 'gi'), function (x, h, m, ap) { s.time = s.time || clock(h, m, ap); });
			take(/(?:\bfrom\s+)?(?:[£$€¥]|(?:CA|A|US|NZ|C|R|MX)\$|SEK|DKK|NOK|CHF)\s?\d[\d.,]*(?:\s*(?:-|–|to)\s*[£$€]?\s?\d[\d.,]*)?|\b\d+(?:[.,]\d\d)?\s?(?:€|£|SEK|DKK|NOK|CHF|EUR|GBP|USD|CAD)(?![a-z])/gi, function (x) { s.price = s.price || x.trim().replace(/[.,]$/, ''); });
			take(new RegExp('(?:^|[^\\d.\\w])@?\\s*(?:(\\d{1,2})[:.h](\\d\\d)\\s*(am|pm)?|(\\d{1,2})\\s*(am|pm))(?![\\d\\w]|\\s+club)', 'gi'), function (x, h, m, ap, h2, ap2) { var c = clock(h || h2, m, ap || ap2); if (!c) { return false; } if (!s.time) { s.time = c; } });
			if (!s.time) { take(/\bat\s+(\d{1,2})(?=\s*(?:\||$|,))/gi, function (x, h) { var c = +h > 4 && +h < 12 ? clock(h, 0, 'pm') : ''; if (!c) { return false; } s.time = c; }); }
			take(/\b(?:sold[- ]?out|s\/o)\b!*/gi, function () { s.status = 'out'; s.said = true; });
			take(/\b(?:cancell?ed)\b/gi, function () { s.status = 'cancelled'; s.said = true; });
			take(/\bpostponed\b/gi, function () { s.notice = 'postponed'; });
			take(/\b(?:nearly|almost)\s+(?:sold[- ]?out|gone|full)\b|\b(?:low|last|final|limited|few)\s+(?:tickets?|tix)(?:\s+(?:left|remaining))?\b|\bselling fast\b|\b(\d{1,2})\s?%\s*(?:left|remaining|sold)\b/gi, function (x) { s.status = 'near'; s.said = true; });
			// "nearly sold out" loses "sold out" to the line above
			t = t.replace(/\b(?:nearly|almost)\s*\|/gi, function () { s.status = 'near'; return ' | '; });
			take(/\bpre[- ]?sale\b(?:\s+(?:now|on))?/gi, function () { if (!s.said) { s.status = 'pre'; s.said = true; } });
			take(/\b(?:coming soon|on sale soon|tickets?\s+(?:soon|tba|tbc)|not on sale(?: yet)?)\b/gi, function () { if (!s.said) { s.status = 'soon'; s.said = true; } });
			take(/\b(?:tickets?\s+)?on[- ]sale(?:\s+now)?\b/gi, function () { if (!s.said) { s.status = 'on'; s.said = true; } });
			take(/\b(?:extra|second|2nd|added|additional)\s+(?:shows?|dates?|night)(?:\s+added)?\b/gi, function () { s.notice = s.notice || 'extra'; });
			take(/\b(?:just added|new date|new show)\b/gi, function () { s.notice = s.notice || 'added'; });
			take(/\bmatin[eé]e\b/gi, function () { s.notice = s.notice || 'matinee'; });
			take(/\b(?:hometown|homecoming)(?:\s+(?:show|gig))?\b/gi, function () { s.notice = s.notice || 'home'; });
			take(/\bfree(?:\s+(?:entry|show|gig))\b/gi, function () { s.notice = s.notice || 'free'; });
			take(/\ball ages\b/gi, function () { s.age = 'All ages'; });
			take(/\b(1[4-9]|21)\s?\+(?!\d)|\bover[- ]?(18|21)s?\b/gi, function (x, a, b) { s.age = (a || b) + '+'; });
			take(/(?:\bw\/\s*|\bwith\s+(?:support\s+from\s+|special guests?\s+)?|\bsupport(?:\s+from|\s+by|:)\s*|\bsupporting\s+|\bopening for\s+)([^|,;()]+)/gi, function (x, n) { s.support = n.trim(); if (/supporting|opening for/i.test(x)) { s.as = 'support'; } });
			// chatter around the facts
			t = t.replace(/(^|[|,.]\s*|^\s+)(?:(?:ok|okay|so|hey|hi|yo|um+|and|then|also|plus|next|yeah|right|we(?:['’]re| are)?|i(?:['’]m| am)?|it(?:['’]?s| is)|its|that(?:['’]?s| is)|there(?:['’]?s| is)|got|have|a|play(?:ing)?|doing|gig|show|at|in|on|for)\s+)+(?=[^|]*[a-z])/gi, function (x, a) { return !/\bSo\s+$/.test(x) && /\b(ok|okay|so|hey|yo|we|we['’]re|i['’]?m|its|it['’]s|playing|play|then|got|that['’]?s|there['’]?s|gig|show|at|in)\b/i.test(x) ? a : x; });
			t = t.replace(/\|\s*(?:ok|okay|so|hey|then|and|also|yeah|its|it['’]s|on|at)(?:\s+(?:so|then|its|it['’]s))*\s*(?=\|)/gi, '| '); t = t.replace(/^\s*(?:ok|okay|so|hey|then|and|also|yeah)(?:\s+(?:so|then|and))*\s*\|/i, ' | ');
			take(/\btb[acd]\b/gi, function () {}); take(/\b(?:\d|two|three|four|five)\s+nights?\b(?:\s+(?:at|in)\b)?/gi, function () {});
			take(/\b(?:tickets?|tix|info|gig|headline)\b:?/gi, function (x) { return /gig/i.test(x) && !/^\s*\|/.test(x) ? undefined : undefined; });
			t = t.replace(/\u0001/g, '');

			place(s, t, bl.cc);
			if (FEST.test(s.venue)) { s.type = 'festival'; }
			if (d.to && s.date) {
				var e = iso(+s.date.slice(0, 4), +s.date.slice(5, 7), d.to);
				if (s.type === 'festival' || !e || e <= s.date) { s.end = e > s.date ? e : ''; if (s.end) { s.ask.push({ k: 'play', q: 'Which day do you play?' }); } } else { for (var x = shift(s.date, 1); x <= e; x = shift(x, 1)) { d.more.push(+x.slice(8)); } s.run = true; }
			}
			shows.push(s);
			d.more.forEach(function (n) { var c = JSON.parse(JSON.stringify(s)); c.date = iso(+s.date.slice(0, 4), +s.date.slice(5, 7), n); c.ask = c.ask.filter(function (a) { return a.k !== 'weekday' && a.k !== 'date'; }); if (c.date) { shows.push(c); last = c.date; } });
		});

		function find(name, reg, cc) {
			var k = fold(name); k = NICK[k] && CITY[NICK[k]] ? NICK[k] : k; var l = CITY[k] || CITY[k.replace(/^st /, 'saint ')] || CITY[k.replace(/^saint /, 'st ')]; if (!l) { return null; }
			if (reg) { l = l.filter(function (c) { return c.cc === reg[0] && (!reg[1] || c.ad === reg[1]); }); } else if (cc) { l = l.filter(function (c) { return c.cc === cc; }); }
			return l.length ? l : null;
		}
		function region(w) { var t2 = w.trim(); return ST[t2] || STN[fold(t2)] || null; }
		/* Venue, city and country from the leftover words */
		function place(s, t, hcc) {
			var seg = t.split(/\s*[|,()\[\]·•@]\s*|\s+[-–—]+\s+|\s+(?:at|in)\s+/i).map(function (x) { return x.replace(/^[\s\-–—:.&+]+|[\s\-–—:&+]+$/g, '').replace(/\s+(?:on|at|in|then|and|then we['’]re|for)(?:\s+the)?$/i, '').replace(/^(?:the|on|at|in|on the|then|and|then we['’]re)$/i, ''); }).filter(Boolean), reg = null, cc = '', got = null, i, w;
			// countries and states said on their own, right to left
			for (i = seg.length - 1; i >= 0 && seg.length > 1; i--) {
				if (seg[i] === 'LA' && !find(seg[i - 1] || '', ST.LA) && !tail(seg[i - 1] || '', ST.LA)) { continue; } // the city, not Louisiana or Laos
				var r = region(seg[i]), c = isCountry(seg[i]);
				if (r && c && !reg && !cc) { // "CA" is California or Canada, "DE" is Delaware or Germany: the city decides
					var prev = seg[i - 1] || '', as = find(prev, r) || tail(prev, r), ac = find(prev, null, c) || tail(prev, null, c);
					if (as && !(ac && (ac[0] || ac).pop > (as[0] || as).pop)) { reg = r; } else { cc = c; } seg.splice(i, 1);
				} else if (r && !reg && !(CITY[fold(seg[i])] && seg[i].length > 2)) { reg = r; seg.splice(i, 1); } else if (c && !cc && !(CITY[fold(seg[i])] && seg.length < 3 && !/^[A-Z]{2,3}$/.test(seg[i]) && c !== 'IE')) { cc = c; seg.splice(i, 1); }
			}
			// "Portland OR", "Paris France"
			if (!reg && !cc) { for (i = 0; i < seg.length; i++) { w = seg[i].match(/^(.+)\s+([A-Z]{2,3}|[A-Z][a-z]+)$/); if (w) { var r2 = ST[w[2]], c2 = isCountry(w[2]), hit = r2 && (find(w[1], r2) || tail(w[1], r2)); if (hit) { reg = r2; seg[i] = w[1]; break; } if (c2 && (find(w[1], null, c2) || tail(w[1], null, c2))) { cc = c2; seg[i] = w[1]; break; } } } }
			s.cc = cc || (reg ? reg[0] : '');
			// a venue you've played before settles it, unless the text names another city
			for (i = 0; i < ownKeys.length; i++) {
				var k = ownKeys[i], ix = seg.findIndex(function (x) { return (' ' + fold(x) + ' ').indexOf(' ' + k + ' ') >= 0; });
				if (ix >= 0) { var left = fold(seg[ix]).replace(k, '').trim(), others = seg.filter(function (x, n) { return n !== ix; }).concat(left ? [left] : []), o = own[k], ok = !others.length || others.some(function (x) { return fold(x).indexOf(fold(o.city)) >= 0; }); if (ok) { s.venue = o.venue; s.city = o.city; s.cc = o.cc; s.known = true; return; } }
			}
			var hint = cc || (reg ? '' : ''), cand = -1;
			// "Seattle, Paramount": both are cities, and the bigger one is meant
			for (i = seg.length - 1; i >= 0; i--) { var g2 = find(seg[i], reg, hint); if (g2 && !(seg.length > 1 && g2[0].pop < 30 && !reg && !cc && VENUE.test(seg[i])) && (!got || g2[0].pop > got[0].pop * 2)) { got = g2; cand = i; } }
			if (cand >= 0) { s.city = pickCity(s, got, seg[cand]); seg.splice(cand, 1); s.venue = seg.shift() || ''; }
			else {
				var hitAt = -1, tl = null; for (i = seg.length - 1; i >= 0 && !tl; i--) { tl = tail(seg[i], reg, hint); hitAt = i; }
				if (tl) { s.city = pickCity(s, tl.list, tl.word); seg[hitAt] = tl.rest; s.venue = seg.shift() || ''; if (!s.venue && tl.rest === '') { s.venue = ''; } }
				else {
					var fz = null, lw; for (i = seg.length - 1; i >= 0 && !fz; i--) { fz = near(seg[i], cc || hcc); if (fz) { hitAt = i; } }
					// "Rogers Arena Vancuover": the misspelt city is the last word
					for (i = seg.length - 1; i >= 0 && !fz; i--) { lw = seg[i].match(/^(.*\S)\s+(\S+)$/); if (lw && VENUE.test(lw[1]) && !VENUE.test(lw[2])) { fz = near(lw[2], cc || hcc); if (fz) { seg.splice(i, 1, lw[1], lw[2]); hitAt = i + 1; } } }
					if (fz && (seg.length > 1 || !VENUE.test(seg[hitAt]))) { s.city = fz.name; s.cc = fz.cc; s.ask.push({ k: 'typo', q: '“' + seg[hitAt] + '”: did you mean ' + fz.name + '?', from: seg[hitAt], to: fz.name }); seg.splice(hitAt, 1); s.venue = seg.shift() || ''; }
					else { s.venue = seg.shift() || ''; if (seg.length && !VENUE.test(seg[0])) { s.city = seg.shift(); } if (s.venue && s.city && VENUE.test(s.city) && !VENUE.test(s.venue)) { var sw = s.venue; s.venue = s.city; s.city = sw; } if (s.city) { s.newCity = true; } if (reg && !s.cc) { s.cc = reg[0]; } }
				}
			}
			s.extra = seg.filter(function (x) { return x.length > 1 && !/^(and|the|live|show)$/i.test(x); });
			s.reg = reg; s.hcc = hcc;
		}
		/* A city at the end or start of a phrase: "Rogers Arena Vancouver", "Vancouver Rogers Arena", "Manchester Arena" */
		function tail(str, reg, cc) {
			var w = str.split(' '), n, a, b, l, min = reg || cc ? 0 : 60;
			for (n = Math.min(4, w.length - 1); n > 0; n--) { b = w.slice(-n).join(' '); l = find(b, reg, cc); if (l && l[0].pop >= min && /^[A-Z\d]|^[a-z]/.test(b) && !(n === 1 && VENUE.test(b))) { return { list: l, 0: l[0], pop: l[0].pop, word: b, rest: w.slice(0, -n).join(' ') }; } }
			for (n = Math.min(4, w.length - 1); n > 0; n--) { a = w.slice(0, n).join(' '); l = find(a, reg, cc); if (l && l[0].pop >= (min ? 100 : 0) && !(n === 1 && VENUE.test(a))) { b = w.slice(n).join(' '); return { list: l, 0: l[0], pop: l[0].pop, word: a, rest: GENERIC.test(b) && !/^o2 /i.test(b) ? str : b }; } }
			return null;
		}
		function pickCity(s, list, word) { s.choices = list; s.cityWord = word; return list[0].name; }
		function near(str, cc) {
			var k = fold(str); if (k.length < 5 || / .* /.test(k)) { return null; } var best = null, key, l;
			for (key in CITY) { l = CITY[key][0]; if (key[0] === k[0] && Math.abs(key.length - k.length) < 2 && l.pop >= 100 && (!cc || l.cc === cc) && (!best || l.pop > best.pop) && one(k, key)) { best = l; } }
			return best;
		}
		function one(a, b) { // one letter wrong, missing, extra or swapped
			var i = 0, j = a.length - 1, l = b.length - 1; while (i < a.length && a[i] === b[i]) { i++; } while (j >= i && l >= i && a[j] === b[l]) { j--; l--; }
			return (j - i < 1 && l - i < 1) || (j - i === 1 && l - i === 1 && a[i] === b[l] && a[j] === b[i]);
		}

		/* 3. Same city name in two countries: go by the heading, then by the shows either side */
		var sure = shows.map(function (s) { return s.cc || s.hcc || (s.choices && (s.choices.length === 1 || s.choices[0].pop > 12 * s.choices[1].pop) ? s.choices[0].cc : ''); });
		shows.forEach(function (s, i) {
			if (!s.choices) { if (!s.cc && s.hcc) { s.cc = s.hcc; } return; }
			var l = s.choices, by = s.cc || s.hcc, c = l[0], alt;
			if (by) { c = l.filter(function (x) { return x.cc === by; })[0] || l[0]; }
			else if (l.length > 1) {
				var around = [sure[i - 1], sure[i + 1]].filter(Boolean), same = around.length > 1 && around.every(function (x) { return x === around[0]; }) ? around[0] : '';
				alt = same && l.filter(function (x) { return x.cc === same; })[0];
				if (alt && alt.pop > 60 && alt !== l[0]) { c = alt; s.ask.push({ k: 'city', q: 'Which ' + c.name + '?', opts: [c, l[0]] }); }
				else if (l[1].pop > l[0].pop * .3 && l[1].pop > 60) { var o2 = l.filter(function (x) { return x !== l[0] && (x.cc !== l[0].cc || x.ad !== l[0].ad); })[0]; if (o2 && !(same && l[0].cc === same && o2.cc !== same)) { s.ask.push({ k: 'city', q: 'Which ' + c.name + '?', opts: [c, o2] }); } }
			}
			s.city = c.name; s.cc = c.cc; s.region = c.ad; delete s.choices;
		});
		var seen = {};
		shows.forEach(function (s) {
			if (!s.venue) { s.ask.push({ k: 'venue', q: s.city ? 'Which venue in ' + s.city + '?' : 'Where is this one?' }); }
			else if (!s.city) { s.ask.push({ k: 'where', q: 'Which city is ' + s.venue + ' in?' }); }
			if (s.venue && !s.known && s.venue === s.venue.toLowerCase()) { s.venue = s.venue.replace(/(^|[\s\-/(])([a-z])/g, function (x, a, b) { return a + b.toUpperCase(); }).replace(/ (Of|And|The|On|In|At|De|La)(?= )/g, function (x) { return x.toLowerCase(); }); }
			var key = s.date + fold(s.venue); if (seen[key]) { s.dupe = true; } seen[key] = 1;
			if ((opt.shows || []).some(function (o) { return o.date === s.date && fold(o.venue) === fold(s.venue) && s.venue; })) { s.have = true; }
			delete s.choices; delete s.reg; delete s.hcc; delete s.cityWord;
		});
		shows.sort(function (a, b) { return a.date < b.date ? -1 : a.date > b.date ? 1 : 0; });
		return { shows: shows, ignored: ignored, order: dmy ? 'dmy' : 'mdy', askOrder: unsure };
	}
	/* For the city box: places that start with what was typed, biggest first */
	read.cities = function (q, n) {
		var k = fold(q), out = [], key; if (k.length < 2) { return out; } if (NICK[k] && CITY[NICK[k]]) { out.push(CITY[NICK[k]][0]); }
		for (key in CITY) { if (key.indexOf(k) === 0) { CITY[key].forEach(function (c) { if (out.indexOf(c) < 0) { out.push(c); } }); } }
		return out.sort(function (a, b) { return b.pop - a.pop; }).slice(0, n || 6);
	};
	read.fold = fold;
	return read;
})();
if (typeof module !== 'undefined') { module.exports = lamtdRead; }
