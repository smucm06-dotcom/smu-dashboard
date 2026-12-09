<style>
/* Apni Chhat Apna Ghar: the parts of the "Apni Chhat Apna Ghar Call Center Feedback" design that the shared
   findings styles (psrp_shared/findings-styles) do not have, laid out as the other call center pages so they all
   look alike. The design's sizes are kept; its screen widths become the room beside the sidebar (@container
   psrp). The filter bar's one row comes from psrp_shared/filterbar-one-row. */
.psrp-findings { --font: "Inter", "Segoe UI", system-ui, -apple-system, Roboto, sans-serif; font-optical-sizing: auto; }
.psrp-findings h2 { letter-spacing: -0.02em; }
.psrp-findings .imp-num, .psrp-findings .tab .ts, .psrp-findings .stats b { letter-spacing: -0.02em; }
.psrp-tip { position: fixed; z-index: 2000; pointer-events: none; background: var(--surface); color: var(--ink); border: 1px solid var(--line-strong); border-radius: var(--radius-sm); box-shadow: var(--shadow); padding: 6px 10px; font-size: 13px; line-height: 1.4; max-width: 320px; }

/* The banner's cards: the repeat calls card marked as the design does. */
.topbar-stat-card:has(#c-rep) { background: rgba(255, 255, 255, .16); border-color: #a9ecc8; }

/* Two cards side by side */
.psrp-findings .g2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; align-items: stretch; }
.psrp-findings .card.pad { padding: 16px 18px 18px; }
.psrp-findings .card .sub { color: var(--ink-2); font-size: 14px; margin: 4px 0 10px; line-height: 1.5; }
.psrp-findings .card .note { color: var(--muted); font-size: 13px; margin-top: 10px; line-height: 1.45; }
.psrp-findings .sw { display: inline-block; width: 11px; height: 11px; border-radius: 3px; flex: none; }

/* Satisfied against an issue */
.psrp-findings .sbar { display: flex; gap: 2px; height: 34px; margin: 14px 0 8px; }
.psrp-findings .sbar i { display: block; height: 100%; min-width: 3px; }
.psrp-findings .sbar i:first-child { border-radius: 6px 0 0 6px; }
.psrp-findings .sbar i:last-child { border-radius: 0 6px 6px 0; }
.psrp-findings .sbar .g { background: var(--good); }
.psrp-findings .sbar .c { background: var(--crit); }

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

/* Answers to a question */
.psrp-findings .yn { display: flex; gap: 2px; height: 26px; margin: 12px 0 8px; }
.psrp-findings .yn i { display: block; height: 100%; min-width: 3px; }
.psrp-findings .yn i:first-child { border-radius: 6px 0 0 6px; }
.psrp-findings .yn i:last-child { border-radius: 0 6px 6px 0; }
.psrp-findings .ynk { display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: 14px; }
.psrp-findings .ynk span { display: inline-flex; align-items: center; gap: 7px; }
.psrp-findings .ynk b { font-variant-numeric: tabular-nums; }

/* District table */
.psrp-findings .dt { min-width: 1040px; }
.psrp-findings .dt td.sr { min-width: 230px; }
.psrp-findings .dt td.sr.s3 { min-width: 120px; }
.psrp-findings .rate { display: flex; align-items: center; gap: 10px; }
.psrp-findings .rate .trk { flex: 1; height: 12px; background: var(--surface-3); border-radius: 0 4px 4px 0; overflow: hidden; min-width: 50px; }
.psrp-findings .rate .trk i { display: block; height: 100%; background: var(--s1); border-radius: 0 4px 4px 0; }
.psrp-findings .rate b { min-width: 48px; text-align: right; font-variant-numeric: tabular-nums; }
.psrp-findings .dt td small { color: var(--muted); font-size: 12.5px; margin-left: 4px; }
.psrp-findings .dt th button[aria-sort="ascending"]::after { content: " \2191"; }
.psrp-findings .dt th button[aria-sort="descending"]::after { content: " \2193"; }

/* SMU impact: four cards */
.psrp-findings .impact { display: grid; gap: 14px; }
.psrp-findings .impact.four { grid-template-columns: repeat(2, minmax(0, 1fr)); margin: 0; }
.psrp-findings .imp-card { background: var(--surface); color: var(--ink); border-radius: var(--radius); border: 1px solid var(--line); border-left: 5px solid var(--accent); padding: 16px 20px; display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 18px; align-items: center; box-shadow: var(--shadow); }
.psrp-findings .imp-tag { grid-column: 1 / -1; justify-self: start; font-size: 11.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--accent); background: var(--accent-soft); border-radius: 99px; padding: 2px 10px; margin-bottom: 8px; }
.psrp-findings .imp-num { font-size: 44px; font-weight: 800; line-height: 1; color: var(--accent); }
.psrp-findings .imp-txt b { display: block; font-size: 16px; line-height: 1.3; font-weight: 750; }
.psrp-findings .imp-txt small { display: block; color: var(--ink-2); font-size: 13.5px; line-height: 1.45; margin-top: 4px; }
.psrp-findings .imp-note { color: var(--muted); font-size: 13.5px; margin-top: 10px; max-width: 110ch; }
.psrp-findings .kf-line { margin-top: 12px; background: var(--warn-soft); border-left: 4px solid var(--warn); border-radius: var(--radius-sm); padding: 10px 14px; font-size: 14px; line-height: 1.5; color: var(--ink); }
.psrp-findings .kf-line b.t { color: var(--warn-ink); text-transform: uppercase; font-size: 11.5px; letter-spacing: .06em; margin-right: 6px; }

