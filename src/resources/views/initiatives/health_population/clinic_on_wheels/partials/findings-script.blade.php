<script>
// Everything above the records table, and the five cards in the banner, is worked out here from one download of a few
// small numbers per visit (ClinicOnWheelsDashboard::data()), so changing a filter is instant and does not reload the
// page, however many visits there are. A visit's place, observation, response and photos are fetched when it is shown.
// It follows the Clinic on Wheels design: a clinic is one vehicle number in one district; its first and latest visit
// are compared; and each SMU report is counted once, by the status in the department's response sheet. The date
// filter chooses the visits; a visit's report and response go with it.
(function () {
  'use strict';

  var page = document.getElementById('psrpPage');

  // A response's evidence PDFs, submitted with it on the page: links that open the PDF in a new tab.
  function replyPdfs(ids) {
    if (!ids || !ids.length) return '';
    return '<small>Evidence (PDF)</small><span class="resp-pdfs">' + ids.map(function (id, i) {
      var url = esc(page.dataset.evidenceUrl.replace('__id__', id));
      return '<a href="' + url + '" target="_blank" rel="noopener">Evidence PDF ' + (i + 1) + '</a>';
    }).join('') + '</span>';
  }

  // ALL: the clinics, and for each district its visits with no vehicle number (nk), which count in the figures but
  // are no clinic: they have no pin and no follow-up.
  var ALL = [], META = { chk: [], themes: [], MN: [], SN: [], minKey: 0, maxKey: 0 }, CHK = [], CI = {}, TH = [], THI = {}, DIST = {}, DNAMES = [], VISITS = {}, loaded = false;
  var TILES = ['med', 'strp', 'stf', 'doc', 'tab', 'eq', 'aw', 'loc'];
  var RS = [
    { id: 'F', label: 'Marked full action taken', sub: 'The department says every point was settled or explained', sw: 'r-fixed', badge: 'b-good' },
    { id: 'P', label: 'Marked partial action taken', sub: 'Some points answered, others pending', sw: 'r-plan', badge: 'b-warn' },
    { id: 'N', label: 'No department response yet', sub: 'Report sent, nothing received', sw: 'r-none', badge: 'b-crit' }
  ];
  var RSI = {}; RS.forEach(function (t) { RSI[t.id] = t; });
  // Rows on one page of the answered reports, and of the districts.
  var REPORTS = 12, DISTRICTS = 15;

  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function n(x) { return Number(x).toLocaleString('en-US'); }
  function pct(a, b) { if (!b) return 0; var p = a / b * 100; return p > 0 && p < 0.5 ? '<1' : p > 99.5 && p < 100 ? '>99' : Math.round(p); }
  function pl(c, one, many) { return n(c) + ' ' + (c === 1 ? one : many); }
  function dl(iso) { if (!iso) return ''; var p = iso.split('-'); return Number(p[2]) + ' ' + MN[Number(p[1]) - 1] + ' ' + p[0]; }
  function ml(iso) { var p = iso.split('-'); return MN[Number(p[1]) - 1] + ' ' + p[0]; }
  function median(a) { if (!a.length) return null; a = a.slice().sort(function (x, y) { return x - y; }); var m = Math.floor(a.length / 2); return a.length % 2 ? a[m] : Math.round((a[m - 1] + a[m]) / 2); }
  // Problems, missing items and topics come as one number, the sum of 2^place in their list.
  function has(set, place) { return (set & (1 << place)) !== 0; }
  function count(set) { var c = 0; while (set) { set &= set - 1; c++; } return c; }
  function places(set, list) { return list.filter(function (item, i) { return has(set, i); }); }
  function add(set, totals) { for (var i = 0; set; i++, set >>>= 1) if (set & 1) totals[i]++; }
  function zeros(list) { return list.map(function () { return 0; }); }
  function answered(v) { return v.s === 'F' || v.s === 'P'; }
  function reported(v) { return v.s !== '-' && v.s !== 'I'; }
  function f1(x) { return (Math.round(x * 10) / 10).toFixed(1); }
  function range(a, b) { return ml(a) === ml(b) ? ml(a) : ml(a) + ' to ' + ml(b); }

  /* Dates: the filter keeps the visits made between From and To. */
  function keyToISO(k) { var s = String(k); return s.slice(0, 4) + '-' + s.slice(4, 6) + '-' + s.slice(6, 8); }
  function isoToKey(s) { return s ? Number(s.replace(/-/g, '')) : 0; }
  function keyLabel(k) { return dl(keyToISO(k)); }
  function fullRange() { return state.from === META.minKey && state.to === META.maxKey; }
  function rangeText() { return keyLabel(state.from) + ' to ' + keyLabel(state.to); }

  /* Per-clinic fields that depend on the visits in the date range */
  function derive() {
    ALL.forEach(function (h) {
      h.v = fullRange() ? h.av : h.av.filter(function (v) { return v.k >= state.from && v.k <= state.to; });
      h.F = h.v.length ? h.v[0] : null;
      h.V = h.v.length ? h.v[h.v.length - 1] : null;
      h.two = !h.nk && h.v.length > 1;
      h.chg = h.two ? count(h.V.f) - count(h.F.f) : null;
      h.rep = 0; h.ans = 0;
      h.v.forEach(function (v) { if (reported(v)) h.rep++; if (answered(v)) h.ans++; });
    });
  }

  var state = { district: $('f-district').value, from: isoToKey($('f-from').value), to: isoToKey($('f-to').value), show: 'all', filter: '', sel: null, reportPage: 1, dPage: 1, dAll: false, sort: 'ppv', dir: -1 };
  // A clinic shows while it has a visit in the dates chosen. scopedAll has the visits with no vehicle number too.
  function scopedAll() { return ALL.filter(function (h) { return h.V && (!state.district || h.d === state.district); }); }
  function clinics(list) { return list.filter(function (h) { return !h.nk; }); }
  function where() { return state.district ? ' in ' + state.district : ''; }
  function visitsOf(list) { return Array.prototype.concat.apply([], list.map(function (h) { return h.v; })); }

  /* Summary: every visit counts, also the ones with no vehicle number */
  function summarise(list, V) {
    var o = { h: 0, d: {}, v: V.length, iss: 0, find: zeros(CHK), pa: 0, ps: 0, mm: 0, medN: 0, meds: zeros(META.MN), strips: zeros(META.SN), rep: 0, st: { F: 0, P: 0, N: 0 }, noiss: 0, th: zeros(TH), first: null, last: null };
    list.forEach(function (h) { if (!h.nk) { o.h++; o.d[h.d] = 1; } });
    V.forEach(function (v) {
      if (v.f) o.iss++;
      add(v.f, o.find);
      if (!v.nf) {
        if (v.pa >= 0) { o.pa += v.pa; o.ps += v.ps; }
        o.mm += count(v.mm); o.medN++;
        add(v.mm, o.meds); add(v.st, o.strips);
      }
      if (v.s === 'I') o.noiss++;
      else if (reported(v)) { o.rep++; o.st[v.s]++; add(v.th, o.th); }
      if (!o.first || v.k < o.first.k) o.first = v;
      if (!o.last || v.k > o.last.k) o.last = v;
    });
    o.ans = o.st.F + o.st.P;
    return o;
  }

  /* First vs latest visit, at the clinics (vehicles) visited more than once */
  function revisitData(list) {
    var L = list.filter(function (h) { return h.two; });
    var rows = CHK.map(function (c) {
      var a = { c: c, a: 0, b: 0, gone: 0, same: 0, neu: 0 };
      L.forEach(function (h) {
        var x = has(h.F.f, c.i), y = has(h.V.f, c.i);
        if (x) a.a++; if (y) a.b++;
        if (x && !y) a.gone++; else if (!x && y) a.neu++; else a.same++;
      });
      return a;
    }).filter(function (a) { return a.a || a.b; }).sort(function (p, q) { return (q.a - q.b) - (p.a - p.b) || q.a - p.a; });
    var fi = 0, li = 0, better = 0, worse = 0, nv = [];
    L.forEach(function (h) { fi += count(h.F.f); li += count(h.V.f); if (h.chg < 0) better++; else if (h.chg > 0) worse++; nv.push(h.v.length); });
    var doc = rows.filter(function (a) { return a.c.id === 'doc'; })[0] || { a: 0, b: 0 };
    return { n: L.length, rows: rows, fi: fi, li: li, better: better, worse: worse, nv: median(nv), doc: doc };
  }

  /* After an answered report: were its problems gone at the next SMU visit to the same vehicle? */
  function followData(V) {
    var o = { a: 0, gone: 0 };
    V.forEach(function (v) {
      if (!answered(v) || !v.next) return;
      o.a += count(v.f); o.gone += count(v.f & ~v.next.f);
    });
    return o;
  }

  /* Problems per visit while the department was answering, and after */
  function periodData(V) {
    var a = [0, 0], b = [0, 0];
    if (!META.rfirst || !META.lastAns) return { a: a, b: b };
    V.forEach(function (v) {
      if (v.k < META.rfirstKey) return;
      var p = v.k <= META.lastAnsKey ? a : b;
      p[0] += count(v.f); p[1]++;
    });
    return { a: a, b: b };
  }

  /* The five cards in the banner */
  function setCard(id, num, sub) {
    var el = $(id), info = $(id + '-sub');
    if (el) el.textContent = n(num);
    if (info && sub !== undefined) info.textContent = sub;
  }
  function renderFlow(o, rv) {
    setCard('c-total', o.h, state.district ? 'Vehicles seen by SMU in ' + state.district : 'Vehicles seen by SMU in ' + n(Object.keys(o.d).length) + ' of Punjab\'s ' + n(META.districts) + ' districts');
    setCard('c-visited', o.v, o.v ? range(o.first.dt, o.last.dt) : 'No visit in this selection');
    setCard('c-issues', o.iss, o.v ? pct(o.iss, o.v) + '% of visits found at least one problem' : '');
    setCard('c-replied', o.ans, 'Of ' + pl(o.rep, 'report', 'reports') + ' with issues sent to the department');
    setCard('c-twice', rv.n, rv.n ? (rv.n === 1 ? 'Clinic' : 'Clinics') + ' SMU went back to (same vehicle); usually ' + pl(rv.nv, 'visit', 'visits') + ' each' : 'Visited only once so far');
  }

  function irow(label, c, max, of, filter) {
    return '<button type="button" class="irow"' + (filter ? ' data-filter="' + filter + '"' : '') + '><span>' + esc(label) + '</span><span class="bar"><i style="width:' + (max ? c / max * 100 : 0) + '%"></i></span><span class="num"><b>' + n(c) + '</b></span><span class="num pct">' + pct(c, of) + '%</span></button>';
  }
  function irowHead(a, b) { return '<div class="irow irow-h"><span>' + a + '</span><span></span><span class="num">' + b + '</span><span class="num">Share</span></div>'; }

  /* Issues */
  function renderIssues(o) {
    $('iss-sub').textContent = o.v ? 'What field teams found at every visit' + where() + ' (' + pl(o.v, 'visit', 'visits') + '). A clinic visited many times counts at each visit. Click any issue to see those clinics on the map.' : 'No visit in this selection.';
    $('tiles').innerHTML = TILES.filter(function (id) { return CI[id]; }).map(function (id) {
      var c = CI[id], k = o.find[c.i];
      return '<button type="button" class="tile" data-filter="f:' + id + '"><b>' + n(k) + '</b><span>' + esc(c.label) + '</span><small>' + pct(k, o.v) + '% of visits</small></button>';
    }).join('');
    var rest = CHK.filter(function (c) { return TILES.indexOf(c.id) < 0; }).sort(function (a, b) { return o.find[b.i] - o.find[a.i]; });
    var mx = Math.max.apply(null, rest.map(function (c) { return o.find[c.i]; }).concat([1]));
    $('other-rows').innerHTML = irowHead('Finding', 'Visits') + rest.map(function (c) { return irow(c.label, o.find[c.i], mx, o.v, 'f:' + c.id); }).join('');
    $('pm-sub').textContent = o.medN ? 'At the ' + pl(o.medN, 'visit', 'visits') + ' where the clinic was found. Patients were asked by the field team on the visit day.' : 'No visit in this selection found the clinic.';
    $('pm').innerHTML = o.medN ? '<div><b>' + pct(o.ps, o.pa) + '%</b><span>of ' + n(o.pa) + ' patients asked said they were satisfied</span></div><div><b>' + f1(o.mm / o.medN) + '</b><span>medicines missing per visit, of the ' + META.MN.length + ' on the list</span></div>' : '';
    function most(totals, names) { return names.map(function (name, i) { return { name: name, c: totals[i] }; }).filter(function (x) { return x.c; }).sort(function (a, b) { return b.c - a.c; }); }
    function shares(title, list) { return list.length ? '<h4>' + title + '</h4>' + list.map(function (x) { return '<div><span>' + esc(x.name) + '</span><span>' + pct(x.c, o.medN) + '% of visits</span></div>'; }).join('') : ''; }
    $('meds').innerHTML = shares('Medicines missing most often', most(o.meds, META.MN).slice(0, 5)) + shares('Test strips missing', most(o.strips, META.SN));
  }

  /* Impact */
  function renderChanged(rv) {
    $('ch-sub').textContent = (rv.n ? 'First, what SMU field teams saw when they went back to the same clinic (same vehicle number): its first visit against its latest visit. ' : 'No clinic' + where() + ' was visited more than once. ') + 'Then, what the department says about the issues SMU reported.';
    var up = rv.li > rv.fi;
    $('imp-1').classList.toggle('neg', rv.n > 0 && up);
    $('imp-1').innerHTML = '<span class="imp-tag">' + (rv.n && up ? 'Key finding' : 'Impact') + '</span><div class="imp-num">' + (rv.n ? n(rv.fi) + ' &rarr; ' + n(rv.li) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (rv.n ? 'problems found, first visit to latest visit' : 'Visited only once so far') + '</b><small>' +
      (rv.n ? 'At the ' + pl(rv.n, 'clinic', 'clinics') + ' SMU went back to: ' + n(rv.better) + ' had fewer problems at the latest visit, ' + n(rv.worse) + ' had more' + (rv.fi ? ' (' + (up ? 'up ' : 'down ') + Math.abs(Math.round((rv.li - rv.fi) / rv.fi * 100)) + '% overall)' : '') + '. Seen by SMU field teams, not claimed by the department.' : '') + '</small></div>';
    var md = rv.doc, dUp = md.b > md.a;
    $('imp-2').classList.toggle('neg', rv.n > 0 && dUp);
    $('imp-2').innerHTML = '<span class="imp-tag">' + (rv.n && dUp ? 'Key finding' : 'Impact') + '</span><div class="imp-num">' + (rv.n ? n(md.a) + ' &rarr; ' + n(md.b) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (rv.n ? 'clinics with the doctor absent, first visit to latest visit' : '') + '</b><small>' + (rv.n ? 'The same ' + pl(rv.n, 'clinic', 'clinics') + ' SMU went back to. A doctor is the main service of a Clinic on Wheels.' : '') + '</small></div>';
    $('rev-t').innerHTML = rv.n ? '<thead><tr><th>Problem</th><th class="r">First visit</th><th class="r">Latest visit</th><th>Change at each clinic</th></tr></thead><tbody>' + rv.rows.map(function (a) {
      var tt = a.gone + a.same + a.neu || 1, cls = a.b < a.a ? 'up' : a.b > a.a ? 'dn' : '';
      return '<tr data-filter="f:' + a.c.id + '"><td class="lab">' + esc(a.c.label) + '</td><td class="r">' + n(a.a) + '</td><td class="r ' + cls + '">' + n(a.b) + '</td>' +
        '<td><div class="chg"><div class="stack" role="img" aria-label="' + a.gone + ' gone, ' + a.same + ' same, ' + a.neu + ' new" data-tip="<b>' + esc(a.c.label) + '</b>' + n(a.gone) + ' clinics: problem gone<br>' + n(a.neu) + ' clinics: new problem"><i class="s-more" style="width:' + a.gone / tt * 100 + '%"></i><i class="s-same" style="width:' + a.same / tt * 100 + '%"></i><i class="s-less" style="width:' + a.neu / tt * 100 + '%"></i></div><span>' + n(a.gone) + ' gone, ' + n(a.neu) + ' new</span></div></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No clinic visited more than once in this selection.</td></tr></tbody>';
  }

  /* Department response */
  function renderResponse(o, V, fd, pd) {
    $('ans-sub').innerHTML = o.rep ? 'SMU has sent a report to the department after each visit' + (META.rfirst ? ' since ' + ml(META.rfirst) : '') + '. Below are the reports that raised issues' + (o.noiss ? ' (' + n(o.noiss) + ' more found no issue and need no answer)' : '') + ', each counted once by the status in the response sheet. Click a group to see those clinics on the map.' : 'No report with issues in this selection.';
    var tot = o.rep || 1;
    $('segbar').innerHTML = RS.map(function (t) {
      var c = o.st[t.id]; if (!c) return '';
      return '<i class="' + t.sw + '" style="width:' + (c / tot * 100) + '%" data-tip="<b>' + esc(t.label) + '</b>' + pl(c, 'report', 'reports') + ', ' + pct(c, tot) + '%"></i>';
    }).join('');
    $('segbar').setAttribute('aria-label', RS.map(function (t) { return t.label + ' ' + o.st[t.id]; }).join(', '));
    $('outs').innerHTML = RS.map(function (t) {
      return '<button type="button" class="card out" data-filter="s:' + t.id + '"><div class="out-num">' + n(o.st[t.id]) + '</div><div class="out-lbl"><span class="sw ' + t.sw + '"></span>' + esc(t.label) + '</div><div class="out-sub">' + esc(t.sub) + '</div></button>';
    }).join('');
    var later = META.lastAns ? V.filter(function (v) { return v.s === 'N' && v.k > META.lastAnsKey; }).length : 0;
    var pa = pd.a[1] ? pd.a[0] / pd.a[1] : null, pb = pd.b[1] ? pd.b[0] / pd.b[1] : null;
    // The gap only shows while the department's latest answer is older than SMU's latest report with issues.
    var gap = o.rep && META.lastAns && later > 0;
    $('gap-note').innerHTML = gap ? '<b>Key finding: no department response since ' + ml(META.lastAns) + '.</b> Every answered report is for a visit made between ' + dl(META.rfirst) + ' and ' + dl(META.lastAns) + '. The ' + pl(later, 'report', 'reports') + ' with issues after that' + where() + ' have no response yet. ' +
      (pa !== null && pb !== null ? 'Over the same time, SMU found ' + f1(pa) + ' problems per visit up to ' + ml(META.lastAns) + ' and ' + f1(pb) + ' per visit after it. This does not prove one caused the other.' : '') : '';
    $('gap-note').parentNode.hidden = !gap;
    var rows = TH.map(function (t) { return { t: t, c: o.th[t.i] }; }).filter(function (x) { return x.c; }).sort(function (a, b) { return b.c - a.c; });
    var mx = Math.max.apply(null, rows.map(function (x) { return x.c; }).concat([1]));
    $('th-t').innerHTML = rows.length ? '<thead><tr><th>Department says</th><th class="r">Responses</th><th></th></tr></thead><tbody>' + rows.map(function (x) {
      return '<tr data-filter="t:' + x.t.id + '"><td class="lab">' + esc(x.t.label) + '</td><td class="r">' + n(x.c) + '</td><td><div class="stack" style="min-width:120px"><i class="r-plan" style="width:' + x.c / mx * 100 + '%"></i></div></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';

    renderReports(V);
    $('caveat').innerHTML = o.rep ? '<b>These are the department\'s own statements.</b> ' + (fd.a ? 'At the next SMU visit to the same vehicle after an answered report, ' + n(fd.gone) + ' of the ' + n(fd.a) + ' problems on that visit\'s form were gone (' + pct(fd.gone, fd.a) + '%). ' : '') +
      (o.th[THI.disc.i] ? n(o.th[THI.disc.i]) + (o.th[THI.disc.i] === 1 ? ' response says' : ' responses say') + ' an explanation letter, warning or pay cut was issued to staff. ' : '') + 'The status (full or partial action) is as marked in the response sheet.'
      : META.rfirst ? ''
      : '<b>No department response yet.</b> The department\'s responses appear here once its response file is uploaded.';
    $('caveat').parentNode.hidden = !$('caveat').innerHTML;
  }
  /* Report by report: one page of the answered reports, latest visit first */
  function renderReports(V) {
    var ans = V.filter(answered).sort(function (a, b) { return b.k - a.k || b.i - a.i; });
    var pages = Math.max(1, Math.ceil(ans.length / REPORTS));
    state.reportPage = Math.min(state.reportPage, pages);
    var from = (state.reportPage - 1) * REPORTS, rows = ans.slice(from, from + REPORTS);
    $('acts').innerHTML = rows.length ? '<thead><tr><th>Clinic</th><th>Visit</th><th>Status</th><th>What the department says</th><th>Next SMU visit to this vehicle</th></tr></thead><tbody>' + rows.map(function (v) {
      var nx = v.next, c = count(v.f);
      return '<tr data-open="' + v.h.i + '" data-visit="' + v.id + '"><td class="lab">' + esc(v.h.name) + '<small data-place="' + v.id + '">&nbsp;</small></td><td>' + dl(v.dt) + '<small>' + pl(c, 'problem', 'problems') + ' on the form</small></td><td><span class="badge ' + RSI[v.s].badge + '">' + (v.s === 'F' ? 'Full' : 'Partial') + '</span></td><td>' +
        esc(places(v.th, TH).map(function (t) { return t.label; }).join('; ')) + '</td><td>' + (nx ? dl(nx.dt) + '<small>' + (c ? n(count(v.f & ~nx.f)) + ' of ' + n(c) + ' gone, ' + pl(count(nx.f), 'problem', 'problems') + ' in all' : pl(count(nx.f), 'problem', 'problems')) + '</small>' : '<span class="na">Not visited again</span>') + '</td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';
    pager('acts-pager', state.reportPage, REPORTS, ans.length, 'answered reports', false);
    details(rows.map(function (v) { return v.id; })).then(function (found) {
      $('acts').querySelectorAll('[data-place]').forEach(function (el) { var d = found[el.dataset.place]; if (d) el.textContent = d.loc; });
    }).catch(function () { /* The place is only an extra line here; the row still opens the clinic. */ });
  }
  // The pages of a long table: which rows are shown, and Previous and Next like the records table's.
  function pager(id, at, size, total, what, all) {
    var el = $(id), pages = Math.ceil(total / size);
    el.hidden = total <= size;
    if (el.hidden) { el.innerHTML = ''; return; }
    el.innerHTML = '<span>Showing ' + (all === 'on' ? 'all ' + n(total) : n((at - 1) * size + 1) + ' to ' + n(Math.min(at * size, total)) + ' of ' + n(total)) + ' ' + what + '</span>' +
      '<div class="psrp-pagination" data-pdf-skip>' + (all ? '<button type="button" class="link" data-all>' + (all === 'on' ? 'Show ' + size + ' at a time' : 'Show all ' + n(total)) + '</button>' : '') +
      (all === 'on' ? '' : '<button type="button" class="psrp-btn" data-page="' + (at - 1) + '"' + (at <= 1 ? ' disabled' : '') + '>Previous</button><span class="psrp-page-count">Page ' + n(at) + ' of ' + n(pages) + '</span><button type="button" class="psrp-btn" data-page="' + (at + 1) + '"' + (at >= pages ? ' disabled' : '') + '>Next</button>') + '</div>';
  }

  /* What is shown of a visit when it is opened, fetched once each and kept */
  var kept = {};
  function details(ids) {
    var wanted = ids.filter(function (id) { return !kept[id]; }), size = META.details || 100, asks = [];
    for (var i = 0; i < wanted.length; i += size) asks.push(wanted.slice(i, i + size));
    return Promise.all(asks.map(function (part) {
      return fetch(page.dataset.visitsUrl + '?ids=' + part.join(','), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then(function (response) {
        if (!response.ok) throw new Error('The visits failed to load: ' + response.status);
        return response.json();
      }).then(function (found) { Object.keys(found).forEach(function (id) { kept[id] = found[id]; }); });
    })).then(function () { return kept; });
  }
  // SMU's observation and the department's response to a visit's report. A long response is cut to three lines
  // with a "Read full response" link (markCut).
  function respBody(v, d) {
    return '<div class="reply"><small>SMU observation</small><p>' + (d.o ? esc(d.o) : '<span class="na">No observation written in the sheet</span>') + '</p>' +
      (answered(v) ? '<small>Department response &middot; ' + esc(RSI[v.s].label) + '</small>' + (d.x ? '<p class="rresp" title="Click to read the full response">' + esc(d.x) + '</p><button type="button" class="rmore" hidden>Read full response</button>' : '<p class="rresp na">No response written</p>') : '<p><span class="badge b-crit">No department response yet</span></p>') +
      replyPdfs(d.pd) + '</div>';
  }
  // Shows the link under each response that is cut, and "Show less" under one opened. A response in a closed
  // visit has no size yet; it is measured when the visit opens.
  function markCut(root) {
    root.querySelectorAll('.rresp + .rmore').forEach(function (b) {
      var p = b.previousElementSibling, open = p.classList.contains('open');
      if (!open) { if (!p.offsetParent) return; p.dataset.cut = p.scrollHeight > p.clientHeight + 1 ? '1' : ''; }
      b.hidden = !p.dataset.cut;
      b.textContent = open ? 'Show less' : 'Read full response';
    });
  }

  /* Map */
  var map = L.map('map', { preferCanvas: true, minZoom: 5, maxZoom: 14, zoomSnap: 0.5 });
  map.attributionControl.setPrefix(false); // No "Leaflet" or flag in the corner, only the basemap's credit.
  var tileBase = 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_';
  L.tileLayer(tileBase + 'Base/MapServer/tile/{z}/{y}/{x}', { maxZoom: 14, maxNativeZoom: 16, referrerPolicy: 'no-referrer', attribution: 'Basemap &copy; Esri, HERE, Garmin, OpenStreetMap contributors' }).addTo(map);
  L.tileLayer(tileBase + 'Reference/MapServer/tile/{z}/{y}/{x}', { maxZoom: 14, maxNativeZoom: 16, referrerPolicy: 'no-referrer', pane: 'overlayPane' }).addTo(map);
  var css = getComputedStyle($('psrpFindings'));
  var C = { good: css.getPropertyValue('--good').trim(), crit: css.getPropertyValue('--crit').trim(), surf: css.getPropertyValue('--surface').trim(), ink: css.getPropertyValue('--ink').trim(), muted: css.getPropertyValue('--muted').trim() };
  var renderer = L.canvas({ padding: 0.3, tolerance: 5 });
  var pins = L.layerGroup().addTo(map);
  var ring = null, focusPin = null, drawn = {};
  var BOUNDS = [[27.9, 69.6], [34.0, 75.4]];
  function located(h) { return h.la !== null && h.la !== undefined; }
  function size(h) { return 4 + Math.min(h.v.length, 60) / 10; }
  // b: fewer problems at the latest visit than the first; w: more; s: the same; o: visited once.
  function status(h) { return !h.two ? 'o' : h.chg < 0 ? 'b' : h.chg > 0 ? 'w' : 's'; }
  function makeMarker(h) {
    var st = status(h);
    var fill = st === 'b' ? C.good : st === 'w' ? C.crit : st === 's' ? C.muted : C.surf;
    var m = L.circleMarker([h.la, h.lo], { radius: size(h), renderer: renderer, stroke: true, color: st === 'o' ? C.muted : C.surf, weight: st === 'o' ? 1.5 : 1, fillColor: fill, fillOpacity: st === 'o' ? 1 : 0.9 });
    m.bindTooltip(function () {
      return esc(h.name) + ' · ' + pl(h.v.length, 'visit', 'visits') + (h.two ? ' · problems ' + count(h.F.f) + ' → ' + count(h.V.f) : '') + (h.ans ? ' · ' + pl(h.ans, 'response', 'responses') : '');
    }, { direction: 'top', offset: [0, -4] });
    m.on('click', function () { openClinic(h, false); });
    return m;
  }
  // The visits a chosen problem or response points to, at one clinic.
  function matchingVisits(h) {
    var k = state.filter.slice(0, 2), id = state.filter.slice(2);
    if (k === 'f:') return h.v.filter(function (v) { return has(v.f, CI[id].i); });
    if (k === 'l:') return has(h.V.f, CI[id].i) ? [h.V] : [];
    if (k === 's:') return h.v.filter(function (v) { return v.s === id; });
    if (k === 't:') return h.v.filter(function (v) { return has(v.th, THI[id].i); });
    return h.v;
  }
  function matchesFilter(h) { return !state.filter || matchingVisits(h).length > 0; }
  function filterLabel(f) {
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return CI[id] ? CI[id].label + ' (at any visit)' : '';
    if (k === 'l:') return CI[id] ? CI[id].label + ' (at the latest visit)' : '';
    if (k === 's:') return RSI[id] ? RSI[id].label : '';
    if (k === 't:') return THI[id] ? 'Department says: ' + THI[id].label : '';
    return '';
  }
  function matchesMap(h) { return (state.show === 'all' || status(h) === state.show) && matchesFilter(h); }
  var LG = { b: 'Fewer problems at the latest visit than the first', w: 'More problems at the latest visit', s: 'Same number of problems', o: 'Visited once so far' };
  var PC = { b: 'v', w: 'r', s: 's', o: 'o' };
  function renderMap(fit) {
    pins.clearLayers();
    drawn = {};
    var list = clinics(scopedAll()).filter(matchesMap), cnt = { b: 0, w: 0, s: 0, o: 0 }, pts = [], unmapped = 0, visitIds = [];
    list.forEach(function (h) {
      if (state.filter) matchingVisits(h).forEach(function (v) { visitIds.push(v.id); });
      if (!located(h)) { unmapped++; return; }
      cnt[status(h)]++; pins.addLayer(makeMarker(h)); drawn[h.i] = 1; pts.push([h.la, h.lo]);
    });
    // As on the other pages: only a chosen problem or response can be downloaded, and the file holds exactly the
    // visits it points to, as rows of the visit file. Those with no vehicle number have no pin, but they are in the
    // figures above, so they are in the file too, unless the map is narrowed to some clinics.
    var pinned = visitIds.length;
    if (state.filter && state.filter.slice(0, 2) !== 'l:' && state.show === 'all') {
      scopedAll().forEach(function (h) { if (h.nk) matchingVisits(h).forEach(function (v) { visitIds.push(v.id); }); });
    }
    var noPin = visitIds.length - pinned;
    $('map-download').hidden = !(state.filter && visitIds.length);
    if (state.filter) {
      $('dl-ids').value = visitIds.join(',');
      $('dl-issue').value = filterLabel(state.filter);
      $('dl-label').textContent = 'Download ' + pl(visitIds.length, 'visit', 'visits');
    }
    fitSearchHint(); // The button takes room from the search box, or gives it back.
    $('legend').innerHTML = ['b', 'w', 's', 'o'].filter(function (k) { return cnt[k]; }).map(function (k) { return '<div class="lg"><span class="pin ' + PC[k] + '"></span>' + LG[k] + ' <span class="lg-n">' + n(cnt[k]) + '</span></div>'; }).join('') +
      (state.filter ? '<div class="lg"><span class="lg-n">with "' + esc(filterLabel(state.filter)) + '"</span></div>' : '');
    $('map-note').textContent = (state.filter && !pts.length && !unmapped ? 'No clinic in this view matches "' + filterLabel(state.filter) + '". ' : '') +
      (unmapped ? pl(unmapped, 'clinic', 'clinics') + ' in this view ' + (unmapped === 1 ? 'is' : 'are') + ' in a district with no headquarters on file, so ' + (unmapped === 1 ? 'it has' : 'they have') + ' no pin. Search finds ' + (unmapped === 1 ? 'it' : 'them') + '. ' : '') +
      (noPin ? pl(noPin, 'visit', 'visits') + ' with "' + filterLabel(state.filter) + '" ' + (noPin === 1 ? 'has' : 'have') + ' no vehicle number, so no pin; the download has ' + (noPin === 1 ? 'it' : 'them') + ' too. ' : '') +
      'Each pin is one clinic (one vehicle number). The form has no map position, so a district\'s clinics are drawn in a cluster around its headquarters; each visit\'s place is written in its report. A bigger pin means more visits.';
    if (fit) {
      if (pts.length && (state.district || state.filter)) map.fitBounds(L.latLngBounds(pts).pad(0.15), { maxZoom: 11 });
      else map.fitBounds(BOUNDS);
    }
    if (state.sel !== null) placeRing(ALL[state.sel]);
  }
  // The clinic opened always shows inside its ring, even when the map's choices hide its pin.
  function placeRing(h) {
    if (ring) { map.removeLayer(ring); ring = null; }
    if (focusPin) { map.removeLayer(focusPin); focusPin = null; }
    if (h && h.V && !h.nk && located(h)) {
      if (!drawn[h.i]) focusPin = makeMarker(h).addTo(map);
      ring = L.circleMarker([h.la, h.lo], { radius: size(h) + 6, color: C.ink, weight: 2.5, fill: false, interactive: false, renderer: renderer }).addTo(map);
    }
  }
  function syncSeg() { document.querySelectorAll('#mapsec .seg button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.show === state.show)); }); }

  /* Clinic panel */
  function chips(f) { return f ? '<div class="chips">' + places(f, CHK).map(function (c) { return '<span class="chip">' + esc(c.label) + '</span>'; }).join('') + '</div>' : ''; }
  // A photo: small, opening the photo in Google Drive in a new tab, or a "Photo 1" link where Drive can't show it.
  function photo(ref, i) {
    var drive = !/^https?:/i.test(ref);
    var link = drive ? 'https://drive.google.com/open?id=' + encodeURIComponent(ref) : ref;
    var label = 'Photo ' + (i + 1);
    var small = drive ? '<img src="https://drive.google.com/thumbnail?id=' + encodeURIComponent(ref) + '&amp;sz=w400" alt="' + label + ' from the visit" loading="lazy" referrerpolicy="no-referrer">' : '';
    return '<a class="' + (small ? 'thumb' : 'nothumb') + '" href="' + esc(link) + '" target="_blank" rel="noopener noreferrer" title="Open ' + label.toLowerCase() + ' in a new tab">' + small + '<span>' + label + '</span></a>';
  }
  function photos(list) { return list.length ? '<div class="photos" aria-label="Photos from the visit">' + list.map(photo).join('') + '</div>' : '<p class="note">No photo link on this visit.</p>'; }
  // A visit in the clinic's list: its date and problems at once, the rest when it is opened (fillVisit).
  function visitBlock(v, open) {
    var tag = answered(v) ? ' · responded' : v.s === 'N' ? ' · no response' : '', c = count(v.f);
    return '<details class="visit" id="pv-' + v.id + '" data-v="' + v.id + '"' + (open ? ' open' : '') + '><summary><span>' + dl(v.dt) + '</span><small>' + (c ? pl(c, 'problem', 'problems') : 'No problem') + tag + '</small></summary><div class="vbody"' + (open ? '' : ' data-pdf-skip') + '></div></details>';
  }
  function visitBody(v, d) {
    function line(title, list) { return list.length ? '<p><b>' + title + ':</b> ' + esc(list.join(', ')) + '</p>' : ''; }
    var mm = places(v.mm, META.MN);
    return '<p><b>Place:</b> ' + esc(d.loc || '–') + (d.veh ? ' &middot; vehicle as written: ' + esc(d.veh) : ' &middot; <span class="na">no vehicle number</span>') + '</p>' + chips(v.f) +
      line('Absent', d.ab) + line(pl(mm.length, 'medicine', 'medicines') + ' missing', mm) + line('Strips missing', places(v.st, META.SN)) + line('Equipment missing', d.eq) + line('Patients said', d.pi) +
      (!v.nf && v.pa >= 0 ? '<p><b>Patients asked:</b> ' + n(v.pa) + ', satisfied ' + n(v.ps) + (d.rt ? ' &middot; <b>Field team rating:</b> ' + esc(d.rt) : '') + '</p>' : '') +
      photos(d.ph) + (reported(v) ? respBody(v, d) : '');
  }
  function fillVisit(el) {
    var body = el.querySelector(':scope > .vbody'), id = el.dataset.v;
    if (body.dataset.state === 'done' || body.dataset.state === 'wait') return Promise.resolve();
    body.dataset.state = 'wait';
    if (!kept[id]) body.innerHTML = '<p class="cow-wait">Loading the visit…</p>';
    return details([id]).then(function (found) {
      if (!found[id]) throw new Error('Visit ' + id + ' was not found');
      body.innerHTML = visitBody(VISITS[id], found[id]);
      body.dataset.state = 'done';
      markCut(body);
    }).catch(function (error) {
      console.error(error);
      body.dataset.state = '';
      body.innerHTML = '<p>The visit could not be loaded. <button type="button" class="link" data-again>Try again</button></p>';
    });
  }
  function renderHint() {
    $('panel').innerHTML = '<div class="panel-hint"><h3>Clinic report</h3><p>Click a pin on the map, or search a vehicle number above, to see that clinic here.</p><ul>' +
      '<li><b>Green pin:</b> fewer problems at the latest visit than at the first.</li>' +
      '<li><b>Red pin:</b> more problems at the latest visit.</li>' +
      '<li><b>Grey pin:</b> the same number of problems.</li>' +
      '<li><b>White pin:</b> visited once so far.</li></ul><p>Each visit shows its photos; click one to open it in Google Drive.</p></div>';
  }
  // quiet: refreshed after a filter change, so the page is not scrolled to it.
  function openClinic(h, focus, vid, quiet) {
    if (!h || !h.V) return;
    var sameAsOpen = quiet && state.sel === h.i ? Array.prototype.map.call($('panel').querySelectorAll('details.visit[open]'), function (el) { return el.dataset.v; }) : null;
    state.sel = h.i; placeRing(h);
    if (focus && !h.nk && located(h)) map.setView([h.la, h.lo], Math.max(map.getZoom(), 10));
    var fl = count(h.V.f), out = h.av.length - h.v.length;
    var p = '<div class="p-top"><div><div class="p-name">' + esc(h.name) + '</div><div class="p-meta">' + (h.nk ? 'These visits cannot be linked to a clinic, so they have no follow-up' : 'Vehicle number ' + esc(h.key)) + ' &middot; ' + pl(h.v.length, 'SMU visit', 'SMU visits') + '</div></div><button type="button" class="x" id="p-close" aria-label="Close report">×</button></div>';
    p += '<div class="badges">' + (h.nk ? '' : h.two ? '<span class="badge ' + (h.chg < 0 ? 'b-good' : h.chg > 0 ? 'b-crit' : 'b-mute') + '">Problems ' + count(h.F.f) + ' &rarr; ' + fl + ', first to latest</span>' : '<span class="badge b-mute">Visited once</span>') +
      (h.rep ? '<span class="badge b-info">' + n(h.ans) + ' of ' + pl(h.rep, 'report', 'reports') + ' answered</span>' : '') + '</div>';
    if (!h.nk && !located(h)) p += '<p class="note">This district has no headquarters on file, so the clinic has no pin.</p>';
    if (out) p += '<p class="note">' + pl(out, 'visit falls', 'visits fall') + ' outside the dates chosen, so ' + (out === 1 ? 'it is' : 'they are') + ' not shown here.</p>';
    if (!h.nk) p += '<div class="p-sec"><h3>' + (fl ? pl(fl, 'problem', 'problems') : 'No problem') + ' at the latest visit, ' + dl(h.V.dt) + '</h3>' + chips(h.V.f) + '</div>';
    if (h.two) {
      p += '<div class="p-sec"><h3>First and latest visit side by side</h3><table class="cmpt"><thead><tr><th></th><th>First<br>' + dl(h.F.dt) + '</th><th>Latest<br>' + dl(h.V.dt) + '</th></tr></thead><tbody>' +
        places(h.F.f | h.V.f, CHK).map(function (c) { return '<tr><td>' + esc(c.label) + '</td>' + [h.F, h.V].map(function (v) { return '<td>' + (has(v.f, c.i) ? '<span class="bad">✗ Yes</span>' : '<span class="ok">✓ No</span>') + '</td>'; }).join('') + '</tr>'; }).join('') +
        '<tr><td>Medicines missing</td><td>' + count(h.F.mm) + '</td><td>' + count(h.V.mm) + '</td></tr></tbody></table></div>';
    }
    var vs = h.v.slice().reverse();
    var shown = vid !== undefined && vs.some(function (v) { return v.id === vid; });
    p += '<div class="p-sec"><h3>Every visit, latest first</h3>' + vs.map(function (v, i) { return visitBlock(v, sameAsOpen ? sameAsOpen.indexOf(String(v.id)) >= 0 : shown ? v.id === vid : i === 0); }).join('') + '</div>';
    var panel = $('panel');
    panel.innerHTML = p; panel.scrollTop = 0;
    function toVisit() { var el = shown && $('pv-' + vid); if (el) panel.scrollTop = el.offsetTop - panel.offsetTop - 8; }
    // The open visit's details arrive a moment later and make room below it, so it is brought up again then.
    panel.querySelectorAll('details.visit[open]').forEach(function (el) { fillVisit(el).then(function () { if (state.sel === h.i && !quiet) toVisit(); }); });
    toVisit();
    $('p-close').addEventListener('click', function () { state.sel = null; placeRing(null); renderHint(); });
    if (!quiet && page.clientWidth <= 1100) panel.scrollIntoView({ block: 'start' });
  }

  /* Districts, a page at a time */
  function districtRows() {
    return DNAMES.map(function (d) {
      var all = DIST[d].filter(function (h) { return h.V; }), r = { d: d, cl: 0, vs: 0, two: 0, fi: 0, li: 0, ans: 0, rep: 0 }, pr = 0, mm = 0, mN = 0, pa = 0, ps = 0, cnt = zeros(CHK);
      all.forEach(function (h) {
        if (!h.nk) r.cl++;
        if (h.two) { r.two++; r.fi += count(h.F.f); r.li += count(h.V.f); }
        r.vs += h.v.length; r.ans += h.ans; r.rep += h.rep;
        h.v.forEach(function (v) {
          pr += count(v.f); add(v.f, cnt);
          if (!v.nf) { mm += count(v.mm); mN++; if (v.pa >= 0) { pa += v.pa; ps += v.ps; } }
        });
      });
      var top = Math.max.apply(null, cnt), c = CHK[cnt.indexOf(top)];
      r.ppv = r.vs ? pr / r.vs : 0; r.chg = r.two ? (r.li - r.fi) / r.two : -999; r.mpv = mN ? mm / mN : -1; r.sat = pa ? ps / pa : -1;
      r.top = top ? c.label + ' (' + pct(top, r.vs) + '% of visits)' : '';
      return r;
    }).filter(function (r) { return r.vs; });
  }
  var DCOLS = [
    { k: 'd', t: 'District' }, { k: 'cl', t: 'Clinics', r: 1 }, { k: 'vs', t: 'Visits', r: 1 }, { k: 'ppv', t: 'Problems per visit', r: 1 },
    { k: 'chg', t: 'Problems, first → latest visit', r: 1 }, { k: 'mpv', t: 'Medicines missing per visit', r: 1 }, { k: 'sat', t: 'Patients satisfied', r: 1 },
    { k: 'ans', t: 'Reports answered', r: 1 }, { k: 'top', t: 'Most common problem' }
  ];
  function sortedDistricts() {
    var k = state.sort, dir = state.dir;
    return districtRows().sort(function (a, b) { var x = a[k], y = b[k]; return (typeof x === 'string' ? x.localeCompare(y) : x - y) * dir || b.vs - a.vs || a.d.localeCompare(b.d); });
  }
  // The table turns to the page with the district chosen above, or back to the first.
  function showDistrict() {
    var at = sortedDistricts().map(function (r) { return r.d; }).indexOf(state.district);
    state.dPage = at < 0 ? 1 : Math.floor(at / DISTRICTS) + 1;
  }
  function renderDistricts() {
    var k = state.sort, dir = state.dir, rows = sortedDistricts(), total = rows.length;
    var pages = Math.max(1, Math.ceil(total / DISTRICTS));
    state.dPage = Math.min(state.dPage, pages);
    pager('d-pager', state.dPage, DISTRICTS, total, 'districts', state.dAll ? 'on' : 'off');
    if (!state.dAll) rows = rows.slice((state.dPage - 1) * DISTRICTS, state.dPage * DISTRICTS);
    $('dt').innerHTML = '<thead><tr>' + DCOLS.map(function (c) {
      var on = c.k === k;
      return '<th scope="col" class="' + (c.r ? 'r' : '') + '" aria-sort="' + (on ? (dir > 0 ? 'ascending' : 'descending') : 'none') + '"><button type="button" data-sort="' + c.k + '">' + c.t + (on ? (dir > 0 ? ' ↑' : ' ↓') : '') + '</button></th>';
    }).join('') + '</tr></thead><tbody>' + (rows.length ? rows.map(function (r) {
      return '<tr data-district="' + esc(r.d) + '"' + (r.d === state.district ? ' class="on"' : '') + '><td><button type="button" class="dname" data-district="' + esc(r.d) + '">' + esc(r.d) + '</button></td><td class="r">' + n(r.cl) + '</td>' +
        '<td class="r">' + n(r.vs) + '</td><td class="r">' + f1(r.ppv) + '</td><td class="r' + (r.two ? (r.li < r.fi ? ' up' : r.li > r.fi ? ' dn' : '') : '') + '">' + (r.two ? n(r.fi) + ' &rarr; ' + n(r.li) + ' <span class="pct">at ' + n(r.two) + '</span>' : '&ndash;') + '</td>' +
        '<td class="r">' + (r.mpv >= 0 ? f1(r.mpv) : '&ndash;') + '</td><td class="r">' + (r.sat >= 0 ? pct(r.sat, 1) + '%' : '&ndash;') + '</td>' +
        '<td class="r">' + (r.rep ? n(r.ans) + ' <span class="pct">of ' + n(r.rep) + '</span>' : '&ndash;') + '</td><td>' + esc(r.top) + '</td></tr>';
    }).join('') : '<tr><td colspan="' + DCOLS.length + '" class="note">No visit in the dates chosen.</td></tr>') + '</tbody>';
  }
  $('d-pager').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    if (b.dataset.all !== undefined) { state.dAll = !state.dAll; state.dPage = 1; } else state.dPage = Number(b.dataset.page);
    renderDistricts();
    if (!state.dAll) $('districts').scrollIntoView();
  });
  // The section's PDF has every district in the table, whatever is shown on the screen; the table is put back
  // straight after the copy is made (see psrp_shared/pdf-export).
  var dAllBefore = false;
  $('districts').addEventListener('psrp:pdf-start', function () {
    if (!loaded) return;
    dAllBefore = state.dAll; state.dAll = true; renderDistricts();
    $('d-pager').hidden = true;
  });
  $('districts').addEventListener('psrp:pdf-end', function () {
    if (!loaded) return;
    state.dAll = dAllBefore; renderDistricts();
  });

  /* Page */
  function renderAll(fit) {
    var all = scopedAll(), list = clinics(all), V = visitsOf(all), o = summarise(all, V), rv = revisitData(list), fd = followData(V), pd = periodData(V);
    $('f-clear').hidden = !state.district && fullRange();
    if (META.minKey) { $('f-from').value = keyToISO(state.from); $('f-to').value = keyToISO(state.to); }
    nameForPdf();
    renderFlow(o, rv); renderIssues(o); renderChanged(rv); renderResponse(o, V, fd, pd); renderMap(fit); showDistrict(); renderDistricts();
    if (state.sel !== null) {
      var h = ALL[state.sel];
      if (all.indexOf(h) < 0) { state.sel = null; placeRing(null); renderHint(); } else openClinic(h, false, undefined, true);
    }
  }
  // What the page shows, for the name of the PDF made with Export to PDF ("Lahore, visits from ...").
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
    var names = DNAMES.slice();
    if (state.district && names.indexOf(state.district) < 0) names.push(state.district);
    $('f-district').innerHTML = '<option value="">All districts</option>' + names.map(function (d) { return '<option' + (d === state.district ? ' selected' : '') + '>' + esc(d) + '</option>'; }).join('');
  }
  function setDistrict(d) {
    state.district = d; state.reportPage = 1;
    $('f-district').value = d;
    if (loaded) renderAll(true);
    filtersChanged();
  }
  function setRange(a, b) {
    a = Math.max(a || META.minKey, META.minKey); b = Math.min(b || META.maxKey, META.maxKey);
    if (a > b) { var t = a; a = b; b = t; }
    state.from = a; state.to = b; state.reportPage = 1;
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
    state.district = ''; state.from = META.minKey; state.to = META.maxKey; state.reportPage = 1;
    fillDistricts();
    if (loaded) { derive(); renderAll(true); }
    filtersChanged();
  });
  $('f-find').addEventListener('change', function () { state.filter = this.value; if (state.filter) { state.show = 'all'; syncSeg(); } renderMap(true); });
  $('acts-pager').addEventListener('click', function (e) {
    var b = e.target.closest('[data-page]'); if (!b) return;
    state.reportPage = Number(b.dataset.page);
    renderReports(visitsOf(scopedAll()));
  });
  document.querySelector('#mapsec .seg').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    state.show = b.dataset.show; syncSeg(); renderMap(false);
  });
  $('psrpFindings').addEventListener('click', function (e) {
    if (!loaded) return;
    var t = e.target.closest('.rresp');
    if (t) { if (!t.classList.contains('na')) { t.classList.toggle('open'); markCut(t.parentNode); } return; }
    t = e.target.closest('.rmore');
    if (t) { t.previousElementSibling.classList.toggle('open'); markCut(t.parentNode); return; }
    t = e.target.closest('[data-again]');
    if (t) { fillVisit(t.closest('details.visit')); return; }
    // A photo or link opens in its own tab; nothing else happens.
    if (e.target.closest('a[href]')) return;
    t = e.target.closest('[data-open]');
    if (t) { $('mapsec').scrollIntoView(); openClinic(ALL[t.dataset.open], true, Number(t.dataset.visit)); return; }
    t = e.target.closest('[data-filter]');
    if (t) { selectFilter(t.dataset.filter); return; }
    t = e.target.closest('[data-sort]');
    if (t) { var k = t.dataset.sort; if (state.sort === k) state.dir = -state.dir; else { state.sort = k; state.dir = (k === 'd' || k === 'top') ? 1 : -1; } state.dPage = 1; renderDistricts(); return; }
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
  /* Search: vehicles and districts at once, then the places, which the server looks through */
  function squash(s) { return String(s).toLowerCase().replace(/[^a-z0-9]/g, ''); }
  var HITS = 15, searched = 0, waiting = 0;
  function showHits(hits, more) {
    $('results').innerHTML = hits.slice(0, HITS).map(function (x) {
      return '<button type="button" data-hit="' + x.h.i + '"' + (x.v ? ' data-hv="' + x.v.id + '"' : '') + '>' + esc(x.t) + '<small>' + esc(x.s) + '</small></button>';
    }).join('') + (more ? '<button type="button" disabled>Looking for places…</button>' : hits.length ? '' : '<button type="button" disabled>No match found</button>');
    $('results').hidden = false;
  }
  $('q').addEventListener('input', function () {
    var raw = this.value.trim(), q = raw.toLowerCase(), qs = squash(raw), ask = ++searched, hits = [];
    clearTimeout(waiting);
    if (q.length < 2 || !loaded) { $('results').hidden = true; return; }
    ALL.forEach(function (h) {
      if (!h.nk && h.V && ((qs && (squash(h.key).indexOf(qs) >= 0 || squash(h.veh).indexOf(qs) >= 0)) || h.d.toLowerCase().indexOf(q) >= 0)) hits.push({ h: h, t: h.name, s: pl(h.v.length, 'visit', 'visits') });
    });
    if (hits.length >= HITS) { showHits(hits); return; }
    showHits(hits, true);
    waiting = setTimeout(function () {
      fetch(page.dataset.placesUrl + '?' + new URLSearchParams({ q: raw }), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (response) { return response.ok ? response.json() : []; })
        .catch(function () { return []; })
        .then(function (found) {
          if (ask !== searched) return;
          found.forEach(function (x) { var v = VISITS[x.id]; if (v && v.k >= state.from && v.k <= state.to) hits.push({ h: v.h, v: v, t: x.loc, s: v.h.name + ' · ' + dl(v.dt) }); });
          showHits(hits);
        });
    }, 250);
  });
  $('results').addEventListener('click', function (e) {
    var b = e.target.closest('[data-hit]'); if (!b) return;
    openClinic(ALL[b.dataset.hit], true, b.dataset.hv !== undefined ? Number(b.dataset.hv) : undefined);
    searched++; clearTimeout(waiting);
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
  var search = $('q'), searchWords = [search.placeholder, 'Vehicle, district, place'], measure = document.createElement('canvas').getContext('2d');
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
  // A wider or narrower panel cuts responses in other places; opening a visit shows more of them.
  var panelWidth = 0;
  new ResizeObserver(function (en) { var w = Math.round(en[0].contentRect.width); if (w !== panelWidth) { panelWidth = w; markCut($('panel')); } }).observe($('panel'));
  // A closed visit shows nothing in the PDF, so its photos are not fetched for it (see psrp_shared/pdf-export).
  $('panel').addEventListener('toggle', function (e) {
    var body = e.target.matches && e.target.matches('details.visit') ? e.target.querySelector(':scope > .vbody') : null;
    if (body) { body.toggleAttribute('data-pdf-skip', !e.target.open); if (e.target.open) fillVisit(e.target); }
    markCut($('panel'));
  }, true);

  function start(data) {
    META = data.meta;
    CHK = META.chk.map(function (c, i) { return { i: i, id: c[0], label: c[1] }; });
    CI = {}; CHK.forEach(function (c) { CI[c.id] = c; });
    TH = META.themes.map(function (t, i) { return { i: i, id: t[0], label: t[1] }; });
    THI = {}; TH.forEach(function (t) { THI[t.id] = t; });
    META.rfirstKey = META.rfirst ? isoToKey(META.rfirst) : 0;
    META.lastAnsKey = META.lastAns ? isoToKey(META.lastAns) : 0;

    DIST = {}; DNAMES = data.d.map(function (d) { DIST[d[0]] = []; return d[0]; });
    ALL = data.u.map(function (u, i) {
      var d = data.d[u[0]], h = { i: i, d: d[0], key: u[1], nk: u[1] === '', veh: u[2], la: d[1], lo: d[2], av: [], v: [] };
      h.name = h.nk ? 'Visits with no vehicle number, ' + h.d : 'Clinic ' + (h.veh || h.key) + ', ' + h.d;
      DIST[h.d].push(h);
      return h;
    });

    // Visits come once, in date order for each clinic; the date filter picks from them. The next visit is the next
    // SMU visit on file to the same vehicle.
    var L = data.v, day = {}, zero = META.day0 ? Date.parse(META.day0 + 'T00:00:00Z') : 0, nf = CI.nf.i, min = '', max = '';
    VISITS = {};
    L.id.forEach(function (id, i) {
      var h = ALL[L.u[i]], dt = day[L.dt[i]] || (day[L.dt[i]] = new Date(zero + L.dt[i] * 864e5).toISOString().slice(0, 10)), before = h.av[h.av.length - 1];
      var v = VISITS[id] = { i: i, id: id, h: h, dt: dt, k: isoToKey(dt), f: L.f[i], nf: has(L.f[i], nf), mm: L.mm[i], st: L.st[i], pa: L.pa[i], ps: L.ps[i], s: L.s[i], th: L.th[i], next: null };
      if (before && !h.nk) before.next = v;
      h.av.push(v);
      if (!min || dt < min) min = dt;
      if (!max || dt > max) max = dt;
    });

    // A district's clinics have no position of their own: the pins spread around its headquarters like the seeds of a
    // sunflower, the most visited in the middle. Worked out once, so a pin stays put whatever the filters are.
    DNAMES.forEach(function (d) {
      DIST[d].filter(function (h) { return !h.nk && located(h); }).sort(function (a, b) { return b.av.length - a.av.length; }).forEach(function (h, i) {
        var r = 0.04 * Math.sqrt(i + 0.5), a = i * 2.39996;
        h.la += r * Math.sin(a); h.lo += r * Math.cos(a) * 1.15;
      });
    });
    META.minKey = isoToKey(min); META.maxKey = isoToKey(max);

    fillDistricts();
    $('f-district').value = state.district;
    function group(label, list, key) { return '<optgroup label="' + label + '">' + list.map(function (t) { return '<option value="' + key + t.id + '">' + esc(t.label) + '</option>'; }).join('') + '</optgroup>'; }
    $('f-find').innerHTML = '<option value="">Any clinic</option>' + group('Found at the latest visit', CHK, 'l:') + group('Found at any visit', CHK, 'f:') +
      group('Department response', RS, 's:') + group('Department says', TH, 't:');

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
