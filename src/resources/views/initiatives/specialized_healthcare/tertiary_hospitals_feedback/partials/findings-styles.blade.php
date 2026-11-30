<style>
/* Tertiary Hospitals Patient Feedback: the page's own styles, the same as the Honhaar page's (higher_education/
   honhaar_scholarship/partials/findings-styles) for the parts this page has, so both call center pages look
   alike. The shared findings styles (psrp_shared/findings-styles) have the rest. */
.psrp-findings { --font: "Inter", "Segoe UI", system-ui, -apple-system, Roboto, sans-serif; font-optical-sizing: auto; }
.psrp-findings h2 { letter-spacing: -0.02em; }
.psrp-findings .skey b { letter-spacing: -0.02em; }
.psrp-findings.filterbar input[type=date] { min-width: 142px; }
.psrp-tip { position: fixed; z-index: 2000; pointer-events: none; background: var(--surface); color: var(--ink); border: 1px solid var(--line-strong); border-radius: var(--radius-sm); box-shadow: var(--shadow); padding: 6px 10px; font-size: 13px; line-height: 1.4; max-width: 320px; }
.psrp-tip b { display: block; }

/* The filter bar keeps one row on this page, whatever is chosen (the user, 24 Nov 2026): the filters keep
   their room and the section links that do not fit beside them go under "More" (see the script). Phones keep
   the stacked filters every page has. */
@container psrp (min-width: 721px) {
  .psrp-findings.filterbar .psrp-wrap { flex-wrap: nowrap; }
  .psrp-findings.filterbar .fg { flex: 0 1 auto; min-width: 0; }
  .psrp-findings.filterbar .fg .ctl { min-width: 0; }
  .psrp-findings.filterbar input[type=date] { min-width: 128px; }
  .psrp-findings.filterbar #f-clear { flex: none; white-space: nowrap; }
  .psrp-findings.filterbar .fb-meta { flex: 1 1 0; min-width: 0; justify-content: flex-end; flex-wrap: nowrap; gap: 4px; }
  .psrp-findings.filterbar .nav { flex: 0 1 auto; min-width: 0; overflow: hidden; margin-left: auto; gap: 2px; }
  .psrp-findings.filterbar .nav a { flex: none; padding-left: 7px; padding-right: 7px; }
}
.psrp-findings .nav a[hidden] { display: none; }
.psrp-findings .nav-more { position: relative; flex: none; }
.psrp-findings .nav-more[hidden] { display: none; }
.psrp-findings .nav-more summary { list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 99px; font-size: 14px; font-weight: 550; color: var(--ink-2); white-space: nowrap; user-select: none; }
.psrp-findings .nav-more summary::-webkit-details-marker { display: none; }
.psrp-findings .nav-more summary svg { width: 15px; height: 15px; transition: transform .15s ease; }
.psrp-findings .nav-more[open] summary svg { transform: rotate(180deg); }
.psrp-findings .nav-more summary:hover, .psrp-findings .nav-more[open] summary { background: var(--accent-soft); color: var(--accent); }
.psrp-findings .nav-more-menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 950; display: grid; min-width: 180px; padding: 6px; background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-sm); box-shadow: var(--shadow); }
.psrp-findings .nav-more-menu a { padding: 7px 10px; border-radius: 6px; color: var(--ink-2); text-decoration: none; font-size: 14px; font-weight: 550; white-space: nowrap; }
.psrp-findings .nav-more-menu a:hover, .psrp-findings .nav-more-menu a:focus-visible { background: var(--accent-soft); color: var(--accent); }