/* The three rounds of calls, as tabs */
.psrp-findings .tabs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
.psrp-findings .tab { display: flex; flex-direction: column; text-align: left; font: inherit; color: var(--ink); background: var(--accent-soft); border: 1px solid var(--accent-soft); border-top: 4px solid var(--accent); border-radius: var(--radius-sm); padding: 12px 14px; cursor: pointer; box-shadow: var(--shadow); }
.psrp-findings .tab:hover { border-color: var(--accent); }
.psrp-findings .tab[aria-selected="true"] { border-color: var(--accent); outline: 2px solid var(--accent); outline-offset: -1px; border-top-width: 6px; }
.psrp-findings .tab .tn { font-size: 12px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--accent); }
.psrp-findings .tab .tm { display: block; font-size: 13.5px; color: var(--ink-2); margin-top: 2px; }
.psrp-findings .tab .tq { display: block; font-size: 13px; color: var(--ink-2); margin-top: 10px; font-weight: 600; }
.psrp-findings .tab .ql { margin: 4px 0 0 18px; padding: 0; font-size: 13.5px; line-height: 1.4; flex: 1; }
.psrp-findings .tab .ql li { margin: 2px 0; }
.psrp-findings .tab .new { font-style: normal; font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--accent); background: var(--surface); border-radius: 99px; padding: 0 6px; margin-left: 2px; }
.psrp-findings .tab .ts { display: block; font-size: 26px; font-weight: 800; margin-top: 6px; font-variant-numeric: tabular-nums; }
.psrp-findings .tab .ts small { font-size: 13px; font-weight: 600; color: var(--muted); letter-spacing: 0; margin-left: 4px; }
.psrp-findings .tab .tv { display: block; font-size: 12.5px; font-weight: 700; color: var(--accent); margin-top: 4px; }
.psrp-findings .ans-h { margin: 4px 0 10px; font-size: 17px; }
.psrp-findings .stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.psrp-findings .stats > div { background: var(--surface-2); border-radius: var(--radius-sm); padding: 10px 12px; }
.psrp-findings .stats span { display: block; font-size: 13px; color: var(--ink-2); font-weight: 600; }
.psrp-findings .stats b { display: block; font-size: 22px; font-weight: 800; font-variant-numeric: tabular-nums; }
.psrp-findings .stats small { display: block; font-size: 12.5px; color: var(--muted); line-height: 1.35; }
.psrp-findings .qcards { margin-top: 14px; }
.psrp-findings .grp + .grp { border-top: 1px solid var(--grid); }
.psrp-findings .grp .br { border-top: 0; }
.psrp-findings .grp .sub-rows { padding: 0 0 6px 18px; }
.psrp-findings .grp .sub-rows .br.sm { grid-template-columns: minmax(160px, 312px) minmax(60px, 1fr) 150px; }
.psrp-findings .empty { color: var(--muted); font-size: 14px; padding: 6px 0; }

/* While the figures for new dates are worked out: a spinning loader and the figures dimmed. */
.psrp-findings .note.loading { display: flex; align-items: center; gap: 10px; color: var(--ink-2); font-weight: 600; }
.psrp-findings .note.loading::before { content: ""; flex: none; width: 16px; height: 16px; border: 2px solid var(--line-strong); border-top-color: var(--accent); border-radius: 50%; animation: acag-spin .8s linear infinite; }
@keyframes acag-spin { to { transform: rotate(360deg); } }
.psrp-page[aria-busy="true"] #psrpFindings section { opacity: .45; pointer-events: none; transition: opacity .2s; }
@media (prefers-reduced-motion: reduce) { .psrp-findings .note.loading::before { animation-duration: 2.4s; } }

.psrp-findings.acag-sources { color: var(--muted); font-size: 13px; padding: 26px 0 36px; margin-top: 34px; border-top: 1px solid var(--line); }

@container psrp (max-width: 1100px) {
  .psrp-findings .stats { grid-template-columns: 1fr 1fr; }
}
@container psrp (max-width: 760px) {
  .psrp-findings .g2, .psrp-findings .impact.four, .psrp-findings .tabs { grid-template-columns: minmax(0, 1fr); }
  .psrp-findings .br, .psrp-findings .br.sm, .psrp-findings .grp .sub-rows .br.sm { grid-template-columns: minmax(0, 1fr) 118px; }
  .psrp-findings .br .trk { grid-column: 1 / -1; grid-row: 2; }
}
@container psrp (max-width: 720px) {
  .psrp-findings .imp-num { font-size: 36px; }
}
@container psrp (max-width: 420px) {
  .psrp-findings .imp-card { grid-template-columns: minmax(0, 1fr); }
  .psrp-findings .stats { grid-template-columns: minmax(0, 1fr); }
}
</style>
