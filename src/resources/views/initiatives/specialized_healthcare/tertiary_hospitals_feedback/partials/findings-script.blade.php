<script>
/* Tertiary Hospitals Patient Feedback: draws the page from the server's figures (TertiaryHospitalsDashboard),
   in the same way as the Honhaar page. The server sends all of Punjab and every district for the chosen visit
   dates, so the district filter is instant and a new date range is fetched. Every call counts. */
(function () {
  var page = document.getElementById('psrpPage');
  var $ = function (id) { return document.getElementById(id); };
  var fmt = function (n) { return Number(n).toLocaleString('en-US'); };
  var pct = function (a, b, d) { return b ? (a / b * 100).toFixed(d === undefined ? 1 : d) + '%' : '&ndash;'; };
  var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var dl = function (iso) { if (!iso) return ''; var p = iso.split('-'); return Number(p[2]) + ' ' + MN[Number(p[1]) - 1] + ' ' + p[0]; };
  var ml = function (ym) { var p = ym.split('-'); return MN[Number(p[1]) - 1] + ' ' + p[0]; };
  // The share of yes among the calls that answered yes or no ([yes, no, answered]), or null.
  var rate = function (a) { return a[0] + a[1] ? a[0] / (a[0] + a[1]) * 100 : null; };
  var rtext = function (r) { return r === null ? '&ndash;' : r.toFixed(1) + '%'; };

  var DATA = null, M = null, AGG = null, ISS = [], FEW = 30;
  var state = { district: '', from: '', to: '' };
  var loaded = false, running = null;
  // The patients (each phone once) are counted in the background: while M.pending, the page asks again.
  var pollTimer = null, pollSince = 0;
  var WAIT = '<span class="thf-wait" role="status">Counting…</span>';

  (function () {
    var q = new URLSearchParams(location.search);
    state.district = q.get('district') || '';
    state.from = q.get('from') || '';
    state.to = q.get('to') || '';
  })();

  function topIdx(a) { var b = -1, v = 0; a.forEach(function (n, i) { if (n > v) { v = n; b = i; } }); return b; }
  function bar(v, m, cls) { return '<div class="trk' + (cls ? ' ' + cls : '') + '"><i style="width:' + (m ? v / m * 100 : 0).toFixed(2) + '%"></i></div>'; }
  function cur() { return state.district && AGG[state.district] ? state.district : 'ALL'; }
  function sum(a) { return a.reduce(function (x, y) { return x + y; }, 0); }
  function empty() {
    return { calls: 0, fb: 0, people: 0, out: {}, sat: [0, 0, 0], doc: [0, 0, 0], med: M.medicines.map(function () { return 0; }), cat: ISS.map(function () { return 0; }), ncalls: [0, 0, 0, 0, 0], months: {}, hosp: [] };
  }
  // A district chosen that has no calls between the chosen dates shows as empty.
  function group() { return AGG[cur()] || empty(); }

  /* ---------- the banner's cards ---------- */
  function setText(id, html) { var el = $(id); if (el) el.innerHTML = html; }
  function renderCards(g) {
    var con = g.out.connected || 0;
    setText('c-calls', fmt(g.calls));
    setText('c-calls-x', '<b>' + fmt(g.hosp.length) + '</b> hospitals');
    setText('c-people', M.pending ? WAIT : fmt(g.people));
    setText('c-connected', fmt(con));
    setText('c-connected-sub', pct(con, g.calls) + ' of calls made');
    setText('c-sat', rtext(rate(g.sat)));
  }

  /* ---------- page ---------- */
  function render() {
    var g = group();
    renderCards(g);
    renderHospitals(); renderCalls();

    /* call outcomes */
    var res = M.results.filter(function (r) { return (g.out[r[0]] || 0) > 0; }).sort(function (a, b) { return g.out[b[0]] - g.out[a[0]]; });
    var om = Math.max.apply(null, res.map(function (r) { return g.out[r[0]]; }).concat([1]));
    $('out-rows').innerHTML = res.length ? res.map(function (r) {
      var n = g.out[r[0]];
      return '<div class="br sm" data-tip="' + esc(r[1] + ': ' + fmt(n) + ' calls') + '"><div class="lb">' + esc(r[1]) + '</div><div class="trk a"><i style="width:' + (n / om * 100).toFixed(2) + '%"></i></div><div class="vl"><b>' + fmt(n) + '</b><span>' + pct(n, g.calls, 0) + '</span></div></div>';
    }).join('') : '<p class="note">No calls in this selection.</p>';

    /* satisfied */
    var s = g.sat;
    $('s-bar').innerHTML = s[0] + s[1] ? '<i class="g" style="flex:' + s[0] + '"></i><i class="c" style="flex:' + s[1] + '"></i>' : '';
    $('s-bar').setAttribute('aria-label', fmt(s[0]) + ' calls satisfied and ' + fmt(s[1]) + ' not satisfied');
    $('s-ok').innerHTML = fmt(s[0]) + ' <small>' + pct(s[0], s[0] + s[1]) + '</small>';
    $('s-iss').innerHTML = fmt(s[1]) + ' <small>' + pct(s[1], s[0] + s[1]) + '</small>';
    $('s-note').textContent = fmt(s[0] + s[1]) + ' calls answered the question.' + (s[2] > s[0] + s[1] ? ' ' + fmt(s[2] - s[0] - s[1]) + ' other answers are not counted.' : '');

    /* doctor's behaviour */
    var d = g.doc, dt = d[0] + d[1];
    $('dc-bar').innerHTML = dt ? '<i style="flex:' + d[0] + '"></i><i style="flex:' + d[1] + '"></i>' : '';
    $('dc-bar').setAttribute('aria-label', fmt(d[0]) + ' yes, ' + fmt(d[1]) + ' no');
    $('dc-key').innerHTML = '<span><i class="sw g"></i>Yes <b>' + fmt(d[0]) + '</b> (' + pct(d[0], dt) + ')</span><span><i class="sw c"></i>No <b>' + fmt(d[1]) + '</b> (' + pct(d[1], dt) + ')</span>';
    $('dc-note').textContent = fmt(dt) + ' calls answered the question.' + (d[2] > dt ? ' ' + fmt(d[2] - dt) + ' other answers are not counted.' : '');

    /* free medicines */
    var md = g.med, mt = sum(md), mm = Math.max.apply(null, md.concat([1]));
    $('md-sub').textContent = fmt(mt) + ' calls answered the question.';
    $('md-rows').innerHTML = mt ? M.medicines.map(function (lab, i) {
      return '<div class="br sm' + (md[i] ? '' : ' zero') + '"><div class="lb">' + esc(lab) + '</div>' + bar(md[i], mm, 'a') + '<div class="vl"><b>' + fmt(md[i]) + '</b><span>' + pct(md[i], mt, 0) + '</span></div></div>';
    }).join('') : '<p class="note">No call in this selection answered this question.</p>';

    /* issues */
    var cat = g.cat, cm = Math.max.apply(null, cat.concat([1]));
    var ord = ISS.map(function (x, i) { return i; }).sort(function (a, b) { return cat[b] - cat[a]; });
    $('iss-rows').innerHTML = ISS.length ? ord.map(function (i) {
      var n = cat[i];
      return '<div class="br' + (n ? '' : ' zero') + '" data-tip="' + esc(ISS[i] + ': ' + fmt(n) + ' of ' + fmt(g.fb) + ' calls with feedback') + '">' +
        '<div class="lb">' + esc(ISS[i]) + '</div><div class="trk"><i style="width:' + (n / cm * 100).toFixed(2) + '%"></i></div>' +
        '<div class="vl"><b>' + fmt(n) + '</b><span>' + pct(n, g.fb) + '</span></div></div>';
    }).join('') : '<p class="note">No issues reported in the call files.</p>';
  }

  /* ---------- hospitals ---------- */
  var uMode = 'calls', uAll = false, TOPN = 15;
  // A hospital row: [hospital, calls, connected, feedback, [sat yes, no, all], [doctor yes, no, all], [medicines yes, all], issues]
  function renderHospitals() {
    var g = group(), H = M.hospitals;
    var rows = g.hosp.slice(), issues = function (r) { return sum(r[7]); }, sr = function (r) { var x = rate(r[4]); return x === null ? 999 : x; };
    if (uMode === 'calls') rows.sort(function (a, b) { return b[1] - a[1]; });
    if (uMode === 'iss') rows = rows.filter(function (r) { return issues(r) > 0; }).sort(function (a, b) { return issues(b) - issues(a) || b[1] - a[1]; });
    if (uMode === 'low') rows = rows.filter(function (r) { return r[4][0] + r[4][1] >= FEW; }).sort(function (a, b) { return sr(a) - sr(b) || b[1] - a[1]; });
    $('u-note').textContent = { calls: 'Sorted by calls made.', iss: 'Sorted by issues reported.', low: 'Only hospitals where at least ' + FEW + ' calls answered "Satisfied?".' }[uMode];
    var shown = uAll ? rows : rows.slice(0, TOPN);
    var h = '<thead><tr><th class="r">#</th><th>Hospital</th><th class="r">Calls made</th><th class="r">Connected</th><th class="r">Gave feedback</th><th>Satisfaction rate</th><th class="r">Doctor\'s behaviour good</th><th class="r">Free medicines received</th><th>Main issue</th></tr></thead><tbody>';
    h += shown.length ? shown.map(function (r, i) {
      var ra = rate(r[4]), few = r[4][0] + r[4][1] < FEW, ti = topIdx(r[7]);
      return '<tr' + (few ? ' class="few"' : '') + '><td class="r">' + (i + 1) + '</td><td class="nm">' + esc(H[r[0]][0]) + '<small>' + esc(H[r[0]][1]) + '</small></td>' +
        '<td class="r">' + fmt(r[1]) + '</td><td class="r">' + fmt(r[2]) + '<small>' + pct(r[2], r[1], 0) + '</small></td><td class="r">' + fmt(r[3]) + '</td>' +
        '<td class="sr"><div class="rate">' + bar(ra || 0, 100) + '<b>' + rtext(ra) + '</b></div></td>' +
        '<td class="r">' + rtext(rate(r[5])) + '</td><td class="r">' + pct(r[6][0], r[6][1]) + '</td>' +
        '<td>' + (ti < 0 ? '<span style="color:var(--muted)">None reported</span>' : esc(ISS[ti]) + '<small>' + fmt(r[7][ti]) + '</small>') + '</td></tr>';
    }).join('') : '<tr><td colspan="9" class="note">No hospital in this selection.</td></tr>';
    $('ut').innerHTML = h + '</tbody>';
    $('u-more').hidden = rows.length <= TOPN;
    $('u-more').textContent = uAll ? 'Show top ' + TOPN + ' only' : 'Show all ' + fmt(rows.length);
  }
  [].forEach.call(document.querySelectorAll('[data-u]'), function (b) {
    b.addEventListener('click', function () {
      if (!loaded) return;
      uMode = b.getAttribute('data-u'); uAll = false;
      [].forEach.call(document.querySelectorAll('[data-u]'), function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      renderHospitals();
    });
  });
  $('u-more').addEventListener('click', function () { if (!loaded) return; uAll = !uAll; renderHospitals(); });
  // The section's PDF has every hospital in the table, whatever is shown on the screen; the table is put back
  // straight after the copy is made (see psrp_shared/pdf-export).
  var uAllBefore = false;
  $('hospitals').addEventListener('psrp:pdf-start', function () {
    if (!loaded) return;
    uAllBefore = uAll; uAll = true; renderHospitals();
    $('u-more').hidden = true;
  });
  $('hospitals').addEventListener('psrp:pdf-end', function () {
    if (!loaded) return;
    uAll = uAllBefore; renderHospitals();
  });

  /* ---------- repeat calls and visit months ---------- */
  function renderCalls() {
    var g = group(), nc = g.ncalls, nm = Math.max.apply(null, nc.concat([1]));
    if (M.pending) {
      var long = pollSince && Date.now() - pollSince > 300000;
      $('nc-sub').innerHTML = '';
      $('nc-rows').innerHTML = '<p class="note loading">' + (long ? 'Still counting the patients. This is taking longer than usual: the figures fill in by themselves when ready.' : 'Counting each patient once for this selection. The figures fill in by themselves in a moment.') + '</p>';
    } else {
    $('nc-sub').innerHTML = fmt(g.people) + ' patients (phone numbers), by the number of calls each one got.';
    $('nc-rows').innerHTML = ['Called once', 'Called 2 times', 'Called 3 times', 'Called 4 times', 'Called 5 times or more'].map(function (lab, i) {
      return '<div class="br sm' + (nc[i] ? '' : ' zero') + '"><div class="lb">' + lab + '</div>' + bar(nc[i], nm, 'a') + '<div class="vl"><b>' + fmt(nc[i]) + '</b><span>' + pct(nc[i], g.people, 0) + '</span></div></div>';
    }).join('');
    }
    var mo = Object.keys(g.months).sort(), mv = mo.map(function (k) { return g.months[k]; }), mx = Math.max.apply(null, mv.concat([1])), dated = sum(mv);
    $('mo-sub').innerHTML = fmt(dated) + ' calls whose DATE gives the day of the visit.';
    $('mo-rows').innerHTML = mo.length ? mo.map(function (k, i) {
      return '<div class="br sm"><div class="lb">' + ml(k) + '</div>' + bar(mv[i], mx, 'a') + '<div class="vl"><b>' + fmt(mv[i]) + '</b><span>' + pct(mv[i], dated, 0) + '</span></div></div>';
    }).join('') : '<p class="note">No visit dates in this selection.</p>';
  }

  /* ---------- district table ---------- */
  var COLS = [
    { k: 'd', t: 'District', s: function (d) { return d; } },
    { k: 'hs', t: 'Hospitals', r: 1, s: function (d) { return AGG[d].hosp.length; } },
    { k: 'calls', t: 'Calls made', r: 1, s: function (d) { return AGG[d].calls; } },
    { k: 'con', t: 'Connected', r: 1, s: function (d) { return AGG[d].out.connected || 0; } },
    { k: 'fb', t: 'Gave feedback', r: 1, s: function (d) { return AGG[d].fb; } },
    { k: 'rt', t: 'Satisfaction rate', s: function (d) { var r = rate(AGG[d].sat); return r === null ? 999 : r; } },
    { k: 'top', t: 'Main issue', s: function (d) { var i = topIdx(AGG[d].cat); return i < 0 ? 'zzz' : ISS[i]; } }
  ];
  var sortK = 'rt', sortDir = 1, dAll = false;
  function fewIn(d) { var s = AGG[d].sat; return s[0] + s[1] < FEW; }
  function drawTable() {
    var rows = DATA.dists.slice().sort(function (a, b) {
      var c = COLS.filter(function (x) { return x.k === sortK; })[0];
      var va = c.s(a), vb = c.s(b);
      if (fewIn(a) !== fewIn(b) && sortK === 'rt') return fewIn(a) ? 1 : -1;
      return (va > vb ? 1 : va < vb ? -1 : 0) * sortDir || (a > b ? 1 : -1);
    });
    // The first districts only (as the hospitals), with the chosen district always kept in view.
    var total = rows.length;
    if (!dAll && total > TOPN) {
      var picked = cur() !== 'ALL' && rows.indexOf(cur()) >= TOPN ? cur() : null;
      rows = rows.slice(0, TOPN);
      if (picked) rows.push(picked);
    }
    $('d-more').parentNode.hidden = total <= TOPN;
    $('d-more').textContent = dAll ? 'Show top ' + TOPN + ' only' : 'Show all ' + fmt(total);
    var h = '<thead><tr>' + COLS.map(function (c) {
      return '<th' + (c.r ? ' class="r"' : '') + '><button type="button" data-k="' + c.k + '"' + (c.k === sortK ? ' aria-sort="' + (sortDir > 0 ? 'ascending' : 'descending') + '"' : '') + '>' + c.t + '</button></th>';
    }).join('') + '</tr></thead><tbody>';
    h += rows.length ? rows.map(function (d) {
      var g = AGG[d], r = rate(g.sat), few = fewIn(d), ti = topIdx(g.cat), con = g.out.connected || 0;
      return '<tr data-d="' + esc(d) + '"' + (few ? ' class="few"' : '') + '>' +
        '<td><button type="button" class="dname">' + esc(d) + '</button>' + (few ? '<span class="few-tag">few answers</span>' : '') + '</td>' +
        '<td class="r">' + fmt(g.hosp.length) + '</td>' +
        '<td class="r">' + fmt(g.calls) + '</td>' +
        '<td class="r">' + fmt(con) + '<small>' + pct(con, g.calls, 0) + '</small></td>' +
        '<td class="r">' + fmt(g.fb) + '</td>' +
        '<td class="sr"><div class="rate"><div class="trk"><i style="width:' + (r === null ? 0 : r).toFixed(1) + '%"></i></div><b>' + rtext(r) + '</b></div></td>' +
        '<td>' + (ti < 0 ? '<span style="color:var(--muted)">None reported</span>' : esc(ISS[ti]) + '<small>' + fmt(g.cat[ti]) + '</small>') + '</td></tr>';
    }).join('') : '<tr><td colspan="7" class="note">No calls in this selection.</td></tr>';
    $('dt').innerHTML = h + '</tbody>';
    markRow();
  }
  $('dt').addEventListener('click', function (e) {
    if (!loaded) return;
    var b = e.target.closest('th button');
    if (b) { var k = b.getAttribute('data-k'); if (k === sortK) sortDir = -sortDir; else { sortK = k; sortDir = (k === 'd' || k === 'rt' || k === 'top') ? 1 : -1; } drawTable(); return; }
    var tr = e.target.closest('tbody tr[data-d]');
    if (tr) { var d = tr.getAttribute('data-d'); setDistrict(cur() === d ? '' : d); $('satisfaction').scrollIntoView(); }
  });
  $('d-more').addEventListener('click', function () { if (!loaded) return; dAll = !dAll; drawTable(); });
  // Likewise the District-wise PDF has every district in the table.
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
    else if (cur() !== 'ALL' && fewIn(cur())) lines.push('Few calls in ' + esc(cur()) + ' answered "Satisfied?", so read its figures with care.');
    if ((state.from || state.to) && M.dated.undated) lines.push('Patients who visited from ' + (state.from ? dl(state.from) : 'the first visit') + ' to ' + (state.to ? dl(state.to) : 'the last visit') + '. ' + fmt(M.dated.undated) + ' calls have a DATE that is not a day, so they are left out while dates are chosen.');
    else if (state.from || state.to) lines.push('Patients who visited from ' + (state.from ? dl(state.from) : 'the first visit') + ' to ' + (state.to ? dl(state.to) : 'the last visit') + '.');
    $('scope-note').innerHTML = lines.join(' ');
    $('scope-note').hidden = !lines.length;
  }
  function nameForPdf() {
    var place = state.district ? state.district : 'all of Punjab', dates = state.from || state.to ? ', visits ' + (state.from ? 'from ' + dl(state.from) + ' ' : '') + (state.to ? 'to ' + dl(state.to) : '') : '';
    $('pdfExport').setAttribute('data-pdf-what', (place + dates).trim());
  }
  function fillDistricts() {
    // Every district with a hospital, whatever the dates (a district with no calls between them shows as empty).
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
    DATA = data; M = data.meta; AGG = data.agg; ISS = M.issues; FEW = M.few || 30;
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

    // The patients are still being counted: ask again quietly, every second for the first 20 seconds (most counts
    // finish by then), then every 3 seconds so a long count does not keep asking.
    clearTimeout(pollTimer);
    if (M.pending) {
      pollSince = pollSince || Date.now();
      pollTimer = setTimeout(function () { load(true); }, Date.now() - pollSince < 20000 ? 1000 : 3000);
    } else {
      pollSince = 0;
    }

    // The figures have just pushed everything down, so go back to any section linked to.
    if (!wasLoaded) {
      var target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
      if (target) { setScrollOffset(); target.scrollIntoView({ behavior: 'instant' }); }
    }
  }
  // quiet: asking again for the patients, with the figures already on the page and no loader over them.
  function load(quiet) {
    if (running) running.abort();
    clearTimeout(pollTimer);
    if (quiet !== true) pollSince = 0;
    var request = running = new AbortController();
    var q = new URLSearchParams();
    if (state.from) q.set('from', state.from);
    if (state.to) q.set('to', state.to);
    // A loader while the figures come.
    if (quiet !== true) {
      page.setAttribute('aria-busy', 'true');
      $('load-note').hidden = false;
      $('load-note').classList.add('loading');
      $('load-note').textContent = loaded ? 'Loading the figures for the chosen dates…' : 'Loading the figures…';
    }
    fetch(page.dataset.url + (q.toString() ? '?' + q.toString() : ''), { signal: request.signal, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (response) {
        if (!response.ok) throw new Error('The figures failed to load: ' + response.status);
        return response.json();
      })
      .then(start)
      .catch(function (error) {
        if (error.name === 'AbortError') return;
        console.error(error);
        // A quiet ask that failed is simply tried again.
        if (quiet === true) { pollTimer = setTimeout(function () { load(true); }, 5000); return; }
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
