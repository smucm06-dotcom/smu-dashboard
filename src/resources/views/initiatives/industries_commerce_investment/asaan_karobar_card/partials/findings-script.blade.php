<script>
/* CM Punjab Asaan Karobar Card: draws the "Asaan Karobar Card Call Center Feedback" design from the server's
   figures (AsaanKarobarCardDashboard). The server sends all of Punjab and every district for the chosen call
   dates, so the district filter is instant and a new date range is fetched. The filters, loader, section links
   and the District-wise PDF work as on the Tertiary Hospitals page. */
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
  // The design's short names for the issue groups, used as the business table's column headings.
  var SHORTI = { demand: 'Lower amount approved', second: '2nd installment not received', less: 'Less / half amount', activ: 'Card activation / PIN', txn: 'Transaction / POS',
    nomoney: 'No amount in card', nocard: 'Card not received / lost', bank: 'Bank / helpline', dontwant: "Doesn't want card", repay: 'Installment too high', other: 'Business loss & other' };
  var NO_DISTRICT = 'District not known';

  var DATA = null, M = null, AGG = null, G = [], AT = [], FEW = 100;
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
    return { dep: 0, students: 0, calls: 0, fb: 0, iss: 0, anyiss: 0, multi_conn: 0, out: zeros(M.status.length), cat: zeros(G.length), atom: zeros(AT.length),
      ncalls: [0, 0, 0, 0, 0], bt: M.btypes.map(function () { return [0, 0, zeros(G.length)]; }), loan: [0, 0, 0], benef: [0, 0], chg: [0, 0, 0, 0, 0] };
  }
  function group() { return AGG[cur()] || empty(); }

  /* ---------- the banner's cards ---------- */
  function setText(id, html) { var el = $(id); if (el) el.innerHTML = html; }
  function renderCards(g) {
    var all = cur() === 'ALL';
    setText('c-dep', fmt(g.dep));
    setText('c-dep-sub', all ? 'Unique CNICs. Approved loans total Rs ' + (M.dep_amt_total / 1e9).toFixed(1) + ' billion' : 'Beneficiaries from this district in the list');
    setText('c-stu', fmt(g.students));
    setText('c-stu-sub', pct(g.students, g.dep, 0) + ' of the list. Each beneficiary counted once');
    setText('c-stu-x', '<b>' + fmt(g.calls) + '</b> calls made in all, <b>' + (g.students ? (g.calls / g.students).toFixed(1) : '&ndash;') + '</b> per beneficiary &middot; <b>' + fmt(Math.max(g.dep - g.students, 0)) + '</b> in the list not called yet');
    setText('c-fb', fmt(g.fb));
    setText('c-fb-sub', pct(g.fb, g.students, 0) + ' of those called. The rest did not pick up, had the phone off, or the number was wrong');
    setText('c-fb-x', '<b>' + fmt(g.multi_conn) + '</b> reached two or more times; their latest call is counted');
    var r = rate(g);
    setText('c-sat', r === null ? '&ndash;' : r.toFixed(1) + '%');
  }

  /* ---------- page ---------- */
  function render() {
    var g = group();
    renderCards(g);

    /* satisfaction */
    var ok = g.fb - g.iss;
    $('s-bar').innerHTML = g.fb ? '<i class="g" style="flex:' + ok + '"></i><i class="c" style="flex:' + g.iss + '"></i>' : '';
    $('s-bar').setAttribute('aria-label', fmt(ok) + ' beneficiaries with no issue and ' + fmt(g.iss) + ' with an issue');
    $('s-ok').innerHTML = fmt(ok) + ' (' + pct(ok, g.fb) + ')';
    $('s-iss').innerHTML = fmt(g.iss) + ' (' + pct(g.iss, g.fb) + ')';
    $('s-note').innerHTML = 'Beneficiaries reached more than once are counted from their latest call that got through, so a problem solved by a later call is not counted. Counting a problem from <i>any</i> call instead, ' + fmt(g.anyiss) + ' beneficiaries reported one, a satisfaction rate of ' + pct(g.fb - g.anyiss, g.fb) + '.';

    /* call outcomes */
    var om = Math.max.apply(null, g.out.concat([1]));
    var outs = M.status.map(function (s, i) { return i; }).filter(function (i) { return g.out[i] > 0; }).sort(function (a, b) { return g.out[b] - g.out[a]; });
    $('out-rows').innerHTML = outs.length ? outs.map(function (i) {
      return br(esc(M.status[i]), g.out[i], om, g.calls, M.status[i] + ': ' + fmt(g.out[i]) + ' calls', 'a', true);
    }).join('') : '<p class="empty">No calls in this selection.</p>';

    /* impact */
    var c = g.chg;
    $('imp-1').innerHTML = '<span class="imp-tag">Problems gone by the latest call</span><div class="imp-num">' + fmt(c[1]) + '</div>' +
      '<div class="imp-txt"><b>beneficiaries reported a problem on an earlier call that was gone by their latest call</b><small>' + pct(c[1], c[0], 0) + ' of the ' + fmt(c[0]) + ' beneficiaries who reported a problem and were reached again. ' + fmt(c[2]) + ' others reported a new problem on a later call.</small></div>';
    $('imp-2').innerHTML = '<span class="imp-tag">Loan reached after the call</span><div class="imp-num">' + fmt(c[4]) + '</div>' +
      '<div class="imp-txt"><b>beneficiaries said the loan had not reached them, and on a later call said it had</b><small>' + pct(c[4], c[3], 0) + ' of the ' + fmt(c[3]) + ' beneficiaries who said "not received" and were asked again.</small></div>';

    /* issues: groups */
    var ord = G.map(function (x, i) { return i; }).sort(function (a, b) { return g.cat[b] - g.cat[a]; });
    var mx = Math.max.apply(null, g.cat.concat([1]));
    $('iss-rows').innerHTML = ord.map(function (i) {
      var x = G[i];
      return br(esc(x[1]) + (x[2] ? '<small>' + esc(x[2]) + '</small>' : ''), g.cat[i], mx, g.fb, x[1] + ': ' + fmt(g.cat[i]) + ' of ' + fmt(g.fb) + ' beneficiaries reached');
    }).join('');

    /* issues: every remark */
    var am = Math.max.apply(null, g.atom.concat([1])), h = '';
    ord.forEach(function (gi) {
      var ids = AT.map(function (a, i) { return i; }).filter(function (i) { return AT[i][1] === gi && g.atom[i] > 0; }).sort(function (a, b) { return g.atom[b] - g.atom[a]; });
      if (!ids.length) return;
      h += '<div class="grp-h">' + esc(G[gi][1]) + '</div>' + ids.map(function (i) { return br(esc(AT[i][0]), g.atom[i], am, g.fb, AT[i][0] + ': ' + fmt(g.atom[i]) + ' beneficiaries', '', true); }).join('');
    });
    $('rmk-rows').innerHTML = h || '<p class="empty">No issue reported.</p>';

    /* business: size, satisfaction, then the share of each type that raised each of the top issues */
    var B = M.btypes, NR = B.length - 1;
    var TOPI = g.cat.map(function (v, k) { return k; }).filter(function (k) { return g.cat[k] > 0; }).sort(function (a, b) { return g.cat[b] - g.cat[a]; }).slice(0, 5);
    var bOrd = B.map(function (t, i) { return i; }).sort(function (a, b) { return (a === NR) - (b === NR) || g.bt[b][0] - g.bt[a][0]; });
    var hmax = 0;
    bOrd.forEach(function (i) { var x = g.bt[i]; TOPI.forEach(function (k) { if (x[0]) hmax = Math.max(hmax, x[2][k] / x[0]); }); });
    var bh = '<thead><tr><th>Type of business</th><th class="r">Beneficiaries reached</th><th>Satisfaction rate</th>' +
      TOPI.map(function (k) { return '<th class="r hm-h">' + esc(SHORTI[G[k][0]] || G[k][1]) + '</th>'; }).join('') + '</tr></thead><tbody>';
    bh += bOrd.map(function (i) {
      var x = g.bt[i], ra = x[0] ? (x[0] - x[1]) / x[0] * 100 : null;
      return '<tr><td class="lab"><b>' + esc(i === NR ? 'Type not recorded' : B[i]) + '</b></td>' +
        '<td class="r">' + fmt(x[0]) + '<small>' + pct(x[0], g.fb, 0) + '</small></td>' +
        '<td class="sr"><div class="rate">' + bar(ra || 0, 100) + '<b>' + (ra === null ? '&ndash;' : ra.toFixed(1) + '%') + '</b></div></td>' +
        TOPI.map(function (k) {
          var s = x[0] ? x[2][k] / x[0] : 0;
          return '<td class="r hm" style="background:rgba(208,59,59,' + (hmax ? (s / hmax * 0.32).toFixed(3) : 0) + ')" data-tip="' + esc(B[i] + ': ' + fmt(x[2][k]) + ' of ' + fmt(x[0]) + ' raised "' + G[k][1] + '"') + '">' + (x[0] ? (s * 100).toFixed(1) + '%' : '&ndash;') + '</td>';
        }).join('') + '</tr>';
    }).join('');
    $('bt').innerHTML = bh + '</tbody>';

    /* the survey questions */
    var yn = function (barId, keyId, v, labs) {
      var t = sum(v), cls = ['g', 'c', 'n'];
      $(barId).innerHTML = v.map(function (n, i) { return n ? '<i style="flex:' + n + (i === 0 ? ';background:var(--good)' : i === 2 ? ';background:var(--warn)' : ';background:var(--crit)') + '"></i>' : ''; }).join('');
      $(barId).setAttribute('aria-label', labs.map(function (l, i) { return l + ' ' + fmt(v[i]); }).join(', '));
      $(keyId).innerHTML = v.map(function (n, i) { return '<span><i class="sw ' + cls[i] + '"' + (i === 2 ? ' style="background:var(--warn)"' : '') + '></i>' + labs[i] + ' <b>' + fmt(n) + '</b> (' + pct(n, t) + ')</span>'; }).join('');
    };
    yn('ln-bar', 'ln-key', g.loan, ['Yes', 'No', 'In process']);
    yn('bf-bar', 'bf-key', g.benef, ['Yes', 'No']);

    renderCalls();
  }

  /* ---------- calls ---------- */
  function renderCalls() {
    var g = group(), nc = g.ncalls, nm = Math.max.apply(null, nc.concat([1]));
    $('nc-sub').innerHTML = fmt(g.students) + ' beneficiaries called, by the number of calls each one got. ' + fmt(g.students - nc[0]) + ' (' + pct(g.students - nc[0], g.students, 0) + ') were called more than once.';
    $('nc-rows').innerHTML = ['Called once', 'Called 2 times', 'Called 3 times', 'Called 4 times', 'Called 5 times or more'].map(function (lab, i) {
      return br(lab, nc[i], nm, g.students, '', 'a', true);
    }).join('');
  }

  /* ---------- district table ---------- */
  var COLS = [
    { k: 'd', t: 'District', s: function (d) { return d; } },
    { k: 'dep', t: 'In department list', r: 1, s: function (d) { return AGG[d].dep; } },
    { k: 'st', t: 'Called', r: 1, s: function (d) { return AGG[d].students; } },
    { k: 'calls', t: 'Calls made', r: 1, s: function (d) { return AGG[d].calls; } },
    { k: 'fb', t: 'Reached', r: 1, s: function (d) { return AGG[d].fb; } },
    { k: 'iss', t: 'Reported an issue', r: 1, s: function (d) { return AGG[d].iss; } },
    { k: 'rt', t: 'Satisfaction rate', s: function (d) { var r = rate(AGG[d]); return r === null ? 999 : r; } },
    { k: 'top', t: 'Main issue', s: function (d) { var i = topIdx(AGG[d].cat); return i < 0 ? 'zzz' : G[i][1]; } }
  ];
  // The first districts only, as on the Tertiary Hospitals page; "Show all" lists the rest.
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
        '<td><button type="button" class="dname">' + esc(d) + '</button>' + (few ? '<span class="few-tag">few reached</span>' : '') + '</td>' +
        '<td class="r">' + (g.dep ? fmt(g.dep) : '&ndash;') + '</td>' +
        '<td class="r">' + fmt(g.students) + '<small>' + pct(g.students, g.dep, 0) + '</small></td>' +
        '<td class="r">' + fmt(g.calls) + '</td>' +
        '<td class="r">' + fmt(g.fb) + '<small>' + pct(g.fb, g.students, 0) + '</small></td>' +
        '<td class="r">' + fmt(g.iss) + '</td>' +
        '<td class="sr"><div class="rate"><div class="trk"><i style="width:' + (r === null ? 0 : r).toFixed(1) + '%"></i></div><b>' + (r === null ? '&ndash;' : r.toFixed(1) + '%') + '</b></div></td>' +
        '<td>' + (ti < 0 ? '<span style="color:var(--muted)">None reported</span>' : esc(G[ti][1]) + '<small>' + fmt(g.cat[ti]) + '</small>') + '</td></tr>';
    }).join('') : '<tr><td colspan="9" class="note">No calls in this selection.</td></tr>';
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
    else if (cur() !== 'ALL' && AGG[cur()].fb < FEW) lines.push('Showing ' + esc(cur()) + ' only &middot; few beneficiaries reached, read with care.');
    if (state.from || state.to) lines.push('Calls from ' + (state.from ? dl(state.from) : 'the first call') + ' to ' + (state.to ? dl(state.to) : 'the last call') + '. The department\'s list is not dated, so its count stays the same.' + (M.dated.undated ? ' ' + fmt(M.dated.undated) + ' calls have no Date, so they are left out while dates are chosen.' : ''));
    $('scope-note').innerHTML = lines.join(' ');
    $('scope-note').hidden = !lines.length;
  }
  function nameForPdf() {
    var place = state.district ? state.district : 'all of Punjab', dates = state.from || state.to ? ', calls ' + (state.from ? 'from ' + dl(state.from) + ' ' : '') + (state.to ? 'to ' + dl(state.to) : '') : '';
    $('pdfExport').setAttribute('data-pdf-what', (place + dates).trim());
  }
  function fillDistricts() {
    // Every district in the list or the calls, whatever the dates (a district with no calls between them shows as empty).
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
    DATA = data; M = data.meta; AGG = data.agg; G = M.groups; AT = M.atoms; FEW = M.few || 100;
    var first = M.dated.first, last = M.dated.last;
    ['f-from', 'f-to'].forEach(function (id) { $(id).disabled = !first; if (first) { $(id).min = first; $(id).max = last; } });
    fillDistricts();
    var wasLoaded = loaded;
    loaded = true;
    $('load-note').classList.remove('loading');
    var none = !AGG.ALL.calls && !state.from && !state.to;
    $('load-note').hidden = !none;
    $('load-note').textContent = none ? (AGG.ALL.dep ? 'No figures yet: upload a call file below.' : 'No figures yet: upload the department\'s list and a call file below.') : '';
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
