<script>
/* Board of Revenue Arazi Record Centers: draws the "BOR Arazi Record Centers Call Center Feedback" design from
   the server's figures (AraziRecordCentersDashboard). The server sends all of Punjab and every district for the
   chosen dates, so the district filter is instant and a new date range is fetched. The call files have no call
   date, so the dates are the citizens' Service Dates. The filters, loader, section links and the District-wise
   PDF work as on the Asaan Karobar Card page. */
(function () {
  var page = document.getElementById('psrpPage');
  var $ = function (id) { return document.getElementById(id); };
  var fmt = function (n) { return Number(n).toLocaleString('en-US'); };
  var pct = function (a, b, d) { return b ? (a / b * 100).toFixed(d === undefined ? 1 : d) + '%' : '&ndash;'; };
  var rate = function (g) { return g.fb ? (g.fb - g.iss) / g.fb * 100 : null; };
  var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var sum = function (a) { return a.reduce(function (x, y) { return x + y; }, 0); };
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var dl = function (iso) { if (!iso) return ''; var p = iso.split('-'); return Number(p[2]) + ' ' + MN[Number(p[1]) - 1] + ' ' + p[0]; };
  var mlab = function (m) { return m ? MN[+m.slice(5) - 1] + ' ' + m.slice(0, 4) : ''; };
  var f1 = function (v) { return v === null ? '&ndash;' : v.toFixed(1) + '%'; };
  // The design's short names for the issue groups, used as the service table's column headings.
  var SHORTI = { docs: 'Documents not received', bribe: 'Bribe / unofficial fee', staff: 'Staff behaviour', delay: 'Long wait / slow work', facil: 'System / facilities', land: 'Land dispute / blocked', other: 'Other' };
  var NO_DISTRICT = 'District not known';

  var DATA = null, M = null, AGG = null, G = [], AT = [], MO = [], FEW = 200;
  var state = { district: '', from: '', to: '' };
  var loaded = false, running = null;

  (function () {
    var q = new URLSearchParams(location.search);
    state.district = q.get('district') || '';
    state.from = q.get('from') || '';
    state.to = q.get('to') || '';
  })();

  function topIdx(a) { var b = -1, v = 0; a.forEach(function (n, i) { if (n > v) { v = n; b = i; } }); return b; }
  function bar(v, m, cls) { return '<div class="trk' + (cls ? ' ' + cls : '') + '"><i style="width:' + (m ? v / m * 100 : 0).toFixed(2) + '%"></i></div>'; }
  function br(lab, v, m, base, tip, cls, sm) {
    return '<div class="br' + (sm ? ' sm' : '') + (v ? '' : ' zero') + '"' + (tip ? ' data-tip="' + esc(tip) + '"' : '') + '><div class="lb">' + lab + '</div>' + bar(v, m, cls) +
      '<div class="vl"><b>' + fmt(v) + '</b><span>' + pct(v, base, sm ? 0 : 1) + '</span></div></div>';
  }
  function cur() { return state.district && AGG[state.district] ? state.district : 'ALL'; }
  function zeros(n) { var a = []; for (var i = 0; i < n; i++) a.push(0); return a; }
  // A district chosen that has no calls between the chosen dates shows as empty.
  function empty() {
    var ans = {};
    Object.keys(M.ans).forEach(function (q) { ans[q] = zeros(M.ans[q].length); });
    return { calls: 0, people: 0, reached: 0, fb: 0, iss: 0, anyiss: 0, out: zeros(M.status.length), mcalls: zeros(MO.length), mfb: zeros(MO.length), miss: zeros(MO.length),
      mcat: MO.map(function () { return zeros(G.length); }), cat: zeros(G.length), atom: zeros(AT.length), who: zeros(M.who.length),
      svc: M.svc.map(function () { return [0, 0, zeros(G.length)]; }), ans: ans, visit: [0, 0, 0], ncalls: [0, 0, 0, 0], chg: [0, 0, 0, 0], teh: [], mz: [], mz_known: 0 };
  }
  function group() { return AGG[cur()] || empty(); }
  // The share of feedback calls in the months ks that had a problem.
  function rateOf(g, ks) { var n = 0, b = 0; ks.forEach(function (k) { n += g.miss[k]; b += g.mfb[k]; }); return b ? n / b * 100 : null; }

  /* ---------- the banner's cards ---------- */
  function setText(id, html) { var el = $(id); if (el) el.innerHTML = html; }
  function renderCards(g) {
    var span = M.span_months, last = MO.length - 1, dated = state.from || state.to;
    setText('c-calls', fmt(g.calls));
    setText('c-calls-sub', MO.length ? mlab(MO[0]) + ' to ' + mlab(MO[last]) + ', including repeat calls' : 'Including repeat calls');
    setText('c-calls-x', '<b>' + fmt(span ? Math.round(g.calls / span) : 0) + '</b> calls a month on average, over the ' + span + (dated ? ' months in the chosen dates' : ' months since calls started'));
    setText('c-fb', fmt(g.fb));
    setText('c-fb-sub', 'Each citizen counted once. The rest had not gone to the center or could not be reached');
    var r = rate(g);
    setText('c-sat', r === null ? '&ndash;' : r.toFixed(1) + '%');
  }

  /* ---------- page ---------- */
  function render() {
    var g = group(), last = MO.length - 1;
    renderCards(g);

    /* satisfaction */
    var ok = g.fb - g.iss;
    $('s-bar').innerHTML = g.fb ? '<i class="g" style="flex:' + ok + '"></i><i class="c" style="flex:' + g.iss + '"></i>' : '';
    $('s-bar').setAttribute('aria-label', fmt(ok) + ' citizens with no issue and ' + fmt(g.iss) + ' with an issue');
    $('s-ok').innerHTML = fmt(ok) + ' (' + pct(ok, g.fb) + ')';
    $('s-iss').innerHTML = fmt(g.iss) + ' (' + pct(g.iss, g.fb) + ')';
    $('s-note').innerHTML = 'Citizens called more than once are counted from their latest call, so a problem solved by a later call is not counted. Counting a problem from <i>any</i> call instead, ' + fmt(g.anyiss) + ' citizens reported one, a satisfaction rate of ' + pct(g.fb - g.anyiss, g.fb) + '.';

    /* impact */
    var c = g.chg, isc = sum(g.miss), ti = topIdx(g.cat);
    $('imp-1').innerHTML = '<span class="imp-tag">Sent to the Board of Revenue</span><div class="imp-num">' + fmt(isc) + '</div>' +
      '<div class="imp-txt"><b>problems found on the calls and sent to the department for action</b><small>' + pct(isc, sum(g.mfb)) + ' of the ' + fmt(sum(g.mfb)) + ' feedback calls. Main one: ' + (ti < 0 ? '&ndash;' : esc(G[ti][1]).toLowerCase()) + '.</small></div>';
    $('imp-2').innerHTML = '<span class="imp-tag">Problems gone by the latest call</span><div class="imp-num">' + fmt(c[2]) + '</div>' +
      '<div class="imp-txt"><b>citizens reported a problem on an earlier call that was gone by their latest call</b><small>' + pct(c[2], c[1], 0) + ' of the ' + fmt(c[1]) + ' citizens with a problem who were called again after a later visit. ' + fmt(c[3]) + ' others reported a new problem on a later call.</small></div>';

    /* the key finding: two rounds of calls, split at the longest gap between months with calls */
    var R2 = MO.map(function (m) { return M.round2 !== null && m > M.round2; });
    var ks1 = MO.map(function (m, k) { return k; }).filter(function (k) { return !R2[k]; }), ks2 = MO.map(function (m, k) { return k; }).filter(function (k) { return R2[k]; });
    $('kf').hidden = !ks1.length || !ks2.length;
    if (ks1.length && ks2.length) {
      var r2first = ks2[0], r1 = rateOf(g, ks1), r2 = rateOf(g, ks2), s2 = rateOf(g, [r2first]), z = rateOf(g, [last]);
      $('kf').innerHTML = '<b class="t">Key finding</b>' + (r1 !== null && r2 !== null && r2 > r1 ?
        'More problems were reported in the second round of calls (' + mlab(MO[r2first]) + ' to ' + mlab(MO[last]) + ', ' + f1(r2) + ' of feedback calls) than in the first (' + mlab(MO[0]) + ' to ' + mlab(MO[ks1[ks1.length - 1]]) + ', ' + f1(r1) + '), mostly ' + (ti < 0 ? 'documents not received' : esc(SHORTI[G[ti][0]] || G[ti][1]).toLowerCase()) + '; part of this may be because problems were written down more fully. Within the second round the share fell from ' + f1(s2) + ' to ' + f1(z) + '.'
        : 'Problems reported: first round ' + f1(r1) + ' of feedback calls, second round ' + f1(r2) + '.');
    }

    /* survey questions */
    var A = g.ans;
    var Q = [
      ['Did you go to the Arazi Record Center / patwari?', g.visit, ['Yes', 'No', 'Not applied'], ['var(--good)', 'var(--crit)', 'var(--warn)'], 'Asked of every citizen reached. Only those who went are counted in the rest of the page.'],
      ['Did you get the required documents / certificate?', A['Required Documents/Certificate Received?'], ['Yes', 'No', 'Not collected in person'], ['var(--good)', 'var(--crit)', 'var(--warn)'], ''],
      ['Was the staff behaviour OK?', A['Staff Behaviour OK?'], ['Yes', 'No'], ['var(--good)', 'var(--crit)'], ''],
      ['Was a bribe demanded or paid?', A['Bribe Demanded/Paid?'], ['No', 'Yes'], ['var(--good)', 'var(--crit)'], '', [1, 0]],
      ['Are you satisfied with the service?', A['Satisfied with Service?'], ['Yes', 'No'], ['var(--good)', 'var(--crit)'], 'Shown for reference; the satisfaction rate above is worked out from the issues, not from this answer.']
    ];
    $('ans-cards').innerHTML = Q.map(function (q) {
      var v = q[5] ? q[5].map(function (k) { return q[1][k]; }) : q[1], t = sum(v);
      return '<div class="card pad"><h3>' + esc(q[0]) + '</h3><div class="yn" role="img" aria-label="' + esc(q[2].map(function (l, i) { return l + ' ' + v[i]; }).join(', ')) + '">' +
        v.map(function (n, i) { return n ? '<i style="flex:' + n + ';background:' + q[3][i] + '"></i>' : ''; }).join('') + '</div><div class="ynk">' +
        v.map(function (n, i) { return '<span><i class="sw" style="background:' + q[3][i] + '"></i>' + q[2][i] + ' <b>' + fmt(n) + '</b> (' + pct(n, t) + ')</span>'; }).join('') + '</div>' +
        (q[4] ? '<p class="note">' + q[4] + '</p>' : '') + '</div>';
    }).join('');

    /* issues: groups */
    var ord = G.map(function (x, i) { return i; }).sort(function (a, b) { return g.cat[b] - g.cat[a]; });
    var mx = Math.max.apply(null, g.cat.concat([1]));
    $('iss-rows').innerHTML = ord.filter(function (i) { return g.cat[i] > 0; }).map(function (i) {
      var x = G[i];
      return br(esc(x[1]) + (x[2] ? '<small>' + esc(x[2]) + '</small>' : ''), g.cat[i], mx, g.fb, x[1] + ': ' + fmt(g.cat[i]) + ' of ' + fmt(g.fb) + ' citizens');
    }).join('') || '<p class="empty">No issue reported.</p>';

    /* issues: every remark (and who asked for the bribe) */
    var am = Math.max.apply(null, g.atom.concat([1])), h = '';
    ord.forEach(function (gi) {
      var ids = AT.map(function (a, i) { return i; }).filter(function (i) { return AT[i][1] === gi && g.atom[i] > 0 && AT[i][0].indexOf('Said ') !== 0; }).sort(function (a, b) { return g.atom[b] - g.atom[a]; });
      if (!ids.length) return;
      h += '<div class="grp-h">' + esc(G[gi][1]) + '</div>' + ids.map(function (i) {
        var lab = AT[i][0], extra = '';
        if (lab === 'Bribe named in the remarks') {
          extra = M.who.map(function (w, k) { return k; }).filter(function (k) { return g.who[k] > 0; }).sort(function (a, b) { return g.who[b] - g.who[a]; }).map(function (k) {
            return br('&nbsp;&nbsp;&ndash; ' + esc(M.who[k]) + ' asked', g.who[k], am, g.fb, M.who[k] + ' named in ' + fmt(g.who[k]) + ' remarks', '', true);
          }).join('');
        }
        return br(esc(lab), g.atom[i], am, g.fb, lab + ': ' + fmt(g.atom[i]) + ' citizens', '', true) + extra;
      }).join('');
    });
    $('rmk-rows').innerHTML = h || '<p class="empty">No issue reported.</p>';

    /* service-wise: size, satisfaction, then the share of each service that raised each of the main issues */
    var TOPI = g.cat.map(function (v, k) { return k; }).filter(function (k) { return g.cat[k] > 0; }).sort(function (a, b) { return g.cat[b] - g.cat[a]; }).slice(0, 5);
    var sOrd = M.svc.map(function (s, i) { return i; }).filter(function (i) { return g.svc[i][0] > 0; }).sort(function (a, b) { return g.svc[b][0] - g.svc[a][0]; });
    var hmax = 0;
    sOrd.forEach(function (i) { var x = g.svc[i]; TOPI.forEach(function (k) { hmax = Math.max(hmax, x[2][k] / x[0]); }); });
    var bh = '<thead><tr><th>Service</th><th class="r">Citizens who gave feedback</th><th>Satisfaction rate</th>' +
      TOPI.map(function (k) { return '<th class="r hm-h">' + esc(SHORTI[G[k][0]] || G[k][1]) + '</th>'; }).join('') + '</tr></thead><tbody>';
    bh += sOrd.length ? sOrd.map(function (i) {
      var x = g.svc[i], ra = (x[0] - x[1]) / x[0] * 100;
      return '<tr><td class="lab"><b>' + esc(M.svc[i]) + '</b></td>' +
        '<td class="r">' + fmt(x[0]) + '<small>' + pct(x[0], g.fb, 0) + '</small></td>' +
        '<td class="sr"><div class="rate">' + bar(ra, 100) + '<b>' + ra.toFixed(1) + '%</b></div></td>' +
        TOPI.map(function (k) {
          var s = x[2][k] / x[0];
          return '<td class="r hm" style="background:rgba(208,59,59,' + (hmax ? (s / hmax * 0.32).toFixed(3) : 0) + ')" data-tip="' + esc(M.svc[i] + ': ' + fmt(x[2][k]) + ' of ' + fmt(x[0]) + ' raised "' + G[k][1] + '"') + '">' + (s * 100).toFixed(1) + '%</td>';
        }).join('') + '</tr>';
    }).join('') : '<tr><td colspan="3" class="note">No feedback in this selection.</td></tr>';
    $('bt').innerHTML = bh + '</tbody>';

    renderPlaces();
    renderCalls();
  }

  /* ---------- tehsils and mauzas (a district only) ---------- */
  function renderPlaces() {
    var g = group(), d = cur();
    if (d === 'ALL' || d === NO_DISTRICT) { $('places-body').innerHTML = ''; return; }
    var h = '<div class="g2"><div class="card pad"><h3>Tehsils of ' + esc(d) + '</h3><p class="sub">Names as written in the call file.</p>' +
      (g.teh.length ? '<div class="tablewrap"><table class="dt"><thead><tr><th><button type="button" tabindex="-1">Tehsil</button></th><th class="r"><button type="button" tabindex="-1">Gave feedback</button></th><th class="r"><button type="button" tabindex="-1">Reported an issue</button></th><th class="r"><button type="button" tabindex="-1">Satisfaction</button></th><th><button type="button" tabindex="-1">Main issue</button></th></tr></thead><tbody>' +
      g.teh.map(function (t) {
        return '<tr><td><span class="urdu">' + esc(t[0]) + '</span></td><td class="r">' + fmt(t[1]) + '</td><td class="r">' + fmt(t[2]) + '</td><td class="r"><b>' + pct(t[1] - t[2], t[1]) + '</b></td><td>' + (t[3] < 0 ? '<span style="color:var(--muted)">None</span>' : esc(G[t[3]][1])) + '</td></tr>';
      }).join('') + '</tbody></table></div>' : '<p class="empty">No feedback in this selection.</p>') + '</div>';
    h += '<div class="card pad"><h3>Mauzas with the most issues</h3><p class="sub">Mauza known for ' + fmt(g.mz_known) + ' of the ' + fmt(g.fb) + ' citizens; missing mauzas were taken from the department\'s citizen list where the CNIC matched.</p>' +
      (g.mz.length ? '<div class="tablewrap"><table class="dt"><thead><tr><th><button type="button" tabindex="-1">Mauza</button></th><th><button type="button" tabindex="-1">Tehsil</button></th><th class="r"><button type="button" tabindex="-1">Gave feedback</button></th><th class="r"><button type="button" tabindex="-1">Reported an issue</button></th></tr></thead><tbody>' +
      g.mz.map(function (m) { return '<tr><td><span class="urdu">' + esc(m[0]) + '</span></td><td><span class="urdu">' + esc(m[1]) + '</span></td><td class="r">' + fmt(m[2]) + '</td><td class="r"><b>' + fmt(m[3]) + '</b></td></tr>'; }).join('') + '</tbody></table></div>'
      : '<p class="empty">No issue reported with a known mauza.</p>') + '</div></div>';
    $('places-body').innerHTML = h;
  }

  /* ---------- calls ---------- */
  function renderCalls() {
    var g = group(), nc = g.ncalls, nm = Math.max.apply(null, nc.concat([1]));
    $('nc-sub').innerHTML = fmt(g.people) + ' citizens called, by the number of calls each one got. ' + fmt(g.people - nc[0]) + ' (' + pct(g.people - nc[0], g.people, 1) + ') were called more than once.';
    $('nc-rows').innerHTML = ['Called once', 'Called 2 times', 'Called 3 times', 'Called 4 times or more'].map(function (lab, i) {
      return br(lab, nc[i], nm, g.people, '', 'a', true);
    }).join('');
  }

  /* ---------- district table ---------- */
  var COLS = [
    { k: 'd', t: 'District', s: function (d) { return d; } },
    { k: 'calls', t: 'Calls dialed', r: 1, s: function (d) { return AGG[d].calls; } },
    { k: 'fb', t: 'Gave feedback', r: 1, s: function (d) { return AGG[d].fb; } },
    { k: 'iss', t: 'Reported an issue', r: 1, s: function (d) { return AGG[d].iss; } },
    { k: 'rt', t: 'Satisfaction rate', s: function (d) { var r = rate(AGG[d]); return r === null ? 999 : r; } },
    { k: 'top', t: 'Main issue', s: function (d) { var i = topIdx(AGG[d].cat); return i < 0 ? 'zzz' : G[i][1]; } }
  ];
  // The first districts only, as on the other call center pages; "Show all" lists the rest.
  var TOPN = 15, sortK = 'rt', sortDir = 1, dAll = false;
  function drawTable() {
    var rows = DATA.dists.slice().sort(function (a, b) {
      if (a === NO_DISTRICT) return 1; if (b === NO_DISTRICT) return -1;
      var c = COLS.filter(function (x) { return x.k === sortK; })[0];
      var va = c.s(a), vb = c.s(b);
      if ((AGG[a].fb < FEW) !== (AGG[b].fb < FEW) && sortK === 'rt') return AGG[a].fb < FEW ? 1 : -1;
      return (va > vb ? 1 : va < vb ? -1 : 0) * sortDir || (a > b ? 1 : -1);
    });
    var total = rows.length, rank = {};
    rows.forEach(function (d, n) { rank[d] = n + 1; });
    // The chosen district always stays in view.
    if (!dAll && total > TOPN) {
      var picked = cur() !== 'ALL' && rows.indexOf(cur()) >= TOPN ? cur() : null;
      rows = rows.slice(0, TOPN);
      if (picked) rows.push(picked);
    }
    $('d-more').parentNode.hidden = total <= TOPN;
    $('d-more').textContent = dAll ? 'Show top ' + TOPN + ' only' : 'Show all ' + fmt(total) + ' districts';
    var h = '<thead><tr><th class="r"><button type="button" tabindex="-1">#</button></th>' + COLS.map(function (c) {
      return '<th' + (c.r ? ' class="r"' : '') + '><button type="button" data-k="' + c.k + '"' + (c.k === sortK ? ' aria-sort="' + (sortDir > 0 ? 'ascending' : 'descending') + '"' : '') + '>' + c.t + '</button></th>';
    }).join('') + '</tr></thead><tbody>';
    h += rows.length ? rows.map(function (d) {
      var g = AGG[d], r = rate(g), few = g.fb < FEW, ti = topIdx(g.cat);
      return '<tr data-d="' + esc(d) + '"' + (few ? ' class="few"' : '') + '><td class="r">' + rank[d] + '</td>' +
        '<td><button type="button" class="dname">' + esc(d) + '</button>' + (few ? '<span class="few-tag">few citizens</span>' : '') + '</td>' +
        '<td class="r">' + fmt(g.calls) + '</td>' +
        '<td class="r">' + fmt(g.fb) + '</td>' +
        '<td class="r">' + fmt(g.iss) + '</td>' +
        '<td class="sr"><div class="rate"><div class="trk"><i style="width:' + (r === null ? 0 : r).toFixed(1) + '%"></i></div><b>' + (r === null ? '&ndash;' : r.toFixed(1) + '%') + '</b></div></td>' +
        '<td>' + (ti < 0 ? '<span style="color:var(--muted)">None reported</span>' : esc(G[ti][1]) + '<small>' + fmt(g.cat[ti]) + '</small>') + '</td></tr>';
    }).join('') : '<tr><td colspan="7" class="note">No calls in this selection.</td></tr>';
    $('dt').innerHTML = h + '</tbody>';
    markRow();
  }
  $('dt').addEventListener('click', function (e) {
    if (!loaded) return;
    var b = e.target.closest('th button[data-k]');
    if (b) { var k = b.getAttribute('data-k'); if (k === sortK) sortDir = -sortDir; else { sortK = k; sortDir = (k === 'd' || k === 'rt' || k === 'top') ? 1 : -1; } drawTable(); return; }
    var tr = e.target.closest('tbody tr[data-d]');
    if (tr) { var d = tr.getAttribute('data-d'); setDistrict(cur() === d ? '' : d); $('satisfaction').scrollIntoView(); }
  });
  $('d-more').addEventListener('click', function () { if (!loaded) return; dAll = !dAll; drawTable(); });
  // The section's PDF has every district in the table, whatever is shown on the screen; the table is put back
  // straight after the copy is made (see psrp_shared/pdf-export).
  var dAllBefore = false;
  $('districts').addEventListener('psrp:pdf-start', function () {
    if (!loaded) return;
    dAllBefore = dAll; dAll = true; drawTable();
    $('d-more').parentNode.hidden = true;
  });
  $('districts').addEventListener('psrp:pdf-end', function () {
    if (!loaded) return;
    dAll = dAllBefore; drawTable();
  });
  function markRow() { [].forEach.call(document.querySelectorAll('#dt tbody tr'), function (tr) { tr.classList.toggle('on', tr.getAttribute('data-d') === cur() && cur() !== 'ALL'); }); }

  /* ---------- filters ---------- */
  function scopeNote() {
    var lines = [];
    if (state.district && !AGG[state.district]) lines.push('No calls for ' + esc(state.district) + ' in this selection.');
    else if (cur() !== 'ALL' && AGG[cur()].fb < FEW) lines.push('Showing ' + esc(cur()) + ' only &middot; few citizens, read with care.');
    if (state.from || state.to) lines.push('Calls for visits from ' + (state.from ? dl(state.from) : 'the first Service Date') + ' to ' + (state.to ? dl(state.to) : 'the last Service Date') + '. The call files have no call date, so the dates are the citizens\' Service Dates.' + (M.dated.undated ? ' ' + fmt(M.dated.undated) + ' calls have no Service Date, so they are left out while dates are chosen.' : ''));
    $('scope-note').innerHTML = lines.join(' ');
    $('scope-note').hidden = !lines.length;
  }
  function nameForPdf() {
    var place = state.district ? state.district : 'all of Punjab', dates = state.from || state.to ? ', calls ' + (state.from ? 'from ' + dl(state.from) + ' ' : '') + (state.to ? 'to ' + dl(state.to) : '') : '';
    $('pdfExport').setAttribute('data-pdf-what', (place + dates).trim());
  }
  function fillDistricts() {
    // Every district in the calls, whatever the dates (a district with no calls between them shows as empty).
    var names = (M.districts || DATA.dists).slice();
    if (state.district && names.indexOf(state.district) < 0) names.push(state.district);
    $('f-district').innerHTML = '<option value="">All Punjab</option>' + names.map(function (d) { return '<option' + (d === state.district ? ' selected' : '') + '>' + esc(d) + '</option>'; }).join('');
  }
  // Tells the records table below to show the same district and dates.
  function filtersChanged() {
    document.dispatchEvent(new CustomEvent('psrp:filters', { detail: { district: state.district, from: state.from, to: state.to } }));
  }
  // "Clear filters" shows as soon as anything is chosen, even a single date or while the figures load.
  function showClear() {
    $('f-clear').hidden = !state.district && !$('f-from').value && !$('f-to').value;
    fitLinks();
  }
  function renderAll() {
    $('f-district').value = state.district;
    showClear();
    scopeNote(); nameForPdf(); render(); drawTable();
  }
  function setDistrict(d) {
    state.district = d;
    if (loaded) renderAll(); else showClear();
    filtersChanged();
  }
  function setRange(a, b) {
    if (a && b && a > b) { var t = a; a = b; b = t; }
    state.from = a; state.to = b;
    load();
    filtersChanged();
  }
  // Typing a date passes through years like 0002, which are not worth acting on.
  function usableDate(value) { return value === '' || value >= '2000-01-01'; }
  $('psrpFilters').addEventListener('submit', function (e) { e.preventDefault(); });
  $('f-district').addEventListener('change', function () { setDistrict(this.value); });
  // The dates apply once both are chosen (or both emptied): one date alone waits for the other.
  function datesPicked() {
    var a = $('f-from').value, b = $('f-to').value;
    showClear();
    if (!usableDate(a) || !usableDate(b)) return;
    var half = !a !== !b;
    $('date-hint').hidden = !half;
    $('date-hint').textContent = half ? 'Choose the ' + (a ? '"To"' : '"From"') + ' date as well: the dates apply once both are chosen.' : '';
    if (half) return;
    if (a > b) { var t = a; a = b; b = t; $('f-from').value = a; $('f-to').value = b; }
    if (a !== state.from || b !== state.to) setRange(a, b);
  }
  $('f-from').addEventListener('change', datesPicked);
  $('f-to').addEventListener('change', datesPicked);
  $('f-clear').addEventListener('click', function () {
    var datesChanged = state.from || state.to;
    if (running) running.abort();
    state.district = ''; state.from = ''; state.to = '';
    $('f-from').value = ''; $('f-to').value = '';
    $('date-hint').hidden = true;
    if (datesChanged || !loaded) load(); else renderAll();
    showClear();
    filtersChanged();
  });

  /* ---------- tooltip ---------- */
  var tip = $('tip');
  $('psrpFindings').addEventListener('mouseleave', function () { tip.hidden = true; });
  $('psrpFindings').addEventListener('mousemove', function (e) {
    var t = e.target.closest('[data-tip]');
    if (!t || !t.getAttribute('data-tip')) { tip.hidden = true; return; }
    tip.textContent = t.getAttribute('data-tip'); tip.hidden = false;
    var x = Math.min(e.clientX + 14, window.innerWidth - tip.offsetWidth - 8), y = e.clientY + 16;
    if (y + tip.offsetHeight > window.innerHeight - 8) y = e.clientY - tip.offsetHeight - 12;
    tip.style.left = Math.max(8, x) + 'px'; tip.style.top = y + 'px';
  });

  /* ---------- section links land below the banner and filter bar ---------- */
  var filterBar = document.querySelector('.filterbar');
  var banner = document.querySelector('.app-topbar');
  var links = filterBar.querySelector('.nav');
  var linkArea = filterBar.querySelector('.fb-meta'), more = $('nav-more'), moreList = $('nav-more-list');
  var navLinks = Array.prototype.slice.call(links.querySelectorAll('a'));
  // The bar keeps one row: the links that do not fit beside the filters go, from the last one back, under
  // "More". Worked out again whenever the room changes (the window, the sidebar, "Clear filters" showing).
  function fitLinks() {
    navLinks.forEach(function (a) { a.hidden = false; });
    moreList.innerHTML = '';
    more.hidden = true;
    more.removeAttribute('open');
    if (getComputedStyle(linkArea).display === 'none' || links.scrollWidth <= links.clientWidth + 1) return;
    more.hidden = false;
    for (var i = navLinks.length - 1; i >= 0; i--) {
      navLinks[i].hidden = true;
      var copy = navLinks[i].cloneNode(true);
      copy.hidden = false;
      moreList.insertBefore(copy, moreList.firstChild);
      if (links.scrollWidth <= links.clientWidth + 1) break;
    }
  }
  moreList.addEventListener('click', function () { more.removeAttribute('open'); });
  document.addEventListener('click', function (e) { if (!more.contains(e.target)) more.removeAttribute('open'); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && more.open) { more.removeAttribute('open'); more.querySelector('summary').focus(); } });
  var fitting = false;
  new ResizeObserver(function () {
    if (fitting) return;
    fitting = true;
    requestAnimationFrame(function () { fitLinks(); fitting = false; });
  }).observe(linkArea);
  if (document.fonts) document.fonts.ready.then(fitLinks);
  // The links stay beside the filters while their text and gaps fit (see the filter bar styles).
  function measureLinks() {
    if (!links.offsetWidth) return;
    var list = links.querySelectorAll('a'), total = (parseFloat(getComputedStyle(links).columnGap) || 0) * (list.length - 1);
    list.forEach(function (a) { var r = document.createRange(); r.selectNodeContents(a); total += r.getBoundingClientRect().width; });
    $('psrpFilters').style.setProperty('--nav-text', Math.ceil(total) + 2 + 'px');
  }
  function setScrollOffset() {
    measureLinks();
    var sticky = getComputedStyle(filterBar).position === 'sticky';
    document.documentElement.style.scrollPaddingTop = ((banner ? banner.offsetHeight : 0) + (sticky ? filterBar.offsetHeight : 0) + 12) + 'px';
  }
  setScrollOffset();
  var offsetWatcher = new ResizeObserver(setScrollOffset);
  offsetWatcher.observe(filterBar);
  if (banner) offsetWatcher.observe(banner);
  window.addEventListener('resize', setScrollOffset);

  /* ---------- the figures ---------- */
  function start(data) {
    DATA = data; M = data.meta; AGG = data.agg; G = M.groups; AT = M.atoms; MO = M.months; FEW = M.few || 200;
    var first = M.dated.first, last = M.dated.last;
    ['f-from', 'f-to'].forEach(function (id) { $(id).disabled = !first; if (first) { $(id).min = first; $(id).max = last; } });
    fillDistricts();
    var wasLoaded = loaded;
    loaded = true;
    $('load-note').classList.remove('loading');
    var none = !AGG.ALL.calls && !state.from && !state.to;
    $('load-note').hidden = !none;
    $('load-note').textContent = none ? 'No figures yet: upload a call file below.' : '';
    page.removeAttribute('aria-busy');
    renderAll();

    // The figures have just pushed everything down, so go back to any section linked to.
    if (!wasLoaded) {
      var target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
      if (target) { setScrollOffset(); target.scrollIntoView({ behavior: 'instant' }); }
    }
  }
  function load() {
    if (running) running.abort();
    var request = running = new AbortController();
    var q = new URLSearchParams();
    if (state.from) q.set('from', state.from);
    if (state.to) q.set('to', state.to);
    // A loader while the figures come.
    page.setAttribute('aria-busy', 'true');
    $('load-note').hidden = false;
    $('load-note').classList.add('loading');
    $('load-note').textContent = loaded ? 'Loading the figures for the chosen dates…' : 'Loading the figures…';
    fetch(page.dataset.url + (q.toString() ? '?' + q.toString() : ''), { signal: request.signal, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (response) {
        if (!response.ok) throw new Error('The figures failed to load: ' + response.status);
        return response.json();
      })
      .then(start)
      .catch(function (error) {
        if (error.name === 'AbortError') return;
        console.error(error);
        page.removeAttribute('aria-busy');
        $('load-note').classList.remove('loading');
        $('load-note').hidden = false;
        $('load-note').innerHTML = 'The figures could not be loaded. <button type="button" class="link" id="f-retry">Try again</button>';
        $('f-retry').addEventListener('click', function () { load(); });
      });
  }

  load();
})();
</script>
