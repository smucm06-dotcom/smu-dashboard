<script>
// Everything above the records table, and the five cards in the banner, is worked out here from one download, so
// changing a filter is instant and does not reload the page. It follows the NSSE design: each campus's findings
// come from its latest visit, the same campus is compared between its rounds, and the department's responses
// are read point by point. The date filter applies to visits only: SMU reports and the department's responses
// always count.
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

  var ALL = [], EXTRA = [], META = { rounds: [], ranges: {}, minKey: 0, maxKey: 0, topics: {} }, TL = {}, TOPICS = [], loaded = false;
  // The first and last round on file, and what the page calls a campus's first and latest visit: "Round 1" and
  // "Round 2" while there are two rounds, as in the design.
  var RA = 1, RB = 2, LA = 'Round 1', LB = 'Round 2';

  var RT = [
    { id: 'act', short: 'Action taken', label: 'Action taken or school directed', sub: 'Salary paid, school told to clean, PTMs, will verify', sw: 'r-fixed', badge: 'b-good' },
    { id: 'expl', short: 'Reason given', label: 'Gives a reason or a rule', sub: 'Test registrations vs admissions, rooms used as labs, PEF rules', sw: 'r-plan', badge: 'b-mute' },
    { id: 'disp', short: 'Says SMU is wrong', label: 'Says SMU\'s figure is wrong', sub: 'Department says the count or observation was not correct', sw: 'r-disp', badge: 'b-warn' },
    { id: 'none', short: 'No real answer', label: 'No real answer', sub: 'The response repeats SMU\'s own text', sw: 'r-nota', badge: 'b-crit' }
  ];
  var RTI = {}; RT.forEach(function (t) { RTI[t.id] = t; });
  var POS = { id: 'pos', label: 'Positive point', badge: 'b-info' };

  function no(k) { return function (v) { return v[k] === 0; }; }
  function bad(k) { return function (v) { return v[k] === 'D' || v[k] === 'X'; }; }
  function labf(k) { return function (v) { return v[k].a === 0 || v[k].f === 0; }; }
  /* each check: good = what it should be, label = the problem */
  var CHK = [
    { id: 'nofn', good: 'School fully functional', label: 'School not fully functional', f: function (v) { return v.fn !== 1; } },
    { id: 'sal', good: 'Teachers paid on time', label: 'Teachers not paid on time', f: no('sal') },
    { id: 'q16', good: 'All teachers 16 years educated', label: 'Not all teachers 16 years educated', f: no('q16') },
    { id: 'bio', good: 'Biometric attendance', label: 'No biometric attendance', f: no('bio') },
    { id: 'ai', good: 'AI-based attendance', label: 'No AI-based attendance', f: no('ai') },
    { id: 'lms', good: 'LMS / digital system working', label: 'LMS / digital system not working', f: no('lms') },
    { id: 'trk', good: 'Student performance tracked', label: 'Student performance not tracked', f: no('trk') },
    { id: 'crc', good: 'Classrooms clean', label: 'Classrooms dirty or dilapidated', f: bad('crc') },
    { id: 'smart', good: 'Smart classrooms', label: 'No smart classrooms', f: no('smart') },
    { id: 'net', good: 'Internet', label: 'No internet', f: no('net') },
    { id: 'furn', good: 'Enough student furniture', label: 'Student furniture not enough', f: no('furn') },
    { id: 'aid', good: 'First aid kit', label: 'No first aid kit', f: no('aid') },
    { id: 'cctv', good: 'CCTV cameras', label: 'No CCTV cameras', f: no('cctv') },
    { id: 'wall', good: 'Complete boundary wall', label: 'Boundary wall not complete', f: no('wall') },
    { id: 'wrc', good: 'Washrooms clean', label: 'Washrooms dirty or dilapidated', f: bad('wrc') },
    { id: 'water', good: 'Clean drinking water', label: 'No clean drinking water', f: no('water') },
    { id: 'sci', good: 'Science lab working', label: 'Science lab missing or not fully working', f: labf('sci') },
    { id: 'it', good: 'IT lab working', label: 'IT lab missing or not fully working', f: labf('it') },
    { id: 'steam', good: 'STEAM lab working', label: 'STEAM lab missing or not fully working', f: labf('steam') },
    { id: 'lib', good: 'Digital library', label: 'No digital library', f: no('lib') },
    { id: 'elec', good: 'Electricity', label: 'No electricity', f: no('elec') },
    { id: 'pow', good: 'Backup power source', label: 'No backup power source', f: no('pow') },
    { id: 'play', good: 'Playground', label: 'No playground', f: no('play') },
    { id: 'sports', good: 'Sports equipment', label: 'No sports equipment', f: no('sports') },
    { id: 'ptm', good: 'Regular parent-teacher meetings', label: 'Parent-teacher meetings not regular', f: no('ptm') }
  ];
  var CI = {}; CHK.forEach(function (c) { CI[c.id] = c; });
  /* extra finding, not counted as an issue: campus type seen vs the type allocated */
  var TYM = { id: 'tym', label: 'Campus type seen differs from the allocation', f: function (v, s) { return !!s.cp && !!v.ty && v.ty !== s.cp.charAt(0); } };
  var TILES = ['nofn', 'sal', 'ptm', 'trk', 'bio', 'lms', 'sports', 'lib'];
  var TYN = { G: 'Girls', B: 'Boys', Both: 'Both (co-education)' };
  var FNN = { 1: ['Yes', 'y'], 2: ['Partially', 'p'], 0: ['No', 'n'] };
  var CND = { C: 'Clean', D: 'Dirty', X: 'Dilapidated' };
  var TS = { enrol: 'Enrolment', 'class': 'Classrooms', wash: 'Washrooms', labs: 'Labs, library, sports', staff: 'Staff, salaries', type: 'Campus type', ptm: 'Parent-teacher meetings', other: 'Cleanliness, LMS, first aid' };
  // The things SMU counts, as the caveat under the responses names them where the department says a count was wrong.
  var COUNTS = { enrol: 'enrolment', 'class': 'classrooms', wash: 'washrooms', staff: 'staff' };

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
  function range(a, b) { return ml(a) === ml(b) ? ml(a) : ml(a) + ' to ' + ml(b); }
  var WORDS = ['no rounds', 'one round', 'two rounds', 'three rounds', 'four rounds', 'five rounds'];
  function roundsText(c) { return WORDS[c] || n(c) + ' rounds'; }

  /* Dates: the filter keeps the visits made between From and To. */
  function keyToISO(k) { var s = String(k); return s.slice(0, 4) + '-' + s.slice(4, 6) + '-' + s.slice(6, 8); }
  function isoToKey(s) { return s ? Number(s.replace(/-/g, '')) : 0; }
  function keyLabel(k) { return dl(keyToISO(k)); }
  function fullRange() { return state.from === META.minKey && state.to === META.maxKey; }
  function rangeText() { return keyLabel(state.from) + ' to ' + keyLabel(state.to); }

  /* Per-campus fields that depend on the visits in the date range: the first and the latest of them */
  function derive() {
    ALL.forEach(function (s) {
      s.v = s.av.filter(function (v) { var k = isoToKey(v.dt); return k >= state.from && k <= state.to; });
      s.F = s.v.length ? s.v[0] : null;
      s.V = s.v.length ? s.v[s.v.length - 1] : null;
      s.f = s.V ? CHK.filter(function (c) { return c.f(s.V); }).map(function (c) { return c.id; }) : [];
      s.tym = s.V && TYM.f(s.V, s) ? 1 : 0;
    });
  }
  function issuesOf(v) { return CHK.filter(function (c) { return c.f(v); }); }

  var state = { district: $('f-district').value, from: isoToKey($('f-from').value), to: isoToKey($('f-to').value), show: 'all', filter: '', sel: null, revAll: false, dAll: false, sort: 'avg', dir: -1 };
  // A campus that is not on the department's list shows only while it has a visit in the dates chosen.
  function scoped() { return ALL.filter(function (s) { return (!state.district || s.d === state.district) && (!s.x || s.V || s.r.length); }); }
  function where() { return state.district ? ' in ' + state.district : ''; }
  // Reports on no campus on file, by site: [{ n, d, r: [...] }].
  function extraGroups() {
    var by = {}, out = [];
    EXTRA.forEach(function (r) {
      if (state.district && r.d !== state.district) return;
      var k = (r.d + '|' + r.n).toLowerCase();
      if (!by[k]) { by[k] = { n: r.n, d: r.d, r: [] }; out.push(by[k]); }
      by[k].r.push(r);
    });
    out.forEach(function (g) { g.iss = g.r.filter(function (r) { return r.t !== 'pos'; }); });
    return out;
  }

  /* Summary */
  function summarise(list, noExtra) {
    var o = { listed: 0, extra: 0, visited: 0, visitedX: 0, visits: 0, issueSch: 0, find: {}, tym: 0, tymBase: 0, both: 0, rounds: {},
      en: 0, sp: 0, enN: 0, tt: 0, tp: 0, pts: 0, pos: 0, types: {}, top: {}, respSch: 0, lags: [], rds: {} };
    CHK.forEach(function (c) { o.find[c.id] = 0; });
    RT.forEach(function (t) { o.types[t.id] = 0; });
    TOPICS.forEach(function (t) { o.top[t] = { n: 0, sch: {}, t: {} }; RT.forEach(function (r) { o.top[t].t[r.id] = 0; }); });
    function responses(key, rs) {
      if (!rs.length) return;
      o.respSch++;
      if (rs[0].rd && rs[0].dd) o.lags.push(days(rs[0].rd, rs[0].dd));
      rs.forEach(function (r) {
        if (r.rd) o.rds[r.rd] = 1;
        if (r.t === 'pos') { o.pos++; return; }
        o.pts++; o.types[r.t]++;
        var tp = o.top[r.c]; if (!tp) return; tp.n++; tp.t[r.t]++; tp.sch[key] = 1;
      });
    }
    list.forEach(function (s) {
      if (s.x) o.extra++; else o.listed++;
      responses(s.k, s.r);
      if (!s.V) return;
      if (s.x) o.visitedX++; else o.visited++;
      o.visits += s.v.length;
      s.v.forEach(function (v) { o.rounds[v.rd] = 1; });
      if (s.v.length > 1) o.both++;
      s.f.forEach(function (id) { o.find[id]++; });
      if (s.f.length) o.issueSch++;
      if (s.cp) { o.tymBase++; if (s.tym) o.tym++; }
      var v = s.V;
      if (v.sp && v.en) { o.enN++; o.en += v.en; o.sp += Math.min(v.sp, v.en); if (v.tt) { o.tt += v.tt; o.tp += Math.min(v.tp || 0, v.tt); } }
    });
    if (!noExtra) extraGroups().forEach(function (g) { responses('x:' + g.d + '|' + g.n, g.r); });
    o.lag = median(o.lags); o.rds = Object.keys(o.rds).sort(); o.nRounds = Object.keys(o.rounds).length;
    return o;
  }

  /* The first visit vs the latest at the same campuses (Round 1 vs Round 2) */
  function revisitData(list) {
    var L = list.filter(function (s) { return s.v.length > 1; });
    var rows = CHK.map(function (c) {
      var a = { c: c, a: 0, b: 0, gone: 0, same: 0, neu: 0 };
      L.forEach(function (s) {
        var x = c.f(s.F), y = c.f(s.V);
        if (x) a.a++; if (y) a.b++;
        if (x && !y) a.gone++; else if (!x && y) a.neu++; else a.same++;
      });
      return a;
    }).filter(function (a) { return a.c.id !== 'nofn' && (a.a || a.b); }).sort(function (p, q) { return (q.a - q.b) - (p.a - p.b) || q.a - p.a; });
    var fi = 0, li = 0, better = 0, worse = 0, gaps = [], f1 = 0, f2 = 0, z = 0;
    var sums = { tt: [0, 0, 0], crf: [0, 0, 0], wrf: [0, 0, 0] };
    L.forEach(function (s) {
      var a = issuesOf(s.F).length, b = issuesOf(s.V).length; fi += a; li += b;
      if (b < a) better++; else if (b > a) worse++;
      if (s.F.fn === 1) f1++; if (s.V.fn === 1) f2++;
      if (!s.F.sp) z++;
      gaps.push(days(s.F.dt, s.V.dt));
      Object.keys(sums).forEach(function (k) { if (s.F[k] !== null && s.V[k] !== null) { sums[k][0] += s.F[k]; sums[k][1] += s.V[k]; sums[k][2]++; } });
    });
    return { n: L.length, rows: rows, fi: fi, li: li, better: better, worse: worse, gap: median(gaps), f1: f1, f2: f2, z: z, sums: sums };
  }

  /* The five cards in the banner */
  function setCard(id, num, sub) {
    var el = $(id), info = $(id + '-sub');
    if (el) el.textContent = n(num);
    if (info && sub !== undefined) info.textContent = sub;
  }
  function renderFlow(o, rv) {
    var nd = Object.keys(scoped().filter(function (s) { return !s.x; }).reduce(function (a, s) { a[s.d] = 1; return a; }, {})).length;
    var anyList = ALL.some(function (s) { return !s.x; });
    setCard('c-total', o.listed, anyList ? 'Functional schools in the department file' + (state.district ? '' : ', in ' + pl(nd, 'district', 'districts')) : 'No department file yet');
    setCard('c-visited', o.visited, (o.listed ? pct(o.visited, o.listed) + '% of total schools; ' : '') + pl(o.visits, 'visit', 'visits') + ' in ' + roundsText(o.nRounds) + (o.visitedX ? ', plus ' + pl(o.visitedX, 'campus', 'campuses') + ' not in the list' : ''));
    setCard('c-issues', o.issueSch, (o.visited + o.visitedX) ? 'Schools with at least one issue at the latest visit, ' + pct(o.issueSch, o.visited + o.visitedX) + '% of visited' : '');
    setCard('c-replied', o.respSch, o.respSch ? 'Schools SMU reported to the department' + (o.lag !== null ? '; it usually responded within ' + pl(o.lag, 'day', 'days') : '') : 'None in this selection');
    setCard('c-twice', rv.n, rv.n ? (META.rounds.length > 2 ? 'Schools SMU saw in more than one round' : 'Schools SMU saw in ' + LA + ' and again in ' + LB) : 'No school visited in both rounds here');
  }

  /* Impact section */
  // Each round's first and last visit date in the dates chosen, across Punjab: [round => [from, to]].
  function roundRanges() {
    var r = {};
    ALL.forEach(function (s) { s.v.forEach(function (v) { var x = r[v.rd] = r[v.rd] || [v.dt, v.dt]; if (v.dt < x[0]) x[0] = v.dt; if (v.dt > x[1]) x[1] = v.dt; }); });
    return r;
  }
  function renderChanged(o, rv) {
    var rr = roundRanges(), rs = Object.keys(rr).map(Number).sort(function (a, b) { return a - b; });
    var when = rs.map(function (k, i) { return 'Round ' + k + (i === 0 ? ' was ' : ' ') + range(rr[k][0], rr[k][1]); });
    $('ch-sub').textContent = (rv.n ? 'First, what SMU field teams saw when they went back to the same schools: ' + andList(when) + ', about ' + Math.max(1, Math.round(rv.gap / 30)) + ' ' + (Math.round(rv.gap / 30) > 1 ? 'months' : 'month') + ' apart. ' : 'No school' + where() + ' was visited in both rounds. ') + 'Then, what the department says about the issues SMU reported.';
    var down = rv.li <= rv.fi;
    $('imp-1').classList.toggle('neg', rv.n > 0 && !down);
    $('imp-1').innerHTML = '<span class="imp-tag">' + (rv.n && !down ? 'Key finding' : 'Impact') + '</span><div class="imp-num">' + (rv.n ? n(rv.fi) + ' &rarr; ' + n(rv.li) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (rv.n ? 'issues found at the schools visited in both rounds, ' + LA + ' to ' + LB : 'No school visited in both rounds here') + '</b><small>' +
      (rv.n ? n(rv.better) + ' had fewer issues in ' + LB + ', ' + n(rv.worse) + ' had more' + (rv.fi ? ' (' + (down ? 'down ' : 'up ') + Math.abs(Math.round((rv.li - rv.fi) / rv.fi * 100)) + '% overall)' : '') + '. Seen by SMU field teams, not claimed by the department.' : '') + '</small></div>';
    $('imp-2').classList.toggle('neg', rv.n > 0 && rv.f2 < rv.f1);
    $('imp-2').innerHTML = '<span class="imp-tag">' + (rv.n && rv.f2 < rv.f1 ? 'Key finding' : 'Impact') + '</span><div class="imp-num">' + (rv.n ? n(rv.f1) + ' &rarr; ' + n(rv.f2) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (rv.n ? 'schools fully functional, ' + LA + ' to ' + LB : '') + '</b><small>' + (rv.n ? 'The field team\'s own answer to "Is the school fully functional?" at each visit.' : '') + '</small></div>';
    $('rev-t').innerHTML = rv.n ? '<thead><tr><th>Problem</th><th class="r">' + LA + '</th><th class="r">' + LB + '</th><th>Change at each school</th></tr></thead><tbody>' + rv.rows.map(function (a, i) {
      var tt = a.gone + a.same + a.neu || 1, cls = a.b < a.a ? 'up' : a.b > a.a ? 'dn' : '';
      return '<tr data-filter="f:' + a.c.id + '"' + (i >= 10 && !state.revAll ? ' hidden' : '') + '><td class="lab">' + esc(a.c.label) + '</td><td class="r">' + n(a.a) + '</td><td class="r ' + cls + '">' + n(a.b) + '</td>' +
        '<td><div class="chg"><div class="stack" role="img" aria-label="' + a.gone + ' gone, ' + a.same + ' same, ' + a.neu + ' new" data-tip="<b>' + esc(a.c.label) + '</b>' + n(a.gone) + ' schools: problem gone<br>' + n(a.neu) + ' schools: new problem"><i class="s-more" style="width:' + a.gone / tt * 100 + '%"></i><i class="s-same" style="width:' + a.same / tt * 100 + '%"></i><i class="s-less" style="width:' + a.neu / tt * 100 + '%"></i></div><span>' + n(a.gone) + ' gone, ' + n(a.neu) + ' new</span></div></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No school visited in both rounds in this selection.</td></tr></tbody>';
    $('rev-more').hidden = rv.rows.length <= 10;
    $('rev-more').textContent = state.revAll ? 'Show fewer' : 'Show all ' + rv.rows.length + ' problems';
    var S = rv.sums;
    function m(k, t) { var x = S[k]; return x[2] ? '<div><b>' + n(x[0]) + ' &rarr; ' + n(x[1]) + '</b><span>' + t + (x[2] < rv.n ? ' (at ' + pl(x[2], 'school', 'schools') + ' with both figures)' : '') + '</span></div>' : ''; }
    $('rev-mini').innerHTML = rv.n ? m('tt', 'teachers') + m('crf', 'working classrooms') + m('wrf', 'working washrooms') : '';
    // Enrolment is never compared; the reason is the department's own, where its responses give one.
    var enrolReplies = EXTRA.concat.apply(EXTRA, ALL.map(function (s) { return s.r; })).some(function (r) { return r.c === 'enrol' && r.t === 'expl'; });
    $('rev-callout').hidden = !rv.n;
    $('rev-caveat').innerHTML = rv.n ? '<b>Read this with care.</b> ' +
      (rv.z * 2 > rv.n ? LA + ' came when most campuses were just starting: ' + n(rv.z) + ' of these schools had no students present at the ' + LA + ' visit. So part of the change is campuses getting up and running, not only follow-up on SMU reports. '
        : rv.z ? n(rv.z) + ' of these schools had no students present at the ' + LA + ' visit. ' : '') +
      'Enrolment is not compared' + (enrolReplies ? ', because the department says the ' + LA + ' figure was students <i>registered for the admission test</i>, not students admitted.' : '.') : '';
  }

  function irow(label, c, max, of, filter) {
    return '<button type="button" class="irow"' + (filter ? ' data-filter="' + filter + '"' : '') + '><span>' + esc(label) + '</span><span class="bar"><i style="width:' + (max ? c / max * 100 : 0) + '%"></i></span><span class="num"><b>' + n(c) + '</b></span><span class="num pct">' + pct(c, of) + '%</span></button>';
  }
  function irowHead(a, b) { return '<div class="irow irow-h"><span>' + a + '</span><span></span><span class="num">' + b + '</span><span class="num">Share</span></div>'; }

  /* Issues */
  function renderIssues(o, list) {
    var vis = o.visited + o.visitedX, onlyFirst = list.filter(function (s) { return s.v.length === 1 && s.V.rd === RA && RA !== RB; }).length;
    $('iss-sub').textContent = vis ? 'What field teams found at each school visited' + where() + ', counted once per school from its latest visit' + (onlyFirst ? ' (for ' + n(onlyFirst) + ' schools that is still ' + LA + ')' : '') + '. Click any issue to see those schools on the map.' : 'No school visited in this selection.';
    $('tiles').innerHTML = TILES.map(function (id) {
      var c = CI[id], k = o.find[id];
      return '<button type="button" class="tile" data-filter="f:' + id + '"><b>' + n(k) + '</b><span>' + esc(c.label) + '</span><small>' + (vis ? pct(k, vis) + '% of visited' : 'no visits') + '</small></button>';
    }).join('');
    var rest = CHK.filter(function (c) { return TILES.indexOf(c.id) < 0; }).sort(function (a, b) { return o.find[b.id] - o.find[a.id]; });
    var mx = Math.max.apply(null, rest.map(function (c) { return o.find[c.id]; }).concat([o.tym, 1]));
    $('other-rows').innerHTML = irowHead('Finding', 'Schools') + rest.map(function (c) { return irow(c.label, o.find[c.id], mx, vis, 'f:' + c.id); }).join('') +
      irow(TYM.label + ' *', o.tym, mx, o.tymBase, 'tym') + '<p class="note">* Not counted as an issue: the department says some girls\' campuses may take boys up to class 5.</p>';
    $('stu-sub').textContent = o.enN ? 'At the ' + pl(o.enN, 'school', 'schools') + ' where classes were running (students present) at the latest visit.' : 'No school with classes running at the latest visit in this selection.';
    $('stu').innerHTML = (o.enN ? '<div><b>' + n(o.en) + '</b><span>students enrolled</span></div><div><b>' + pct(o.sp, o.en) + '%</b><span>of them present on the visit day</span></div>' : '') +
      (o.tt ? '<div><b>' + pct(o.tp, o.tt) + '%</b><span>of ' + n(o.tt) + ' teachers present on the visit day</span></div>' : '');
  }

  /* Department response */
  function renderResponse(o, list) {
    $('ans-sub').innerHTML = o.respSch ? 'SMU\'s reports of ' + andList(o.rds.map(dl)) + ' raised <b>' + pl(o.pts, 'issue', 'issues') + '</b>' + (o.pos ? ' and also noted ' + pl(o.pos, 'positive point', 'positive points') + ' (things that got better, which need no answer)' : '') + '. Each issue is counted once, by the kind of response it got. Click a group to see those schools on the map.' : 'No department response in this selection.';
    var tot = o.pts || 1;
    $('segbar').innerHTML = RT.map(function (t) {
      var c = o.types[t.id]; if (!c) return '';
      return '<i class="' + t.sw + '" style="width:' + (c / tot * 100) + '%" data-tip="<b>' + esc(t.label) + '</b>' + pl(c, 'issue', 'issues') + ', ' + pct(c, tot) + '%"></i>';
    }).join('');
    $('segbar').setAttribute('aria-label', RT.map(function (t) { return t.label + ' ' + o.types[t.id]; }).join(', '));
    $('outs').innerHTML = RT.map(function (t) {
      return '<button type="button" class="card out" data-filter="t:' + t.id + '"><div class="out-num">' + n(o.types[t.id]) + '</div><div class="out-lbl"><span class="sw ' + t.sw + '"></span>' + esc(t.label) + '</div><div class="out-sub">' + esc(t.sub) + '</div></button>';
    }).join('');
    var rows = TOPICS.map(function (t) { return { t: t, a: o.top[t], sch: Object.keys(o.top[t].sch).length }; }).filter(function (x) { return x.a.n; }).sort(function (a, b) { return b.a.n - a.a.n; });
    $('iss-t').innerHTML = rows.length ? '<thead><tr><th>Issue raised</th><th class="r">Schools</th><th>Department\'s response</th><th class="r">Says SMU is wrong</th></tr></thead><tbody>' + rows.map(function (x) {
      var a = x.a, tt = a.n || 1;
      return '<tr data-filter="c:' + x.t + '"><td class="lab">' + esc(TL[x.t]) + '</td><td class="r">' + n(x.sch) + '</td><td><div class="stack" role="img" aria-label="' + RT.map(function (t) { return t.label + ' ' + a.t[t.id]; }).join(', ') + '" data-tip="<b>' + esc(TL[x.t]) + '</b>' + RT.filter(function (t) { return a.t[t.id]; }).map(function (t) { return esc(t.label) + ': ' + a.t[t.id]; }).join('<br>') + '">' +
        RT.map(function (t) { return a.t[t.id] ? '<i class="' + t.sw + '" style="width:' + a.t[t.id] / tt * 100 + '%"></i>' : ''; }).join('') + '</div></td><td class="r">' + n(a.t.disp) + ' <span class="pct">of ' + n(a.n) + '</span></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';
    $('iss-key').innerHTML = RT.map(function (t) { return '<span><i class="sw ' + t.sw + '"></i>' + esc(t.label) + '</span>'; }).join('');

    // One line per campus, the latest response first. A report on no campus on file has no pin to open.
    var groups = list.filter(function (s) { return s.r.length; }).concat(extraGroups().map(function (g) { return { name: g.n, d: g.d, r: g.r, iss: g.iss, none: 1 }; }));
    function latest(g) { return g.r.reduce(function (m, r) { return r.dd && r.dd > m ? r.dd : m; }, ''); }
    groups.sort(function (a, b) { var x = latest(a), y = latest(b); return x < y ? 1 : x > y ? -1 : b.r.length - a.r.length; });
    $('acts').innerHTML = groups.length ? '<thead><tr><th>School</th><th>Report &rarr; response</th><th>Issues raised</th><th>Department\'s response</th></tr></thead><tbody>' + groups.map(function (s) {
      var r0 = s.r[0], tops = [], kinds = {};
      s.iss.forEach(function (r) { if (tops.indexOf(TS[r.c]) < 0) tops.push(TS[r.c]); kinds[r.t] = (kinds[r.t] || 0) + 1; });
      return '<tr' + (s.none ? '' : ' data-open="' + esc(s.k) + '"') + '><td class="lab">' + esc(s.name) + '<small>' + esc(s.d) + (s.none ? ' &middot; not on the department\'s list, so it has no pin' : '') + '</small></td><td>' + dl(r0.rd) + '<small>' + dl(r0.dd) + '</small></td><td>' + esc(tops.join(', ')) + '</td><td>' +
        RT.filter(function (k) { return kinds[k.id]; }).map(function (k) { return '<span class="badge ' + k.badge + '">' + kinds[k.id] + ' &middot; ' + esc(k.short) + '</span>'; }).join('') + '</td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';
    // A report is on the campus's latest round; where that round's visit is not in the monitoring data, its
    // figures cannot be checked here.
    var pinned = groups.filter(function (s) { return !s.none; });
    var noLast = pinned.filter(function (s) { return !s.av.some(function (v) { return v.rd === RB; }); }).length;
    var lastTo = META.ranges[RB] ? META.ranges[RB][1] : '';
    var disputed = TOPICS.filter(function (t) { return COUNTS[t] && o.top[t].t.disp; }).sort(function (a, b) { return o.top[b].t.disp - o.top[a].t.disp || TOPICS.indexOf(a) - TOPICS.indexOf(b); }).map(function (t) { return COUNTS[t]; });
    $('caveat').innerHTML = groups.length ? '<b>These are the department\'s own statements.</b> ' +
      (noLast ? (noLast === pinned.length ? 'These ' + LB + ' visits are' : n(noLast) + ' of these ' + n(pinned.length) + ' ' + LB + ' visits are') + ' not in the monitoring data yet' + (lastTo ? ' (it stops at ' + dl(lastTo) + ')' : '') + ', so those figures cannot be checked here. ' : 'SMU has not visited these schools again since the response. ') +
      (disputed.length ? 'Where the department says SMU\'s count was wrong (' + disputed.join(', ') + '), a joint recheck at those schools would settle it.' : '')
      // With replies elsewhere on the page but none in this selection, the sections above already say so; the
      // upload sentence is only for a page that has no replies yet.
      : EXTRA.length || ALL.some(function (s) { return s.r.length; }) ? ''
      : '<b>No department response in this selection.</b> The department\'s responses appear here once its response file is uploaded.';
    $('caveat').parentNode.hidden = !$('caveat').innerHTML;
  }
  function respList(rs) {
    var iss = rs.filter(function (r) { return r.t !== 'pos'; }), pos = rs.filter(function (r) { return r.t === 'pos'; });
    return iss.map(respBody).join('') + (pos.length ? '<details class="visit"><summary>SMU also noted ' + pl(pos.length, 'positive point', 'positive points') + '</summary>' + pos.map(respBody).join('') + '</details>' : '');
  }
  // The kind of response sits on the "Issue" line, so the point itself has the panel's full width: NSSE points
  // are long. A response the three-line limit cuts gets a "Read full response" link (markCut).
  function respBody(r) {
    var t = r.t === 'pos' ? POS : RTI[r.t];
    return '<div class="ritem"><div class="ri-h"><small class="rlab">' + (r.t === 'pos' ? 'SMU noted' : 'Issue') + '</small><span class="badge ' + t.badge + '">' + esc(t.label) + '</span></div>' +
      '<p class="ri-is">' + (r.i ? esc(r.i) : '<span class="na">(no point written in the sheet)</span>') + '</p>' +
      '<small class="rlab">Department\'s response</small>' + (r.x ? '<p class="rresp" title="Click to read the full response">' + esc(r.x) + '</p><button type="button" class="rmore" hidden>Read full response</button>' : '<p class="rresp na">No response written</p>') + '</div>';
  }
  // Shows the link under each response that is cut, and "Show less" under one opened. A response in a closed
  // "positive points" list has no size yet; it is measured when the list opens.
  function markCut(root) {
    root.querySelectorAll('.rresp + .rmore').forEach(function (b) {
      var p = b.previousElementSibling, open = p.classList.contains('open');
      if (!open) { if (!p.offsetParent) return; p.dataset.cut = p.scrollHeight > p.clientHeight + 1 ? '1' : ''; }
      b.hidden = !p.dataset.cut;
      b.textContent = open ? 'Show less' : 'Read full response';
    });
  }

  /* Map */
  var map = L.map('map', { preferCanvas: true, minZoom: 5, maxZoom: 18, zoomSnap: 0.5 });
  map.attributionControl.setPrefix(false); // No "Leaflet" or flag in the corner, only the basemap's credit.
  var tileBase = 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_';
  L.tileLayer(tileBase + 'Base/MapServer/tile/{z}/{y}/{x}', { maxZoom: 18, maxNativeZoom: 16, referrerPolicy: 'no-referrer', attribution: 'Basemap &copy; Esri, HERE, Garmin, OpenStreetMap contributors' }).addTo(map);
  L.tileLayer(tileBase + 'Reference/MapServer/tile/{z}/{y}/{x}', { maxZoom: 18, maxNativeZoom: 16, referrerPolicy: 'no-referrer', pane: 'overlayPane' }).addTo(map);
  var css = getComputedStyle($('psrpFindings'));
  var C = { good: css.getPropertyValue('--good').trim(), surf: css.getPropertyValue('--surface').trim(), ink: css.getPropertyValue('--ink').trim(), deep: css.getPropertyValue('--deep').trim(), muted: css.getPropertyValue('--muted').trim(), warn: css.getPropertyValue('--warn').trim() };
  var renderer = L.canvas({ padding: 0.3, tolerance: 6 });
  var pins = L.layerGroup().addTo(map);
  var ring = null, focusPin = null, drawn = {};
  var BOUNDS = [[27.9, 69.6], [33.3, 75.4]];
  function radius() { var z = map.getZoom() || 7; return z < 7 ? 4 : z < 9 ? 5.5 : z < 12 ? 7 : 8.5; }
  function located(s) { return s.la !== null && s.la !== undefined; }
  // b: visited in both rounds; o: in one round; x: visited, not on the department's list; n: not visited.
  function status(s) { return s.x ? 'x' : s.v.length > 1 ? 'b' : s.V ? 'o' : 'n'; }
  // "Round 1 and 2" (long: "Round 1 and Round 2"), or "Rounds 1, 2 and 3" once there are more.
  function visitsText(s, long) {
    var rd = s.v.map(function (v) { return v.rd; });
    if (rd.length < 2) return 'Round ' + s.V.rd + ' only';
    return rd.length === 2 ? 'Round ' + rd[0] + ' and ' + (long ? 'Round ' : '') + rd[1] : 'Rounds ' + andList(rd);
  }
  function makeMarker(s) {
    var st = status(s), r = radius();
    var opt = st === 'b' ? { radius: r + 1, renderer: renderer, stroke: true, color: C.good, weight: 2.5, fillColor: C.deep, fillOpacity: 1 }
      : st === 'o' ? { radius: r, renderer: renderer, stroke: true, color: C.surf, weight: 1, fillColor: C.good, fillOpacity: 1 }
      : st === 'x' ? { radius: r, renderer: renderer, stroke: true, color: C.surf, weight: 1, fillColor: C.warn, fillOpacity: 1 }
      : { radius: r - 1, renderer: renderer, stroke: false, fillColor: C.muted, fillOpacity: 0.6 };
    var m = L.circleMarker([s.la, s.lo], opt);
    m.bindTooltip(function () {
      return esc(s.name) + ' · ' + (!s.V ? 'not visited' + (s.av.length ? ' in the dates chosen' : '') : visitsText(s) + ', ' + pl(s.f.length, 'issue', 'issues') + ' at latest visit') + (s.r.length ? ' · department responded' : '') + (s.x ? ' · not in department list' : '');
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
    if (f === 'tym') return !!s.tym;
    if (f === 'resp') return s.r.length > 0;
    return true;
  }
  function filterLabel(f) {
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return CI[id].label;
    if (k === 't:') return 'Response: ' + RTI[id].label;
    if (k === 'c:') return 'Reported: ' + TL[id];
    if (f === 'tym') return TYM.label;
    if (f === 'resp') return 'Department responded';
    return '';
  }
  function matchesMap(s) {
    var st = status(s);
    if (s.x && !s.V) return false;
    if (state.show === 'b' && st !== 'b') return false;
    if (state.show === 'o' && st !== 'o' && st !== 'x') return false;
    if (state.show === 'n' && st !== 'n') return false;
    return matchesFilter(s);
  }
  var LG = { b: 'Visited in ' + LA + ' and ' + LB, o: 'Visited in one round', x: 'Visited, not in the department list', n: 'Not visited yet' };
  function renderMap(fit) {
    pins.clearLayers();
    drawn = {};
    var list = scoped().filter(matchesMap);
    var cnt = { b: 0, o: 0, x: 0, n: 0 }, pts = [], unmapped = 0, visitIds = [];
    var order = { n: 0, o: 1, x: 1, b: 2 };
    list.sort(function (a, b) { return order[status(a)] - order[status(b)]; });
    list.forEach(function (s) {
      if (!located(s)) { unmapped++; return; }
      cnt[status(s)]++; pins.addLayer(makeMarker(s)); drawn[s.k] = 1; pts.push([s.la, s.lo]);
      // The visit the campus's findings come from: its latest in the dates chosen.
      if (s.V) visitIds.push(s.V.id);
    });
    // As on the other pages: only a chosen finding or response can be downloaded, and the file holds exactly the
    // visited campuses on the map, one row each.
    $('map-download').hidden = !(state.filter && visitIds.length);
    if (state.filter) {
      $('dl-ids').value = visitIds.join(',');
      $('dl-issue').value = filterLabel(state.filter);
      $('dl-label').textContent = 'Download ' + pl(visitIds.length, 'school', 'schools');
    }
    fitSearchHint(); // The button takes room from the search box, or gives it back.
    var PC = { b: 'r', o: 'v', x: 'v amb', n: 'o' };
    $('legend').innerHTML = ['b', 'o', 'x', 'n'].filter(function (k) { return cnt[k]; }).map(function (k) { return '<div class="lg"><span class="pin ' + PC[k] + '"></span>' + LG[k] + (state.filter ? ' <span class="lg-n">' + n(cnt[k]) + '</span>' : '') + '</div>'; }).join('') +
      (state.filter ? '<div class="lg"><span class="lg-n">with "' + esc(filterLabel(state.filter)) + '"</span></div>' : '');
    $('map-note').textContent = (state.filter && !pts.length && !unmapped ? 'No school in this view matches "' + filterLabel(state.filter) + '". ' : '') +
      (unmapped ? pl(unmapped, 'school', 'schools') + ' in this view ' + (unmapped === 1 ? 'has' : 'have') + ' no location, so ' + (unmapped === 1 ? 'it is' : 'they are') + ' not on the map. Search finds ' + (unmapped === 1 ? 'it' : 'them') + '. ' : '') +
      'Pins are at the department\'s location for each campus (visited campuses not in the list use the field team\'s GPS).';
    if (fit) {
      var zone = pts.length ? pts : scoped().filter(located).map(function (s) { return [s.la, s.lo]; });
      if (zone.length && (state.district || state.filter)) map.fitBounds(L.latLngBounds(zone).pad(0.15), { maxZoom: 12 });
      else map.fitBounds(BOUNDS);
    }
    if (state.sel) placeRing(byKey(state.sel) || null);
  }
  map.on('zoomend', function () { if (loaded) renderMap(false); });
  // The campus opened always shows inside its ring, even when the map's choices hide its pin.
  function placeRing(s) {
    if (ring) { map.removeLayer(ring); ring = null; }
    if (focusPin) { map.removeLayer(focusPin); focusPin = null; }
    if (s && located(s)) {
      if (!drawn[s.k]) focusPin = makeMarker(s).addTo(map);
      ring = L.circleMarker([s.la, s.lo], { radius: 14, color: C.ink, weight: 2.5, fill: false, interactive: false, renderer: renderer }).addTo(map);
    }
  }
  function syncSeg() { document.querySelectorAll('#mapsec .seg button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.show === state.show)); }); }

  /* School panel */
  function yn(val, goodWhen) {
    if (val === null || val === undefined) return '<span class="na">Not recorded</span>';
    var good = val === goodWhen;
    return '<span class="' + (good ? 'ok' : 'bad') + '">' + (good ? '✓ ' : '✗ ') + (val === 1 ? 'Yes' : 'No') + '</span>';
  }
  function nn(x) { return x === null || x === undefined ? '<span class="na">&ndash;</span>' : n(x); }
  function of_(a, b) { return a === null || b === null ? '<span class="na">&ndash;</span>' : n(a) + ' of ' + n(b); }
  function cnd(c) { return c ? '<span class="' + (c === 'C' ? 'ok' : 'bad') + '">' + CND[c] + '</span>' : '<span class="na">&ndash;</span>'; }
  function labTxt(x) { return x.a === 0 ? '<span class="bad">✗ None</span>' : '<span class="' + (x.f === 0 ? 'bad' : 'ok') + '">' + n(x.n || 0) + (x.f === 0 ? ', not fully working' : x.f === 1 ? ', working' : '') + '</span>'; }
  var PROWS = [
    ['Fully functional', function (v) { var f = FNN[v.fn]; return f ? '<span class="fnb ' + f[1] + '">' + f[0] + '</span>' : '<span class="na">Not recorded</span>'; }],
    ['Campus type seen', function (v, s) { return v.ty ? '<span class="' + (s.cp && v.ty !== s.cp.charAt(0) ? 'bad' : '') + '">' + esc(TYN[v.ty] || v.ty) + '</span>' : '<span class="na">&ndash;</span>'; }],
    ['Building', function (v) { return v.b ? esc(v.b) : '<span class="na">&ndash;</span>'; }],
    ['Students enrolled', function (v) { return nn(v.en); }],
    ['Students present', function (v) { return nn(v.sp); }],
    ['Teachers present', function (v) { return of_(v.tp, v.tt); }],
    ['Non-teaching staff present', function (v) { return of_(v.ntp, v.nt); }],
    ['Classrooms working', function (v) { return of_(v.crf, v.cr); }],
    ['Classroom condition', function (v) { return cnd(v.crc); }],
    ['Washrooms working', function (v) { return of_(v.wrf, v.wr); }],
    ['Washroom condition', function (v) { return cnd(v.wrc); }],
    ['Science labs', function (v) { return labTxt(v.sci); }],
    ['IT labs', function (v) { return labTxt(v.it); }],
    ['STEAM labs', function (v) { return labTxt(v.steam); }],
    ['Air-conditioned classrooms', function (v) { return yn(v.ac, 1); }],
    ['Parent participation', function (v) { return v.pp ? esc(v.pp) : '<span class="na">&ndash;</span>'; }]
  ];
  var YN = ['sal', 'q16', 'bio', 'ai', 'lms', 'trk', 'smart', 'net', 'furn', 'aid', 'cctv', 'wall', 'water', 'lib', 'elec', 'pow', 'play', 'sports', 'ptm'];
  function compareTable(s) {
    var vs = s.v;
    var h = '<table class="cmpt"><thead><tr><th></th>' + vs.map(function (v) { return '<th>Round ' + v.rd + '<br>' + dl(v.dt) + '</th>'; }).join('') + '</tr></thead><tbody>';
    h += PROWS.map(function (r) { return '<tr><td>' + r[0] + '</td>' + vs.map(function (v) { return '<td>' + r[1](v, s) + '</td>'; }).join('') + '</tr>'; }).join('');
    h += YN.map(function (k) {
      var c = CI[k], cells = vs.map(function (v) { return '<td>' + yn(v[k], 1) + '</td>'; }).join('');
      return '<tr><td>' + esc(c.good) + '</td>' + cells + '</tr>';
    }).join('');
    return h + '</tbody></table>';
  }
  // A photo: small, opening the photo in a new tab, or a "Photo 1" link where Drive can't show it (as on the
  // Saaf Pani page).
  function photo(ref, i) {
    var drive = !/^https?:/i.test(ref);
    var link = drive ? 'https://drive.google.com/open?id=' + encodeURIComponent(ref) : ref;
    var label = 'Photo ' + (i + 1);
    var small = drive ? '<img src="https://drive.google.com/thumbnail?id=' + encodeURIComponent(ref) + '&amp;sz=w400" alt="' + label + ' from the visit" loading="lazy" referrerpolicy="no-referrer">' : '';
    return '<a class="' + (small ? 'thumb' : 'nothumb') + '" href="' + esc(link) + '" target="_blank" rel="noopener noreferrer" title="Open ' + label.toLowerCase() + ' in a new tab">' + small + '<span>' + label + '</span></a>';
  }
  function photoBlock(v) {
    return '<div class="ph-h">Round ' + v.rd + ', ' + dl(v.dt) + '</div>' + (v.ph.length ? '<div class="photos" aria-label="Photos from the visit">' + v.ph.map(photo).join('') + '</div>' : '<p class="note">No photo links on this visit.</p>');
  }
  function renderHint() {
    var listed = ALL.filter(function (s) { return !s.x; }).length;
    $('panel').innerHTML = '<div class="panel-hint"><h3>School report</h3><p>Click a pin on the map, or search above, to see the school\'s report here.</p><ul>' +
      '<li><b>Dark pin with a green ring:</b> visited in ' + LA + ' and ' + LB + '. You will see both visits side by side.</li>' +
      '<li><b>Green pin:</b> visited in one round so far.</li>' +
      '<li><b>Amber pin:</b> visited by SMU but not in the department\'s list' + (listed ? ' of ' + n(listed) : '') + '.</li>' +
      '<li><b>Grey dot:</b> in the department file, not visited yet.</li></ul><p>Each report shows the visit photos; click one to open it in Google Drive.</p></div>';
  }
  // quiet: refreshed after a filter change, so the page is not scrolled to it.
  function openSchool(s, focus, quiet) {
    state.sel = s.k; placeRing(s);
    if (focus && located(s)) map.setView([s.la, s.lo], Math.max(map.getZoom(), 12));
    var h = '<div class="p-top"><div><div class="p-name">' + esc(s.name) + '</div><div class="p-meta">' + (s.x ? 'SMU id ' + esc(s.k) : esc(s.k)) + ' &middot; ' + esc(s.d) + (s.cat ? ' &middot; Run by: ' + esc(s.cat) : '') + '</div></div><button type="button" class="x" id="p-close" aria-label="Close report">×</button></div>';
    h += '<p class="p-meta" style="margin:4px 0 8px">' + esc(s.ad) + (s.pin && /^https?:\/\//i.test(s.pin) ? ' &middot; <a href="' + esc(s.pin) + '" target="_blank" rel="noopener">Google Maps pin</a>' : '') + '</p>';
    h += '<div class="badges">' + (s.v.length > 1 ? '<span class="badge b-good">● ' + esc(visitsText(s, true)) + '</span>' : s.V ? '<span class="badge b-good">● Round ' + s.V.rd + ' only</span>' : '<span class="badge b-mute">○ Not visited</span>') +
      (s.x ? '<span class="badge b-warn">Not in department list</span>' : '') + (s.r.length ? '<span class="badge b-info">Department responded</span>' : '') + '</div>';
    if (!located(s)) h += '<p class="note">This school has no location on file, so it has no pin.</p>';
    if (s.av.length > s.v.length) h += '<p class="note">' + pl(s.av.length - s.v.length, 'visit falls', 'visits fall') + ' outside the dates chosen, so ' + (s.av.length - s.v.length === 1 ? 'it is' : 'they are') + ' not shown here.</p>';
    if (s.V) {
      var f = s.f.map(function (id) { return CI[id]; });
      h += '<div class="p-sec"><h3>' + (f.length ? pl(f.length, 'issue', 'issues') + ' at the latest visit' : 'No issues at the latest visit') + '</h3>' + (f.length ? '<div class="chips">' + f.map(function (c) { return '<span class="chip">' + esc(c.label) + '</span>'; }).join('') + '</div>' : '') + '</div>';
      if (s.v.length > 1) h += '<p class="note">Round ' + s.F.rd + ' had ' + pl(issuesOf(s.F).length, 'issue', 'issues') + '.</p>';
    }
    if (s.V) h += '<div class="p-sec"><h3>Photos from the visits</h3>' + s.v.slice().reverse().map(photoBlock).join('') + '</div>';
    if (s.r.length) {
      // One block per SMU report: its report date and the department's response date.
      var byRep = {}, keys = [];
      s.r.forEach(function (r) { var k = (r.rd || '') + '|' + (r.dd || ''); if (!byRep[k]) { byRep[k] = []; keys.push(k); } byRep[k].push(r); });
      h += '<div class="p-sec"><h3>Issues SMU reported and the department\'s response</h3>' + keys.sort().reverse().map(function (k) {
        var rr = byRep[k], r0 = rr[0];
        return '<div class="rep"><div class="rep-h">SMU report of ' + (r0.rd ? dl(r0.rd) : 'an unknown date') + '<br>' + (r0.dd ? 'Response dated ' + dl(r0.dd) + (r0.rd ? ', ' + pl(days(r0.rd, r0.dd), 'day', 'days') + ' later' : '') : 'No response date on file') + '</div>' + respList(rr) + replyImages(photosOf(rr)) + replyPdfs(photosOf(rr, 'pd')) + '</div>';
      }).join('') + (!s.av.some(function (v) { return v.rd === RB; }) ? '<p class="note">The ' + LB + ' visit this report is based on is not in the monitoring data shared for this page.</p>' : '') + '</div>';
    }
    if (s.V) {
      h += '<div class="p-sec"><h3>' + (s.v.length > 1 ? (s.v.length === 2 ? 'Round ' + s.v[0].rd + ' and Round ' + s.v[1].rd + ' side by side' : 'The rounds side by side') : 'Visit report') + '</h3>' + compareTable(s) + '</div>';
    } else h += '<p class="note">No SMU visit is on file for this school' + (s.av.length ? ' in the dates chosen' : ' yet') + '.</p>';
    var panel = $('panel');
    panel.innerHTML = h; panel.scrollTop = 0;
    markCut(panel);
    $('p-close').addEventListener('click', function () { state.sel = null; placeRing(null); renderHint(); });
    if (!quiet && page.clientWidth <= 1100) panel.scrollIntoView({ block: 'start' });
  }

  /* Districts: the first fifteen, then all of them on request */
  var TOPN = 15;
  function districtRows() {
    var by = {};
    ALL.forEach(function (s) { if (!s.x || s.V || s.r.length) (by[s.d] = by[s.d] || []).push(s); });
    return Object.keys(by).map(function (d) {
      var L = by[d], r = { d: d, total: 0, visited: 0, xv: 0, both: 0, iss: 0, fi: 0, li: 0, drop: 0, resp: 0, top: '' }, cnt = {};
      L.forEach(function (s) {
        if (!s.x) r.total++;
        if (s.V) { if (s.x) r.xv++; else r.visited++; r.iss += s.f.length; s.f.forEach(function (id) { cnt[id] = (cnt[id] || 0) + 1; }); }
        if (s.v.length > 1) { r.both++; r.fi += issuesOf(s.F).length; r.li += issuesOf(s.V).length; }
        if (s.r.length) r.resp++;
      });
      r.drop = r.fi - r.li;
      var ids = Object.keys(cnt).sort(function (a, b) { return cnt[b] - cnt[a]; });
      if (ids.length) r.top = CI[ids[0]].label + (cnt[ids[0]] > 1 ? ' (' + cnt[ids[0]] + ')' : '');
      r.vs = r.visited + r.xv;
      r.avg = r.vs ? r.iss / r.vs : -1;
      return r;
    });
  }
  function dcols() {
    return [
      { k: 'd', t: 'District' }, { k: 'total', t: 'Total schools', r: 1 }, { k: 'vs', t: 'Visited', r: 1 }, { k: 'both', t: 'Visited in both rounds', r: 1 },
      { k: 'avg', t: 'Issues per school, latest visit', r: 1 }, { k: 'drop', t: 'Issues, ' + LA + ' → ' + LB, r: 1 }, { k: 'resp', t: 'Department responses', r: 1 }, { k: 'top', t: 'Most common issue' }
    ];
  }
  function renderDistricts() {
    var D = districtRows(), k = state.sort, dir = state.dir, DCOLS = dcols();
    var rows = D.slice().sort(function (a, b) { var x = a[k], y = b[k]; return (typeof x === 'string' ? x.localeCompare(y) : x - y) * dir || b.total - a.total || a.d.localeCompare(b.d); });
    var total = rows.length;
    // The chosen district always stays in view.
    if (!state.dAll && total > TOPN) {
      var picked = state.district && rows.map(function (r) { return r.d; }).indexOf(state.district) >= TOPN ? rows.filter(function (r) { return r.d === state.district; })[0] : null;
      rows = rows.slice(0, TOPN);
      if (picked) rows.push(picked);
    }
    $('d-more').parentNode.hidden = total <= TOPN;
    $('d-more').textContent = state.dAll ? 'Show the first ' + TOPN + ' only' : 'Show all ' + n(total) + ' districts';
    $('dt').innerHTML = '<thead><tr>' + DCOLS.map(function (c) {
      var on = c.k === k;
      return '<th scope="col" class="' + (c.r ? 'r' : '') + '" aria-sort="' + (on ? (dir > 0 ? 'ascending' : 'descending') : 'none') + '"><button type="button" data-sort="' + c.k + '">' + c.t + (on ? (dir > 0 ? ' ↑' : ' ↓') : '') + '</button></th>';
    }).join('') + '</tr></thead><tbody>' + (rows.length ? rows.map(function (r) {
      return '<tr data-district="' + esc(r.d) + '"' + (r.d === state.district ? ' class="on"' : '') + '><td><button type="button" class="dname" data-district="' + esc(r.d) + '">' + esc(r.d) + '</button></td>' +
        '<td class="r">' + (r.total ? n(r.total) : '&ndash;') + '</td><td class="r">' + n(r.visited) + (r.xv ? ' <span class="pct">+ ' + n(r.xv) + ' not in list</span>' : '') + '</td><td class="r">' + (r.both ? n(r.both) : '&ndash;') + '</td>' +
        '<td class="r">' + (r.vs ? r.avg.toFixed(1) : '&ndash;') + '</td><td class="r' + (r.both ? (r.li < r.fi ? ' up' : r.li > r.fi ? ' dn' : '') : '') + '">' + (r.both ? n(r.fi) + ' &rarr; ' + n(r.li) : '&ndash;') + '</td>' +
        '<td class="r">' + (r.resp ? n(r.resp) : '&ndash;') + '</td><td>' + esc(r.top) + '</td></tr>';
    }).join('') : '<tr><td colspan="' + DCOLS.length + '" class="note">No department file or visits yet.</td></tr>') + '</tbody>';
  }
  $('d-more').addEventListener('click', function () { if (!loaded) return; state.dAll = !state.dAll; renderDistricts(); if (!state.dAll) $('districts').scrollIntoView(); });
  // The section's PDF has every district in the table, whatever is shown on the screen; the table is put back
  // straight after the copy is made (see psrp_shared/pdf-export).
  var dAllBefore = false;
  $('districts').addEventListener('psrp:pdf-start', function () {
    if (!loaded) return;
    dAllBefore = state.dAll; state.dAll = true; renderDistricts();
    $('d-more').parentNode.hidden = true;
  });
  $('districts').addEventListener('psrp:pdf-end', function () {
    if (!loaded) return;
    state.dAll = dAllBefore; renderDistricts();
  });

  /* Page */
  function renderAll(fit) {
    var list = scoped(), o = summarise(list), rv = revisitData(list);
    $('f-clear').hidden = !state.district && fullRange();
    if (META.minKey) { $('f-from').value = keyToISO(state.from); $('f-to').value = keyToISO(state.to); }
    nameForPdf();
    renderFlow(o, rv); renderChanged(o, rv); renderIssues(o, list); renderResponse(o, list); renderMap(fit); renderDistricts();
    if (state.sel) {
      var s = byKey(state.sel);
      if (s && list.indexOf(s) < 0) { state.sel = null; placeRing(null); renderHint(); } else if (s) openSchool(s, false, true);
    }
  }
  // What the page shows, for the name of the PDF made with Export to PDF ("Bhakkar, visits from ...").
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
    var names = Array.from(new Set(ALL.map(function (s) { return s.d; }).concat(EXTRA.map(function (r) { return r.d; })))).sort();
    if (state.district && names.indexOf(state.district) < 0) names.push(state.district);
    $('f-district').innerHTML = '<option value="">All districts</option>' + names.map(function (d) { return '<option' + (d === state.district ? ' selected' : '') + '>' + esc(d) + '</option>'; }).join('');
  }
  function setDistrict(d) {
    state.district = d;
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
    state.district = ''; state.from = META.minKey; state.to = META.maxKey;
    fillDistricts();
    if (loaded) { derive(); renderAll(true); }
    filtersChanged();
  });
  $('f-find').addEventListener('change', function () { state.filter = this.value; if (state.filter) { state.show = 'all'; syncSeg(); } renderMap(true); });
  $('rev-more').addEventListener('click', function () { if (!loaded) return; state.revAll = !state.revAll; var l = scoped(); renderChanged(summarise(l), revisitData(l)); if (!state.revAll) $('changed').scrollIntoView(); });
  document.querySelector('#mapsec .seg').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    state.show = b.dataset.show;
    if (state.show === 'n') { state.filter = ''; $('f-find').value = ''; }
    syncSeg(); renderMap(false);
  });
  function byKey(id) { return ALL.filter(function (x) { return String(x.k) === String(id); })[0]; }
  $('psrpFindings').addEventListener('click', function (e) {
    if (!loaded) return;
    var t = e.target.closest('.rresp');
    if (t) { if (!t.classList.contains('na')) { t.classList.toggle('open'); markCut(t.parentNode); } return; }
    t = e.target.closest('.rmore');
    if (t) { t.previousElementSibling.classList.toggle('open'); markCut(t.parentNode); return; }
    t = e.target.closest('[data-open]');
    if (t) { var s = byKey(t.dataset.open); if (s) { openSchool(s, true); $('mapsec').scrollIntoView(); } return; }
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
  $('q').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase(), box = $('results');
    if (q.length < 2 || !loaded) { box.hidden = true; return; }
    var hits = ALL.filter(function (s) { return (!s.x || s.V || s.r.length) && s.find.indexOf(q) >= 0; });
    box.innerHTML = hits.slice(0, 12).map(function (s) {
      return '<button type="button" data-hit="' + esc(s.k) + '">' + esc(s.name) + '<small>' + esc(s.d) + ' &middot; ' + (s.v.length > 1 ? esc(visitsText(s)) : s.V ? 'Round ' + s.V.rd + ' only' : 'Not visited') + (s.r.length ? ', department responded' : '') + '</small></button>';
    }).join('') || '<button type="button" disabled>No school found</button>';
    box.hidden = false;
  });
  $('results').addEventListener('click', function (e) {
    var b = e.target.closest('[data-hit]'); if (!b) return;
    var s = byKey(b.dataset.hit); if (s) openSchool(s, true);
    $('results').hidden = true; $('q').value = '';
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
  var search = $('q'), searchWords = [search.placeholder, 'Place, address or code'], measure = document.createElement('canvas').getContext('2d');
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
    document.documentElement.style.scrollPaddingTop = ((banner ? banner.offsetHeight : 0) + (sticky ? bar.offsetHeight : 0) + 12) + 'px';
  }
  setScrollOffset();
  var offsetWatcher = new ResizeObserver(setScrollOffset);
  offsetWatcher.observe(bar);
  if (banner) offsetWatcher.observe(banner);
  window.addEventListener('resize', setScrollOffset);
  new ResizeObserver(function () { map.invalidateSize(); }).observe($('map'));
  // A wider or narrower panel cuts responses in other places; opening the positive points shows more of them.
  var panelWidth = 0;
  new ResizeObserver(function (en) { var w = Math.round(en[0].contentRect.width); if (w !== panelWidth) { panelWidth = w; markCut($('panel')); } }).observe($('panel'));
  $('panel').addEventListener('toggle', function () { markCut($('panel')); }, true);

  function start(data) {
    ALL = data.schools; META = data.meta; EXTRA = data.extra || []; TL = META.topics || {}; TOPICS = Object.keys(TL);
    var rounds = META.rounds || [];
    if (rounds.length) { RA = rounds[0]; RB = rounds[rounds.length - 1]; }
    LA = rounds.length > 2 ? 'the first round' : 'Round ' + RA;
    LB = rounds.length > 2 ? 'the latest round' : 'Round ' + RB;
    LG.b = rounds.length > 2 ? 'Visited in more than one round' : 'Visited in ' + LA + ' and ' + LB;
    $('rev-h').textContent = 'Problem by problem, ' + LA + ' to ' + LB;
    $('key-gone').textContent = 'Problem gone in ' + LB;
    $('key-new').textContent = 'New problem in ' + LB;

    // Visits come once; the date filter picks from them. Topics and response types don't change with dates.
    ALL.forEach(function (s) {
      s.av = s.v || []; s.r = s.r || []; s.ts = {}; s.tc = {};
      s.name = 'NSSE ' + (s.cp ? s.cp + ' Campus, ' : '') + (s.th || s.d);
      s.iss = s.r.filter(function (r) { return r.t !== 'pos'; });
      s.iss.forEach(function (r) { s.ts[r.t] = 1; s.tc[r.c] = 1; });
      // What the search box looks in: the name, the address, the codes and the district.
      s.find = (s.name + ' ' + (s.ad || '') + ' ' + s.k + ' ' + s.av.map(function (v) { return v.sid; }).join(' ') + ' ' + s.d).toLowerCase();
    });

    fillDistricts();
    $('f-district').value = state.district;
    function group(label, list, key, pre) { return '<optgroup label="' + label + '">' + list.map(function (t) { return '<option value="' + key + t.id + '">' + esc((pre || '') + t.label) + '</option>'; }).join('') + '</optgroup>'; }
    $('f-find').innerHTML = '<option value="">Any school</option><option value="resp">Department responded</option><option value="tym">' + esc(TYM.label) + '</option>' +
      group('Found at the latest visit', CHK, 'f:') + group('Reported to the department', TOPICS.map(function (t) { return { id: t, label: TL[t] }; }), 'c:') + group('Department response', RT, 't:', 'Response: ');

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

  map.fitBounds(BOUNDS);
  renderHint();
  load();
  window.addEventListener('load', function () { if (!loaded) { map.invalidateSize(); map.fitBounds(BOUNDS); } });
})();
</script>