/* The banner's cards: the second line under the first card, and the satisfaction card marked as the result. */
.topbar-stat-card { position: relative; }
.topbar-stat-extra { margin-top: 6px; padding-top: 6px; border-top: 1px solid rgba(255, 255, 255, .18); }
.topbar-stat-extra b { color: #fff; font-weight: 800; font-variant-numeric: tabular-nums; }
.topbar-stat-card:has(#c-sat) { background: rgba(255, 255, 255, .16); border-color: #a9ecc8; }
/* Five cards with numbers over a million do not fit side by side on a phone: three, then two, each number on
   one line. */
@media (max-width: 600px) {
  .topbar-stats-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .topbar-stat-value { white-space: nowrap; }
}

/* Two cards side by side */
.psrp-findings .g2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; align-items: stretch; }
.psrp-findings .card.pad { padding: 16px 18px 18px; }
.psrp-findings .card .sub { color: var(--ink-2); font-size: 14px; margin: 4px 0 10px; line-height: 1.5; }
.psrp-findings .card .note { color: var(--muted); font-size: 13px; margin-top: 10px; line-height: 1.45; }

/* Satisfied against an issue */
.psrp-findings .sbar { display: flex; gap: 2px; height: 34px; margin: 14px 0 8px; }
.psrp-findings .sbar i { display: block; height: 100%; min-width: 3px; }
.psrp-findings .sbar i:first-child { border-radius: 6px 0 0 6px; }
.psrp-findings .sbar i:last-child { border-radius: 0 6px 6px 0; }
.psrp-findings .sbar .g { background: var(--good); }
.psrp-findings .sbar .c { background: var(--crit); }
.psrp-findings .skey { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 6px; }
.psrp-findings .skey > div { background: var(--surface-2); border-radius: var(--radius-sm); padding: 10px 12px; }
.psrp-findings .skey b { display: block; font-size: 24px; font-weight: 800; font-variant-numeric: tabular-nums; }
.psrp-findings .skey b small { font-size: 13px; font-weight: 600; color: var(--muted); margin-left: 6px; letter-spacing: 0; }
.psrp-findings .skey span { display: flex; align-items: center; gap: 7px; font-size: 13.5px; color: var(--ink-2); font-weight: 600; }
.psrp-findings .sw { display: inline-block; width: 11px; height: 11px; border-radius: 3px; flex: none; }
.psrp-findings .sw.g { background: var(--good); }
.psrp-findings .sw.c { background: var(--crit); }
.psrp-findings .sw.a { background: var(--s1); }

/* Bar rows */
.psrp-findings .br { display: grid; grid-template-columns: minmax(180px, 330px) minmax(80px, 1fr) 150px; gap: 12px; align-items: center; border-top: 1px solid var(--grid); padding: 8px 2px; font-size: 14px; }
.psrp-findings .br:first-of-type { border-top: 0; }
.psrp-findings .br .lb { font-weight: 650; line-height: 1.3; min-width: 0; overflow-wrap: anywhere; }
.psrp-findings .br .lb small { display: block; color: var(--muted); font-weight: 500; font-size: 12.5px; margin-top: 1px; }
.psrp-findings .br .trk { height: 14px; background: var(--surface-3); border-radius: 0 4px 4px 0; overflow: hidden; }
.psrp-findings .br .trk i { display: block; height: 100%; background: var(--crit); border-radius: 0 4px 4px 0; min-width: 2px; }
.psrp-findings .br .trk.a i { background: var(--s1); }
.psrp-findings .br .vl { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.psrp-findings .br .vl b { font-size: 16px; font-weight: 800; }
.psrp-findings .br .vl span { color: var(--muted); font-size: 13px; margin-left: 6px; }
.psrp-findings .br.sm { grid-template-columns: minmax(120px, 190px) minmax(60px, 1fr) 118px; padding: 6px 2px; }
.psrp-findings .br.sm .vl b { font-size: 14.5px; }
.psrp-findings .br.zero { opacity: .5; }

/* Yes and no */
.psrp-findings .yn { display: flex; gap: 2px; height: 26px; margin: 12px 0 8px; }
.psrp-findings .yn i { display: block; height: 100%; min-width: 3px; }
.psrp-findings .yn i:first-child { border-radius: 6px 0 0 6px; background: var(--good); }
.psrp-findings .yn i:last-child { border-radius: 0 6px 6px 0; background: var(--crit); }
.psrp-findings .ynk { display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: 14px; }
.psrp-findings .ynk span { display: inline-flex; align-items: center; gap: 7px; }
.psrp-findings .ynk b { font-variant-numeric: tabular-nums; }
.psrp-findings .asked { display: inline-block; font-size: 12px; font-weight: 650; color: var(--info-ink); background: var(--info-soft); border-radius: 99px; padding: 1px 9px; margin-top: 4px; }

/* District table */
.psrp-findings .dt { min-width: 860px; }
.psrp-findings .dt td.sr { min-width: 230px; }
.psrp-findings .rate { display: flex; align-items: center; gap: 10px; }
.psrp-findings .rate .trk { flex: 1; height: 12px; background: var(--surface-3); border-radius: 0 4px 4px 0; overflow: hidden; min-width: 90px; }
.psrp-findings .rate .trk i { display: block; height: 100%; background: var(--s1); border-radius: 0 4px 4px 0; }
.psrp-findings .rate b { min-width: 48px; text-align: right; font-variant-numeric: tabular-nums; }
.psrp-findings .dt td small { color: var(--muted); font-size: 12.5px; margin-left: 4px; }
.psrp-findings .dt tr.few td { color: var(--muted); }
.psrp-findings .dt tr.few .rate .trk i { background: var(--line-strong); }
.psrp-findings .few-tag { display: inline-block; font-size: 11px; font-weight: 700; color: var(--muted); background: var(--surface-3); border-radius: 99px; padding: 0 7px; margin-left: 6px; vertical-align: 1px; }
.psrp-findings .dt th button[aria-sort="ascending"]::after { content: " \2191"; }
.psrp-findings .dt th button[aria-sort="descending"]::after { content: " \2193"; }

/* Hospitals */
.psrp-findings .tbl-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 12px 14px; border-bottom: 1px solid var(--line); }
.psrp-findings .ut { min-width: 980px; }
.psrp-findings .ut th { padding: 9px 10px; line-height: 1.25; }
.psrp-findings .ut td.nm { max-width: 340px; font-weight: 600; }
.psrp-findings .ut td.nm small { display: block; margin-left: 0; font-weight: 500; }
.psrp-findings .ut tbody tr { cursor: default; }
.psrp-findings .ut tbody tr:hover { background: none; }
.psrp-findings .more-row { padding: 10px 14px; border-top: 1px solid var(--grid); }

/* While the figures for new dates are worked out: a spinning loader and the figures dimmed. */
.psrp-findings .note.loading { display: flex; align-items: center; gap: 10px; color: var(--ink-2); font-weight: 600; }
.psrp-findings .note.loading::before { content: ""; flex: none; width: 16px; height: 16px; border: 2px solid var(--line-strong); border-top-color: var(--accent); border-radius: 50%; animation: thf-spin .8s linear infinite; }
@keyframes thf-spin { to { transform: rotate(360deg); } }
.psrp-page[aria-busy="true"] #psrpFindings section { opacity: .45; pointer-events: none; transition: opacity .2s; }
@media (prefers-reduced-motion: reduce) { .psrp-findings .note.loading::before { animation-duration: 2.4s; } }
/* The patients card while the patients are counted in the background. */
.thf-wait { display: inline-flex; align-items: center; gap: 8px; font-size: .55em; font-weight: 650; opacity: .9; }
.thf-wait::before { content: ""; width: .9em; height: .9em; border: 2px solid rgba(255, 255, 255, .35); border-top-color: #fff; border-radius: 50%; animation: thf-spin .8s linear infinite; }

.psrp-findings.thf-sources { color: var(--muted); font-size: 13px; padding: 26px 0 36px; margin-top: 34px; border-top: 1px solid var(--line); }

@container psrp (max-width: 760px) {
  .psrp-findings .g2 { grid-template-columns: minmax(0, 1fr); }
  .psrp-findings .br, .psrp-findings .br.sm { grid-template-columns: minmax(0, 1fr) 118px; }
  .psrp-findings .br .trk { grid-column: 1 / -1; grid-row: 2; }
  .psrp-findings .skey b { font-size: 20px; }
}
@container psrp (max-width: 420px) {
  .psrp-findings .skey { grid-template-columns: minmax(0, 1fr); }
}
</style>
