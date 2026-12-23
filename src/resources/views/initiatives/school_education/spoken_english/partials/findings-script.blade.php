<script>
// Everything above the records table, and the five cards in the banner, is worked out here from one download, so
// changing the district or the dates is instant and does not reload the page. It follows the Spoken English design:
// each school is counted once, its issues come from the SMU visit (attendance and the average English score), and
// the department's responses are read issue by issue. The dates, as on the NSSE page, keep the visits made between
// From and To; the department's responses don't change with them.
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

  var ALL = [], NM = [], META = { topics: {}, firms: {}, kinds: {}, reports: [] }, TL = {}, FIRMS = {}, TOPICS = [], loaded = false;
  var ATT = 0.75, SCL = 7.5;
  // The kinds of response, in the design's order; "Other response" only while some response has that kind.
  var RT = [], RTI = {};

  var ISS = [
    { id: 'att', label: 'Low attendance', sub: '', f: function (v) { return v.rg > 0 && v.pr !== null && v.pr / v.rg < ATT; } },
    { id: 'sc', label: 'Low English score', sub: '', f: function (v) { return v.sc !== null && v.sc < SCL; } }
  ];
  var II = {}; ISS.forEach(function (c) { II[c.id] = c; });
  var ABANDS = [
    { id: 'a1', label: 'Below 50%', f: function (p) { return p < 0.5; } },
    { id: 'a2', label: '50% to 74%', f: function (p) { return p >= 0.5 && p < ATT; } },
    { id: 'a3', label: '75% to 89%', f: function (p) { return p >= ATT && p < 0.9; } },
    { id: 'a4', label: '90% or more', f: function (p) { return p >= 0.9; } }
  ];
  var SBANDS = [
    { id: 's1', label: 'Below 5', f: function (x) { return x < 5; } },
    { id: 's2', label: '5 to 7.4', f: function (x) { return x >= 5 && x < SCL; } },
    { id: 's3', label: '7.5 to 8.9', f: function (x) { return x >= SCL && x < 9; } },
    { id: 's4', label: '9 or more', f: function (x) { return x >= 9; } }
  ];
  var BI = {}; ABANDS.concat(SBANDS).forEach(function (b) { BI[b.id] = b; });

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
  function f1(x) { return (Math.round(x * 10) / 10).toFixed(1); }
  function firmName(f) { return f && FIRMS[f] ? FIRMS[f] : 'Not given'; }

  // What a school's responses add up to; they don't change with the dates.
  function prep(s) {
    s.ts = {}; s.tc = {};
    s.r.forEach(function (r) { s.ts[r.t] = 1; s.tc[r.c] = 1; });
  }

  /* Dates: the filter keeps the visits made between From and To. While no dates are chosen (From and To are the
     first and last visit dates) every visit counts, dated or not. */
  var DMIN = 0, DMAX = 0; // The first and last visit date, as 20251218; 0 while no visit has a date.
  function keyToISO(k) { var s = String(k); return s.slice(0, 4) + '-' + s.slice(4, 6) + '-' + s.slice(6, 8); }
  function isoToKey(s) { return s ? Number(s.replace(/-/g, '')) : 0; }
  function fullRange() { return !DMIN || (state.from === DMIN && state.to === DMAX); }
  function rangeText() { return dl(keyToISO(state.from)) + ' to ' + dl(keyToISO(state.to)); }
  // A school's visit is the first of its visits (the row lowest in the file comes first) that the dates keep.
  function derive() {
    var every = fullRange();
    ALL.forEach(function (s) {
      s.v = s.av.filter(function (v) { var k = isoToKey(v.dt); return every || (k && k >= state.from && k <= state.to); })[0] || null;
      s.f = s.v ? ISS.filter(function (c) { return c.f(s.v); }).map(function (c) { return c.id; }) : [];
      s.p = s.v && s.v.rg > 0 && s.v.pr !== null ? s.v.pr / s.v.rg : null;
    });
  }

  var state = { district: $('f-district').value, from: isoToKey($('f-from').value), to: isoToKey($('f-to').value), show: 'all', filter: '', sel: null, dAll: false, sort: 'att', dir: 1 };
  // A school that is not in the department sheet shows only while it has a visit in the dates chosen, or a response.
  function scoped() { return ALL.filter(function (s) { return (!state.district || s.d === state.district) && (!s.x || s.v || s.r.length); }); }
  function scopedNM() { return NM.filter(function (u) { return !state.district || u.d === state.district; }); }
  function where() { return state.district ? ' in ' + state.district : ''; }

  /* Summary */
  function summarise(list, nm) {
    var o = { total: 0, visited: 0, rg: 0, pr: 0, sc: 0, scn: 0, find: { att: 0, sc: 0 }, both: 0, issueSch: 0, band: {}, pts: 0, types: {}, top: {}, respSch: 0, lags: [], rds: {}, nodate: 0 };
    ABANDS.concat(SBANDS).forEach(function (b) { o.band[b.id] = 0; });
    RT.forEach(function (t) { o.types[t.id] = 0; });
    TOPICS.forEach(function (t) { o.top[t] = { n: 0, sch: {}, t: {} }; RT.forEach(function (r) { o.top[t].t[r.id] = 0; }); });
    list.concat(nm).forEach(function (s) {
      if (s.r.length) { o.respSch++; var r0 = s.r[0]; if (r0.rd && r0.dd) o.lags.push(days(r0.rd, r0.dd)); }
      s.r.forEach(function (r) {
        if (r.rd) o.rds[r.rd] = 1;
        o.pts++; o.types[r.t]++; if (!r.dd) o.nodate++;
        var tp = o.top[r.c]; tp.n++; tp.t[r.t]++; tp.sch[s.k] = 1;
      });
    });
    list.forEach(function (s) {
      // A school SMU visited that is not on the department's list is not one of its total schools.
      if (!s.x) o.total++;
      if (!s.v) return;
      o.visited++; o.rg += s.v.rg || 0; o.pr += s.v.pr || 0;
      if (s.v.sc !== null) { o.sc += s.v.sc; o.scn++; }
      s.f.forEach(function (id) { o.find[id]++; });
      if (s.f.length) o.issueSch++;
      if (s.f.length === 2) o.both++;
      if (s.p !== null) ABANDS.forEach(function (b) { if (b.f(s.p)) o.band[b.id]++; });
      if (s.v.sc !== null) SBANDS.forEach(function (b) { if (b.f(s.v.sc)) o.band[b.id]++; });
    });
    o.lag = median(o.lags); o.rds = Object.keys(o.rds).sort();
    return o;
  }

  /* The five cards in the banner */
  function setCard(id, value, sub) {
    var el = $(id), info = $(id + '-sub');
    if (el) el.textContent = value;
    if (info && sub !== undefined) info.textContent = sub;
  }
  function renderFlow(o) {
    var nd = Object.keys(scoped().reduce(function (a, s) { if (!s.x && s.d) a[s.d] = 1; return a; }, {})).length;
    setCard('c-total', n(o.total), META.hasList ? 'Schools in the department sheet' + (state.district ? '' : ', in ' + pl(nd, 'district', 'districts')) : 'No department sheet yet');
    setCard('c-visited', n(o.visited), pct(o.visited, o.total) + '% of total schools');
    setCard('c-att', o.rg ? pct(o.pr, o.rg) + '%' : '–', o.visited ? n(o.pr) + ' of ' + n(o.rg) + ' registered students were present on the visit day' : 'No school visited in this selection');
    setCard('c-issues', n(o.issueSch), o.visited ? pct(o.issueSch, o.visited) + '% of visited schools had low attendance or a low English score' : '');
    setCard('c-replied', n(o.respSch), o.respSch ? 'Schools SMU reported to the department' + (o.lag !== null ? '; it usually responded within ' + pl(o.lag, 'day', 'days') : '') : 'None in this selection');
  }

  function irow(label, c, max, of, filter) {
    return '<button type="button" class="irow"' + (filter ? ' data-filter="' + filter + '"' : '') + '><span>' + esc(label) + '</span><span class="bar"><i style="width:' + (max ? c / max * 100 : 0) + '%"></i></span><span class="num"><b>' + n(c) + '</b></span><span class="num pct">' + pct(c, of) + '%</span></button>';
  }
  function irowHead(a, b) { return '<div class="irow irow-h"><span>' + a + '</span><span></span><span class="num">' + b + '</span><span class="num">Share</span></div>'; }

  /* Issues */
  function renderIssues(o, list) {
    var vis = o.visited;
    $('iss-sub').textContent = vis ? 'What SMU field teams found at the ' + pl(vis, 'school', 'schools') + ' visited' + where() + '. Click any issue to see those schools on the map.' : 'No school visited in this selection.';
    $('tiles').innerHTML = ISS.map(function (c) {
      var k = o.find[c.id];
      return '<button type="button" class="tile" data-filter="f:' + c.id + '"><b>' + n(k) + '</b><span>' + esc(c.label) + '</span><small>' + esc(c.sub) + (vis ? '; ' + pct(k, vis) + '% of visited' : '') + '</small></button>';
    }).join('') + '<button type="button" class="tile" data-filter="both"><b>' + n(o.both) + '</b><span>Both issues together</span><small>Low attendance and a low English score at the same school</small></button>';
    function bands(B) { var mx = Math.max.apply(null, B.map(function (b) { return o.band[b.id]; }).concat([1])); return irowHead('Band', 'Schools') + B.map(function (b) { return irow(b.label, o.band[b.id], mx, vis, 'b:' + b.id); }).join(''); }
    $('att-rows').innerHTML = vis ? bands(ABANDS) : '<p class="empty">No school visited in this selection.</p>';
    $('sc-rows').innerHTML = vis ? bands(SBANDS) : '<p class="empty">No school visited in this selection.</p>';
    var F = Object.keys(FIRMS).map(function (f) {
      var L = list.filter(function (s) { return s.fm === f; }), V = L.filter(function (s) { return s.v; });
      var a = { f: f, n: L.filter(function (s) { return !s.x; }).length, v: V.length, rg: 0, pr: 0, sc: 0, scn: 0, la: 0, ls: 0 };
      V.forEach(function (s) { a.rg += s.v.rg || 0; a.pr += s.v.pr || 0; if (s.v.sc !== null) { a.sc += s.v.sc; a.scn++; } if (s.f.indexOf('att') >= 0) a.la++; if (s.f.indexOf('sc') >= 0) a.ls++; });
      return a;
    }).filter(function (a) { return a.n || a.v; });
    $('firm-t').innerHTML = '<thead><tr><th>Training firm</th><th class="r">Total schools</th><th class="r">Visited</th><th class="r">Students present</th><th class="r">Average score</th><th class="r">Low attendance</th><th class="r">Low English score</th></tr></thead><tbody>' +
      (F.length ? F.map(function (a) {
        return '<tr data-filter="m:' + esc(a.f) + '"><td class="lab">' + esc(FIRMS[a.f]) + '</td><td class="r">' + n(a.n) + '</td><td class="r">' + n(a.v) + '</td><td class="r">' + (a.rg ? pct(a.pr, a.rg) + '%' : '&ndash;') + '</td><td class="r">' + (a.scn ? f1(a.sc / a.scn) : '&ndash;') + '</td>' +
          '<td class="r">' + (a.v ? n(a.la) + ' <span class="pct">' + pct(a.la, a.v) + '%</span>' : '&ndash;') + '</td><td class="r">' + (a.v ? n(a.ls) + ' <span class="pct">' + pct(a.ls, a.v) + '%</span>' : '&ndash;') + '</td></tr>';
      }).join('') : '<tr><td colspan="7" class="empty" style="padding:12px 18px">No school in this selection.</td></tr>') + '</tbody>';
  }

  /* Department response */
  function renderResponse(o, list, nm) {
    $('ans-sub').innerHTML = o.respSch ? 'SMU\'s reports' + (o.rds.length ? ' of ' + ml(o.rds[0]) + ' to ' + ml(o.rds[o.rds.length - 1]) : '') + ' raised <b>' + pl(o.pts, 'issue', 'issues') + '</b> at these schools. Each issue is counted once, by the kind of response it got. Click a group to see those schools on the map.' : 'No department response in this selection.';
    var tot = o.pts || 1;
    $('segbar').innerHTML = RT.map(function (t) {
      var c = o.types[t.id]; if (!c) return '';
      return '<i class="' + t.sw + '" style="width:' + (c / tot * 100) + '%" data-tip="<b>' + esc(t.label) + '</b>' + pl(c, 'issue', 'issues') + ', ' + pct(c, tot) + '%"></i>';
    }).join('');
    $('segbar').setAttribute('aria-label', RT.map(function (t) { return t.label + ' ' + o.types[t.id]; }).join(', '));
    // Four groups as in the design, or five with "Other response".
    $('outs').className = RT.length === 4 ? 'outs four' : 'outs';
    $('outs').innerHTML = RT.map(function (t) {
      return '<button type="button" class="card out" data-filter="t:' + t.id + '"><div class="out-num">' + n(o.types[t.id]) + '</div><div class="out-lbl"><span class="sw ' + t.sw + '"></span>' + esc(t.label) + '</div><div class="out-sub">' + esc(t.sub) + '</div></button>';
    }).join('');
    var rows = TOPICS.map(function (t) { return { t: t, a: o.top[t], sch: Object.keys(o.top[t].sch).length }; }).filter(function (x) { return x.a.n; }).sort(function (a, b) { return b.a.n - a.a.n; });
    $('iss-t').innerHTML = rows.length ? '<thead><tr><th>Issue raised</th><th class="r">Schools</th><th>Department\'s response</th></tr></thead><tbody>' + rows.map(function (x) {
      var a = x.a, tt = a.n || 1;
      return '<tr data-filter="c:' + esc(x.t) + '"><td class="lab">' + esc(TL[x.t]) + '</td><td class="r">' + n(x.sch) + '</td><td><div class="stack" role="img" aria-label="' + esc(RT.map(function (t) { return t.label + ' ' + a.t[t.id]; }).join(', ')) + '" data-tip="<b>' + esc(esc(TL[x.t])) + '</b>' + esc(RT.filter(function (t) { return a.t[t.id]; }).map(function (t) { return esc(t.label) + ': ' + a.t[t.id]; }).join('<br>')) + '">' +
        RT.map(function (t) { return a.t[t.id] ? '<i class="' + t.sw + '" style="width:' + a.t[t.id] / tt * 100 + '%"></i>' : ''; }).join('') + '</div></td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';
    $('iss-key').innerHTML = RT.map(function (t) { return '<span><i class="sw ' + t.sw + '"></i>' + esc(t.label) + '</span>'; }).join('');

    /* Key finding: a low English score answered only by directing the firm */
    var sc = o.top.score, att = o.top.att;
    var kf = [];
    if (sc && sc.n) kf.push('For <b>' + pl(sc.n, 'low English score', 'low English scores') + '</b>, ' + (sc.t.act === sc.n ? 'every response is' : n(sc.t.act || 0) + ' responses are') + ' a direction to the training firm to improve. No school\'s score after that direction has been reported back.');
    if (att && att.n && att.t.disp) kf.push('For <b>' + pl(att.n, 'low-attendance point', 'low-attendance points') + '</b>, ' + n(att.t.disp) + ' times the school gives its own, higher count and says the monitor counted only one group or used the wrong total.');
    $('keyf-box').hidden = !kf.length;
    $('keyf').innerHTML = kf.length ? '<b class="k">Key finding</b>' + kf.join(' ') : '';

    var groups = list.filter(function (s) { return s.r.length; }).concat(nm).sort(function (a, b) { var x = a.r[0].rd || '', y = b.r[0].rd || ''; return x < y ? 1 : x > y ? -1 : b.r.length - a.r.length; });
    $('acts').innerHTML = groups.length ? '<thead><tr><th>School</th><th>Report &rarr; response</th><th>Issues raised</th><th>Department\'s response</th></tr></thead><tbody>' + groups.map(function (s) {
      var r0 = s.r[0], tops = [], kinds = {};
      s.r.forEach(function (r) { if (tops.indexOf(TL[r.c]) < 0) tops.push(TL[r.c]); kinds[r.t] = (kinds[r.t] || 0) + 1; });
      return '<tr ' + (s.nm ? 'class="nm"' : 'data-open="' + esc(s.k) + '"') + '><td class="lab">' + esc(s.n) + '<small>' + (s.d ? esc(s.d) : 'District not given') + (s.nm ? ' &middot; not matched to the department sheet' : '') + '</small></td><td>' + (r0.rd ? dl(r0.rd) : 'Report not dated') + '<small>' + (r0.dd ? dl(r0.dd) : 'Response not dated') + '</small></td><td>' + esc(tops.join(', ')) + '</td><td>' +
        RT.filter(function (k) { return kinds[k.id]; }).map(function (k) { return '<span class="badge ' + k.badge + '">' + kinds[k.id] + ' &middot; ' + esc(k.short) + '</span>'; }).join('') + '</td></tr>';
    }).join('') + '</tbody>' : '<tbody><tr><td class="empty" style="padding:12px 18px">No department response in this selection.</td></tr></tbody>';
    var nmn = nm.length;
    // As the design has it, whatever the selection; a page with no response file yet says how they arrive.
    $('caveat').innerHTML = NM.length || ALL.some(function (s) { return s.r.length; }) ? '<b>These are the department\'s own statements.</b> SMU has not been back to these schools since the responses, so whether attendance or scores improved cannot be seen yet. ' +
      (nmn ? n(nmn) + (nmn === 1 ? ' school in the response sheet has' : ' schools in the response sheet have') + ' no school code, so ' + (nmn === 1 ? 'it is' : 'they are') + ' listed here but not on the map. ' : '') +
      (o.types.disp ? 'Where the school says SMU\'s count was wrong, a joint recheck would settle it.' : '')
      : '<b>No department response yet.</b> The department\'s responses appear here once its response file is uploaded.';
  }
  // A response the three-line limit cuts gets a "Read full response" link (markCut); clicking the response opens
  // it too, as in the design.
  function respBody(r) {
    var t = RTI[r.t], label = TL[r.c];
    return '<div class="ritem"><div class="ri-h"><span class="ri-is"><small class="rlab">Issue, SMU report of ' + (r.rd ? dl(r.rd) : 'an unknown date') + '</small>' + esc(label) + (r.i && r.i.toLowerCase() !== label.toLowerCase() ? ' <span class="na">(' + esc(r.i) + ')</span>' : '') + '</span><span class="badge ' + t.badge + '">' + esc(t.label) + '</span></div>' +
      '<small class="rlab">Department\'s response' + (r.dd ? ', ' + dl(r.dd) : ', not dated') + '</small>' +
      (r.x ? '<p class="rresp" title="Click to read the full response">' + esc(r.x) + '</p><button type="button" class="rmore" hidden>Read full response</button>' : '<p class="rresp na">No response written</p>') + '</div>';
  }
  // Shows the link under each response that is cut, and "Show less" under one opened.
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
  var C = { good: css.getPropertyValue('--good').trim(), surf: css.getPropertyValue('--surface').trim(), ink: css.getPropertyValue('--ink').trim(), muted: css.getPropertyValue('--muted').trim(), crit: css.getPropertyValue('--crit').trim() };
  var renderer = L.canvas({ padding: 0.3, tolerance: 6 });
  var pins = L.layerGroup().addTo(map);
  var ring = null, focusPin = null, drawn = {};
  var BOUNDS = [[27.9, 69.6], [33.3, 75.4]];
  function radius() { var z = map.getZoom() || 7; return z < 7 ? 4 : z < 9 ? 5.5 : z < 12 ? 7 : 8.5; }
  function located(s) { return s.la !== null && s.la !== undefined && s.lo !== null && s.lo !== undefined; }
  // i: visited, with an issue; v: visited, no issue; n: not visited.
  function status(s) { return !s.v ? 'n' : s.f.length ? 'i' : 'v'; }
  function makeMarker(s) {
    var st = status(s), r = radius();
    var opt = st === 'i' ? { radius: r + 0.5, renderer: renderer, stroke: true, color: C.surf, weight: 1, fillColor: C.crit, fillOpacity: 1 }
      : st === 'v' ? { radius: r, renderer: renderer, stroke: true, color: C.surf, weight: 1, fillColor: C.good, fillOpacity: 1 }
      : { radius: r - 1, renderer: renderer, stroke: false, fillColor: C.muted, fillOpacity: 0.6 };
    var m = L.circleMarker([s.la, s.lo], opt);
    m.bindTooltip(function () {
      return esc(s.n) + ' · ' + (st === 'n' ? 'not visited' + (s.av.length ? ' in the dates chosen' : '') : (s.v.rg ? pct(s.v.pr, s.v.rg) + '% present' : 'students not recorded') + ', score ' + (s.v.sc === null ? 'not recorded' : s.v.sc)) + (s.r.length ? ' · department responded' : '') + (s.x ? ' · not in the department sheet' : '');
    }, { direction: 'top', offset: [0, -4] });
    m.on('click', function () { openSchool(s, false); });
    return m;
  }
  function matchesFilter(s) {
    var f = state.filter;
    if (!f) return true;
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return s.f.indexOf(id) >= 0;
    if (k === 'b:') { var x = id.charAt(0) === 'a' ? s.p : s.v && s.v.sc; return !!s.v && x !== null && BI[id].f(x); }
    if (k === 't:') return !!s.ts[id];
    if (k === 'c:') return !!s.tc[id];
    if (k === 'm:') return s.fm === id;
    if (f === 'both') return s.f.length === 2;
    if (f === 'resp') return s.r.length > 0;
    return true;
  }
  function filterLabel(f) {
    var k = f.slice(0, 2), id = f.slice(2);
    if (k === 'f:') return II[id].label;
    if (k === 'b:') return (id.charAt(0) === 'a' ? 'Present: ' : 'Score: ') + BI[id].label;
    if (k === 't:') return 'Response: ' + (RTI[id] ? RTI[id].label : id);
    if (k === 'c:') return 'Reported: ' + (TL[id] || id);
    if (k === 'm:') return 'Firm: ' + firmName(id);
    if (f === 'both') return 'Both issues together';
    if (f === 'resp') return 'Department responded';
    return '';
  }
  function matchesMap(s) {
    var st = status(s);
    if (state.show === 'i' && st !== 'i') return false;
    if (state.show === 'v' && st === 'n') return false;
    if (state.show === 'n' && st !== 'n') return false;
    return matchesFilter(s);
  }
  var LG = { i: 'Visited, with an issue', v: 'Visited, no issue', n: 'Not visited yet' };
  function renderMap(fit) {
    pins.clearLayers();
    drawn = {};
    var list = scoped().filter(matchesMap);
    var cnt = { i: 0, v: 0, n: 0 }, pts = [], unmapped = 0, visitIds = [];
    var order = { n: 0, v: 1, i: 2 };
    list.sort(function (a, b) { return order[status(a)] - order[status(b)]; });
    list.forEach(function (s) {
      if (!located(s)) { unmapped++; return; }
      cnt[status(s)]++; pins.addLayer(makeMarker(s)); drawn[s.k] = 1; pts.push([s.la, s.lo]);
      // The visit row the school's figures come from.
      if (s.v) visitIds.push(s.v.id);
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
    var PC = { i: 'bad', v: 'v', n: 'o' };
    $('legend').innerHTML = ['i', 'v', 'n'].filter(function (k) { return cnt[k]; }).map(function (k) { return '<div class="lg"><span class="pin ' + PC[k] + '"></span>' + LG[k] + (state.filter ? ' <span class="lg-n">' + n(cnt[k]) + '</span>' : '') + '</div>'; }).join('') +
      (state.filter ? '<div class="lg"><span class="lg-n">with "' + esc(filterLabel(state.filter)) + '"</span></div>' : '');
    $('map-note').textContent = (state.filter && !pts.length && !unmapped ? 'No school in this view matches "' + filterLabel(state.filter) + '". ' : '') +
      (unmapped ? pl(unmapped, 'school', 'schools') + ' in this view ' + (unmapped === 1 ? 'has' : 'have') + ' no location, so ' + (unmapped === 1 ? 'it is' : 'they are') + ' not on the map. Search finds ' + (unmapped === 1 ? 'it' : 'them') + '. ' : '') +
      'Pins are at the location given in the department sheet. A few of these look wrong (far from the school\'s district); they are marked in the school\'s report.';
    if (fit) {
      var zone = pts.length ? pts : scoped().filter(located).map(function (s) { return [s.la, s.lo]; });
      if (zone.length && (state.district || state.filter)) map.fitBounds(L.latLngBounds(zone).pad(0.15), { maxZoom: 12 });
      else map.fitBounds(BOUNDS);
    }
    if (state.sel) placeRing(byKey(state.sel) || null);
  }
  map.on('zoomend', function () { if (loaded) renderMap(false); });
  // The school opened always shows inside its ring, even when the map's choices hide its pin.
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
  function renderHint() {
    $('panel').innerHTML = '<div class="panel-hint"><h3>School report</h3><p>Click a pin on the map, or search above, to see the school\'s report here.</p><ul>' +
      '<li><b>Red pin:</b> visited, with low attendance or a low English score.</li>' +
      '<li><b>Green pin:</b> visited, no issue.</li>' +
      '<li><b>Grey dot:</b> in the department sheet, not visited yet.</li></ul></div>';
  }
  function nn(x) { return x === null || x === undefined ? '<span class="na">Not recorded</span>' : n(x); }
  // quiet: refreshed after a filter change, so the page is not scrolled to it.
  function openSchool(s, focus, quiet) {
    state.sel = s.k; placeRing(s);
    if (focus && located(s)) map.setView([s.la, s.lo], Math.max(map.getZoom(), 12));
    var place = [s.th, s.d].filter(Boolean).map(esc).join(', ');
    var h = '<div class="p-top"><div><div class="p-name">' + esc(s.n) + '</div><div class="p-meta">School code ' + esc(s.k) + (place ? ' &middot; ' + place : '') + '</div></div><button type="button" class="x" id="p-close" aria-label="Close report">×</button></div>';
    h += '<p class="p-meta" style="margin:4px 0 8px">Training firm: ' + esc(firmName(s.fm)) + '</p>';
    h += '<div class="badges">' + (s.v ? '<span class="badge b-good">● Visited by SMU</span>' : '<span class="badge b-mute">○ Not visited</span>') + (s.x ? '<span class="badge b-warn">Not in the department sheet</span>' : '') + (s.r.length ? '<span class="badge b-info">Department responded</span>' : '') + '</div>';
    if (s.farpin) h += '<p class="note">The map location in the department sheet is far from this school\'s district, so the pin is probably in the wrong place.</p>';
    if (s.x) h += '<p class="note">This school code is not in the department sheet, so its details and pin are from the SMU visit file.</p>';
    if (!located(s)) h += '<p class="note">This school has no location on file, so it has no pin.</p>';
    if (s.v) {
      var f = s.f.map(function (id) { return II[id]; });
      h += '<div class="p-sec"><h3>' + (f.length ? pl(f.length, 'issue', 'issues') + ' found' : 'No issue found') + '</h3>' + (f.length ? '<div class="chips">' + f.map(function (c) { return '<span class="chip">' + esc(c.label) + '</span>'; }).join('') + '</div>' : '') + '</div>';
      var v = s.v;
      h += '<div class="p-sec"><h3>SMU visit</h3><table class="cmpt"><tbody>' +
        '<tr><td>Visit date</td><td>' + (v.dt ? dl(v.dt) : nn(null)) + '</td></tr>' +
        '<tr><td>Students registered</td><td>' + nn(v.rg) + '</td></tr>' +
        '<tr><td>Students present</td><td>' + (v.pr === null ? nn(null) : '<span class="' + (s.p !== null && s.p < ATT ? 'bad' : 'ok') + '">' + n(v.pr) + (v.rg ? ' (' + pct(v.pr, v.rg) + '%)' : '') + '</span>') + '</td></tr>' +
        '<tr><td>Average English score</td><td>' + (v.sc === null ? nn(null) : '<span class="' + (v.sc < SCL ? 'bad' : 'ok') + '">' + v.sc + ' out of 10</span>') + '</td></tr>' +
        '<tr><td>Training sessions completed</td><td>' + nn(v.ss) + '</td></tr></tbody></table></div>';
    } else h += '<p class="note">No SMU visit is on file for this school' + (s.av.length ? ' in the dates chosen' : ' yet') + '.</p>';
    if (s.r.length) h += '<div class="p-sec"><h3>Issues SMU reported and the department\'s response</h3><div class="rep">' + s.r.map(respBody).join('') + replyImages(photosOf(s.r)) + replyPdfs(photosOf(s.r, 'pd')) + '</div></div>';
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
    ALL.forEach(function (s) { if (s.d) (by[s.d] = by[s.d] || []).push(s); });
    NM.forEach(function (u) { if (u.d && by[u.d]) by[u.d].nmr = (by[u.d].nmr || 0) + 1; });
    return Object.keys(by).map(function (d) {
      var L = by[d], r = { d: d, total: 0, vs: 0, rg: 0, pr: 0, scs: 0, scn: 0, la: 0, ls: 0, resp: L.nmr || 0 };
      L.forEach(function (s) {
        if (!s.x) r.total++;
        if (s.v) { r.vs++; r.rg += s.v.rg || 0; r.pr += s.v.pr || 0; if (s.v.sc !== null) { r.scs += s.v.sc; r.scn++; } if (s.f.indexOf('att') >= 0) r.la++; if (s.f.indexOf('sc') >= 0) r.ls++; }
        if (s.r.length) r.resp++;
      });
      // A district with no figure sorts after the others.
      r.att = r.rg ? r.pr / r.rg : 2; r.sc = r.scn ? r.scs / r.scn : 11;
      return r;
    });
  }
  var DCOLS = [
    { k: 'd', t: 'District' }, { k: 'total', t: 'Total schools', r: 1 }, { k: 'vs', t: 'Visited', r: 1 }, { k: 'att', t: 'Students present', r: 1 },
    { k: 'sc', t: 'Average score', r: 1 }, { k: 'la', t: 'Low attendance', r: 1 }, { k: 'ls', t: 'Low English score', r: 1 }, { k: 'resp', t: 'Department responses', r: 1 }
  ];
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
    $('dt').innerHTML = '<thead><tr>' + DCOLS.map(function (c) {
      var on = c.k === k;
      return '<th scope="col" class="' + (c.r ? 'r' : '') + '" aria-sort="' + (on ? (dir > 0 ? 'ascending' : 'descending') : 'none') + '"><button type="button" data-sort="' + c.k + '">' + c.t + (on ? (dir > 0 ? ' ↑' : ' ↓') : '') + '</button></th>';
    }).join('') + '</tr></thead><tbody>' + (rows.length ? rows.map(function (r) {
      return '<tr data-district="' + esc(r.d) + '"' + (r.d === state.district ? ' class="on"' : '') + '><td><button type="button" class="dname" data-district="' + esc(r.d) + '">' + esc(r.d) + '</button></td>' +
        '<td class="r">' + (r.total ? n(r.total) : '&ndash;') + '</td><td class="r">' + (r.vs ? n(r.vs) : '&ndash;') + '</td>' +
        '<td class="r' + (r.rg && r.att < ATT ? ' dn' : '') + '">' + (r.rg ? pct(r.pr, r.rg) + '%' : '&ndash;') + '</td><td class="r' + (r.scn && r.sc < SCL ? ' dn' : '') + '">' + (r.scn ? f1(r.sc) : '&ndash;') + '</td>' +
        '<td class="r">' + (r.vs ? n(r.la) : '&ndash;') + '</td><td class="r">' + (r.vs ? n(r.ls) : '&ndash;') + '</td><td class="r">' + (r.resp ? n(r.resp) : '&ndash;') + '</td></tr>';
    }).join('') : '<tr><td colspan="' + DCOLS.length + '" class="note">No department sheet or visits yet.</td></tr>') + '</tbody>';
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
    var list = scoped(), nm = scopedNM(), o = summarise(list, nm);
    $('f-clear').hidden = !state.district && fullRange();
    if (DMIN) { $('f-from').value = keyToISO(state.from); $('f-to').value = keyToISO(state.to); }
    // What the page shows, for the name of the PDF made with Export to PDF ("Bhakkar, visits from ...").
    $('pdfExport').setAttribute('data-pdf-what', (state.district ? state.district : 'all of Punjab') + (fullRange() ? '' : ', visits from ' + rangeText()));
    renderFlow(o); renderIssues(o, list); renderResponse(o, list, nm); renderMap(fit); renderDistricts();
    if (state.sel) {
      var s = byKey(state.sel);
      if (s && list.indexOf(s) < 0) { state.sel = null; placeRing(null); renderHint(); } else if (s) openSchool(s, false, true);
    }
  }
  // Tells the records table below to show the same district and dates.
  function filtersChanged() {
    document.dispatchEvent(new CustomEvent('psrp:filters', { detail: {
      district: state.district,
      from: !DMIN || state.from === DMIN ? '' : keyToISO(state.from),
      to: !DMAX || state.to === DMAX ? '' : keyToISO(state.to)
    } }));
  }
  function fillDistricts() {
    var names = Array.from(new Set(ALL.map(function (s) { return s.d; }).filter(Boolean))).sort();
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
    if (!DMIN) return;
    a = Math.max(a || DMIN, DMIN); b = Math.min(b || DMAX, DMAX);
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
  $('f-from').addEventListener('change', function () { if (loaded && usableDate(this.value)) setRange(this.value ? isoToKey(this.value) : DMIN, state.to); });
  $('f-to').addEventListener('change', function () { if (loaded && usableDate(this.value)) setRange(state.from, this.value ? isoToKey(this.value) : DMAX); });
  $('f-clear').addEventListener('click', function () {
    state.district = ''; state.from = DMIN; state.to = DMAX;
    $('f-district').value = '';
    if (loaded) { derive(); renderAll(true); }
    filtersChanged();
  });
  $('f-find').addEventListener('change', function () { if (!loaded) return; state.filter = this.value; if (state.filter) { state.show = 'all'; syncSeg(); } renderMap(true); });
  document.querySelector('#mapsec .seg').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b || !loaded) return;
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
    if (t) { var k = t.dataset.sort; if (state.sort === k) state.dir = -state.dir; else { state.sort = k; state.dir = (k === 'd' || k === 'att' || k === 'sc') ? 1 : -1; } renderDistricts(); return; }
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
    var hits = ALL.filter(function (s) { return s.find.indexOf(q) >= 0; });
    box.innerHTML = hits.slice(0, 12).map(function (s) {
      var place = [s.th, s.d].filter(Boolean).map(esc).join(', ');
      return '<button type="button" data-hit="' + esc(s.k) + '">' + esc(s.n) + '<small>' + (place ? place + ' &middot; ' : '') + (s.v ? 'Visited' : 'Not visited') + (s.r.length ? ', department responded' : '') + '</small></button>';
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
  var search = $('q'), searchWords = [search.placeholder, 'School, tehsil or code'], measure = document.createElement('canvas').getContext('2d');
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
  // A wider or narrower panel cuts responses in other places.
  var panelWidth = 0;
  new ResizeObserver(function (en) { var w = Math.round(en[0].contentRect.width); if (w !== panelWidth) { panelWidth = w; markCut($('panel')); } }).observe($('panel'));

  function start(data) {
    ALL = data.schools; NM = data.nomatch || []; META = data.meta;
    TL = META.topics || {}; TOPICS = Object.keys(TL); FIRMS = META.firms || {};
    ATT = META.attLow; SCL = META.scoreLow;
    ISS[0].sub = 'Fewer than ' + Math.round(ATT * 100) + '% of registered students present';
    ISS[1].sub = 'Average score below ' + SCL + ' out of 10';

    // The design's four kinds of response, and "Other response" only while some response has that kind.
    var used = {};
    ALL.concat(NM).forEach(function (s) { s.r.forEach(function (r) { used[r.t] = 1; }); });
    RT = Object.keys(META.kinds).filter(function (id) { return id !== 'other' || used.other; }).map(function (id) {
      var k = META.kinds[id];
      return { id: id, short: k[0], label: k[1], sub: k[2], sw: k[3], badge: k[4] };
    });
    RTI = {}; RT.forEach(function (t) { RTI[t.id] = t; });

    // Visits come once; the date filter picks from them.
    DMIN = 0; DMAX = 0;
    ALL.forEach(function (s) {
      s.av = s.av || [];
      s.av.forEach(function (v) { var k = isoToKey(v.dt); if (k) { if (!DMIN || k < DMIN) DMIN = k; if (k > DMAX) DMAX = k; } });
      prep(s);
      // What the search box looks in: the name, the tehsil, the school code and the district.
      s.find = (s.n + ' ' + (s.th || '') + ' ' + s.k + ' ' + (s.d || '')).toLowerCase();
    });
    NM.forEach(function (u) { u.nm = 1; u.k = 'nm:' + u.n + '|' + (u.d || ''); u.v = null; u.av = []; u.f = []; u.p = null; prep(u); });

    // Dates from the page's address stay within the visits' own; with no dated visit the date boxes do nothing.
    state.from = DMIN ? Math.max(state.from || DMIN, DMIN) : 0;
    state.to = DMIN ? Math.min(state.to || DMAX, DMAX) : 0;
    if (state.from > state.to) { state.from = DMIN; state.to = DMAX; }
    ['f-from', 'f-to'].forEach(function (id) {
      var box = $(id);
      box.disabled = !DMIN;
      if (DMIN) { box.min = keyToISO(DMIN); box.max = keyToISO(DMAX); } else box.title = 'No visit in the visit file has a date';
    });
    derive();

    fillDistricts();
    $('f-district').value = state.district;
    function group(label, list, key, pre) { return '<optgroup label="' + label + '">' + list.map(function (t) { return '<option value="' + esc(key + t.id) + '">' + esc((pre || '') + t.label) + '</option>'; }).join('') + '</optgroup>'; }
    $('f-find').innerHTML = '<option value="">Any school</option><option value="resp">Department responded</option><option value="both">Both issues together</option>' +
      group('Found at the visit', ISS, 'f:') + group('Students present', ABANDS, 'b:', 'Present: ') + group('Average score', SBANDS, 'b:', 'Score: ') +
      group('Training firm', Object.keys(FIRMS).map(function (f) { return { id: f, label: FIRMS[f] }; }), 'm:') +
      group('Reported to the department', TOPICS.map(function (t) { return { id: t, label: TL[t] }; }), 'c:') + group('Department response', RT, 't:', 'Response: ');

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
