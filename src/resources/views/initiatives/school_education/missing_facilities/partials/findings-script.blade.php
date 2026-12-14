<script>
// Everything above the records table, and the cards in the banner, is worked out here from one download, so
// changing a filter is instant and does not reload the page. It follows the Missing Facilities design: each school
// visited is counted once, from its latest visit in the dates chosen, for the facility the field team checked.
// The date filter applies to visits only: the department's sheet (total schools, schools not visited) always counts.
(function () {
  'use strict';

  var $ = function (id) { return document.getElementById(id); };
  var page = $('psrpPage');

  var META = { vFirst: null, vLast: null }, DIS = [], DN = [], SCH = [], UNV = [], REC = [], OI = {}, loaded = false;

  var FL = { W: 'Washrooms', B: 'Boundary wall' };
  var DFL = { W: 'Additional washrooms', B: 'Boundary wall', BW: 'Boundary wall and additional washrooms' };
  var STL = { C: 'Work completed', P: 'Under construction', N: 'Not started' };
  var SORD = ['C', 'P', 'N'];
  /* findings: test(s) -> true/false, or null when it does not apply */
  var FIND = {
    idle: { label: 'No labourers at work', why: 'On the visit day, at unfinished sites', t: function (s) { return s.st === 'C' || s.wip === null ? null : s.wip === 0; } },
    late: { label: 'Behind the timeline', why: 'Where the timeline was checked', t: function (s) { return s.tl === null ? null : s.tl === 0; } },
    std: { label: 'Construction not up to standard', why: 'Field team\'s judgement of the work', t: function (s) { return s.sq === null ? null : s.sq === 0; } },
    insp: { label: 'Never inspected by officials', why: 'No official has visited the site', t: function (s) { return s.ins === null ? null : s.ins === 'Never inspected'; } },
    water: { label: 'No clean drinking water', why: 'At the school', t: function (s) { return s.dw === null ? null : s.dw === 0; } },
    dirty: { label: 'School dirty or dilapidated', why: 'Overall cleanliness of the school', t: function (s) { return s.sc === null ? null : s.sc !== 'Clean'; } },
    room: { label: 'Classrooms dilapidated', why: 'Condition of the classrooms', t: function (s) { return s.cc === null ? null : s.cc === 'Dilapidated'; } },
    wash: { label: 'Washrooms dirty or dilapidated', why: 'At schools checked for washrooms', t: function (s) { return s.f !== 'W' || s.wc === null ? null : s.wc !== 'Clean'; } },
    wall: { label: 'Boundary wall in poor condition', why: 'At schools checked for a wall', t: function (s) { return s.f !== 'B' || s.bc === null ? null : s.bc === 'Dilapidated'; } }
  };
  var TILES = ['late', 'std', 'insp', 'water', 'dirty', 'room', 'wash', 'wall'];
  /* the order the field form's stages run in */
  var STAGES = {
    W: ['Work not started yet', 'Foundation work is in progress', 'Walls/Structure construction is in progress', 'Wall structure has made', 'Roof construction is underway', 'Final finishing work in progress (plaster, paint, doors, windows, etc.)', 'Work Completed'],
    B: ['Work not started yet', 'Foundation work is in progress', 'Structure is under construction', 'Structure has made', 'Work is at final stage', 'Work Completed']
  };
  var STAGEL = { 'Walls/Structure construction is in progress': 'Walls being built', 'Wall structure has made': 'Walls built', 'Roof construction is underway': 'Roof being built',
    'Final finishing work in progress (plaster, paint, doors, windows, etc.)': 'Finishing work (plaster, paint, doors)', 'Structure is under construction': 'Wall being built', 'Structure has made': 'Wall built',
    'Work is at final stage': 'Final stage', 'Foundation work is in progress': 'Foundation being laid', 'Work not started yet': 'Not started', 'Work Completed': 'Completed' };
  function stageLabel(s) { return s.sg ? (STAGEL[s.sg] || s.sg) : 'Stage not recorded'; }
  // A visit's fields; the download leaves out the empty ones.
  var VKEYS = ['n', 'la', 'lo', 'ls', 'f', 'ff', 'st', 'sg', 'sd', 'rs', 'cd', 'wip', 'tl', 'sq', 'ins', 'dw', 'sc', 'cc', 'wc', 'bc', 'en', 'ep', 'tc', 'tp', 'cl', 'wr', 'wa', 'wb', 'wu', 'bl', 'fa', 'claim'];
  // The districts table shows the first districts; "Show all" lists the rest, and its PDF always has every one.
  var TOPN = 15;

  var state = { from: $('f-from').value, to: $('f-to').value, district: $('f-district').value, fac: '', sort: 'visited', dir: -1, show: 'all', filter: '', sel: null, dAll: false };

  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function n(x) { return Number(x).toLocaleString('en-US'); }
  function pct(a, b) { if (!b) return 0; var p = a / b * 100; return p > 0 && p < 0.5 ? '<1' : p > 99.5 && p < 100 ? '>99' : Math.round(p); }
  function pl(c, one, many) { return n(c) + ' ' + (c === 1 ? one : many); }
  function dl(iso) { if (!iso) return ''; var p = iso.split('-'); return Number(p[2]) + ' ' + MN[Number(p[1]) - 1] + ' ' + p[0]; }
  function andList(a) { return a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' and ' + a[a.length - 1]; }
  function inScope(d) { return !state.district || d === state.district; }
  function inDate(vd) { return (!state.from || vd >= state.from) && (!state.to || vd <= state.to); }
  function dateText() { return state.from || state.to ? (state.from ? dl(state.from) : dl(META.vFirst)) + ' to ' + (state.to ? dl(state.to) : dl(META.vLast)) : ''; }
  function claimNo(s) { return s.claim === 1 && s.st === 'N'; }

  /* Each school visited in the dates chosen, as one record: the school with its latest visit in those dates. */
  function asRecord(s, v) {
    var p = { k: s.k, e: s.e, d: s.d, dn: s.dn, t: s.t, lv: s.lv, g: s.g, df: s.df, dwall: s.dwall, dta: s.dta, dtn: s.dtn, school: s };
    VKEYS.forEach(function (k) { p[k] = v[k]; });
    p.n = v.n || s.n; p.vd = v.vd; p.id = v.id; p.ph = v.ph;
    return p;
  }
  function derive() {
    REC = [];
    SCH.forEach(function (s) {
      s.v = s.av.filter(function (v) { return inDate(v.vd); });
      s.cur = s.v.length ? asRecord(s, s.v[s.v.length - 1]) : null;
      if (s.cur) REC.push(s.cur);
    });
  }
  function scoped() { return REC.filter(function (p) { return inScope(p.dn); }); }

  /* ---------- the banner's cards ---------- */
  function setCard(id, num, sub) {
    var el = $(id), info = $(id + '-sub');
    if (el) el.textContent = n(num);
    if (info && sub !== undefined) info.textContent = sub;
  }
  function renderFlow(list) {
    var ds = DIS.filter(function (d) { return inScope(d.n); });
    var tot = ds.reduce(function (a, d) { return a + d.tot; }, 0), b = ds.reduce(function (a, d) { return a + d.b; }, 0), w = ds.reduce(function (a, d) { return a + d.w; }, 0);
    setCard('c-total', tot, tot ? 'In the department\'s sheet' + (state.district ? '' : ', in ' + n(ds.length) + ' districts') + ': ' + n(b) + ' need a boundary wall, ' + n(w) + ' need washrooms' : 'No department sheet yet');
    var nd = {}, vs = [], ph = 0, withPh = 0;
    list.forEach(function (p) {
      nd[p.dn] = 1;
      var c = 0;
      p.school.v.forEach(function (v) { vs.push(v.vd); c += v.ph.length; });
      ph += c; if (c) withPh++;
    });
    vs.sort();
    setCard('c-visited', list.length, list.length ? pct(list.length, tot) + '% of total schools' + (state.district ? '' : ', in ' + n(Object.keys(nd).length) + ' districts') + (vs.length ? ', visited ' + dl(vs[0]) + ' to ' + dl(vs[vs.length - 1]) : '') : 'No visit in this selection');
    setCard('c-photos', ph, list.length ? (withPh === list.length ? 'Taken at all ' + n(list.length) : 'Taken at ' + n(withPh) + ' of ' + n(list.length)) + ' schools visited. Open them from the map' : '');
  }

  /* ---------- claim vs field ---------- */
  function renderImpact(list) {
    var withClaim = list.filter(function (s) { return s.claim === 1; }), bad = withClaim.filter(claimNo);
    var bw = bad.filter(function (s) { return s.f === 'W'; }).length, bb = bad.length - bw;
    var rs = {}; bad.forEach(function (s) { if (s.rs) rs[s.rs] = (rs[s.rs] || 0) + 1; });
    var top = Object.keys(rs).sort(function (a, b) { return rs[b] - rs[a]; })[0];
    $('imp-1').innerHTML = '<span class="imp-tag">Department\'s claim vs field</span><div class="imp-num">' + (withClaim.length ? n(bad.length) + ' of ' + n(withClaim.length) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (withClaim.length ? 'schools where the department says work has started, but SMU found it had not started' : 'No visited school here with a department figure') + '</b><small>' +
      (bad.length ? andList([bw ? pl(bw, 'washroom site', 'washroom sites') : '', bb ? pl(bb, 'boundary wall', 'boundary walls') : ''].filter(Boolean)) + '.' + (top ? ' Reason most often given at the school: ' + esc(top.toLowerCase()) + ' (' + n(rs[top]) + ').' : '') : '') + '</small></div>';
    var open = list.filter(function (s) { return s.st !== 'C'; }), idle = open.filter(function (s) { return s.wip === 0; });
    $('imp-2').innerHTML = '<span class="imp-tag">Key finding</span><div class="imp-num">' + (open.length ? n(idle.length) + ' of ' + n(open.length) : '&ndash;') + '</div><div class="imp-txt"><b>' +
      (open.length ? 'unfinished sites had no labourers at work on the day SMU visited' : 'No unfinished site here') + '</b><small>' + (open.length ? 'Work had stopped, or not begun, at ' + pct(idle.length, open.length) + '% of the sites still to be finished.' : '') + '</small></div>';
  }
  // The design's note on SMU impact, with the number of schools visited more than once.
  function renderCaveat() {
    var again = SCH.filter(function (s) { return s.av.length > 1; }).length;
    $('caveat').innerHTML = '<b>SMU impact is not shown yet.</b> The department has not yet responded to the issues SMU sent, and ' +
      (again ? pl(again, 'school has', 'schools have') + ' been visited more than once so far' : SCH.length ? 'each school has been visited once' : 'no school has been visited yet') +
      '. When the department\'s response comes and SMU visits the schools again, this page can show what changed because of SMU\'s monitoring.';
  }

  /* ---------- progress ---------- */
  function irow(label, c, max, of, filter) {
    return '<button type="button" class="irow"' + (filter ? ' data-filter="' + esc(filter) + '"' : '') + '><span>' + esc(label) + '</span><span class="bar"><i style="width:' + (max ? c / max * 100 : 0) + '%"></i></span><span class="num"><b>' + n(c) + '</b></span><span class="num pct">' + pct(c, of) + '%</span></button>';
  }
  function irowHead(a, b, c) { return '<div class="irow irow-h"><span>' + a + '</span><span></span><span class="num">' + b + '</span><span class="num">' + (c || 'Share') + '</span></div>'; }
  function renderProgress(list) {
    ['W', 'B'].forEach(function (f) {
      var L = list.filter(function (s) { return s.f === f; }), c = { C: 0, P: 0, N: 0 }, sg = {};
      L.forEach(function (s) { c[s.st]++; var k = s.sg || ''; sg[k] = (sg[k] || 0) + 1; });
      var h = '<h3>' + (f === 'W' ? 'Additional washrooms' : 'Boundary walls') + '</h3><p class="sub">' + (L.length ? pl(L.length, 'school', 'schools') + ' checked' : 'No school checked for this here') + '</p>';
      if (L.length) {
        h += '<div class="segbar" role="img" aria-label="' + SORD.map(function (k) { return STL[k] + ' ' + c[k]; }).join(', ') + '">' + SORD.map(function (k) { return c[k] ? '<i class="seg-' + k + '" style="width:' + c[k] / L.length * 100 + '%" data-tip="<b>' + STL[k] + '</b>' + pl(c[k], 'school', 'schools') + ', ' + pct(c[k], L.length) + '%"></i>' : ''; }).join('') + '</div>';
        h += '<div class="outs">' + SORD.map(function (k) { return '<button type="button" class="out" data-filter="s:' + f + k + '"><div class="out-num">' + n(c[k]) + ' <span>' + pct(c[k], L.length) + '%</span></div><div class="out-lbl"><span class="sw st-' + k + '"></span>' + STL[k] + '</div></button>'; }).join('') + '</div>';
        // The form's stages in their order, then any other stage written, then none.
        var rows = STAGES[f].filter(function (k) { return sg[k]; });
        Object.keys(sg).forEach(function (k) { if (k && rows.indexOf(k) < 0) rows.push(k); });
        if (sg['']) rows.push('');
        var mx = Math.max.apply(null, rows.map(function (k) { return sg[k]; }));
        h += '<details class="more"><summary>Stage by stage</summary><div class="rows">' + irowHead('Stage seen by the field team', 'Schools') + rows.map(function (k) { return irow(k ? STAGEL[k] || k : 'Stage not recorded (status from "work started")', sg[k], mx, L.length, 'g:' + f + '|' + k); }).join('') + '</div></details>';
      }
      $('pg-' + f).innerHTML = h;
    });
  }

  /* ---------- issues ---------- */
  function renderIssues(list) {
    $('tiles').innerHTML = TILES.map(function (g) {
      var of = 0, c = 0; list.forEach(function (s) { var x = FIND[g].t(s); if (x === null) return; of++; if (x) c++; });
      return '<button type="button" class="tile" data-filter="f:' + g + '"><b>' + n(c) + '</b><span>' + esc(FIND[g].label) + '</span><small>' + esc(FIND[g].why) + ' &middot; ' + pct(c, of) + '% of ' + n(of) + ' schools</small></button>';
    }).join('');
    var ns = list.filter(function (s) { return s.st === 'N'; }), rs = {};
    ns.forEach(function (s) { var k = s.rs || 'No reason recorded'; rs[k] = (rs[k] || 0) + 1; });
    var ks = Object.keys(rs).sort(function (a, b) { return (a === 'No reason recorded') - (b === 'No reason recorded') || rs[b] - rs[a]; }), mx = Math.max.apply(null, ks.map(function (k) { return rs[k]; }).concat([1]));
    $('why-card').hidden = !ns.length;
    $('why-sub').textContent = pl(ns.length, 'school', 'schools') + ' where work had not started.';
    $('why-rows').innerHTML = irowHead('Reason', 'Schools', 'Of these') + ks.map(function (k) { return irow(k, rs[k], mx, ns.length, 'r:' + k); }).join('');
  }

  /* ---------- districts ---------- */
  var DCOLS = [
    { k: 'd', t: 'District' }, { k: 'total', t: 'Total schools', r: 1 }, { k: 'visited', t: 'Visited', r: 1 }, { k: 'cov', t: 'Share visited' },
    { k: 'done', t: 'Completed', r: 1 }, { k: 'nost', t: 'Not started', r: 1 }, { k: 'claim', t: 'Claimed started, found not', r: 1 }, { k: 'idle', t: 'No labourers at work', r: 1 },
    { k: 'std', t: 'Not up to standard', r: 1 }, { k: 'insp', t: 'Never inspected', r: 1 }
  ];
  function rateOf(L, g) { var of = 0, c = 0; L.forEach(function (s) { var x = FIND[g].t(s); if (x === null) return; of++; if (x) c++; }); return of ? c / of : -1; }
  function districtRows() {
    var by = {}; REC.forEach(function (s) { if (!state.fac || s.f === state.fac) (by[s.dn] = by[s.dn] || []).push(s); });
    return DIS.map(function (d) {
      var L = by[d.n] || [], tot = state.fac === 'W' ? d.w : state.fac === 'B' ? d.b : d.tot;
      return { d: d.n, total: tot, visited: L.length, cov: tot ? L.length / tot : 0,
        done: L.length ? L.filter(function (s) { return s.st === 'C'; }).length / L.length : -1,
        nost: L.length ? L.filter(function (s) { return s.st === 'N'; }).length / L.length : -1,
        claim: L.length ? L.filter(claimNo).length : -1,
        idle: rateOf(L, 'idle'), std: rateOf(L, 'std'), insp: rateOf(L, 'insp') };
    });
  }
  function renderDistricts() {
    var D = districtRows(), k = state.sort, dir = state.dir;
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
    function rate(r, key, cut, low) { var x = r[key]; return x < 0 ? '<td class="r">&ndash;</td>' : '<td class="r' + (low ? (x <= cut ? ' dn' : '') : (x >= cut ? ' dn' : '')) + '">' + Math.round(x * 100) + '%</td>'; }
    $('dt').innerHTML = '<thead><tr>' + DCOLS.map(function (c) {
      var on = c.k === k;
      return '<th scope="col" class="' + (c.r ? 'r' : '') + '" aria-sort="' + (on ? (dir > 0 ? 'ascending' : 'descending') : 'none') + '"><button type="button" data-sort="' + c.k + '">' + c.t + (on ? (dir > 0 ? ' ↑' : ' ↓') : '') + '</button></th>';
    }).join('') + '</tr></thead><tbody>' + (rows.length ? rows.map(function (r) {
      return '<tr data-district="' + esc(r.d) + '"' + (r.d === state.district ? ' class="on"' : '') + '><td><button type="button" class="dname" data-district="' + esc(r.d) + '">' + esc(r.d) + '</button></td><td class="r">' + n(r.total) + '</td><td class="r">' + (r.visited ? n(r.visited) : '&ndash;') + '</td>' +
        '<td><div class="cov"><div class="bar"><i style="width:' + Math.min(1, r.cov) * 100 + '%"></i></div><span>' + pct(r.visited, r.total) + '%</span></div></td>' +
        rate(r, 'done', 0.05, true) + rate(r, 'nost', 0.15) + '<td class="r' + (r.claim > 0 ? ' dn' : '') + '">' + (r.claim < 0 ? '&ndash;' : n(r.claim)) + '</td>' + rate(r, 'idle', 2) + rate(r, 'std', 0.3) + rate(r, 'insp', 0.15) + '</tr>';
    }).join('') : '<tr><td colspan="' + DCOLS.length + '" class="note">No department sheet yet.</td></tr>') + '</tbody>';
    var none = D.filter(function (r) { return !r.visited; }).length;
    $('dt-sub').textContent = (state.fac ? 'Showing ' + FL[state.fac].toLowerCase() + ' only (set on the map). ' : '') + (none ? pl(none, 'district has', 'districts have') + ' no SMU visit yet. ' : '');
  }
  $('d-more').addEventListener('click', function () { if (!loaded) return; state.dAll = !state.dAll; renderDistricts(); });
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

  /* ---------- map ---------- */
  var map = L.map('map', { preferCanvas: true, minZoom: 5, maxZoom: 18, zoomSnap: 0.5 });
  map.attributionControl.setPrefix(false); // No "Leaflet" or flag in the corner, only the basemap's credit.
  var tileBase = 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_';
  L.tileLayer(tileBase + 'Base/MapServer/tile/{z}/{y}/{x}', { maxZoom: 18, maxNativeZoom: 16, referrerPolicy: 'no-referrer', attribution: 'Basemap &copy; Esri, HERE, Garmin, OpenStreetMap contributors' }).addTo(map);
  L.tileLayer(tileBase + 'Reference/MapServer/tile/{z}/{y}/{x}', { maxZoom: 18, maxNativeZoom: 16, referrerPolicy: 'no-referrer', pane: 'overlayPane' }).addTo(map);
  var css = getComputedStyle($('psrpFindings'));
  function cv(name) { return css.getPropertyValue(name).trim(); }
  var C = { C: cv('--st-c'), P: cv('--st-p'), N: cv('--st-n'), U: cv('--st-u'), surf: cv('--surface'), ink: cv('--ink') };
  var renderer = L.canvas({ padding: 0.3, tolerance: 5 });
  var pins = L.layerGroup().addTo(map), ring = null, focusPin = null, drawn = {};
  var BOUNDS = [[27.9, 69.3], [33.9, 75.2]];
  function radius() { var z = map.getZoom() || 7; return z < 7 ? 3.5 : z < 8 ? 4 : z < 10 ? 5 : z < 12 ? 6.5 : 8; }
  function makeMarker(p) {
    var r = radius(), m;
    if (p.un) {
      m = L.circleMarker([p.la, p.lo], { radius: Math.max(2, r - 1.5), renderer: renderer, stroke: true, color: C.U, weight: 1, fillColor: C.surf, fillOpacity: 1 });
      m.bindTooltip(function () { return esc(p.n) + ', ' + esc(p.dn) + (p.df ? ' (' + esc(DFL[p.df]).toLowerCase() + ', not visited yet)' : ' (not visited yet)'); }, { direction: 'top', offset: [0, -4] });
    } else {
      m = L.circleMarker([p.la, p.lo], { radius: r, renderer: renderer, stroke: true, color: C.surf, weight: 0.8, fillColor: C[p.st], fillOpacity: 1 });
      m.bindTooltip(function () { return esc(p.n) + ', ' + esc(p.dn) + ' (' + FL[p.f].toLowerCase() + ': ' + STL[p.st].toLowerCase() + (p.vd ? ', visited ' + dl(p.vd) : '') + ')'; }, { direction: 'top', offset: [0, -4] });
    }
    m.on('click', function () { openSchool(p, false); });
    return m;
  }
  function matchesFilter(p) {
    var f = state.filter; if (!f) return true;
    if (p.un) return false;
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return FIND[id].t(p) === true;
    if (k === 's:') return p.f === id[0] && p.st === id[1];
    if (k === 'g:') { var a = id.split('|'); return p.f === a[0] && (p.sg || '') === a[1]; }
    if (k === 'r:') return p.st === 'N' && (p.rs || 'No reason recorded') === id;
    if (f === 'x:claim') return claimNo(p);
    if (f === 'x:idle') return FIND.idle.t(p) === true;
    if (f === 'x:both') return p.df === 'BW';
    return true;
  }
  function filterLabel(f) {
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return FIND[id].label;
    if (k === 's:') return FL[id[0]] + ': ' + STL[id[1]].toLowerCase();
    if (k === 'g:') { var a = id.split('|'); return FL[a[0]] + ': ' + (a[1] ? STAGEL[a[1]] || a[1] : 'stage not recorded').toLowerCase(); }
    if (k === 'r:') return 'Not started: ' + id.toLowerCase();
    if (f === 'x:claim') return 'Department says started, SMU found not started';
    if (f === 'x:idle') return 'No labourers at work';
    if (f === 'x:both') return 'Department lists both facilities';
    return '';
  }
  function matchesMap(p) {
    if (state.fac && (p.un ? (p.df || '').indexOf(state.fac) < 0 : p.f !== state.fac)) return false;
    if (state.show === 'u') return !!p.un;
    if (p.un) return false;
    if (SORD.indexOf(state.show) >= 0 && p.st !== state.show) return false;
    return matchesFilter(p);
  }
  // What the map shows, for the download's name and button.
  function choiceLabel() {
    return [SORD.indexOf(state.show) >= 0 ? STL[state.show] : '', state.fac ? FL[state.fac] : '', state.filter ? filterLabel(state.filter) : ''].filter(Boolean).join(', ');
  }
  function renderMap(fit) {
    pins.clearLayers();
    drawn = {};
    var src = state.show === 'u' ? UNV.filter(function (p) { return inScope(p.dn); }) : scoped();
    var list = src.filter(matchesMap), cnt = { C: 0, P: 0, N: 0 }, un = 0, unmapped = 0, pts = [], visitIds = [], fromSheet = 0;
    list.forEach(function (p) {
      if (!p.un) { visitIds.push(p.id); if (p.ls === 'D') fromSheet++; }
      if (p.la === null || p.la === undefined) { unmapped++; return; }
      if (p.un) un++; else cnt[p.st]++;
      pins.addLayer(makeMarker(p)); drawn[p.k] = 1; pts.push([p.la, p.lo]);
    });
    // As on the other pages: only a chosen finding or stage can be downloaded, and the file holds exactly the
    // visited schools on the map, one row each, from the visit file.
    var chosen = state.show !== 'u' && (!!state.filter || SORD.indexOf(state.show) >= 0);
    $('map-download').hidden = !(chosen && visitIds.length);
    if (chosen) {
      $('dl-ids').value = visitIds.join(',');
      $('dl-issue').value = choiceLabel();
      $('dl-label').textContent = 'Download ' + pl(visitIds.length, 'school', 'schools');
    }
    fitSearchHint(); // The button takes room from the search box, or gives it back.
    $('legend').innerHTML = SORD.filter(function (k) { return cnt[k]; }).map(function (k) { return '<div class="lg"><span class="pin s' + k + '"></span>' + STL[k] + ' <span class="lg-n">' + n(cnt[k]) + '</span></div>'; }).join('') +
      (un ? '<div class="lg"><span class="pin su"></span>In the department\'s sheet, not visited yet <span class="lg-n">' + n(un) + '</span></div>' : '') +
      (state.fac ? '<div class="lg"><span class="lg-n">' + FL[state.fac] + ' only</span></div>' : '') +
      (state.filter && state.show !== 'u' ? '<div class="lg"><span class="lg-n">With "' + esc(filterLabel(state.filter)) + '"</span></div>' : '') + (pts.length ? '' : '<div class="lg">No school to show</div>');
    $('map-note').textContent = (unmapped ? pl(unmapped, 'school', 'schools') + ' in this view ' + (unmapped === 1 ? 'has' : 'have') + ' no location. ' : '') +
      (state.show === 'u' ? 'Schools not visited are at the department\'s location.' : 'Visited schools are placed at the field team\'s GPS reading' + (fromSheet ? ' (' + n(fromSheet) + ' with no reading ' + (fromSheet === 1 ? 'is' : 'are') + ' placed at the department\'s location)' : '') + '. Schools not visited are at the department\'s location.');
    if (fit) {
      var zone = pts.length ? pts : src.filter(function (p) { return p.la !== null && p.la !== undefined; }).map(function (p) { return [p.la, p.lo]; });
      if (zone.length && (state.district || state.filter)) map.fitBounds(L.latLngBounds(zone).pad(0.08), { maxZoom: 12 });
      else map.fitBounds(BOUNDS);
    }
    if (state.sel) placeRing(current(state.sel));
  }
  map.on('zoomend', function () { if (loaded) renderMap(false); });
  // The school opened always shows inside its ring, even when the map's choices hide its pin.
  function placeRing(p) {
    if (ring) { map.removeLayer(ring); ring = null; }
    if (focusPin) { map.removeLayer(focusPin); focusPin = null; }
    if (p && p.la !== null && p.la !== undefined) {
      if (!drawn[p.k]) focusPin = makeMarker(p).addTo(map);
      ring = L.circleMarker([p.la, p.lo], { radius: 13, color: C.ink, weight: 2.5, fill: false, interactive: false, renderer: renderer }).addTo(map);
    }
  }
  function syncSeg() { document.querySelectorAll('#mapsec .seg button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.show === state.show)); }); }

  /* ---------- school panel ---------- */
  function renderHint() {
    $('panel').innerHTML = '<div class="panel-hint"><h3>School report</h3><p>Click a pin on the map, or search above, to see the school here, with its visit photos.</p><ul>' +
      '<li><span class="pin sC" style="display:inline-block;vertical-align:-1px"></span> <b>Green:</b> work completed.</li>' +
      '<li><span class="pin sP" style="display:inline-block;vertical-align:-1px"></span> <b>Amber:</b> under construction.</li>' +
      '<li><span class="pin sN" style="display:inline-block;vertical-align:-1px"></span> <b>Red:</b> work not started.</li>' +
      '<li><span class="pin su" style="display:inline-block;vertical-align:-1px"></span> <b>Hollow:</b> in the department\'s sheet, not visited yet (choose "Not visited yet").</li></ul></div>';
  }
  function kv(rows) { return '<dl class="kv">' + rows.filter(function (r) { return r && r[1] !== null && r[1] !== undefined && r[1] !== ''; }).map(function (r) { return '<dt>' + r[0] + '</dt><dd' + (r[2] ? ' class="' + r[2] + '"' : '') + '>' + r[1] + '</dd>'; }).join('') + '</dl>'; }
  function yn(x, goodIsYes) { return x === null || x === undefined ? null : [x ? 'Yes' : 'No', (x ? goodIsYes : !goodIsYes) ? 'ok' : 'bad']; }
  function deptBlock(p) {
    var r = [['Facility needed', p.df ? esc(DFL[p.df]) : 'Not given']];
    if ((p.df || '').indexOf('B') >= 0) r.push(['Boundary wall length where work started', p.dwall === null ? 'Not given' : n(p.dwall)]);
    if ((p.df || '').indexOf('W') >= 0) { r.push(['Toilets approved', p.dta === null ? 'Not given' : n(p.dta)]); r.push(['Toilets where work started', p.dtn === null ? 'Not given' : n(p.dtn)]); }
    return '<div class="p-sec"><h3>The department says</h3>' + kv(r) + '</div>';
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
  function photosBlock(p) {
    return '<div class="p-sec"><h3>Visit photos</h3>' + (p.ph.length ? '<div class="photos" aria-label="Photos from the visit">' + p.ph.map(photo).join('') + '</div>' : '<p class="note">No photo links on this visit.</p>') + '</div>';
  }
  // What SMU found at one visit, and the school on that day.
  function visitBlock(p) {
    var f = [['Facility checked', FL[p.f] + (p.ff ? ' (from the department\'s sheet)' : '')], ['Stage of work', esc(stageLabel(p))]];
    if (p.rs) f.push(['Why not started', esc(p.rs), 'bad']);
    if (p.cd) f.push(['Work start date recorded', dl(p.cd)]);
    if (p.f === 'W') { f.push(['Washrooms approved', p.wa === null ? null : n(p.wa)]); f.push(['Under construction', p.wu === null ? null : n(p.wu)]); }
    if (p.f === 'B' && p.bl !== null) f.push(['Approved wall length', n(p.bl)]);
    f.push(['Labourers at work', p.wip === null ? null : p.wip ? ['Yes', 'ok'] : ['No', p.st === 'C' ? '' : 'bad']]);
    f.push(['Work on time', yn(p.tl, true)]); f.push(['Construction up to standard', yn(p.sq, true)]);
    f.push(['Official inspections', p.ins === null ? null : [esc(p.ins), p.ins === 'Never inspected' ? 'bad' : '']]);
    f = f.map(function (r) { return r[1] && typeof r[1] === 'object' ? [r[0], r[1][0], r[1][1]] : r; });
    var h = '<div class="p-sec"><h3>SMU found</h3>' + kv(f) + '</div>';
    var s = [['Students present', p.en === null ? null : (p.ep === null ? '&ndash;' : n(p.ep)) + ' of ' + n(p.en)], ['Teachers present', p.tc === null ? null : (p.tp === null ? '&ndash;' : n(p.tp)) + ' of ' + n(p.tc)],
      ['Classrooms', p.cl === null ? null : n(p.cl) + (p.cc ? ', ' + esc(p.cc.toLowerCase()) : ''), p.cc === 'Dilapidated' ? 'bad' : ''],
      ['Washrooms at the school', p.wr === null ? null : n(p.wr) + (p.wc ? ', ' + esc(p.wc.toLowerCase()) : ''), p.wc && p.wc !== 'Clean' ? 'bad' : ''],
      p.bc ? ['Boundary wall condition', esc(p.bc), p.bc === 'Dilapidated' ? 'bad' : ''] : null,
      ['School cleanliness', p.sc === null ? null : esc(p.sc), p.sc && p.sc !== 'Clean' ? 'bad' : ''], ['Clean drinking water', p.dw === null ? null : p.dw ? 'Yes' : 'No', p.dw === 0 ? 'bad' : '']];
    return h + '<details class="visit"><summary>The school on the visit day</summary>' + kv(s) + '</details>';
  }
  // quiet: refreshed after a filter change, so the page is not scrolled to it.
  function openSchool(p, focus, quiet) {
    state.sel = p.k; placeRing(p);
    if (focus && p.la !== null && p.la !== undefined) map.setView([p.la, p.lo], Math.max(map.getZoom(), 12));
    var h = '<div class="p-top"><div><div class="p-name">' + esc(p.n) + '</div><div class="p-meta">EMIS ' + esc(p.e) + ' &middot; ' + esc(p.dn) + (p.t ? ' &middot; ' + esc(p.t) : '') +
      (p.lv ? ' &middot; ' + esc(p.lv) + (p.g === 'Female' ? ', girls' : p.g === 'Male' ? ', boys' : '') : '') + '</div></div><button type="button" class="x" id="p-close" aria-label="Close report">×</button></div>';
    if (p.un) {
      h += '<div class="badges"><span class="badge b-mute">Not visited by SMU yet</span></div>' + deptBlock(p);
      if (p.la === null || p.la === undefined) h += '<p class="note">This school has no location in the department\'s sheet, so it has no pin.</p>';
    } else {
      var s = p.school;
      h += '<div class="badges"><span class="badge b-st-' + p.st + '">● ' + FL[p.f] + ': ' + STL[p.st].toLowerCase() + '</span>' + (p.vd ? '<span class="badge b-mute">Visited ' + dl(p.vd) + '</span>' : '') + '<span class="badge b-mute">' + pl(p.ph.length, 'photo', 'photos') + '</span></div>';
      if (claimNo(p)) h += '<div class="flag-box">The department\'s sheet says work has started here, but the field team found it had not started.</div>';
      if (p.la === null || p.la === undefined) h += '<p class="note">This school has no location, so it has no pin.</p>';
      if (s.av.length > s.v.length) h += '<p class="note">' + pl(s.av.length - s.v.length, 'visit falls', 'visits fall') + ' outside the dates chosen, so ' + (s.av.length - s.v.length === 1 ? 'it is' : 'they are') + ' not shown here.</p>';
      h += photosBlock(p) + deptBlock(p) + visitBlock(p);
      // Earlier visits in the dates chosen, newest first.
      s.v.slice(0, -1).reverse().forEach(function (v) {
        var e = asRecord(s, v);
        h += '<details class="visit"><summary>Earlier visit, ' + dl(e.vd) + ': ' + FL[e.f].toLowerCase() + ', ' + STL[e.st].toLowerCase() + '</summary>' + photosBlock(e) + visitBlock(e) + '</details>';
      });
    }
    var panel = $('panel');
    panel.innerHTML = h; panel.scrollTop = 0;
    $('p-close').addEventListener('click', function () { state.sel = null; placeRing(null); renderHint(); });
    if (!quiet && page.clientWidth <= 1100) panel.scrollIntoView({ block: 'start' });
  }
  // A school as the page shows it now: its latest visit in the dates chosen, or the department's entry for a
  // school not visited. null when it is out of the dates chosen.
  function current(k) { var o = OI[k]; return !o ? null : o.un ? o : o.cur; }

  /* ---------- page ---------- */
  function renderAll(fit) {
    var list = scoped();
    $('f-clear').hidden = !state.district && !state.from && !state.to;
    nameForPdf();
    renderFlow(list); renderImpact(list); renderCaveat(); renderProgress(list); renderIssues(list); renderDistricts(); renderMap(fit);
    if (state.sel) {
      var p = current(state.sel);
      if (!p || !inScope(p.dn)) { state.sel = null; placeRing(null); renderHint(); } else openSchool(p, false, true);
    }
  }
  // What the page shows, for the name of the PDF made with Export to PDF ("Layyah, visits 1 May 2026 to ...").
  function nameForPdf() {
    $('pdfExport').setAttribute('data-pdf-what', (state.district ? state.district : 'all of Punjab') + (dateText() ? ', visits ' + dateText() : ''));
  }
  // Tells the records table below to show the same district and dates.
  function filtersChanged() {
    document.dispatchEvent(new CustomEvent('psrp:filters', { detail: { district: state.district, from: state.from, to: state.to } }));
  }
  function fillDistricts() {
    var names = DN.slice().sort();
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
    // Dates entered the wrong way round still mean the same range, as the records table reads them.
    if (a && b && a > b) { var t = a; a = b; b = t; }
    state.from = a; state.to = b;
    $('f-from').value = a; $('f-to').value = b;
    if (loaded) { derive(); renderAll(false); }
    filtersChanged();
  }
  function selectFilter(f) {
    state.filter = f; state.show = 'all'; syncSeg();
    if (f.slice(0, 2) === 's:' || f.slice(0, 2) === 'g:') { state.fac = f[2]; $('fac').value = f[2]; renderDistricts(); }
    $('f-find').value = Array.prototype.some.call($('f-find').options, function (o) { return o.value === f; }) ? f : '';
    renderMap(true); $('mapsec').scrollIntoView();
  }

  // Typing a date passes through years like 0002, which are not worth acting on.
  function usableDate(value) { return value === '' || value >= '2000-01-01'; }
  $('psrpFilters').addEventListener('submit', function (e) { e.preventDefault(); });
  $('f-district').addEventListener('change', function () { setDistrict(this.value); });
  $('f-from').addEventListener('change', function () { if (loaded && usableDate(this.value)) setRange(this.value, state.to); });
  $('f-to').addEventListener('change', function () { if (loaded && usableDate(this.value)) setRange(state.from, this.value); });
  $('f-clear').addEventListener('click', function () {
    state.district = ''; state.from = ''; state.to = '';
    $('f-from').value = ''; $('f-to').value = '';
    fillDistricts();
    if (loaded) { derive(); renderAll(true); }
    filtersChanged();
  });
  $('fac').addEventListener('change', function () { state.fac = this.value; renderMap(true); renderDistricts(); });
  $('f-find').addEventListener('change', function () { state.filter = this.value; if (state.filter) { state.show = 'all'; syncSeg(); } renderMap(true); });
  document.querySelector('#mapsec .seg').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b || !loaded) return;
    state.show = b.dataset.show; if (state.show === 'u') { state.filter = ''; $('f-find').value = ''; } syncSeg(); renderMap(state.show === 'u' || !!state.district);
  });
  $('psrpFindings').addEventListener('click', function (e) {
    if (!loaded) return;
    var t = e.target.closest('[data-filter]');
    if (t) { selectFilter(t.dataset.filter); return; }
    t = e.target.closest('[data-sort]');
    if (t) { var k = t.dataset.sort; if (state.sort === k) state.dir = -state.dir; else { state.sort = k; state.dir = k === 'd' ? 1 : -1; } renderDistricts(); return; }
    t = e.target.closest('tr[data-district], .dname');
    if (t) { setDistrict(t.dataset.district); $('impact').scrollIntoView(); }
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest('.search')) $('results').hidden = true;
  });
  // A photo Drive can't show small keeps its "Photo 1" link instead.
  $('panel').addEventListener('error', function (e) {
    var a = e.target.tagName === 'IMG' && e.target.closest('.thumb');
    if (a) { a.classList.replace('thumb', 'nothumb'); e.target.remove(); }
  }, true);
  /* Hover layer */
  var tip = $('tip');
  $('psrpFindings').addEventListener('mouseleave', function () { tip.hidden = true; });
  $('psrpFindings').addEventListener('mousemove', function (e) {
    var t = e.target.closest('[data-tip]');
    if (!t || !t.getAttribute('data-tip')) { tip.hidden = true; return; }
    tip.innerHTML = t.getAttribute('data-tip'); tip.hidden = false;
    var x = Math.min(e.clientX + 14, window.innerWidth - tip.offsetWidth - 8), y = e.clientY - tip.offsetHeight - 10;
    tip.style.left = Math.max(8, x) + 'px'; tip.style.top = (y < 4 ? e.clientY + 16 : y) + 'px';
  });
  $('q').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase(), box = $('results');
    if (q.length < 2 || !loaded) { box.hidden = true; return; }
    var hits = REC.concat(UNV).filter(function (p) { return inScope(p.dn) && (p.n + ' ' + p.e + ' ' + p.dn + ' ' + (p.t || '')).toLowerCase().indexOf(q) >= 0; });
    hits.sort(function (a, b) { return (a.un ? 1 : 0) - (b.un ? 1 : 0) || a.dn.localeCompare(b.dn); });
    box.innerHTML = hits.slice(0, 12).map(function (p) {
      return '<button type="button" data-hit="' + esc(p.k) + '">' + esc(p.n) + '<small>' + esc(p.dn) + (p.t ? ' &middot; ' + esc(p.t) : '') + ' &middot; ' + (p.un ? 'not visited yet' : FL[p.f].toLowerCase() + ': ' + STL[p.st].toLowerCase() + (p.vd ? ', ' + dl(p.vd) : '')) + '</small></button>';
    }).join('') || '<button type="button" disabled>No school found</button>';
    box.hidden = false;
  });
  $('results').addEventListener('click', function (e) {
    var b = e.target.closest('[data-hit]'); if (!b) return;
    var p = current(b.dataset.hit);
    if (p) { openSchool(p, true); $('map').scrollIntoView({ block: 'center' }); }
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
  // The search box keeps the design's wording where it fits; where it shares its line with the Download button,
  // it says the same thing more briefly.
  var search = $('q'), searchWords = [search.placeholder, 'School, EMIS or tehsil'], measure = document.createElement('canvas').getContext('2d');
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

  function start(data) {
    META = data.meta; DIS = data.districts; DN = DIS.map(function (d) { return d.n; }); OI = {};
    SCH = data.schools.map(function (s) {
      s.dn = DN[s.d]; s.k = s.e; s.av = s.v; s.v = [];
      // Fields the download left out because they were empty.
      s.av.forEach(function (v) { VKEYS.forEach(function (k) { if (v[k] === undefined) v[k] = null; }); if (!v.ph) v.ph = []; });
      OI[s.k] = s;
      return s;
    });
    UNV = data.unvisited.map(function (a) {
      var p = { k: a[0], e: a[0], n: a[1], d: a[2], dn: DN[a[2]], t: a[3], la: a[4], lo: a[5], df: a[6], lv: a[7], g: a[8], dwall: a[9], dta: a[10], dtn: a[11], ts: a[12], un: 1, ph: [] };
      OI[p.k] = p;
      return p;
    });

    fillDistricts();
    $('f-district').value = state.district;
    $('f-find').innerHTML = '<option value="">Any finding</option><option value="x:claim">Department says started, SMU found not started</option><option value="x:both">Department lists both facilities</option><option value="x:idle">No labourers at work</option><optgroup label="Found at the visit">' +
      TILES.map(function (g) { return '<option value="f:' + g + '">' + esc(FIND[g].label) + '</option>'; }).join('') + '</optgroup>';
    ['f-from', 'f-to'].forEach(function (id) { $(id).min = META.vFirst || ''; $(id).max = META.vLast || ''; });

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
