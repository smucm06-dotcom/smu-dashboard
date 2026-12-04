<script>
/* Apni Chhat Apna Ghar: draws the "Apni Chhat Apna Ghar Call Center Feedback" design from the server's figures
   (ApniChhatApnaGharDashboard). The server sends all of Punjab and every district for the chosen dates, so the
   district filter is instant and a new date range is fetched. The banner's four cards follow both filters. The
   filters, loader, section links and the District-wise PDF work as on the other call center pages. */
(function () {
  var page = document.getElementById('psrpPage');
  var $ = function (id) { return document.getElementById(id); };
  var fmt = function (n) { return Number(n).toLocaleString('en-US'); };
  var pct = function (a, b, d) { return b ? (a / b * 100).toFixed(d === undefined ? 1 : d) + '%' : '&ndash;'; };
  var rate = function (s) { return s.fb ? (s.fb - s.iss) / s.fb * 100 : null; };
  var f1 = function (v) { return v === null ? '&ndash;' : v.toFixed(1) + '%'; };
  var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var sum = function (a) { return a.reduce(function (x, y) { return x + y; }, 0); };
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var dl = function (iso) { if (!iso) return ''; var p = iso.split('-'); return Number(p[2]) + ' ' + MN[Number(p[1]) - 1] + ' ' + p[0]; };
  var mlab = function (d) { return d ? MN[+d.slice(5, 7) - 1] + ' ' + d.slice(0, 4) : ''; };
  // A round's months, as the design writes them ("Jan to Sep 2026"); empty when the round has no calls.
  var span = function (s) {
    if (!s.first) return 'no calls in this selection';
    return mlab(s.first) === mlab(s.last) ? mlab(s.first) : mlab(s.first).replace(' ' + s.first.slice(0, 4), s.first.slice(0, 4) === s.last.slice(0, 4) ? '' : ' ' + s.first.slice(0, 4)) + ' to ' + mlab(s.last);
  };
  var SN = ['1st', '2nd', '3rd'];
  var WHEN = ['The first time beneficiaries were called', 'When they were called the second time', 'When they were called the third time'];
  var COL = { g: 'var(--good)', c: 'var(--crit)', w: 'var(--warn)', n: 'var(--line-strong)' };
  var NO_DISTRICT = 'District not known';

  var DATA = null, M = null, AGG = null, G = [], AT = [], S = [], QL = [], FEW = 200, set = 2;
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
  // A district chosen that the figures do not have shows as empty.
  function empty() {
    return { dep: 0, called_dep: 0, people: 0, rep: 0, nc: zeros(5), nsets: zeros(3), setp: zeros(3), setrep: zeros(3),
      had: 0, gone: 0, gone_same: 0, gone_next: 0, still: 0, newp: 0, hn: 0, hdone: 0, i2had: 0, i2got: 0,
      sets: S.map(function () { return { calls: 0, con: 0, fb: 0, out: 0, notdep: 0, iss: 0, cat: zeros(G.length), atom: zeros(AT.length), q: M.q.map(function (q) { return zeros(q[2].length); }) }; }) };
  }
  function group() { return AGG[cur()] || empty(); }

  /* ---------- the banner's cards, in step with the filters ---------- */
  function setText(id, html) { var el = $(id); if (el) el.innerHTML = html; }
  function renderCards(g) {
    var calls = sum(g.sets.map(function (s) { return s.calls; }));
    setText('c-dep', fmt(g.dep));
    setText('c-ppl', fmt(g.people));
    setText('c-ppl-sub', 'Unique beneficiaries (one CNIC each). ' + pct(g.called_dep, g.dep, 0) + ' of the department list');
    setText('c-calls', fmt(calls));
    setText('c-calls-sub', (M.first ? mlab(M.first) + ' to ' + mlab(M.last) + ', in' : 'In') + ' three rounds of questions');
    setText('c-rep', fmt(calls - g.people));
    setText('c-rep-sub', 'Calls to someone already called before. ' + fmt(g.rep) + ' beneficiaries (' + pct(g.rep, g.people, 0) + ') were called more than once');
  }

  /* ---------- page ---------- */
  function render() {
    var g = group();
    renderCards(g);

    /* impact */
    var found = sum(g.sets.map(function (s) { return s.iss; })), fbc = sum(g.sets.map(function (s) { return s.fb; }));
    var allcat = G.map(function (x, i) { return sum(g.sets.map(function (s) { return s.cat[i]; })); });
    $('imp-1').innerHTML = '<span class="imp-tag">Sent to the department</span><div class="imp-num">' + fmt(found) + '</div>' +
      '<div class="imp-txt"><b>calls found a problem, and it was sent to the department for action</b><small>' + pct(found, fbc) + ' of the ' + fmt(fbc) + ' feedback calls. Main one: ' + (topIdx(allcat) < 0 ? '&ndash;' : esc(G[topIdx(allcat)][1]).toLowerCase()) + '.</small></div>';
    $('imp-2').innerHTML = '<span class="imp-tag">Problem gone on a later call</span><div class="imp-num">' + fmt(g.gone) + '</div>' +
      '<div class="imp-txt"><b>beneficiaries had a problem on an earlier call that was gone by their latest call</b><small>' + pct(g.gone, g.had, 0) + ' of the ' + fmt(g.had) + ' with a problem who were called again: ' + fmt(g.gone_same) + ' in the same round, ' + fmt(g.gone_next) + ' in a later round. ' + fmt(g.newp) + ' others reported a new problem later.</small></div>';
    $('imp-3').innerHTML = '<span class="imp-tag">2nd installment</span><div class="imp-num">' + fmt(g.i2got) + '</div>' +
      '<div class="imp-txt"><b>beneficiaries waiting for the 2nd installment or the MFI visit no longer were on a later call</b><small>' + pct(g.i2got, g.i2had, 0) + ' of the ' + fmt(g.i2had) + ' who said so on an earlier call and were called again.</small></div>';
    $('imp-4').innerHTML = '<span class="imp-tag">Houses completed</span><div class="imp-num">' + fmt(g.hdone) + '</div>' +
      '<div class="imp-txt"><b>houses that were still being built on an earlier call were complete by the latest call</b><small>' + pct(g.hdone, g.hn, 0) + ' of the ' + fmt(g.hn) + ' beneficiaries whose house was not complete and who were called again.</small></div>';

    /* the key finding */
    var r = g.sets.map(rate);
    var s3 = g.sets[2], newq = s3.cat[4] + s3.cat[6];
    $('kf').innerHTML = '<b class="t">Key finding</b>' + (r[0] !== null && r[2] !== null && r[2] < r[0] ?
      'Satisfaction fell from round to round: ' + f1(r[0]) + ' in the 1st, ' + f1(r[1]) + ' in the 2nd and ' + f1(r[2]) + ' in the 3rd. The main reason is the 2nd installment not arriving after the lintel was built. Part of the fall is because the 3rd round asked more questions: staff cooperation and delays alone account for ' + fmt(newq) + ' issue mentions there that the earlier rounds did not ask about.'
      : 'Satisfaction: 1st round ' + f1(r[0]) + ', 2nd round ' + f1(r[1]) + ', 3rd round ' + f1(r[2]) + '.');

    renderSet();
    renderCalls();
  }

  /* ---------- the three rounds ---------- */
  $('tabs').addEventListener('click', function (e) { var b = e.target.closest('.tab'); if (b && loaded) { set = +b.getAttribute('data-s'); renderSet(); } });
  function renderSet() {
    var g = group();
    $('tabs').innerHTML = S.map(function (x, i) {
      var s = g.sets[i], ql = QL[i];
      return '<button type="button" class="tab" role="tab" data-s="' + i + '" aria-selected="' + (i === set) + '"><span class="tn">' + SN[i] + ' round of calls</span><span class="tm">' + span(x) + ' &middot; ' + fmt(s.calls) + ' calls</span>' +
        '<span class="tq">' + WHEN[i] + ', the call center asked ' + ql.length + ' questions:</span><ol class="ql">' +
        ql.map(function (q) { return '<li>' + esc(q[0]) + (q[1] && i ? ' <em class="new">New</em>' : '') + '</li>'; }).join('') + '</ol>' +
        '<span class="ts">' + f1(rate(s)) + '<small>satisfied in this round</small></span><span class="tv">' + (i === set ? 'Answers shown below' : 'Click to see the answers') + '</span></button>';
    }).join('');
    $('ans-h').innerHTML = 'Answers from the ' + SN[set] + ' round of calls (' + span(S[set]) + ')';
    var s = g.sets[set], ok = s.fb - s.iss, ppl = g.setp[set], left = s.calls - s.fb;
    $('set-head').innerHTML = '<div class="stats">' +
      '<div><span>Calls in this round</span><b>' + fmt(s.calls) + '</b><small>' + span(S[set]) + '</small></div>' +
      '<div><span>Beneficiaries called</span><b>' + fmt(ppl) + '</b><small>' + fmt(g.setrep[set]) + ' of them called more than once in this round</small></div>' +
      '<div><span>Calls that gave feedback</span><b>' + fmt(s.fb) + '</b><small>' + (left ? fmt(left) + ' not counted: ' + [
        s.calls - s.con ? fmt(s.calls - s.con) + ' did not connect' : '',
        s.out ? fmt(s.out) + ' did not apply, cancelled or did not want the loan' : '',
        s.notdep ? fmt(s.notdep) + ' not in the department list' : ''
      ].filter(Boolean).join(', ') : (s.calls ? 'all calls' : 'no calls')) + '</small></div>' +
      '<div><span>Satisfaction</span><b>' + f1(rate(s)) + '</b><small>' + fmt(ok) + ' calls with no issue, ' + fmt(s.iss) + ' with an issue</small></div></div>' +
      '<div class="sbar" role="img" aria-label="' + fmt(ok) + ' calls with no issue and ' + fmt(s.iss) + ' with an issue">' + (s.fb ? '<i class="g" style="flex:' + ok + '"></i><i class="c" style="flex:' + s.iss + '"></i>' : '') + '</div>';

    $('ans-cards').innerHTML = M.q.map(function (q, qi) { return [q, qi]; }).filter(function (x) { return x[0][0] === set; }).map(function (x) {
      var q = x[0], v = s.q[x[1]], t = sum(v), ck = q[3];
      var cols = ck === 'stage' ? q[2].map(function () { return 'var(--good)'; }) : ck.split('').map(function (c) { return COL[c]; });
      var op = ck === 'stage' ? [1, .78, .58, .4, .25] : null;
      var note = /satisfied/.test(q[1]) ? 'Shown for reference; the satisfaction rate is worked out from the issues, not from this answer.' :
        q[1].indexOf('2nd installment') >= 0 ? 'The 2nd installment is paid after the lintel. Those still at foundation or walls, or who have not started, are "not yet due" and not counted as an issue. "Approved, not yet received" is not counted as an issue either.' :
        q[1].indexOf('delay') >= 0 ? 'Bribe and money-cut cases are counted under "Bribe or money deducted" in the issues below, from what the beneficiary told the caller; the rest under "Delay or difficulty".' : '';
      return '<div class="card pad"><h3>' + esc(q[1]) + '</h3><div class="yn" role="img" aria-label="' + esc(q[2].map(function (l, i) { return l + ' ' + v[i]; }).join(', ')) + '">' +
        v.map(function (n, i) { return n ? '<i style="flex:' + n + ';background:' + cols[i] + (op ? ';opacity:' + op[i] : '') + '"></i>' : ''; }).join('') + '</div><div class="ynk">' +
        v.map(function (n, i) { return '<span><i class="sw" style="background:' + cols[i] + (op ? ';opacity:' + op[i] : '') + '"></i>' + esc(q[2][i]) + ' <b>' + fmt(n) + '</b> (' + pct(n, t) + ')</span>'; }).join('') + '</div>' +
        (note ? '<p class="note">' + note + '</p>' : '') + '</div>';
    }).join('');

    var ord = G.map(function (x, i) { return i; }).filter(function (i) { return s.cat[i] > 0; }).sort(function (a, b) { return s.cat[b] - s.cat[a]; });
    var mx = Math.max.apply(null, s.cat.concat([1]));
    $('iss-rows').innerHTML = ord.map(function (i) {
      var x = G[i], ids = AT.map(function (a, k) { return k; }).filter(function (k) { return AT[k][1] === i && s.atom[k] > 0; }).sort(function (a, b) { return s.atom[b] - s.atom[a]; });
      var subs = ids.length > 1 ? '<div class="sub-rows">' + ids.map(function (k) { return br(esc(AT[k][0]), s.atom[k], mx, s.fb, AT[k][0] + ': ' + fmt(s.atom[k]) + ' calls', 'a', true); }).join('') + '</div>' : '';
      var lab = ids.length === 1 ? AT[ids[0]][0] : x[1];
      return '<div class="grp">' + br('<b>' + esc(x[1]) + '</b>' + (ids.length === 1 && lab !== x[1] ? '<small>' + esc(lab) + '</small>' : x[2] ? '<small>' + esc(x[2]) + '</small>' : ''), s.cat[i], mx, s.fb, x[1] + ': ' + fmt(s.cat[i]) + ' of ' + fmt(s.fb) + ' feedback calls') + subs + '</div>';
    }).join('') || '<p class="empty">No issue reported.</p>';
  }

  /* ---------- repeat calls ---------- */
  function renderCalls() {
    var g = group(), nm = Math.max.apply(null, g.nc.concat([1])), sm = Math.max.apply(null, g.nsets.concat([1]));
    $('nc-rows').innerHTML = ['Called once', 'Called 2 times', 'Called 3 times', 'Called 4 times', 'Called 5 times or more'].map(function (lab, i) { return br(lab, g.nc[i], nm, g.people, '', 'a', true); }).join('');
    $('ns-rows').innerHTML = ['In one round only', 'In two rounds', 'In all three rounds'].map(function (lab, i) { return br(lab, g.nsets[i], sm, g.people, '', 'a', true); }).join('');
    var most = topIdx(g.setrep);
    $('ns-note').innerHTML = 'Shares are of the ' + fmt(g.people) + ' beneficiaries called. Within a round, people were called again to follow up on their installment and house' +
      (most < 0 ? '.' : '; the ' + SN[most] + ' round has the most repeats (' + fmt(g.setrep[most]) + ' of ' + fmt(g.setp[most]) + ' called more than once).');
  }

  /* ---------- district table ---------- */
  var COLS = [
    { k: 'd', t: 'District', s: function (d) { return d; } },
    { k: 'dep', t: 'Department list', r: 1, s: function (d) { return AGG[d].dep; } },
    { k: 'ppl', t: 'Beneficiaries called', r: 1, s: function (d) { return AGG[d].dep ? AGG[d].called_dep / AGG[d].dep : 0; } },
    { k: 'calls', t: 'Calls made', r: 1, s: function (d) { return sum(AGG[d].sets.map(function (x) { return x.calls; })); } },
    { k: 'r0', t: '1st round satisfaction', s: function (d) { var r = rate(AGG[d].sets[0]); return r === null ? 999 : r; } },
    { k: 'r1', t: '2nd round satisfaction', s: function (d) { var r = rate(AGG[d].sets[1]); return r === null ? 999 : r; } },
    { k: 'r2', t: '3rd round satisfaction', s: function (d) { var r = rate(AGG[d].sets[2]); return r === null ? 999 : r; } },
    { k: 'top', t: 'Main issue (3rd round)', s: function (d) { var i = topIdx(AGG[d].sets[2].cat); return i < 0 ? 'zzz' : G[i][1]; } }
  ];
  var sortK = 'r2', sortDir = 1;
  function rcell(s) {
    var r = rate(s), few = s.fb < FEW;
    return '<td class="sr s3"' + (s.fb ? ' data-tip="' + fmt(s.fb - s.iss) + ' of ' + fmt(s.fb) + ' feedback calls had no issue' + (few ? ' (few calls, read with care)' : '') + '"' : '') + '><div class="rate"><div class="trk"><i style="width:' + (r === null ? 0 : r).toFixed(1) + '%' + (few ? ';background:var(--line-strong)' : '') + '"></i></div><b>' + (r === null ? '&ndash;' : r.toFixed(1) + '%') + '</b></div></td>';
  }
  function drawTable() {
    var c = COLS.filter(function (x) { return x.k === sortK; })[0];
    var rows = DATA.dists.slice().sort(function (a, b) {
      if (a === NO_DISTRICT) return 1; if (b === NO_DISTRICT) return -1;
      var va = c.s(a), vb = c.s(b);
      return (va > vb ? 1 : va < vb ? -1 : 0) * sortDir || (a > b ? 1 : -1);
    });
    var h = '<thead><tr><th class="r"><button type="button" tabindex="-1">#</button></th>' + COLS.map(function (c) {
      return '<th' + (c.r ? ' class="r"' : '') + '><button type="button" data-k="' + c.k + '"' + (c.k === sortK ? ' aria-sort="' + (sortDir > 0 ? 'ascending' : 'descending') + '"' : '') + '>' + c.t + '</button></th>';
    }).join('') + '</tr></thead><tbody>';
    h += rows.length ? rows.map(function (d, n) {
      var g = AGG[d], ti = topIdx(g.sets[2].cat);
      return '<tr data-d="' + esc(d) + '"><td class="r">' + (n + 1) + '</td><td><button type="button" class="dname">' + esc(d) + '</button></td>' +
        '<td class="r">' + fmt(g.dep) + '</td><td class="r">' + fmt(g.people) + '<small>' + pct(g.called_dep, g.dep, 0) + '</small></td>' +
        '<td class="r">' + fmt(sum(g.sets.map(function (x) { return x.calls; }))) + '</td>' +
        rcell(g.sets[0]) + rcell(g.sets[1]) + rcell(g.sets[2]) +
        '<td>' + (ti < 0 ? '<span style="color:var(--muted)">None reported</span>' : esc(G[ti][1]) + '<small>' + fmt(g.sets[2].cat[ti]) + '</small>') + '</td></tr>';
    }).join('') : '<tr><td colspan="9" class="note">No districts yet: upload the department list below.</td></tr>';
    $('dt').innerHTML = h + '</tbody>';
    markRow();
  }
  $('dt').addEventListener('click', function (e) {
    if (!loaded) return;
    var b = e.target.closest('th button[data-k]');
    if (b) { var k = b.getAttribute('data-k'); if (k === sortK) sortDir = -sortDir; else { sortK = k; sortDir = (k === 'd' || k.charAt(0) === 'r' || k === 'top') ? 1 : -1; } drawTable(); return; }
    var tr = e.target.closest('tbody tr[data-d]');
    if (tr) { var d = tr.getAttribute('data-d'); setDistrict(cur() === d ? '' : d); $('impact').scrollIntoView(); }
  });
  function markRow() { [].forEach.call(document.querySelectorAll('#dt tbody tr'), function (tr) { tr.classList.toggle('on', tr.getAttribute('data-d') === cur() && cur() !== 'ALL'); }); }

  /* ---------- filters ---------- */
  function scopeNote() {
    var lines = [];
    if (state.district && !AGG[state.district]) lines.push('No calls for ' + esc(state.district) + ' in this selection.');
    if (state.from || state.to) lines.push('Calls made from ' + (state.from ? dl(state.from) : 'the first call') + ' to ' + (state.to ? dl(state.to) : 'the last call') + '. The department list is not dated, so its figures stay the same.');
    $('scope-note').innerHTML = lines.join(' ');
    $('scope-note').hidden = !lines.length;
  }
  function nameForPdf() {
    var place = state.district ? state.district : 'all of Punjab', dates = state.from || state.to ? ', calls ' + (state.from ? 'from ' + dl(state.from) + ' ' : '') + (state.to ? 'to ' + dl(state.to) : '') : '';
    $('pdfExport').setAttribute('data-pdf-what', (place + dates).trim());
  }
  function fillDistricts() {
    var names = DATA.dists.slice();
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
    DATA = data; M = data.meta; AGG = data.agg; G = M.groups; AT = M.atoms; S = M.sets; FEW = M.few || 200;
    // The questions asked in each round: [text, new in this round?]. The 3rd round also asked whether building
    // had started (it decides whether the 2nd installment is due).
    QL = S.map(function (x, i) {
      var l = M.q.filter(function (q) { return q[0] === i; }).map(function (q) { return q[1]; });
      if (i === 2) l.splice(1, 0, 'Has the house construction started?');
      var prev = i ? M.q.filter(function (q) { return q[0] === i - 1; }).map(function (q) { return q[1]; }) : [];
      return l.map(function (t) { return [t, prev.indexOf(t) < 0]; });
    });
    var first = M.dated.first, last = M.dated.last;
    ['f-from', 'f-to'].forEach(function (id) { $(id).disabled = !first; if (first) { $(id).min = first; $(id).max = last; } });
    fillDistricts();
    var wasLoaded = loaded;
    loaded = true;
    $('load-note').classList.remove('loading');
    var none = !sum(AGG.ALL.sets.map(function (s) { return s.calls; })) && !state.from && !state.to;
    $('load-note').hidden = !none;
    $('load-note').textContent = none ? 'No figures yet: upload the department list and a call file below.' : '';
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
