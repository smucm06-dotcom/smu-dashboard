<script>
// Everything above the records table, and the five cards in the banner, is worked out here from one download, so
// changing a filter is instant and does not reload the page. It follows the ECCE design: each school's findings
// come from its latest visit, and the department's responses are read point by point.
// The date filter applies to visits only: SMU reports and the department's responses always count.
(function () {
  'use strict';

  var page = document.getElementById('psrpPage');

  // A reply's photos, submitted with it on the page: small squares that open the photo in a new tab.
  function replyImages(ids) {
    if (!ids || !ids.length) return '';
    return '<small class="rlab">Photos</small><span class="resp-imgs">' + ids.map(function (id, i) {
      var url = esc(page.dataset.imageUrl.replace('__id__', id));
      return '<a href="' + url + '" target="_blank" rel="noopener" title="Photo ' + (i + 1) + '"><img src="' + url + '" alt="Photo ' + (i + 1) + ' of the reply" loading="lazy"></a>';
    }).join('') + '</span>';
  }
  // The photos of a set of response rows, each once (every row of a report carries the report's photos).
  function photosOf(rows, field) {
    var seen = {}, ids = [];
    rows.forEach(function (r) { (r[field || 'im'] || []).forEach(function (id) { if (!seen[id]) { seen[id] = 1; ids.push(id); } }); });
    return ids;
  }
  // A reply's evidence PDFs, submitted with it on the page: links that open the PDF in a new tab.
  function replyPdfs(ids) {
    if (!ids || !ids.length) return '';
    return '<small>Evidence (PDF)</small><span class="resp-pdfs">' + ids.map(function (id, i) {
      var url = esc(page.dataset.evidenceUrl.replace('__id__', id));
      return '<a href="' + url + '" target="_blank" rel="noopener">Evidence PDF ' + (i + 1) + '</a>';
    }).join('') + '</span>';
  }

  var ALL = [], META = { minKey: 0, maxKey: 0, respMax: '', reports: [], topics: {} }, EXTRA = [], TL = {}, loaded = false;

  var RT = [
    { id: 'fixed', label: 'Says fixed or acted', sub: 'Put right, or action taken on staff', sw: 'r-fixed', badge: 'b-good' },
    { id: 'plan', label: 'Work pending or promised', sub: 'Repairs, funds, furniture or posts awaited', sw: 'r-plan', badge: 'b-mute' },
    { id: 'disp', label: 'Says no problem, or gives a reason', sub: 'Already fine, staff on leave, wedding season', sw: 'r-disp', badge: 'b-warn' },
    { id: 'other', label: 'No action stated', sub: 'Outsourced school, or the point is not answered', sw: 'r-nota', badge: 'b-crit' }
  ];
  var RTI = {}; RT.forEach(function (t) { RTI[t.id] = t; });

  function has(v, c) { return v.iss.indexOf(c) >= 0; }
  // The school was open on the visit day (not "School closed").
  function open_(v) { return v.fn !== 2; }
  var FIND = [
    { id: 'furn', label: 'Not enough furniture for children', why: 'Children sit on the floor' },
    { id: 'clean', label: 'Classroom not clean', why: 'Hygiene' },
    { id: 'water', label: 'No clean drinking water', why: 'Health risk' },
    { id: 'attend', label: 'Low child attendance', why: 'Children not coming' },
    { id: 'toilet', label: 'Toilet unusable or dirty', why: 'Health and safety' },
    { id: 'teach', label: 'No teaching materials', why: 'Kits, charts, books' },
    { id: 'teacher', label: 'Teacher absent or careless', why: 'Teaching suffers' },
    { id: 'nofn', label: 'ECCE classroom not working', why: 'Room not in use' },
    { id: 'fans', label: 'Not enough fans or ventilation', why: 'Heat' },
    { id: 'locked', label: 'ECCE classroom found closed or locked', why: '' },
    { id: 'schclosed', label: 'Whole school closed on the visit day', why: '' },
    { id: 'poorcl', label: 'Cleanliness rated "poor"', why: '', base: function (v) { return !!v.cl; }, f: function (v) { return v.cl === 'P'; } },
    { id: 'nostat', label: 'No stationery for children', why: '', base: function (v) { return v.sta !== null && v.sta !== undefined; }, f: function (v) { return v.sta === 0; } }
  ];
  FIND.forEach(function (f) { if (!f.f) f.f = (function (id) { return function (v) { return has(v, id); }; })(f.id); });
  var FI = {}; FIND.forEach(function (f) { FI[f.id] = f; });
  var TILES = ['furn', 'clean', 'water', 'attend', 'toilet', 'teach', 'teacher', 'nofn'];
  var OTHER = ['fans', 'locked', 'schclosed', 'poorcl', 'nostat'];
  var FAC = [['kits', 'ECCE learning kits'], ['seat', 'Child-sized chairs and tables'], ['charts', 'Charts and posters'], ['tmat', 'Teaching materials (flashcards, blocks, books, toys)'],
    ['water', 'Clean drinking water'], ['toilet', 'Children\'s toilet'], ['fans', 'Fans or ventilation'], ['cleaning', 'Room cleaned']];
  var PROM = [
    { k: 'furn', label: 'Enough furniture' }, { k: 'clean', label: 'Classroom clean' }, { k: 'water', label: 'Clean drinking water' },
    { k: 'attend', label: 'Children attending well' }, { k: 'toilet', label: 'Toilet usable and clean' }, { k: 'teach', label: 'Teaching materials present' },
    { k: 'teacher', label: 'Teacher present and doing the job' }, { k: 'fans', label: 'Enough fans or ventilation' }, { k: 'nofn', label: 'ECCE classroom working' }
  ];
  var TOPICS = ['toilet', 'clean', 'water', 'attend', 'furn', 'teach', 'build', 'teacher', 'fans', 'locked', 'other'];

  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function n(x) { return Number(x).toLocaleString('en-US'); }
  function pct(a, b) { if (!b) return 0; var p = a / b * 100; return p > 0 && p < 0.5 ? '<1' : p > 99.5 && p < 100 ? '>99' : Math.round(p); }
  function pl(c, one, many) { return n(c) + ' ' + (c === 1 ? one : many); }
  function dl(iso) { if (!iso) return ''; var p = iso.split('-'); return Number(p[2]) + ' ' + MN[Number(p[1]) - 1] + ' ' + p[0]; }
  function ml(iso) { var p = iso.split('-'); return MN[Number(p[1]) - 1] + ' ' + p[0]; }
  function days(a, b) { return Math.round((new Date(b) - new Date(a)) / 864e5); }
  function median(a) { if (!a.length) return null; a = a.slice().sort(function (x, y) { return x - y; }); var m = Math.floor(a.length / 2); return a.length % 2 ? a[m] : Math.round((a[m - 1] + a[m]) / 2); }
  function andList(a) { return a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' and ' + a[a.length - 1]; }
  function monthsText(ds) { var m = []; ds.forEach(function (d) { var x = ml(d); if (m.indexOf(x) < 0) m.push(x); }); return andList(m); }
  function dateText(ds) {
    if (!ds.length) return '';
    var a = ml(ds[0]), b = ml(ds[ds.length - 1]);
    return a === b ? 'in ' + a : 'from ' + a + ' to ' + b;
  }

  /* Dates: the filter keeps the visits made between From and To. */
  function keyToISO(k) { var s = String(k); return s.slice(0, 4) + '-' + s.slice(4, 6) + '-' + s.slice(6, 8); }
  function isoToKey(s) { return s ? Number(s.replace(/-/g, '')) : 0; }
  function keyLabel(k) { return dl(keyToISO(k)); }
  function fullRange() { return state.from === META.minKey && state.to === META.maxKey; }
  function rangeText() { return keyLabel(state.from) + ' to ' + keyLabel(state.to); }

  /* Per-school fields that depend on the visits in the date range */
  function derive() {
    ALL.forEach(function (s) {
      s.v = s.av.filter(function (v) { var k = isoToKey(v.dt); return k >= state.from && k <= state.to; });
      s.V = s.v.length ? s.v[s.v.length - 1] : null;
      s.f = s.V ? FIND.filter(function (x) { return x.f(s.V); }).map(function (x) { return x.id; }) : [];
    });
  }

  var state = { district: $('f-district').value, from: isoToKey($('f-from').value), to: isoToKey($('f-to').value), show: 'all', filter: '', sel: null, sort: 'visited', dir: -1, all: false };
  function scoped() { return ALL.filter(function (s) { return !state.district || s.d === state.district; }); }
  function where() { return state.district ? ' in ' + state.district : ''; }
  // Each point SMU raised, with its school (none for a school that is not in the department file).
  function respOf(list, noExtra) {
    var out = [];
    list.forEach(function (s) { s.r.forEach(function (r) { out.push({ r: r, s: s }); }); });
    if (!noExtra) EXTRA.forEach(function (r) { if (!state.district || r.d === state.district) out.push({ r: r, s: null }); });
    return out;
  }

  /* Summary */
  function summarise(list, noExtra) {
    var o = { total: list.length, visited: 0, visits: 0, dates: {}, find: {}, base: {}, issueSch: 0, fac: {}, facN: 0, re: 0, ta: 0, tb: 0, stuN: 0,
      pts: 0, respSch: {}, types: {}, top: {}, lags: [], sa: 0, saSch: {}, rds: {}, fuSch: {} };
    FIND.forEach(function (f) { o.find[f.id] = 0; o.base[f.id] = 0; });
    FAC.forEach(function (f) { o.fac[f[0]] = 0; });
    RT.forEach(function (t) { o.types[t.id] = 0; });
    TOPICS.forEach(function (t) { o.top[t] = { n: 0, sch: {}, t: {} }; RT.forEach(function (r) { o.top[t].t[r.id] = 0; }); });
    list.forEach(function (s) {
      if (!s.V) return;
      var v = s.V;
      o.visited++; o.visits += s.v.length;
      s.v.forEach(function (x) { o.dates[x.dt] = 1; });
      FIND.forEach(function (f) { if (!f.base || f.base(v)) o.base[f.id]++; });
      s.f.forEach(function (id) { o.find[id]++; });
      if (v.iss.length) o.issueSch++;
      if (v.fac) { o.facN++; v.fac.forEach(function (k) { o.fac[k]++; }); }
      if (open_(v) && v.re !== null && v.ta !== null) { o.stuN++; o.re += v.re; o.ta += v.ta; o.tb += Math.min(v.tb || 0, v.ta); }
    });
    respOf(list, noExtra).forEach(function (x) {
      var r = x.r, key = x.s ? x.s.k : r.e;
      o.pts++; o.respSch[key] = 1; o.types[r.t]++; if (r.rd) o.rds[r.rd] = 1;
      if (r.rd && r.dd) o.lags.push(days(r.rd, r.dd));
      if (r.sa) { o.sa++; o.saSch[key] = 1; }
      if (r.fu) o.fuSch[key] = 1;
      r.c.forEach(function (c) { var tp = o.top[c]; if (!tp) return; tp.n++; tp.t[r.t]++; tp.sch[key] = 1; });
    });
    o.lag2 = median(o.lags);
    o.dates = Object.keys(o.dates).sort(); o.rds = Object.keys(o.rds).sort();
    o.nResp = Object.keys(o.respSch).length; o.fu = Object.keys(o.fuSch).length; o.nSa = Object.keys(o.saSch).length;
    return o;
  }

  /* Revisits: the first and the latest visit, both with the school open */
  function revisitData(list) {
    var L = list.filter(function (s) { return s.v.length > 1 && open_(s.v[0]) && open_(s.V); });
    var rows = PROM.map(function (p) {
      var a = { row: p, n: 0, f: 0, l: 0, up: 0, same: 0, dn: 0 };
      L.forEach(function (s) {
        var f = !has(s.v[0], p.k), l = !has(s.V, p.k);
        a.n++; if (f) a.f++; if (l) a.l++;
        if (l && !f) a.up++; else if (f && !l) a.dn++; else a.same++;
      });
      return a;
    });
    var fi = 0, li = 0, better = 0, worse = 0, gaps = [];
    L.forEach(function (s) {
      var a = s.v[0].iss.length, b = s.V.iss.length; fi += a; li += b;
      if (b < a) better++; else if (b > a) worse++;
      gaps.push(days(s.v[0].dt, s.V.dt));
    });
    return { n: L.length, rows: rows, list: L, fi: fi, li: li, better: better, worse: worse, gap: median(gaps), all: list.filter(function (s) { return s.v.length > 1; }).length };
  }

  /* The five cards in the banner */
  function setCard(id, num, sub) {
    var el = $(id), info = $(id + '-sub');
    if (el) el.textContent = n(num);
    if (info && sub !== undefined) info.textContent = sub;
  }
  function renderFlow(o, rv) {
    var nd = state.district ? 1 : Object.keys(ALL.reduce(function (a, s) { a[s.d] = 1; return a; }, {})).length;
    setCard('c-total', o.total, ALL.length ? 'Department file' + (state.district ? '' : ', in ' + pl(nd, 'district', 'districts')) : 'No department file yet');
    setCard('c-visited', o.visited, o.visited ? pct(o.visited, o.total) + '% of total schools, ' + pl(o.visits, 'visit', 'visits') + ' ' + dateText(o.dates) : 'None yet');
    setCard('c-issues', o.issueSch, o.visited ? 'Schools with at least one issue at the latest visit, ' + pct(o.issueSch, o.visited) + '% of visited' : '');
    setCard('c-replied', o.nResp, o.pts ? 'Schools, on ' + pl(o.pts, 'point', 'points') + ' SMU raised' + (o.lag2 !== null ? '; usually within ' + pl(o.lag2, 'day', 'days') : '') : 'None in this selection');
    setCard('c-twice', rv.all, rv.all ? 'Schools SMU went back to, to see what changed on the ground' : 'No school visited twice here yet');
  }

  /* Impact cards */
  function renderImpact(o, rv) {
    var txt = o.nSa ? 'Includes action on staff (explanation letters, warnings or show-cause notices) at ' + pl(o.nSa, 'school', 'schools') + '. ' : '';
    if (o.types.plan) txt += n(o.types.plan) + ' more ' + (o.types.plan === 1 ? 'is' : 'are') + ' promised for later. ';
    txt += 'This is the department\'s own claim.';
    $('imp-1').innerHTML = '<span class="imp-tag">Impact</span><div class="imp-num">' + (o.pts ? n(o.types.fixed) + ' of ' + n(o.pts) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (o.pts ? 'points SMU raised were fixed or acted on, says the department' : 'No SMU report answered here yet') + '</b><small>' + (o.pts ? txt : '') + '</small></div>';
    var down = rv.li < rv.fi, card = $('imp-2');
    card.classList.toggle('neg', rv.n > 0 && !down);
    card.innerHTML = '<span class="imp-tag">' + (rv.n && !down ? 'Key finding' : 'Impact') + '</span><div class="imp-num">' + (rv.n ? n(rv.fi) + ' &rarr; ' + n(rv.li) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (rv.n ? 'issues found at the ' + pl(rv.n, 'school', 'schools') + ' SMU visited twice, first visit to latest' : 'No school visited twice here yet') + '</b><small>' +
      (rv.n ? n(rv.better) + ' had fewer issues at the latest visit, ' + n(rv.worse) + ' had more' + (rv.fi ? ' (' + (down ? 'down ' : 'up ') + Math.abs(Math.round((rv.li - rv.fi) / rv.fi * 100)) + '% overall)' : '') + '. Seen by SMU field teams, not claimed by the department.' : '') + '</small></div>';
  }

  function irow(label, c, max, of, filter) {
    return '<button type="button" class="irow"' + (filter ? ' data-filter="' + filter + '"' : '') + '><span>' + esc(label) + '</span><span class="bar"><i style="width:' + (max ? c / max * 100 : 0) + '%"></i></span><span class="num"><b>' + n(c) + '</b></span><span class="num pct">' + pct(c, of) + '%</span></button>';
  }
  function irowHead(a, b) { return '<div class="irow irow-h"><span>' + a + '</span><span></span><span class="num">' + b + '</span><span class="num">Share</span></div>'; }

  /* Issues */
  function renderIssues(o) {
    $('tiles').innerHTML = TILES.map(function (id) {
      var f = FI[id], c = o.find[id];
      return '<button type="button" class="tile" data-filter="f:' + f.id + '"><b>' + n(c) + '</b><span>' + esc(f.label) + '</span><small>' + esc(f.why) + ' &middot; ' + (o.visited ? pct(c, o.visited) + '% of visited' : 'no visits') + '</small></button>';
    }).join('');
    var mx = Math.max.apply(null, OTHER.map(function (id) { return o.find[id]; }).concat([1]));
    $('other-rows').innerHTML = irowHead('Finding', 'Schools') + OTHER.map(function (id) { var f = FI[id]; return irow(f.label, o.find[id], mx, f.base ? o.base[id] : o.visited, 'f:' + id); }).join('');
    $('fac-sub').textContent = o.facN ? 'Schools where the room has each item, out of ' + n(o.facN) + ' whose checklist was filled at the latest visit.' : 'No checklist filled in this selection.';
    $('fac-rows').innerHTML = irowHead('The ECCE room has', 'Schools') + FAC.map(function (f) { return irow(f[1], o.fac[f[0]], o.facN, o.facN, ''); }).join('');
    $('stu').innerHTML = o.stuN ? '<div><b>' + n(o.re) + '</b><span>children registered in ECCE classes</span></div><div><b>' + n(o.ta) + '</b><span>ECCE teachers assigned</span></div><div><b>' + pct(o.ta - o.tb, o.ta) + '%</b><span>of them present on the visit day</span></div>' : '';
  }

  /* Impact section */
  function renderChanged(o, list, rv) {
    $('ans-sub').textContent = o.pts ? 'The response sheet has ' + pl(o.pts, 'point', 'points') + ' SMU raised at ' + pl(o.nResp, 'school', 'schools') + (o.rds.length ? ' (SMU reports of ' + monthsText(o.rds) + ')' : '') + ', each with the department\'s response. Each point is counted once, by the kind of response it got. Click a group to see those schools on the map.' : 'No department response in this selection.';
    var tot = o.pts || 1;
    $('segbar').innerHTML = RT.map(function (t) {
      var c = o.types[t.id]; if (!c) return '';
      return '<i class="' + t.sw + '" style="width:' + (c / tot * 100) + '%" data-tip="<b>' + esc(t.label) + '</b>' + pl(c, 'point', 'points') + ', ' + pct(c, tot) + '%"></i>';
    }).join('');
    $('segbar').setAttribute('aria-label', RT.map(function (t) { return t.label + ' ' + o.types[t.id]; }).join(', '));
    $('outs').innerHTML = RT.map(function (t) {
      return '<button type="button" class="card out" data-filter="t:' + t.id + '"><div class="out-num">' + n(o.types[t.id]) + '</div><div class="out-lbl"><span class="sw ' + t.sw + '"></span>' + esc(t.label) + '</div><div class="out-sub">' + esc(t.sub) + '</div></button>';
    }).join('');
    var rows = TOPICS.map(function (t) { return { t: t, a: o.top[t], sch: Object.keys(o.top[t].sch).length }; }).filter(function (x) { return x.a.n; }).sort(function (a, b) { return b.a.n - a.a.n; });
    $('iss-t').innerHTML = rows.length ? '<thead><tr><th>Issue raised</th><th class="r">Schools</th><th>Department\'s response</th><th class="r">Says fixed or acted</th></tr></thead><tbody>' + rows.map(function (x) {
      var a = x.a, tt = a.n || 1, label = TL[x.t] || x.t;
      return '<tr data-filter="c:' + x.t + '"><td class="lab">' + esc(label) + '</td><td class="r">' + n(x.sch) + '</td><td><div class="stack" role="img" aria-label="' + RT.map(function (t) { return t.label + ' ' + a.t[t.id]; }).join(', ') + '" data-tip="<b>' + esc(label) + '</b>' + RT.filter(function (t) { return a.t[t.id]; }).map(function (t) { return esc(t.label) + ': ' + a.t[t.id]; }).join('<br>') + '">' +
        RT.map(function (t) { return a.t[t.id] ? '<i class="' + t.sw + '" style="width:' + a.t[t.id] / tt * 100 + '%"></i>' : ''; }).join('') + '</div></td><td class="r' + (a.t.fixed / tt < 0.5 ? ' dn' : '') + '">' + n(a.t.fixed) + ' <span class="pct">of ' + n(a.n) + '</span></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';
    $('iss-key').innerHTML = RT.map(function (t) { return '<span><i class="sw ' + t.sw + '"></i>' + esc(t.label) + '</span>'; }).join('');

    /* revisits */
    $('rev-sub').textContent = rv.all ? pl(rv.all, 'school was', 'schools were') + ' visited twice by SMU field teams' + where() + '. Comparing the first and the latest visit shows what changed on the ground.' : 'No school' + where() + ' has been visited twice yet.';
    $('rev-t').innerHTML = rv.n ? '<thead><tr><th>Check</th><th class="r">First visit</th><th class="r">Latest visit</th><th>Change at each school</th></tr></thead><tbody>' + rv.rows.map(function (a) {
      var r = a.row, tt = a.up + a.same + a.dn || 1, cls = a.l > a.f ? 'up' : a.l < a.f ? 'dn' : '';
      return '<tr data-filter="rv"><td class="lab">' + r.label + '</td><td class="r">' + n(a.f) + ' of ' + n(a.n) + '</td><td class="r ' + cls + '">' + n(a.l) + ' of ' + n(a.n) + '</td>' +
        '<td><div class="chg"><div class="stack" role="img" aria-label="' + a.up + ' better, ' + a.same + ' same, ' + a.dn + ' worse" data-tip="<b>' + esc(r.label) + '</b>' + n(a.up) + ' better, ' + n(a.same) + ' no change, ' + n(a.dn) + ' worse"><i class="s-more" style="width:' + a.up / tt * 100 + '%"></i><i class="s-same" style="width:' + a.same / tt * 100 + '%"></i><i class="s-less" style="width:' + a.dn / tt * 100 + '%"></i></div><span>' + n(a.up) + ' better, ' + n(a.dn) + ' worse</span></div></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No school visited twice in this selection.</td></tr></tbody>';
    var inSheet = rv.list.filter(function (s) { return s.r.length; }).length;
    $('rev-note').textContent = rv.n ? 'The two visits were usually ' + (rv.gap >= 60 ? 'about ' + Math.round(rv.gap / 30) + ' months' : pl(rv.gap, 'day', 'days')) + ' apart.' + (rv.all > rv.n ? ' ' + pl(rv.all - rv.n, 'school is', 'schools are') + ' left out of the comparison because the school was closed at one of the visits.' : '') +
      (inSheet * 2 < rv.n ? ' Most of these schools are not in the response sheet, so the change cannot be tied to a department response.' : '') : '';

    /* responses per school, latest response first */
    var by = {}, ord = [];
    respOf(list).forEach(function (x) { var k = x.s ? x.s.k : 'x' + x.r.e; if (!by[k]) { by[k] = { s: x.s, r: [] }; ord.push(k); } by[k].r.push(x.r); });
    var groups = ord.map(function (k) { return by[k]; }).sort(function (a, b) { var x = a.r[a.r.length - 1].dd || '', y = b.r[b.r.length - 1].dd || ''; return x < y ? 1 : x > y ? -1 : b.r.length - a.r.length; });
    $('acts').className = 'acts' + (groups.length === 1 ? ' one' : '');
    $('acts').innerHTML = groups.length ? groups.map(function (g, i) {
      var s = g.s, r0 = g.r[0], name = s ? s.n : r0.n, d = s ? s.d : r0.d;
      return '<div class="card act-col' + (i >= 6 && !state.all ? ' hide' : '') + '"><h3>' + esc(name) + '</h3><p>' + esc(d) + (r0.rd ? ' &middot; SMU report ' + dl(r0.rd) : '') + (r0.dd ? ' &middot; response ' + dl(r0.dd) : '') + '</p>' +
        g.r.map(respBody).join('') + replyImages(photosOf(g.r)) + replyPdfs(photosOf(g.r, 'pd')) + (s ? '<button type="button" class="link" data-open="' + esc(s.k) + '">Open on the map</button>' : '<p class="note">This EMIS code is not in the department file, so it has no pin.</p>') + '</div>';
    }).join('') : '<p class="empty">No department response in this selection.</p>';
    $('showall').hidden = groups.length <= 6;
    $('showall').textContent = state.all ? 'Show fewer' : 'Show all ' + n(groups.length) + ' schools';
    var noResp = list.filter(function (s) { return s.V && s.V.iss.length && !s.r.length; }).length;
    $('caveat').innerHTML = o.pts ? '<b>These are the department\'s own statements.</b> ' + (o.fu ? 'Only ' + pl(o.fu, 'of these schools has', 'of these schools have') + ' been visited by SMU again after the response; the rest have not been checked since. ' : 'SMU has not visited any of these schools again since the response. ') +
      (noResp ? n(noResp) + ' other ' + (noResp === 1 ? 'school' : 'schools') + esc(where()) + ' had issues at their latest visit but ' + (noResp === 1 ? 'is' : 'are') + ' not in the response sheet. The sheet only has SMU reports of ' + monthsText(META.reports) + (META.respMax ? ' (latest response ' + dl(META.respMax) + ')' : '') + (o.dates.length ? ', while visits run ' + dateText(o.dates) : '') + '.' : '')
      : '<b>No department response in this selection.</b> The department\'s responses appear here once its response file is uploaded.';
  }
  function respBody(r) {
    var t = RTI[r.t];
    return '<div class="ritem"><div class="ri-h"><span class="ri-is"><small class="rlab">Issue</small>' + (r.i ? esc(r.i) : '<span class="na">(no remark in the sheet)</span>') + '</span><span class="badge ' + t.badge + '">' + esc(t.label) + '</span></div>' +
      '<small class="rlab">Department\'s response</small>' + (r.x ? '<p class="rresp" title="Click to read the full response">' + esc(r.x) + '</p>' : '<p class="rresp na">No response written</p>') + '</div>';
  }

  /* Districts */
  function districtRows() {
    var by = {};
    ALL.forEach(function (s) { (by[s.d] = by[s.d] || []).push(s); });
    return Object.keys(by).map(function (d) {
      var L = by[d], o = summarise(L, true);
      var top = TILES.slice().sort(function (a, b) { return o.find[b] - o.find[a]; })[0];
      return { d: d, total: o.total, visited: o.visited, cov: o.visited / o.total, iss: o.issueSch, furn: o.find.furn, water: o.find.water, toilet: o.find.toilet, clean: o.find.clean,
        rep: o.nResp, top: o.visited && o.find[top] ? FI[top].label : '' };
    });
  }
  var DCOLS = [
    { k: 'd', t: 'District' }, { k: 'total', t: 'Total schools', r: 1 }, { k: 'visited', t: 'Visited', r: 1 }, { k: 'cov', t: 'Share visited' },
    { k: 'iss', t: 'With any issue', r: 1 }, { k: 'furn', t: 'Furniture short', r: 1 }, { k: 'water', t: 'No clean water', r: 1 }, { k: 'toilet', t: 'Toilet unusable', r: 1 }, { k: 'clean', t: 'Not clean', r: 1 },
    { k: 'rep', t: 'Department responses', r: 1 }, { k: 'top', t: 'Most common issue' }
  ];
  function renderDistricts() {
    var D = districtRows(), k = state.sort, dir = state.dir;
    var rows = D.slice().sort(function (a, b) { var x = a[k], y = b[k]; return (typeof x === 'string' ? x.localeCompare(y) : x - y) * dir || b.total - a.total || a.d.localeCompare(b.d); });
    function cnt(r, key, hi) { return r.visited ? '<td class="r' + (r[key] && r[key] / r.visited >= hi ? ' dn' : '') + '">' + n(r[key]) + '</td>' : '<td class="r">&ndash;</td>'; }
    $('dt').innerHTML = '<thead><tr>' + DCOLS.map(function (c) {
      var on = c.k === k;
      return '<th scope="col" class="' + (c.r ? 'r' : '') + '" aria-sort="' + (on ? (dir > 0 ? 'ascending' : 'descending') : 'none') + '"><button type="button" data-sort="' + c.k + '">' + c.t + (on ? (dir > 0 ? ' ↑' : ' ↓') : '') + '</button></th>';
    }).join('') + '</tr></thead><tbody>' + rows.map(function (r) {
      return '<tr data-district="' + esc(r.d) + '"' + (r.d === state.district ? ' class="on"' : '') + '><td><button type="button" class="dname" data-district="' + esc(r.d) + '">' + esc(r.d) + '</button></td><td class="r">' + n(r.total) + '</td><td class="r">' + n(r.visited) + '</td>' +
        '<td><div class="cov"><div class="bar"><i style="width:' + r.cov * 100 + '%"></i></div><span>' + pct(r.visited, r.total) + '%</span></div></td>' + cnt(r, 'iss', 0.75) + cnt(r, 'furn', 0.35) + cnt(r, 'water', 0.25) + cnt(r, 'toilet', 0.25) + cnt(r, 'clean', 0.3) +
        '<td class="r">' + (r.rep ? n(r.rep) : '&ndash;') + '</td><td>' + esc(r.top) + '</td></tr>';
    }).join('') + '</tbody>';
    var vis = D.filter(function (r) { return r.visited >= 10; });
    var none = D.filter(function (r) { return !r.visited; });
    var low = D.filter(function (r) { return r.visited; }).sort(function (a, b) { return a.cov - b.cov; })[0];
    function worst(key) { return vis.slice().sort(function (a, b) { return b[key] / b.visited - a[key] / a.visited || b.visited - a.visited; })[0]; }
    var wi = worst('iss'), ww = worst('water'), wt = worst('toilet');
    function card(title, r, key, okTxt) { return '<div class="card insight"><small>' + title + '</small>' + (!r ? 'Too few visits (10 or more needed)' : r[key] ? '<b>' + esc(r.d) + '</b>, ' + n(r[key]) + ' of ' + n(r.visited) + ' schools visited (' + pct(r[key], r.visited) + '%)' : okTxt) + '</div>'; }
    $('insights').innerHTML =
      '<div class="card insight"><small>' + (none.length ? 'No school visited yet' : 'Smallest share visited') + '</small>' + (none.length ? none.map(function (r) { return '<b>' + esc(r.d) + '</b> (' + n(r.total) + ' schools)'; }).join(', ') : low ? '<b>' + esc(low.d) + '</b>, ' + n(low.visited) + ' of ' + n(low.total) + ' schools' : '&ndash;') + '</div>' +
      card('Most often an issue found', wi, 'iss', 'No issue anywhere here') + card('Most often no clean drinking water', ww, 'water', 'Water at every school here') + card('Most often toilet unusable or dirty', wt, 'toilet', 'Toilets fine everywhere here');
  }

  /* Map */
  var map = L.map('map', { preferCanvas: true, minZoom: 5, maxZoom: 18, zoomSnap: 0.5 });
  map.attributionControl.setPrefix(false); // No "Leaflet" or flag in the corner, only the basemap's credit.
  var tileBase = 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_';
  L.tileLayer(tileBase + 'Base/MapServer/tile/{z}/{y}/{x}', { maxZoom: 18, maxNativeZoom: 16, referrerPolicy: 'no-referrer', attribution: 'Basemap &copy; Esri, HERE, Garmin, OpenStreetMap contributors' }).addTo(map);
  L.tileLayer(tileBase + 'Reference/MapServer/tile/{z}/{y}/{x}', { maxZoom: 18, maxNativeZoom: 16, referrerPolicy: 'no-referrer', pane: 'overlayPane' }).addTo(map);
  var css = getComputedStyle($('psrpFindings'));
  var C = { good: css.getPropertyValue('--good').trim(), surf: css.getPropertyValue('--surface').trim(), ink: css.getPropertyValue('--ink').trim(), deep: css.getPropertyValue('--deep').trim(), muted: css.getPropertyValue('--muted').trim() };
  var renderer = L.canvas({ padding: 0.3, tolerance: 5 });
  var pins = L.layerGroup().addTo(map);
  var ring = null, focusPin = null, drawn = {};
  var PUNJAB = [[27.7, 69.3], [34.1, 75.5]];
  function radius() { var z = map.getZoom() || 7; return z < 7 ? 2.6 : z < 8 ? 3.2 : z < 10 ? 4.5 : z < 12 ? 6 : 7.5; }
  // r: the department responded on the school; v: visited; n: not visited.
  function status(s) { return s.r.length ? 'r' : s.V ? 'v' : 'n'; }
  function makeMarker(s) {
    var st = status(s), r = radius();
    var opt = st === 'r' ? { radius: r + 1, renderer: renderer, stroke: true, color: C.good, weight: 2.2, fillColor: C.deep, fillOpacity: 1 }
      : st === 'v' ? { radius: r, renderer: renderer, stroke: true, color: C.surf, weight: 0.8, fillColor: C.good, fillOpacity: 1 }
      : { radius: Math.max(1.8, r - 1.5), renderer: renderer, stroke: false, fillColor: C.muted, fillOpacity: 0.45 };
    var m = L.circleMarker([s.la, s.lo], opt);
    m.bindTooltip(function () {
      return esc(s.n) + (!s.V ? ' (not visited' + (s.av.length ? ' in the dates chosen' : '') + ')' : ' (visited ' + dl(s.V.dt) + (s.f.length ? ', ' + pl(s.f.length, 'issue', 'issues') : ', no issues') + ')') + (st === 'r' ? ' · department responded' : '');
    }, { direction: 'top', offset: [0, -4] });
    m.on('click', function () { openSchool(s, false); });
    return m;
  }
  function matchesFilter(s) {
    var f = state.filter;
    if (!f) return true;
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return s.f.indexOf(id) >= 0;
    if (k === 't:') return !!s.ts[id];
    if (k === 'c:') return !!s.tc[id];
    if (f === 'rv') return s.v.length > 1;
    if (f === 'out') return !!s.o;
    return true;
  }
  function filterLabel(f) {
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return FI[id].label;
    if (k === 't:') return 'Response: ' + RTI[id].label;
    if (k === 'c:') return 'Reported: ' + (TL[id] || id);
    if (f === 'rv') return 'Visited twice';
    if (f === 'out') return 'Outsourced school';
    return '';
  }
  function matchesMap(s) {
    var st = status(s);
    if (state.show === 'v' && !s.V) return false;
    if (state.show === 'r' && st !== 'r') return false;
    if (state.show === 'n' && st !== 'n') return false;
    return matchesFilter(s);
  }
  function renderMap(fit) {
    pins.clearLayers();
    drawn = {};
    var list = scoped().filter(matchesMap);
    var cnt = { v: 0, r: 0, n: 0 }, unmapped = 0, pts = [], visitIds = [];
    var order = { n: 0, v: 1, r: 2 };
    list.sort(function (a, b) { return order[status(a)] - order[status(b)]; });
    list.forEach(function (s) {
      if (s.la === null || s.la === undefined) { unmapped++; return; }
      cnt[status(s)]++; pins.addLayer(makeMarker(s)); drawn[s.k] = 1; pts.push([s.la, s.lo]);
      // The visit the school's findings come from: its latest in the dates chosen.
      if (s.V) visitIds.push(s.V.id);
    });
    // As on the other pages: only a chosen finding or response can be downloaded, and the file holds exactly the
    // visited schools on the map, one row each.
    $('map-download').hidden = !(state.filter && visitIds.length);
    if (state.filter) {
      $('dl-ids').value = visitIds.join(',');
      $('dl-issue').value = filterLabel(state.filter);
      $('dl-label').textContent = 'Download ' + pl(visitIds.length, 'school', 'schools');
    }
    fitSearchHint(); // The button takes room from the search box, or gives it back.
    var label = state.filter ? ' <span class="lg-n">with "' + esc(filterLabel(state.filter)) + '"</span>' : '';
    var keep = function (c) { return !state.filter || c > 0; };
    $('legend').innerHTML = (state.show !== 'n' && state.show !== 'r' && keep(cnt.v) ? '<div class="lg"><span class="pin v"></span>Visited by SMU <span class="lg-n">' + n(cnt.v) + '</span></div>' : '') +
      (state.show !== 'n' && keep(cnt.r) ? '<div class="lg"><span class="pin r"></span>Reported, department responded <span class="lg-n">' + n(cnt.r) + '</span></div>' : '') +
      (state.show !== 'v' && state.show !== 'r' && keep(cnt.n) ? '<div class="lg"><span class="pin o"></span>Not visited <span class="lg-n">' + n(cnt.n) + '</span></div>' : '') + (label ? '<div class="lg">' + label + '</div>' : '');
    $('map-note').textContent = (unmapped ? pl(unmapped, 'school', 'schools') + ' in this view ' + (unmapped === 1 ? 'has' : 'have') + ' no location in the department file, so ' + (unmapped === 1 ? 'it is' : 'they are') + ' not on the map. Search finds ' + (unmapped === 1 ? 'it' : 'them') + '. ' : '') +
      (state.filter && !pts.length && !unmapped ? 'No school in this view matches "' + filterLabel(state.filter) + '".' : '');
    if (fit) {
      var zone = pts.length ? pts : scoped().filter(function (s) { return s.la !== null && s.la !== undefined; }).map(function (s) { return [s.la, s.lo]; });
      if (zone.length && (state.district || state.filter)) map.fitBounds(L.latLngBounds(zone).pad(0.08), { maxZoom: 12 });
      else map.fitBounds(PUNJAB);
    }
    if (state.sel) placeRing(ALL.filter(function (x) { return x.k === state.sel; })[0] || null);
  }
  map.on('zoomend', function () { if (loaded) renderMap(false); });
  // The school opened always shows inside its ring, even when the map's choices hide its pin.
  function placeRing(s) {
    if (ring) { map.removeLayer(ring); ring = null; }
    if (focusPin) { map.removeLayer(focusPin); focusPin = null; }
    if (s && s.la !== null && s.la !== undefined) {
      if (!drawn[s.k]) focusPin = makeMarker(s).addTo(map);
      ring = L.circleMarker([s.la, s.lo], { radius: 13, color: C.ink, weight: 2.5, fill: false, interactive: false, renderer: renderer }).addTo(map);
    }
  }
  function syncSeg() { document.querySelectorAll('#mapsec .seg button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.show === state.show)); }); }

  /* School panel */
  function yesNo(val, goodWhen) {
    if (val === null || val === undefined) return '<span class="na">Not recorded</span>';
    var good = val === goodWhen;
    return '<span class="' + (good ? 'ok' : 'bad') + '">' + (good ? '✓ ' : '✗ ') + (val === 1 ? 'Yes' : 'No') + '</span>';
  }
  function num_(x, bad) { return x === null || x === undefined ? '<span class="na">Not recorded</span>' : '<span class="' + (bad ? 'bad' : '') + '">' + n(x) + '</span>'; }
  function rowsTable(list) { return '<table class="rt"><tbody>' + list.map(function (r) { return '<tr><td>' + r[0] + '</td><td>' + r[1] + '</td></tr>'; }).join('') + '</tbody></table>'; }
  var CLN = { G: ['Good', 'ok'], A: ['Average', ''], P: ['Poor', 'bad'] };
  function visitBlock(v) {
    var f = FIND.filter(function (x) { return x.f(v); });
    var h = '<div class="p-sec"><h3>' + (f.length ? pl(f.length, 'issue', 'issues') + ' found' : 'No issues found') + '</h3>' + (f.length ? '<div class="chips">' + f.map(function (x) { return '<span class="chip">' + esc(x.label) + '</span>'; }).join('') + '</div>' : '') + '</div>';
    if (v.fn === 2) return h + '<p class="note">The school was closed when the field team arrived, so nothing else was checked.</p>';
    h += '<div class="p-sec"><h3>The ECCE classroom</h3>' + rowsTable([
      ['ECCE classroom working', yesNo(v.fn, 1)], ['Cleanliness', v.cl ? '<span class="' + CLN[v.cl][1] + '">' + CLN[v.cl][0] + '</span>' : '<span class="na">Not recorded</span>'],
      ['Furniture available', yesNo(v.fu, 1)], ['Stationery available', yesNo(v.sta, 1)],
      ['Children registered in ECCE', num_(v.re)], ['ECCE children absent (as recorded)', num_(v.ab)], ['Students in the whole school', num_(v.se)],
      ['Teachers in the school', num_(v.tt)], ['ECCE teachers assigned', num_(v.ta, v.ta === 0)], ['ECCE teachers absent', num_(v.tb, v.tb > 0)]
    ]) + '</div>';
    h += '<div class="p-sec"><h3>What the room has</h3>' + (v.fac ? '<div class="chips">' + FAC.map(function (x) { var ok = v.fac.indexOf(x[0]) >= 0; return '<span class="chip' + (ok ? ' ok' : '') + '">' + (ok ? '✓ ' : '✗ ') + esc(x[1]) + '</span>'; }).join('') + '</div>' : '<p class="note">The checklist was not filled at this visit.</p>') + '</div>';
    return h;
  }
  function renderHint() {
    $('panel').innerHTML = '<div class="panel-hint"><h3>School report</h3><p>Click a pin on the map, or search above, to see the school\'s report here.</p><ul>' +
      '<li><b>Green pin:</b> visited by SMU. You will see the issues found, what the ECCE room has, and the children and teachers.</li>' +
      '<li><b>Dark pin with a green ring:</b> reported to the department. You will also see the issues raised and the department\'s response.</li>' +
      '<li><b>Small grey dot:</b> in the department file, not visited yet.</li></ul></div>';
  }
  // quiet: refreshed after a filter change, so the page is not scrolled to it.
  function openSchool(s, focus, quiet) {
    state.sel = s.k; placeRing(s);
    if (focus && s.la !== null && s.la !== undefined) map.setView([s.la, s.lo], Math.max(map.getZoom(), 12));
    var v = s.V;
    var h = '<div class="p-top"><div><div class="p-name">' + esc(s.n) + '</div><div class="p-meta">EMIS ' + esc(s.k) + ' &middot; ' + esc(s.d) + (s.th ? ' &middot; ' + esc(s.th) + ' tehsil' : '') + '</div></div><button type="button" class="x" id="p-close" aria-label="Close report">×</button></div>';
    h += '<div class="badges">' + (v ? '<span class="badge b-good">● Visited ' + dl(v.dt) + '</span>' + (s.v.length > 1 ? '<span class="badge b-info">Visited twice</span>' : '') + '<span class="badge b-mute">By ' + (v.ag === 'dfp' ? 'district focal person' : 'field agent') + '</span>'
      : '<span class="badge b-mute">○ Not visited</span>') + (s.o ? '<span class="badge b-warn">Outsourced school</span>' : '') + (s.r.length ? '<span class="badge b-info">Department responded</span>' : '') + '</div>';
    if (s.la === null || s.la === undefined) h += '<p class="note">This school has no location in the department file, so it has no pin.</p>';
    if (s.av.length > s.v.length) h += '<p class="note">' + pl(s.av.length - s.v.length, 'visit falls', 'visits fall') + ' outside the dates chosen, so ' + (s.av.length - s.v.length === 1 ? 'it is' : 'they are') + ' not shown here.</p>';
    if (s.r.length) {
      var byRep = {};
      s.r.forEach(function (r) { (byRep[(r.rd || '') + '|' + (r.dd || '')] = byRep[(r.rd || '') + '|' + (r.dd || '')] || []).push(r); });
      h += '<div class="p-sec"><h3>Issues SMU reported and the department\'s response</h3>' + Object.keys(byRep).sort().reverse().map(function (k) {
        var rr = byRep[k], r0 = rr[0];
        return '<div class="rep"><div class="rep-h">SMU report of ' + (r0.rd ? dl(r0.rd) : 'an unknown date') + (r0.tv ? ', after the visit of ' + dl(r0.tv) : '') + '<br>' +
          (r0.dd ? 'Response dated ' + dl(r0.dd) + (r0.rd ? ', ' + pl(days(r0.rd, r0.dd), 'day', 'days') + ' later' : '') : 'No response date on file') + '</div>' + rr.map(respBody).join('') + replyImages(photosOf(rr)) + replyPdfs(photosOf(rr, 'pd')) +
          (r0.fu ? '<p class="note"><b>Visited again ' + dl(r0.fu) + '.</b> See that visit below.</p>' : '') + '</div>';
      }).join('') + '</div>';
    }
    if (v) {
      h += '<div class="p-sec"><h3 style="margin-top:4px">Visit of ' + dl(v.dt) + '</h3></div>' + visitBlock(v);
      s.v.slice(0, -1).reverse().forEach(function (e) { h += '<details class="visit"><summary>Earlier visit, ' + dl(e.dt) + '</summary>' + visitBlock(e) + '</details>'; });
    } else h += '<p class="note">No SMU visit report is on file for this school' + (s.av.length ? ' in the dates chosen' : '') + '.</p>';
    var panel = $('panel');
    panel.innerHTML = h; panel.scrollTop = 0;
    $('p-close').addEventListener('click', function () { state.sel = null; placeRing(null); renderHint(); });
    if (!quiet && page.clientWidth <= 1100) panel.scrollIntoView({ block: 'start' });
  }

  /* Page */
  function renderAll(fit) {
    var list = scoped(), o = summarise(list), rv = revisitData(list);
    $('f-clear').hidden = !state.district && fullRange();
    if (META.minKey) { $('f-from').value = keyToISO(state.from); $('f-to').value = keyToISO(state.to); }
    nameForPdf();
    renderFlow(o, rv); renderImpact(o, rv); renderIssues(o); renderChanged(o, list, rv); renderDistricts(); renderMap(fit);
    if (state.sel) {
      var s = ALL.filter(function (x) { return x.k === state.sel; })[0];
      if (s && list.indexOf(s) < 0) { state.sel = null; placeRing(null); renderHint(); } else if (s) openSchool(s, false, true);
    }
  }
  // What the page shows, for the name of the PDF made with Export to PDF ("Layyah, visits from ...").
  function nameForPdf() {
    var place = state.district ? state.district : 'all of Punjab', dates = fullRange() ? '' : ', visits from ' + rangeText();
    $('pdfExport').setAttribute('data-pdf-what', place + dates);
  }
  // Tells the records table below to show the same district and dates.
  function filtersChanged() {
    document.dispatchEvent(new CustomEvent('psrp:filters', { detail: {
      district: state.district,
      from: !META.minKey || state.from === META.minKey ? '' : keyToISO(state.from),
      to: !META.maxKey || state.to === META.maxKey ? '' : keyToISO(state.to)
    } }));
  }
  function fillDistricts() {
    var names = Array.from(new Set(ALL.map(function (s) { return s.d; }))).sort();
    if (state.district && names.indexOf(state.district) < 0) names.push(state.district);
    $('f-district').innerHTML = '<option value="">All districts</option>' + names.map(function (d) { return '<option' + (d === state.district ? ' selected' : '') + '>' + esc(d) + '</option>'; }).join('');
  }
  function setDistrict(d) {
    state.district = d; state.all = false;
    $('f-district').value = d;
    if (loaded) renderAll(true);
    filtersChanged();
  }
  function setRange(a, b) {
    a = Math.max(a || META.minKey, META.minKey); b = Math.min(b || META.maxKey, META.maxKey);
    if (a > b) { var t = a; a = b; b = t; }
    state.from = a; state.to = b;
    if (loaded) { derive(); renderAll(false); }
    filtersChanged();
  }
  function selectFilter(f) {
    state.filter = f; state.show = 'all'; syncSeg();
    $('f-find').value = Array.prototype.some.call($('f-find').options, function (o) { return o.value === f; }) ? f : '';
    renderMap(true); $('mapsec').scrollIntoView();
  }

  // Typing a date passes through years like 0002, which are not worth acting on.
  function usableDate(value) { return value === '' || value >= '2000-01-01'; }
  $('psrpFilters').addEventListener('submit', function (e) { e.preventDefault(); });
  $('f-district').addEventListener('change', function () { setDistrict(this.value); });
  $('f-from').addEventListener('change', function () { if (loaded && usableDate(this.value)) setRange(this.value ? isoToKey(this.value) : META.minKey, state.to); });
  $('f-to').addEventListener('change', function () { if (loaded && usableDate(this.value)) setRange(state.from, this.value ? isoToKey(this.value) : META.maxKey); });
  $('f-clear').addEventListener('click', function () {
    state.district = ''; state.all = false; state.from = META.minKey; state.to = META.maxKey;
    fillDistricts();
    if (loaded) { derive(); renderAll(true); }
    filtersChanged();
  });
  $('f-find').addEventListener('change', function () { state.filter = this.value; if (state.filter) { state.show = 'all'; syncSeg(); } renderMap(true); });
  $('showall').addEventListener('click', function () { state.all = !state.all; var l = scoped(); renderChanged(summarise(l), l, revisitData(l)); if (!state.all) $('acts').scrollIntoView(); });
  document.querySelector('#mapsec .seg').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    state.show = b.dataset.show;
    if (state.show === 'n') { state.filter = ''; $('f-find').value = ''; }
    syncSeg(); renderMap(false);
  });
  $('psrpFindings').addEventListener('click', function (e) {
    var t = e.target.closest('.rresp');
    if (t) { if (!t.classList.contains('na')) t.classList.toggle('open'); return; }
    t = e.target.closest('[data-open]');
    if (t) { openById(t.dataset.open); $('map').scrollIntoView({ block: 'center' }); return; }
    t = e.target.closest('[data-filter]');
    if (t) { selectFilter(t.dataset.filter); return; }
    t = e.target.closest('[data-sort]');
    if (t) { var k = t.dataset.sort; if (state.sort === k) state.dir = -state.dir; else { state.sort = k; state.dir = (k === 'd' || k === 'top') ? 1 : -1; } renderDistricts(); return; }
    t = e.target.closest('tr[data-district], .dname');
    if (t) { setDistrict(t.dataset.district); $('issues').scrollIntoView(); }
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest('.search')) $('results').hidden = true;
  });
  /* Hover layer */
  var tip = $('tip');
  $('psrpFindings').addEventListener('mouseleave', function () { tip.hidden = true; });
  $('psrpFindings').addEventListener('mousemove', function (e) {
    var t = e.target.closest('[data-tip]');
    if (!t) { tip.hidden = true; return; }
    tip.innerHTML = t.getAttribute('data-tip'); tip.hidden = false;
    var x = Math.min(e.clientX + 14, window.innerWidth - tip.offsetWidth - 8), y = e.clientY - tip.offsetHeight - 10;
    tip.style.left = Math.max(8, x) + 'px'; tip.style.top = (y < 4 ? e.clientY + 16 : y) + 'px';
  });
  function openById(id) { var s = ALL.filter(function (x) { return String(x.k) === String(id); })[0]; if (s) openSchool(s, true); }
  $('q').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase(), box = $('results');
    if (q.length < 2 || !loaded) { box.hidden = true; return; }
    var hits = ALL.filter(function (s) { return (s.n || '').toLowerCase().indexOf(q) >= 0 || String(s.k).indexOf(q) >= 0; });
    hits.sort(function (a, b) { return (b.V ? 1 : 0) - (a.V ? 1 : 0); });
    box.innerHTML = hits.slice(0, 12).map(function (s) {
      return '<button type="button" data-hit="' + esc(s.k) + '">' + esc(s.n) + '<small>EMIS ' + esc(s.k) + ' &middot; ' + esc(s.d) + ' &middot; ' + (s.V ? 'Visited ' + dl(s.V.dt) : 'Not visited') + (s.r.length ? ', department responded' : '') + '</small></button>';
    }).join('') || '<button type="button" disabled>No school found</button>';
    box.hidden = false;
  });
  $('results').addEventListener('click', function (e) {
    var b = e.target.closest('[data-hit]'); if (!b) return;
    openById(b.dataset.hit); $('results').hidden = true; $('q').value = '';
  });

  // Section links must land below the banner and filter bar, whatever their height on this screen.
  var bar = document.querySelector('.filterbar');
  var banner = document.querySelector('.app-topbar');
  var links = bar.querySelector('.nav');
  // The links stay beside the filters while their text and gaps fit (see the filter bar styles).
  function measureLinks() {
    if (!links.offsetWidth) return;
    var list = links.querySelectorAll('a'), total = (parseFloat(getComputedStyle(links).columnGap) || 0) * (list.length - 1);
    list.forEach(function (a) { var r = document.createRange(); r.selectNodeContents(a); total += r.getBoundingClientRect().width; });
    $('psrpFilters').style.setProperty('--nav-text', Math.ceil(total) + 2 + 'px');
  }
  // The search box keeps the design's wording where it fits; on laptops, where it shares its line with the
  // Download button, it says the same thing more briefly.
  var search = $('q'), searchWords = [search.placeholder, 'School name or EMIS code'], measure = document.createElement('canvas').getContext('2d');
  window.addEventListener('resize', function () { fitSearchHint(); });
  function fitSearchHint() {
    if (!search.clientWidth) return;
    var cs = getComputedStyle(search);
    measure.font = cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily;
    var room = search.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight) - 4;
    search.placeholder = measure.measureText(searchWords[0]).width <= room ? searchWords[0] : searchWords[1];
  }
  new ResizeObserver(fitSearchHint).observe(search);

  function setScrollOffset() {
    measureLinks();
    var sticky = getComputedStyle(bar).position === 'sticky';
    document.documentElement.style.scrollPaddingTop = (banner.offsetHeight + (sticky ? bar.offsetHeight : 0) + 12) + 'px';
  }
  setScrollOffset();
  var offsetWatcher = new ResizeObserver(setScrollOffset);
  offsetWatcher.observe(bar);
  offsetWatcher.observe(banner);
  window.addEventListener('resize', setScrollOffset);
  new ResizeObserver(function () { map.invalidateSize(); }).observe($('map'));

  function start(data) {
    ALL = data.schools; META = data.meta; EXTRA = data.extra; TL = META.topics || {};

    // Visits come once; the date filter picks from them. Topics and response types don't change with dates.
    ALL.forEach(function (s) {
      s.av = s.v || []; s.r = s.r || []; s.ts = {}; s.tc = {};
      s.r.forEach(function (r) { s.ts[r.t] = 1; r.c.forEach(function (c) { s.tc[c] = 1; }); });
    });

    fillDistricts();
    $('f-district').value = state.district;
    function group(label, list, key, pre) { return '<optgroup label="' + label + '">' + list.map(function (t) { return '<option value="' + key + t.id + '">' + esc((pre || '') + t.label) + '</option>'; }).join('') + '</optgroup>'; }
    $('f-find').innerHTML = '<option value="">Any school</option><option value="rv">Visited twice</option><option value="out">Outsourced school</option>' +
      group('Found at the visit', FIND, 'f:') + group('Reported to the department', TOPICS.map(function (t) { return { id: t, label: TL[t] || t }; }), 'c:') + group('Department response', RT, 't:', 'Response: ');

    state.from = Math.max(state.from || META.minKey, META.minKey);
    state.to = Math.min(state.to || META.maxKey, META.maxKey);
    if (state.from > state.to) { state.from = META.minKey; state.to = META.maxKey; }
    if (META.minKey) ['f-from', 'f-to'].forEach(function (id) { $(id).min = keyToISO(META.minKey); $(id).max = keyToISO(META.maxKey); });

    derive();
    loaded = true;
    $('load-note').hidden = true;
    renderHint();
    map.invalidateSize();
    renderAll(true);

    // The figures have just pushed everything down, so go back to any section linked to.
    var target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
    if (target) { setScrollOffset(); target.scrollIntoView({ behavior: 'instant' }); }
  }
  function load() {
    $('load-note').hidden = false;
    $('load-note').textContent = 'Loading the figures…';
    fetch(page.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (response) {
        if (!response.ok) throw new Error('The figures failed to load: ' + response.status);
        return response.json();
      })
      .then(start)
      .catch(function (error) {
        console.error(error);
        $('load-note').innerHTML = 'The figures could not be loaded. <button type="button" class="link" id="f-retry">Try again</button>';
        $('f-retry').addEventListener('click', load);
      });
  }

  map.fitBounds(PUNJAB);
  renderHint();
  load();
  window.addEventListener('load', function () { if (!loaded) { map.invalidateSize(); map.fitBounds(PUNJAB); } });
})();
</script>
