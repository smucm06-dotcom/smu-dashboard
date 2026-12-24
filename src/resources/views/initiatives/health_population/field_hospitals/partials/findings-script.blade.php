<script>
// Everything above the records table, and the five cards in the banner, is worked out here from one download, so
// changing a filter is instant and does not reload the page. It follows the Field Hospitals design: each district
// has one field hospital that SMU visits again and again; a hospital's first and latest visit are compared; and
// each SMU report is counted once, by the status in the department's response sheet. The date filter chooses the
// visits; a visit's report and response go with it.
(function () {
  'use strict';

  var page = document.getElementById('psrpPage');

  // A reply's photos, submitted with it on the page: small squares that open the photo in a new tab.
  function replyImages(ids) {
    if (!ids || !ids.length) return '';
    return '<small>Photos sent with the response</small><span class="resp-imgs">' + ids.map(function (id, i) {
      var url = esc(page.dataset.imageUrl.replace('__id__', id));
      return '<a href="' + url + '" target="_blank" rel="noopener" title="Photo ' + (i + 1) + '"><img src="' + url + '" alt="Photo ' + (i + 1) + ' of the response" loading="lazy"></a>';
    }).join('') + '</span>';
  }
  // A response's evidence PDFs, submitted with it on the page: links that open the PDF in a new tab.
  function replyPdfs(ids) {
    if (!ids || !ids.length) return '';
    return '<small>Evidence (PDF)</small><span class="resp-pdfs">' + ids.map(function (id, i) {
      var url = esc(page.dataset.evidenceUrl.replace('__id__', id));
      return '<a href="' + url + '" target="_blank" rel="noopener">Evidence PDF ' + (i + 1) + '</a>';
    }).join('') + '</span>';
  }

  var ALL = [], META = { chk: [], themes: [], minKey: 0, maxKey: 0 }, CHK = [], CI = {}, TH = [], THI = {}, loaded = false;
  var TILES = ['med', 'eq', 'lab', 'cln', 'aw', 'tab', 'stf', 'loc'];
  var RS = [
    { id: 'F', label: 'Marked fully actioned', sub: 'The department explained or settled every point', sw: 'r-fixed', badge: 'b-good' },
    { id: 'P', label: 'Marked partly actioned', sub: 'Some points answered, others pending (stock, repairs, kits)', sw: 'r-plan', badge: 'b-warn' },
    { id: 'N', label: 'No department response yet', sub: 'Report sent, nothing received', sw: 'r-none', badge: 'b-crit' }
  ];
  var RSI = {}; RS.forEach(function (t) { RSI[t.id] = t; });
  var TYN = { L: 'Large Field Hospital', S: 'Small Field Hospital' };
  // Answered reports shown before "Show all".
  var ACTS = 12;

  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function n(x) { return Number(x).toLocaleString('en-US'); }
  function pct(a, b) { if (!b) return 0; var p = a / b * 100; return p > 0 && p < 0.5 ? '<1' : p > 99.5 && p < 100 ? '>99' : Math.round(p); }
  function pl(c, one, many) { return n(c) + ' ' + (c === 1 ? one : many); }
  function dl(iso) { if (!iso) return ''; var p = iso.split('-'); return Number(p[2]) + ' ' + MN[Number(p[1]) - 1] + ' ' + p[0]; }
  function ml(iso) { var p = iso.split('-'); return MN[Number(p[1]) - 1] + ' ' + p[0]; }
  function median(a) { if (!a.length) return null; a = a.slice().sort(function (x, y) { return x - y; }); var m = Math.floor(a.length / 2); return a.length % 2 ? a[m] : Math.round((a[m - 1] + a[m]) / 2); }
  function f1(x) { return (Math.round(x * 10) / 10).toFixed(1); }
  function range(a, b) { return ml(a) === ml(b) ? ml(a) : ml(a) + ' to ' + ml(b); }

  /* Dates: the filter keeps the visits made between From and To. */
  function keyToISO(k) { var s = String(k); return s.slice(0, 4) + '-' + s.slice(4, 6) + '-' + s.slice(6, 8); }
  function isoToKey(s) { return s ? Number(s.replace(/-/g, '')) : 0; }
  function keyLabel(k) { return dl(keyToISO(k)); }
  function fullRange() { return state.from === META.minKey && state.to === META.maxKey; }
  function rangeText() { return keyLabel(state.from) + ' to ' + keyLabel(state.to); }

  /* Per-hospital fields that depend on the visits in the date range */
  function derive() {
    ALL.forEach(function (h) {
      h.v = h.av.filter(function (v) { var k = isoToKey(v.dt); return k >= state.from && k <= state.to; });
      h.F = h.v.length ? h.v[0] : null;
      h.V = h.v.length ? h.v[h.v.length - 1] : null;
      h.two = h.v.length > 1;
      h.f = h.V ? h.V.f : [];
      h.chg = h.two ? h.V.f.length - h.F.f.length : null;
      h.rep = h.v.filter(function (v) { return v.r && v.r.s !== 'I'; });
      h.ans = h.rep.filter(function (v) { return v.r.s !== 'N'; });
      h.th = {}; h.ans.forEach(function (v) { v.r.th.forEach(function (t) { h.th[t] = 1; }); });
      h.any = {}; h.v.forEach(function (v) { v.f.forEach(function (k) { h.any[k] = 1; }); });
    });
  }

  var state = { district: $('f-district').value, from: isoToKey($('f-from').value), to: isoToKey($('f-to').value), show: 'all', filter: '', sel: null, actsAll: false, dAll: false, sort: 'ppv', dir: -1 };
  // A hospital shows while it has a visit in the dates chosen.
  function scoped() { return ALL.filter(function (h) { return h.V && (!state.district || h.d === state.district); }); }
  function where() { return state.district ? ' in ' + state.district : ''; }
  function visitsOf(list) { var a = []; list.forEach(function (h) { a = a.concat(h.v); }); return a; }

  /* Summary */
  function summarise(list) {
    var V = visitsOf(list), o = { h: list.length, v: V.length, iss: 0, find: {}, vac: 0, pa: 0, ps: 0, mm: 0, medN: 0, meds: {}, rep: 0, st: { F: 0, P: 0, N: 0 }, noiss: 0, norow: 0, th: {}, pen: 0, two: 0, first: null, last: null };
    CHK.forEach(function (c) { o.find[c.id] = 0; });
    TH.forEach(function (t) { o.th[t.id] = 0; });
    V.forEach(function (v) {
      if (v.f.length) o.iss++;
      v.f.forEach(function (k) { o.find[k]++; });
      if (v.vac) o.vac++;
      if (v.f.indexOf('nf') < 0) { o.pa += v.pa; o.ps += v.ps; o.mm += v.mm.length; o.medN++; v.mm.forEach(function (m) { o.meds[m] = (o.meds[m] || 0) + 1; }); }
      if (!v.r) o.norow++;
      else if (v.r.s === 'I') o.noiss++;
      else { o.rep++; o.st[v.r.s]++; v.r.th.forEach(function (t) { o.th[t]++; }); if (v.r.pen) o.pen++; }
      if (!o.first || v.dt < o.first) o.first = v.dt;
      if (!o.last || v.dt > o.last) o.last = v.dt;
    });
    list.forEach(function (h) { if (h.two) o.two++; });
    o.ans = o.st.F + o.st.P;
    return o;
  }

  /* First vs latest visit, at the hospitals visited more than once */
  function revisitData(list) {
    var L = list.filter(function (h) { return h.two; });
    var rows = CHK.map(function (c) {
      var a = { c: c, a: 0, b: 0, gone: 0, same: 0, neu: 0 };
      L.forEach(function (h) {
        var x = h.F.f.indexOf(c.id) >= 0, y = h.V.f.indexOf(c.id) >= 0;
        if (x) a.a++; if (y) a.b++;
        if (x && !y) a.gone++; else if (!x && y) a.neu++; else a.same++;
      });
      return a;
    }).filter(function (a) { return a.a || a.b; }).sort(function (p, q) { return (q.a - q.b) - (p.a - p.b) || q.a - p.a; });
    var fi = 0, li = 0, better = 0, worse = 0, nv = [];
    L.forEach(function (h) { fi += h.F.f.length; li += h.V.f.length; if (h.chg < 0) better++; else if (h.chg > 0) worse++; nv.push(h.v.length); });
    var med = rows.filter(function (a) { return a.c.id === 'med'; })[0] || { a: 0, b: 0 };
    return { n: L.length, rows: rows, fi: fi, li: li, better: better, worse: worse, nv: median(nv), med: med };
  }

  /* After an answered report: were its problems gone at the next SMU visit? */
  function followData(list) {
    var o = { rep: 0, seen: 0, a: 0, gone: 0 };
    visitsOf(list).forEach(function (v) {
      if (!v.r || (v.r.s !== 'F' && v.r.s !== 'P')) return;
      o.rep++;
      if (!v.next) return;
      o.seen++;
      v.f.forEach(function (k) { o.a++; if (v.next.f.indexOf(k) < 0) o.gone++; });
    });
    return o;
  }

  /* Problems per visit while the department was answering, and after */
  function periodData(list) {
    var a = [0, 0], b = [0, 0];
    if (!META.rfirst || !META.lastAns) return { a: a, b: b };
    visitsOf(list).forEach(function (v) {
      if (v.dt < META.rfirst) return;
      var p = v.dt <= META.lastAns ? a : b;
      p[0] += v.f.length; p[1]++;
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
    var one = state.district ? scoped()[0] : null;
    setCard('c-total', o.h, one ? TYN[one.ty] || 'Field hospital' : state.district ? 'Not visited in the dates chosen' : 'One per district, in ' + n(o.h) + ' of Punjab\'s ' + n(META.districts) + ' districts');
    setCard('c-visited', o.v, o.v ? range(o.first, o.last) : 'No visit in this selection');
    setCard('c-issues', o.iss, o.v ? pct(o.iss, o.v) + '% of visits found at least one problem' : '');
    setCard('c-replied', o.ans, 'Of ' + pl(o.rep, 'report', 'reports') + ' with issues sent to the department');
    setCard('c-twice', rv.n, rv.n ? (rv.n === 1 ? 'Hospital' : 'Hospitals') + ' SMU went back to; usually ' + pl(rv.nv, 'visit', 'visits') + ' each' : 'Visited only once so far');
  }

  function irow(label, c, max, of, filter) {
    return '<button type="button" class="irow"' + (filter ? ' data-filter="' + filter + '"' : '') + '><span>' + esc(label) + '</span><span class="bar"><i style="width:' + (max ? c / max * 100 : 0) + '%"></i></span><span class="num"><b>' + n(c) + '</b></span><span class="num pct">' + pct(c, of) + '%</span></button>';
  }
  function irowHead(a, b) { return '<div class="irow irow-h"><span>' + a + '</span><span></span><span class="num">' + b + '</span><span class="num">Share</span></div>'; }

  /* Issues */
  function renderIssues(o) {
    $('iss-sub').textContent = o.v ? 'What field teams found at every visit' + where() + ' (' + pl(o.v, 'visit', 'visits') + '). A hospital visited many times counts at each visit. Click any issue to see those hospitals on the map.' : 'No visit in this selection.';
    $('tiles').innerHTML = TILES.filter(function (id) { return CI[id]; }).map(function (id) {
      var c = CI[id], k = o.find[id];
      return '<button type="button" class="tile" data-filter="f:' + id + '"><b>' + n(k) + '</b><span>' + esc(c.label) + '</span><small>' + pct(k, o.v) + '% of visits</small></button>';
    }).join('');
    var rest = CHK.filter(function (c) { return TILES.indexOf(c.id) < 0; }).sort(function (a, b) { return o.find[b.id] - o.find[a.id]; });
    var mx = Math.max.apply(null, rest.map(function (c) { return o.find[c.id]; }).concat([o.vac, 1]));
    $('other-rows').innerHTML = irowHead('Finding', 'Visits') + rest.map(function (c) { return irow(c.label, o.find[c.id], mx, o.v, 'f:' + c.id); }).join('') +
      irow('Only the vaccinator absent *', o.vac, mx, o.v, 'vac') + '<p class="note">* Not counted as an issue: the department says the vaccinator is not on the field hospital staff list.</p>';
    $('pm-sub').textContent = o.medN ? 'At the ' + pl(o.medN, 'visit', 'visits') + ' where the hospital was found. Patients were asked by the field team on the visit day.' : 'No visit in this selection found the hospital.';
    $('pm').innerHTML = o.medN ? '<div><b>' + pct(o.ps, o.pa) + '%</b><span>of ' + n(o.pa) + ' patients asked said they were satisfied</span></div><div><b>' + f1(o.mm / o.medN) + '</b><span>medicines missing per visit, of the ' + META.nMed + ' on the list</span></div>' : '';
    var top = Object.keys(o.meds).sort(function (a, b) { return o.meds[b] - o.meds[a] || a.localeCompare(b); }).slice(0, 6);
    $('meds').innerHTML = top.length ? '<h4>Medicines missing most often</h4>' + top.map(function (m) { return '<div><span>' + esc(m) + '</span><span>' + pct(o.meds[m], o.medN) + '% of visits</span></div>'; }).join('') : '';
  }

  /* Impact */
  function renderChanged(rv) {
    $('ch-sub').textContent = (rv.n ? 'First, what SMU field teams saw when they went back to the same field hospital: its first visit against its latest visit. ' : 'No hospital' + where() + ' was visited more than once. ') + 'Then, what the department says about the issues SMU reported.';
    var up = rv.li > rv.fi;
    $('imp-1').classList.toggle('neg', rv.n > 0 && up);
    $('imp-1').innerHTML = '<span class="imp-tag">' + (rv.n && up ? 'Key finding' : 'Impact') + '</span><div class="imp-num">' + (rv.n ? n(rv.fi) + ' &rarr; ' + n(rv.li) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (rv.n ? 'problems found, first visit to latest visit' : 'Visited only once so far') + '</b><small>' +
      (rv.n ? n(rv.better) + ' ' + (rv.better === 1 ? 'hospital' : 'hospitals') + ' had fewer problems at the latest visit, ' + n(rv.worse) + ' had more' + (rv.fi ? ' (' + (up ? 'up ' : 'down ') + Math.abs(Math.round((rv.li - rv.fi) / rv.fi * 100)) + '% overall)' : '') + '. Seen by SMU field teams, not claimed by the department.' : '') + '</small></div>';
    var md = rv.med, mDown = md.b < md.a;
    $('imp-2').classList.toggle('neg', rv.n > 0 && md.b > md.a);
    $('imp-2').innerHTML = '<span class="imp-tag">' + (rv.n && md.b > md.a ? 'Key finding' : 'Impact') + '</span><div class="imp-num">' + (rv.n ? n(md.a) + ' &rarr; ' + n(md.b) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (rv.n ? 'hospitals with medicines missing, first visit to latest visit' : '') + '</b><small>' + (rv.n ? (mDown ? 'Medicines are the one problem that clearly went down. ' : '') + 'A hospital counts if any of the ' + META.nMed + ' listed medicines was not there.' : '') + '</small></div>';
    $('rev-t').innerHTML = rv.n ? '<thead><tr><th>Problem</th><th class="r">First visit</th><th class="r">Latest visit</th><th>Change at each hospital</th></tr></thead><tbody>' + rv.rows.map(function (a) {
      var tt = a.gone + a.same + a.neu || 1, cls = a.b < a.a ? 'up' : a.b > a.a ? 'dn' : '';
      return '<tr data-filter="f:' + a.c.id + '"><td class="lab">' + esc(a.c.label) + '</td><td class="r">' + n(a.a) + '</td><td class="r ' + cls + '">' + n(a.b) + '</td>' +
        '<td><div class="chg"><div class="stack" role="img" aria-label="' + a.gone + ' gone, ' + a.same + ' same, ' + a.neu + ' new" data-tip="<b>' + esc(a.c.label) + '</b>' + n(a.gone) + ' hospitals: problem gone<br>' + n(a.neu) + ' hospitals: new problem"><i class="s-more" style="width:' + a.gone / tt * 100 + '%"></i><i class="s-same" style="width:' + a.same / tt * 100 + '%"></i><i class="s-less" style="width:' + a.neu / tt * 100 + '%"></i></div><span>' + n(a.gone) + ' gone, ' + n(a.neu) + ' new</span></div></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No hospital visited more than once in this selection.</td></tr></tbody>';
  }

  /* Department response */
  function renderResponse(o, list, fd, pd) {
    $('ans-sub').innerHTML = o.rep ? 'SMU has sent a report to the department after each visit' + (META.rfirst ? ' since ' + ml(META.rfirst) : '') + '. Below are the reports that raised issues' + (o.noiss ? ' (' + n(o.noiss) + ' more found no issue and need no answer)' : '') + ', each counted once by the status in the response sheet. Click a group to see those hospitals on the map.' : 'No report with issues in this selection.';
    var tot = o.rep || 1;
    $('segbar').innerHTML = RS.map(function (t) {
      var c = o.st[t.id]; if (!c) return '';
      return '<i class="' + t.sw + '" style="width:' + (c / tot * 100) + '%" data-tip="<b>' + esc(t.label) + '</b>' + pl(c, 'report', 'reports') + ', ' + pct(c, tot) + '%"></i>';
    }).join('');
    $('segbar').setAttribute('aria-label', RS.map(function (t) { return t.label + ' ' + o.st[t.id]; }).join(', '));
    $('outs').innerHTML = RS.map(function (t) {
      return '<button type="button" class="card out" data-filter="s:' + t.id + '"><div class="out-num">' + n(o.st[t.id]) + '</div><div class="out-lbl"><span class="sw ' + t.sw + '"></span>' + esc(t.label) + '</div><div class="out-sub">' + esc(t.sub) + '</div></button>';
    }).join('');
    var later = META.lastAns ? visitsOf(list).filter(function (v) { return v.r && v.r.s === 'N' && v.dt > META.lastAns; }).length : 0;
    var pa = pd.a[1] ? pd.a[0] / pd.a[1] : null, pb = pd.b[1] ? pd.b[0] / pd.b[1] : null;
    // The gap only shows while the department's latest answer is older than SMU's latest report with issues.
    var gap = o.rep && META.lastAns && later > 0;
    $('gap-note').innerHTML = gap ? '<b>Key finding: no department response since ' + ml(META.lastAns) + '.</b> Every answered report is for a visit made between ' + dl(META.rfirst) + ' and ' + dl(META.lastAns) + '. The ' + pl(later, 'report', 'reports') + ' with issues after that' + where() + ' have no response yet. ' +
      (pa !== null && pb !== null ? 'Over the same time, SMU found ' + f1(pa) + ' problems per visit up to ' + ml(META.lastAns) + ' and ' + f1(pb) + ' per visit after it. This does not prove one caused the other.' : '') : '';
    $('gap-note').parentNode.hidden = !gap;
    var rows = TH.map(function (t) { return { t: t, c: o.th[t.id] }; }).filter(function (x) { return x.c; }).sort(function (a, b) { return b.c - a.c; });
    var mx = Math.max.apply(null, rows.map(function (x) { return x.c; }).concat([1]));
    $('th-t').innerHTML = rows.length ? '<thead><tr><th>Department says</th><th class="r">Responses</th><th></th></tr></thead><tbody>' + rows.map(function (x) {
      return '<tr data-filter="t:' + x.t.id + '"><td class="lab">' + esc(x.t.label) + '</td><td class="r">' + n(x.c) + '</td><td><div class="stack" style="min-width:120px"><i class="r-plan" style="width:' + x.c / mx * 100 + '%"></i></div></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';

    var ans = visitsOf(list).filter(function (v) { return v.r && (v.r.s === 'F' || v.r.s === 'P'); }).sort(function (a, b) { return a.dt < b.dt ? 1 : a.dt > b.dt ? -1 : b.id - a.id; });
    $('acts').innerHTML = ans.length ? '<thead><tr><th>Field hospital</th><th>Visit</th><th>Status</th><th>What the department says</th><th>Next SMU visit</th></tr></thead><tbody>' + ans.map(function (v, i) {
      var nx = v.next, g = nx ? v.f.filter(function (k) { return nx.f.indexOf(k) < 0; }).length : 0;
      return '<tr data-open="' + esc(v.h.k) + '" data-visit="' + v.id + '"' + (i >= ACTS && !state.actsAll ? ' hidden' : '') + '><td class="lab">' + esc(v.h.name) + '<small>' + esc(v.loc) + '</small></td><td>' + dl(v.dt) + '<small>' + pl(v.f.length, 'problem', 'problems') + ' on the form</small></td><td><span class="badge ' + RSI[v.r.s].badge + '">' + (v.r.s === 'F' ? 'Fully' : 'Partly') + '</span>' + (v.r.pen ? '<span class="badge b-info">Penalty</span>' : '') + '</td><td>' +
        esc(v.r.th.map(function (t) { return THI[t] ? THI[t].label : t; }).join('; ')) + '</td><td>' + (nx ? dl(nx.dt) + '<small>' + (v.f.length ? n(g) + ' of ' + n(v.f.length) + ' gone, ' + pl(nx.f.length, 'problem', 'problems') + ' in all' : pl(nx.f.length, 'problem', 'problems')) + '</small>' : '<span class="na">Not visited again</span>') + '</td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';
    $('acts-more').hidden = ans.length <= ACTS;
    $('acts-more').textContent = state.actsAll ? 'Show fewer' : 'Show all ' + n(ans.length) + ' answered reports';
    $('caveat').innerHTML = o.rep ? '<b>These are the department\'s own statements.</b> ' + (fd.a ? 'At the next SMU visit after an answered report, ' + n(fd.gone) + ' of the ' + n(fd.a) + ' problems on that visit\'s form were gone (' + pct(fd.gone, fd.a) + '%). ' : '') +
      (o.pen ? n(o.pen) + ' responses say a penalty will be or was applied to the service provider. ' : '') + 'The status (fully or partly actioned) is as marked in the response sheet.'
      : ALL.some(function (h) { return h.av.some(function (v) { return v.r; }); }) ? ''
      : '<b>No department response yet.</b> The department\'s responses appear here once its response file is uploaded.';
    $('caveat').parentNode.hidden = !$('caveat').innerHTML;
  }
  // SMU's observation and the department's response to a visit's report. A long response is cut to three lines
  // with a "Read full response" link (markCut).
  function respBody(v) {
    var r = v.r;
    return '<div class="reply"><small>SMU observation</small><p>' + (r.o ? esc(r.o) : '<span class="na">No observation written in the sheet</span>') + '</p>' + (r.m && !/^all medicines available\.?$/i.test(r.m) ? '<small>Medicines reported missing</small><p>' + esc(r.m) + '</p>' : '') +
      (r.s === 'F' || r.s === 'P' ? '<small>Department response &middot; ' + esc(RSI[r.s].label) + '</small>' + (r.x ? '<p class="rresp" title="Click to read the full response">' + esc(r.x) + '</p><button type="button" class="rmore" hidden>Read full response</button>' : '<p class="rresp na">No response written</p>') : r.s === 'N' ? '<p><span class="badge b-crit">No department response yet</span></p>' : '') +
      replyImages(r.im) + replyPdfs(r.pd) + '</div>';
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
  var renderer = L.canvas({ padding: 0.3, tolerance: 6 });
  var pins = L.layerGroup().addTo(map);
  var ring = null, focusPin = null, drawn = {};
  var BOUNDS = [[27.9, 69.6], [34.0, 75.4]];
  function located(h) { return h.la !== null && h.la !== undefined; }
  function size(h) { return 7 + Math.min(h.v.length, 90) / 12; }
  // b: fewer problems at the latest visit than the first; w: more; s: the same; o: visited once.
  function status(h) { return !h.two ? 'o' : h.chg < 0 ? 'b' : h.chg > 0 ? 'w' : 's'; }
  function makeMarker(h) {
    var st = status(h);
    var fill = st === 'b' ? C.good : st === 'w' ? C.crit : st === 's' ? C.muted : C.surf;
    var m = L.circleMarker([h.la, h.lo], { radius: size(h), renderer: renderer, stroke: true, color: st === 'o' ? C.muted : C.surf, weight: st === 'o' ? 2 : 1.5, fillColor: fill, fillOpacity: st === 'o' ? 1 : 0.9 });
    m.bindTooltip(function () {
      return esc(h.name) + ' · ' + pl(h.v.length, 'visit', 'visits') + (h.two ? ' · problems ' + h.F.f.length + ' → ' + h.V.f.length : '') + (h.ans.length ? ' · ' + pl(h.ans.length, 'response', 'responses') : '');
    }, { direction: 'top', offset: [0, -4] });
    m.on('click', function () { openHosp(h, false); });
    return m;
  }
  // The visits a chosen problem or response points to, at one hospital.
  function matchingVisits(h) {
    var f = state.filter, k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return h.v.filter(function (v) { return v.f.indexOf(id) >= 0; });
    if (k === 'l:') return h.V && h.V.f.indexOf(id) >= 0 ? [h.V] : [];
    if (k === 's:') return h.rep.filter(function (v) { return v.r.s === id; });
    if (k === 't:') return h.ans.filter(function (v) { return v.r.th.indexOf(id) >= 0; });
    if (f === 'vac') return h.v.filter(function (v) { return v.vac; });
    return h.v;
  }
  function matchesFilter(h) { return !state.filter || matchingVisits(h).length > 0; }
  function filterLabel(f) {
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return CI[id] ? CI[id].label + ' (at any visit)' : '';
    if (k === 'l:') return CI[id] ? CI[id].label + ' (at the latest visit)' : '';
    if (k === 's:') return RSI[id] ? RSI[id].label : '';
    if (k === 't:') return THI[id] ? 'Department says: ' + THI[id].label : '';
    if (f === 'vac') return 'Only the vaccinator absent';
    return '';
  }
  function matchesMap(h) { return (state.show === 'all' || status(h) === state.show) && matchesFilter(h); }
  var LG = { b: 'Fewer problems at the latest visit than the first', w: 'More problems at the latest visit', s: 'Same number of problems', o: 'Visited once so far' };
  var PC = { b: 'v', w: 'r', s: 's', o: 'o' };
  function renderMap(fit) {
    pins.clearLayers();
    drawn = {};
    var list = scoped().filter(matchesMap), cnt = { b: 0, w: 0, s: 0, o: 0 }, pts = [], unmapped = 0, visitIds = [];
    list.forEach(function (h) {
      if (state.filter) matchingVisits(h).forEach(function (v) { visitIds.push(v.id); });
      if (!located(h)) { unmapped++; return; }
      cnt[status(h)]++; pins.addLayer(makeMarker(h)); drawn[h.k] = 1; pts.push([h.la, h.lo]);
    });
    // As on the other pages: only a chosen problem or response can be downloaded, and the file holds exactly the
    // visits it points to at the hospitals shown, as rows of the visit file.
    $('map-download').hidden = !(state.filter && visitIds.length);
    if (state.filter) {
      $('dl-ids').value = visitIds.join(',');
      $('dl-issue').value = filterLabel(state.filter);
      $('dl-label').textContent = 'Download ' + pl(visitIds.length, 'visit', 'visits');
    }
    fitSearchHint(); // The button takes room from the search box, or gives it back.
    $('legend').innerHTML = ['b', 'w', 's', 'o'].filter(function (k) { return cnt[k]; }).map(function (k) { return '<div class="lg"><span class="pin ' + PC[k] + '"></span>' + LG[k] + ' <span class="lg-n">' + n(cnt[k]) + '</span></div>'; }).join('') +
      (state.filter ? '<div class="lg"><span class="lg-n">with "' + esc(filterLabel(state.filter)) + '"</span></div>' : '');
    $('map-note').textContent = (state.filter && !pts.length && !unmapped ? 'No hospital in this view matches "' + filterLabel(state.filter) + '". ' : '') +
      (unmapped ? pl(unmapped, 'hospital', 'hospitals') + ' in this view ' + (unmapped === 1 ? 'is' : 'are') + ' in a district with no headquarters on file, so ' + (unmapped === 1 ? 'it has' : 'they have') + ' no pin. Search finds ' + (unmapped === 1 ? 'it' : 'them') + '. ' : '') +
      'Pins are at the district headquarters: the field hospital moves from place to place, and each visit\'s place is in its report. A bigger pin means more visits.';
    if (fit) {
      if (pts.length && (state.district || state.filter)) map.fitBounds(L.latLngBounds(pts).pad(0.4), { maxZoom: 9 });
      else map.fitBounds(BOUNDS);
    }
    if (state.sel) placeRing(byKey(state.sel) || null);
  }
  // The hospital opened always shows inside its ring, even when the map's choices hide its pin.
  function placeRing(h) {
    if (ring) { map.removeLayer(ring); ring = null; }
    if (focusPin) { map.removeLayer(focusPin); focusPin = null; }
    if (h && h.V && located(h)) {
      if (!drawn[h.k]) focusPin = makeMarker(h).addTo(map);
      ring = L.circleMarker([h.la, h.lo], { radius: size(h) + 9, color: C.ink, weight: 2.5, fill: false, interactive: false, renderer: renderer }).addTo(map);
    }
  }
  function syncSeg() { document.querySelectorAll('#mapsec .seg button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.show === state.show)); }); }

  /* Hospital panel */
  function chips(f) { return f.length ? '<div class="chips">' + f.map(function (k) { return '<span class="chip">' + esc(CI[k] ? CI[k].label : k) + '</span>'; }).join('') + '</div>' : ''; }
  // A photo: small, opening the photo in Google Drive in a new tab, or a "Photo 1" link where Drive can't show it.
  function photo(ref, i) {
    var drive = !/^https?:/i.test(ref);
    var link = drive ? 'https://drive.google.com/open?id=' + encodeURIComponent(ref) : ref;
    var label = 'Photo ' + (i + 1);
    var small = drive ? '<img src="https://drive.google.com/thumbnail?id=' + encodeURIComponent(ref) + '&amp;sz=w400" alt="' + label + ' from the visit" loading="lazy" referrerpolicy="no-referrer">' : '';
    return '<a class="' + (small ? 'thumb' : 'nothumb') + '" href="' + esc(link) + '" target="_blank" rel="noopener noreferrer" title="Open ' + label.toLowerCase() + ' in a new tab">' + small + '<span>' + label + '</span></a>';
  }
  function photos(v) { return v.ph.length ? '<div class="photos" aria-label="Photos from the visit">' + v.ph.map(photo).join('') + '</div>' : '<p class="note">No photo link on this visit.</p>'; }
  function visitBlock(v, open) {
    var r = v.r, tag = !r ? '' : r.s === 'F' || r.s === 'P' ? ' · responded' : r.s === 'N' ? ' · no response' : '';
    var h = '<details class="visit" id="pv-' + v.id + '"' + (open ? ' open' : '') + '><summary><span>' + dl(v.dt) + '</span><small>' + (v.f.length ? pl(v.f.length, 'problem', 'problems') : 'No problem') + tag + '</small></summary><div class="vbody"' + (open ? '' : ' data-pdf-skip') + '>';
    h += '<p><b>Place:</b> ' + esc(v.loc || '–') + (v.veh ? ' &middot; vehicle ' + esc(v.veh) : '') + (v.ty && v.ty !== v.h.ty ? ' &middot; <span class="na">form says ' + TYN[v.ty] + '</span>' : '') + '</p>';
    h += chips(v.f);
    if (v.mm.length) h += '<p><b>' + pl(v.mm.length, 'medicine', 'medicines') + ' missing:</b> ' + esc(v.mm.join(', ')) + '</p>';
    if (v.eq.length) h += '<p><b>Equipment missing:</b> ' + esc(v.eq.join(', ')) + '</p>';
    if (v.cl.length) h += '<p><b>Unclean or dilapidated:</b> ' + esc(v.cl.join(', ')) + '</p>';
    if (v.ab) h += '<p><b>Absent:</b> ' + esc(v.ab) + (v.vac ? ' (not counted, see note)' : '') + '</p>';
    if (v.f.indexOf('nf') < 0) h += '<p><b>Patients asked:</b> ' + n(v.pa) + ', satisfied ' + n(v.ps) + (v.rt ? ' &middot; <b>Field team rating:</b> ' + esc(v.rt) : '') + '</p>';
    h += photos(v);
    if (r && r.s !== 'I') h += respBody(v);
    return h + '</div></details>';
  }
  function renderHint() {
    $('panel').innerHTML = '<div class="panel-hint"><h3>Field hospital report</h3><p>Click a pin on the map, or search above, to see that district\'s field hospital here.</p><ul>' +
      '<li><b>Green pin:</b> fewer problems at the latest visit than at the first.</li>' +
      '<li><b>Red pin:</b> more problems at the latest visit.</li>' +
      '<li><b>Grey pin:</b> the same number of problems.</li>' +
      '<li><b>White pin:</b> visited once so far.</li></ul><p>Each visit shows its photos; click one to open it in Google Drive.</p></div>';
  }
  // quiet: refreshed after a filter change, so the page is not scrolled to it.
  function openHosp(h, focus, vid, quiet) {
    if (!h || !h.V) return;
    state.sel = h.k; placeRing(h);
    if (focus && located(h)) map.setView([h.la, h.lo], Math.max(map.getZoom(), 8));
    var p = '<div class="p-top"><div><div class="p-name">' + esc(h.name) + '</div><div class="p-meta">' + (TYN[h.ty] || 'Field hospital') + (h.veh ? ' &middot; vehicle ' + esc(h.veh) : '') + ' &middot; ' + pl(h.v.length, 'SMU visit', 'SMU visits') + '</div></div><button type="button" class="x" id="p-close" aria-label="Close report">×</button></div>';
    p += '<div class="badges">' + (h.two ? '<span class="badge ' + (h.chg < 0 ? 'b-good' : h.chg > 0 ? 'b-crit' : 'b-mute') + '">Problems ' + h.F.f.length + ' &rarr; ' + h.V.f.length + ', first to latest</span>' : '<span class="badge b-mute">Visited once</span>') +
      (h.rep.length ? '<span class="badge b-info">' + n(h.ans.length) + ' of ' + pl(h.rep.length, 'report', 'reports') + ' answered</span>' : '') + '</div>';
    if (!located(h)) p += '<p class="note">This district has no headquarters on file, so the hospital has no pin.</p>';
    if (h.av.length > h.v.length) p += '<p class="note">' + pl(h.av.length - h.v.length, 'visit falls', 'visits fall') + ' outside the dates chosen, so ' + (h.av.length - h.v.length === 1 ? 'it is' : 'they are') + ' not shown here.</p>';
    p += '<div class="p-sec"><h3>' + (h.f.length ? pl(h.f.length, 'problem', 'problems') + ' at the latest visit, ' + dl(h.V.dt) : 'No problem at the latest visit, ' + dl(h.V.dt)) + '</h3>' + chips(h.f) + '</div>';
    if (h.two) {
      var rows = CHK.filter(function (c) { return h.F.f.indexOf(c.id) >= 0 || h.V.f.indexOf(c.id) >= 0; });
      p += '<div class="p-sec"><h3>First and latest visit side by side</h3><table class="cmpt"><thead><tr><th></th><th>First<br>' + dl(h.F.dt) + '</th><th>Latest<br>' + dl(h.V.dt) + '</th></tr></thead><tbody>' +
        rows.map(function (c) { return '<tr><td>' + esc(c.label) + '</td>' + [h.F, h.V].map(function (v) { return '<td>' + (v.f.indexOf(c.id) >= 0 ? '<span class="bad">✗ Yes</span>' : '<span class="ok">✓ No</span>') + '</td>'; }).join('') + '</tr>'; }).join('') +
        '<tr><td>Medicines missing</td><td>' + h.F.mm.length + '</td><td>' + h.V.mm.length + '</td></tr></tbody></table></div>';
    }
    var vs = h.v.slice().reverse();
    var shown = vid !== undefined && vs.some(function (v) { return v.id === vid; });
    p += '<div class="p-sec"><h3>Every visit, latest first</h3>' + vs.map(function (v, i) { return visitBlock(v, shown ? v.id === vid : i === 0); }).join('') + '</div>';
    var panel = $('panel');
    panel.innerHTML = p; panel.scrollTop = 0;
    markCut(panel);
    $('p-close').addEventListener('click', function () { state.sel = null; placeRing(null); renderHint(); });
    if (shown) { var el = $('pv-' + vid); if (el) panel.scrollTop = el.offsetTop - panel.offsetTop - 8; }
    if (!quiet && page.clientWidth <= 1100) panel.scrollIntoView({ block: 'start' });
  }

  /* Districts: the first fifteen, then all of them on request */
  var TOPN = 15;
  function districtRows() {
    return ALL.filter(function (h) { return h.V; }).map(function (h) {
      var V = h.v, pr = 0, mm = 0, mN = 0, pa = 0, ps = 0, cnt = {};
      V.forEach(function (v) { pr += v.f.length; v.f.forEach(function (k) { cnt[k] = (cnt[k] || 0) + 1; }); if (v.f.indexOf('nf') < 0) { mm += v.mm.length; mN++; pa += v.pa; ps += v.ps; } });
      var ids = Object.keys(cnt).sort(function (a, b) { return cnt[b] - cnt[a]; });
      return { d: h.d, ty: h.ty === 'L' ? 'Large' : h.ty === 'S' ? 'Small' : '', vs: V.length, ppv: pr / V.length, chg: h.two ? h.chg : -999, h: h, mpv: mN ? mm / mN : -1, sat: pa ? ps / pa : -1, ans: h.ans.length, rep: h.rep.length,
        top: ids.length && CI[ids[0]] ? CI[ids[0]].label + ' (' + pct(cnt[ids[0]], V.length) + '% of visits)' : '' };
    });
  }
  var DCOLS = [
    { k: 'd', t: 'District' }, { k: 'ty', t: 'Type' }, { k: 'vs', t: 'Visits', r: 1 }, { k: 'ppv', t: 'Problems per visit', r: 1 },
    { k: 'chg', t: 'Problems, first → latest visit', r: 1 }, { k: 'mpv', t: 'Medicines missing per visit', r: 1 }, { k: 'sat', t: 'Patients satisfied', r: 1 },
    { k: 'ans', t: 'Reports answered', r: 1 }, { k: 'top', t: 'Most common problem' }
  ];
  function renderDistricts() {
    var D = districtRows(), k = state.sort, dir = state.dir;
    var rows = D.slice().sort(function (a, b) { var x = a[k], y = b[k]; return (typeof x === 'string' ? x.localeCompare(y) : x - y) * dir || b.vs - a.vs || a.d.localeCompare(b.d); });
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
      var h = r.h;
      return '<tr data-district="' + esc(r.d) + '"' + (r.d === state.district ? ' class="on"' : '') + '><td><button type="button" class="dname" data-district="' + esc(r.d) + '">' + esc(r.d) + '</button></td><td>' + (r.ty || '<span class="na">&ndash;</span>') + '</td>' +
        '<td class="r">' + n(r.vs) + '</td><td class="r">' + f1(r.ppv) + '</td><td class="r' + (h.two ? (h.chg < 0 ? ' up' : h.chg > 0 ? ' dn' : '') : '') + '">' + (h.two ? n(h.F.f.length) + ' &rarr; ' + n(h.V.f.length) : '&ndash;') + '</td>' +
        '<td class="r">' + (r.mpv >= 0 ? f1(r.mpv) : '&ndash;') + '</td><td class="r">' + (r.sat >= 0 ? pct(r.sat, 1) + '%' : '&ndash;') + '</td>' +
        '<td class="r">' + (r.rep ? n(r.ans) + ' <span class="pct">of ' + n(r.rep) + '</span>' : '&ndash;') + '</td><td>' + esc(r.top) + '</td></tr>';
    }).join('') : '<tr><td colspan="' + DCOLS.length + '" class="note">No visit in the dates chosen.</td></tr>') + '</tbody>';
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
    var list = scoped(), o = summarise(list), rv = revisitData(list), fd = followData(list), pd = periodData(list);
    $('f-clear').hidden = !state.district && fullRange();
    if (META.minKey) { $('f-from').value = keyToISO(state.from); $('f-to').value = keyToISO(state.to); }
    nameForPdf();
    renderFlow(o, rv); renderIssues(o); renderChanged(rv); renderResponse(o, list, fd, pd); renderMap(fit); renderDistricts();
    if (state.sel) {
      var h = byKey(state.sel);
      if (!h || list.indexOf(h) < 0) { state.sel = null; placeRing(null); renderHint(); } else openHosp(h, false, undefined, true);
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
    var names = ALL.map(function (h) { return h.d; }).sort(function (a, b) { return a.localeCompare(b); });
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
  $('acts-more').addEventListener('click', function () {
    if (!loaded) return;
    state.actsAll = !state.actsAll;
    var l = scoped(); renderResponse(summarise(l), l, followData(l), periodData(l));
    if (!state.actsAll) $('response').scrollIntoView();
  });
  document.querySelector('#mapsec .seg').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    state.show = b.dataset.show; syncSeg(); renderMap(false);
  });
  function byKey(id) { return ALL.filter(function (x) { return String(x.k) === String(id); })[0]; }
  $('psrpFindings').addEventListener('click', function (e) {
    if (!loaded) return;
    var t = e.target.closest('.rresp');
    if (t) { if (!t.classList.contains('na')) { t.classList.toggle('open'); markCut(t.parentNode); } return; }
    t = e.target.closest('.rmore');
    if (t) { t.previousElementSibling.classList.toggle('open'); markCut(t.parentNode); return; }
    // A photo or link opens in its own tab; nothing else happens.
    if (e.target.closest('a[href]')) return;
    t = e.target.closest('[data-open]');
    if (t) { var h = byKey(t.dataset.open); if (h) { $('mapsec').scrollIntoView(); openHosp(h, true, t.dataset.visit !== undefined ? Number(t.dataset.visit) : undefined); } return; }
    t = e.target.closest('[data-filter]');
    if (t) { selectFilter(t.dataset.filter); return; }
    t = e.target.closest('[data-sort]');
    if (t) { var k = t.dataset.sort; if (state.sort === k) state.dir = -state.dir; else { state.sort = k; state.dir = (k === 'd' || k === 'top' || k === 'ty') ? 1 : -1; } renderDistricts(); return; }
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
    var hits = [];
    ALL.forEach(function (h) {
      if (!h.V) return;
      if (h.d.toLowerCase().indexOf(q) >= 0) hits.push({ h: h, t: h.name, s: pl(h.v.length, 'visit', 'visits') });
      h.v.forEach(function (v) { if (v.loc.toLowerCase().indexOf(q) >= 0) hits.push({ h: h, v: v, t: v.loc, s: h.d + ' · ' + dl(v.dt) }); });
    });
    box.innerHTML = hits.slice(0, 12).map(function (x) {
      return '<button type="button" data-hit="' + esc(x.h.k) + '"' + (x.v ? ' data-hv="' + x.v.id + '"' : '') + '>' + esc(x.t) + '<small>' + esc(x.s) + '</small></button>';
    }).join('') || '<button type="button" disabled>No match found</button>';
    box.hidden = false;
  });
  $('results').addEventListener('click', function (e) {
    var b = e.target.closest('[data-hit]'); if (!b) return;
    openHosp(byKey(b.dataset.hit), true, b.dataset.hv !== undefined ? Number(b.dataset.hv) : undefined);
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
  var search = $('q'), searchWords = [search.placeholder, 'District or place'], measure = document.createElement('canvas').getContext('2d');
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
    if (body) body.toggleAttribute('data-pdf-skip', !e.target.open);
    markCut($('panel'));
  }, true);

  function start(data) {
    ALL = data.hosp || []; META = data.meta || {};
    CHK = (META.chk || []).map(function (c) { return { id: c[0], label: c[1] }; });
    CI = {}; CHK.forEach(function (c) { CI[c.id] = c; });
    TH = (META.themes || []).map(function (t) { return { id: t[0], label: t[1] }; });
    THI = {}; TH.forEach(function (t) { THI[t.id] = t; });

    // Visits come once; the date filter picks from them. The next visit is the hospital's next SMU visit on file.
    var min = '', max = '';
    ALL.forEach(function (h) {
      h.name = 'Field Hospital ' + h.d;
      h.av = h.v || [];
      h.av.forEach(function (v, i) {
        v.h = h; v.next = h.av[i + 1] || null;
        if (!min || v.dt < min) min = v.dt;
        if (!max || v.dt > max) max = v.dt;
      });
    });
    META.minKey = isoToKey(min); META.maxKey = isoToKey(max);

    fillDistricts();
    $('f-district').value = state.district;
    function group(label, list, key) { return '<optgroup label="' + label + '">' + list.map(function (t) { return '<option value="' + key + t.id + '">' + esc(t.label) + '</option>'; }).join('') + '</optgroup>'; }
    $('f-find').innerHTML = '<option value="">Any hospital</option>' + group('Found at the latest visit', CHK, 'l:') + group('Found at any visit', CHK, 'f:') +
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
