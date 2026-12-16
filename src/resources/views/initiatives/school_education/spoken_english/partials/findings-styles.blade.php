<style>
/* What the Spoken English design adds to the findings styles shared with the PSRP pages. The design is built on the
   Special Education one, as the NSSE design is, so most of this is the same as the NSSE page's styles; the
   design's own additions (three issue tiles, the firm table, the key finding) are at the end. */
.psrp-findings {
  /* The design's font. Optical sizing sharpens the big numbers. */
  --font: "Inter", "Segoe UI", system-ui, -apple-system, Roboto, sans-serif;
  /* Response types: green directed, grey a reason, amber says SMU is wrong, red only its own figure. A slate grey
     for wording that fits none of them ("Other response"). */
  --r-dir: #4fa97f; --r-plan: #c4cbc7; --r-disp: #e8a53a; --r-nota: #c9452f; --r-other: #7b8794;
  font-optical-sizing: auto;
}
.psrp-findings h2 { letter-spacing: -0.02em; }
.psrp-findings .tile b, .psrp-findings .out-num { letter-spacing: -0.02em; }
.psrp-findings.filterbar input[type=date] { min-width: 142px; }
.psrp-tip { position: fixed; z-index: 2000; pointer-events: none; background: var(--surface); color: var(--ink); border: 1px solid var(--line-strong); border-radius: var(--radius-sm); box-shadow: var(--shadow); padding: 6px 10px; font-size: 13px; line-height: 1.35; max-width: 280px; }
.psrp-tip b { display: block; }

/* Tables */
.psrp-findings .vt { font-size: 14px; min-width: 860px; }
.psrp-findings .vt th { text-align: left; font-size: 13px; font-weight: 650; color: var(--accent); background: var(--accent-soft); padding: 9px 10px; vertical-align: bottom; line-height: 1.25; }
.psrp-findings .vt th.r, .psrp-findings .vt td.r { text-align: right; font-variant-numeric: tabular-nums; }
.psrp-findings .vt td { padding: 10px; border-top: 1px solid var(--grid); }
.psrp-findings .vt .lab { font-weight: 650; }
.psrp-findings .vt td small { display: block; color: var(--muted); font-size: 12px; font-weight: 400; }
.psrp-findings .vt tbody tr[data-filter] { cursor: pointer; }
.psrp-findings .vt tbody tr[data-filter]:hover { background: var(--accent-soft); }
.psrp-findings .stack { display: flex; gap: 2px; height: 12px; min-width: 170px; }
.psrp-findings .stack i { display: block; height: 100%; }
.psrp-findings .stack i:first-child { border-radius: 4px 0 0 4px; }
.psrp-findings .stack i:last-child { border-radius: 0 4px 4px 0; }
.psrp-findings .dt { min-width: 1040px; }
.psrp-findings .up { color: var(--good-ink); font-weight: 700; }
.psrp-findings .dn { color: var(--crit-ink); font-weight: 700; }
.psrp-findings .empty { color: var(--muted); font-size: 14px; padding: 6px 0; }

/* The issues */
.psrp-findings .g2 { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 14px; margin-top: 14px; align-items: start; }
.psrp-findings .g2.eq { align-items: stretch; }
.psrp-findings .g2.eq > .card { height: 100%; }
.psrp-findings .ans-card .sub, .psrp-findings .pad .sub { color: var(--muted); font-size: 13.5px; margin: 2px 0 8px; }
.psrp-findings .irow .num b { font-weight: 700; }
.psrp-findings .iss-t td.lab { font-weight: 650; }
.psrp-findings .iss-t .stack { height: 14px; min-width: 220px; }
.psrp-findings .iss-t .stack i { min-width: 0; }
.psrp-findings .legend-row { display: flex; gap: 14px; flex-wrap: wrap; color: var(--ink-2); font-size: 13px; padding: 10px 14px 12px; border-top: 1px solid var(--grid); }
.psrp-findings .legend-row span { display: inline-flex; align-items: center; gap: 6px; }
.psrp-findings .sw { display: inline-block; width: 11px; height: 11px; border-radius: 3px; flex: none; }
.psrp-findings .r-dir { background: var(--r-dir); }
.psrp-findings .r-plan { background: var(--r-plan); }
.psrp-findings .r-disp { background: var(--r-disp); }
.psrp-findings .r-nota { background: var(--r-nota); }
.psrp-findings .r-other { background: var(--r-other); }

/* What the department says */
.psrp-findings .ans-card { padding: 16px 18px 18px; }
.psrp-findings .segbar { display: flex; gap: 2px; height: 30px; margin: 4px 0 12px; }
.psrp-findings .segbar i { display: block; height: 100%; min-width: 3px; }
.psrp-findings .segbar i:first-child { border-radius: 6px 0 0 6px; }
.psrp-findings .segbar i:last-child { border-radius: 0 6px 6px 0; }
.psrp-findings .outs.four { grid-template-columns: repeat(4, 1fr); }
.psrp-findings button.out { display: flex; flex-direction: column; gap: 2px; text-align: left; border: 0; border-radius: var(--radius-sm); background: var(--surface-2); padding: 10px 12px; cursor: pointer; font: inherit; color: inherit; box-shadow: none; }
.psrp-findings button.out:hover { background: var(--accent-soft); }
.psrp-findings .out-lbl { display: flex; align-items: center; gap: 7px; }
.psrp-findings .out-num { color: var(--ink); }
/* The callouts are hidden while they have nothing to say. */
.psrp-findings .callout[hidden] { display: none; }

/* Map and school report: red visited with an issue, green visited with none, a small grey dot not visited. */
.psrp-findings .pin.o { background: var(--muted); width: 8px; height: 8px; margin: 0 2px; opacity: .7; }
.psrp-findings .pin.bad { background: var(--crit); }
.psrp-findings .chip.ok { background: var(--good-soft); color: var(--good-ink); }
.psrp-findings .ritem { padding: 8px 0; border-top: 1px solid var(--grid); }
.psrp-findings .ritem:first-of-type { border-top: 0; }
.psrp-findings .ritem + .ritem { margin-top: 8px; }
.psrp-findings .ri-h { display: flex; justify-content: space-between; gap: 8px; align-items: flex-start; }
.psrp-findings .rlab { display: block; font-size: 11.5px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; margin: 6px 0 1px; }
.psrp-findings .ri-is .rlab { margin-top: 0; }
.psrp-findings .ri-is { font-weight: 650; font-size: 13.5px; line-height: 1.35; overflow-wrap: anywhere; }
.psrp-findings .ri-h .badge { flex: none; font-size: 12px; padding: 2px 8px; }
.psrp-findings .rresp { font-size: 13px; color: var(--ink-2); margin-top: 6px; cursor: pointer; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.psrp-findings .rresp.open { display: block; }
.psrp-findings .rresp.na { cursor: default; font-style: italic; }
.psrp-findings .rmore { display: inline-block; margin-top: 4px; padding: 0; background: none; border: 0; color: var(--accent); font: inherit; font-size: 12.5px; font-weight: 650; cursor: pointer; }
.psrp-findings .rmore[hidden] { display: none; }
.psrp-findings .rmore:hover, .psrp-findings .rmore:focus-visible { text-decoration: underline; }
.psrp-findings .rep { background: var(--surface-2); border-left: 3px solid var(--s1); border-radius: var(--radius-sm); padding: 10px 12px; margin-top: 8px; }
.psrp-findings .cmpt { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.psrp-findings .cmpt th, .psrp-findings .cmpt td { padding: 5px 6px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.psrp-findings .cmpt td:first-child { color: var(--ink-2); }

/* Map tools: four show buttons, the list and the search, with room for the Download button on the same line on
   laptops. A long choice is cut short in the closed list; the map legend and the open list show it in full. */
@container psrp (min-width: 721px) {
  .psrp-findings #f-find { max-width: 260px; }
  .psrp-findings #mapsec .search { flex-basis: 200px; min-width: 160px; }
}

/* Sources line at the end of the page */
.psrp-findings.se-sources { color: var(--muted); font-size: 13px; padding: 18px 0 36px; margin-top: 26px; border-top: 1px solid var(--line); }

/* Districts: the first fifteen, then all of them on request. */
.psrp-findings .more-row { padding: 10px 14px; border-top: 1px solid var(--grid); }
.psrp-findings .more-row .link { font-weight: 650; font-size: 14px; }

/* The design's own additions */
.psrp-findings .tiles.three { grid-template-columns: repeat(3, minmax(0, 1fr)); }
/* The school-by-school table: one line per school, which opens it on the map. A school not on the department's
   list has no pin, so its line does not open. */
.psrp-findings .sbs tbody tr { cursor: pointer; }
.psrp-findings .sbs tbody tr:hover { background: var(--surface-2); }
.psrp-findings .sbs td { vertical-align: top; }
.psrp-findings .sbs small { display: block; color: var(--muted); font-size: 12.5px; }
.psrp-findings .sbs .badge { margin: 0 4px 4px 0; display: inline-block; }
.psrp-findings .sbs tr.nm { cursor: default; }
.psrp-findings .sbs tr.nm:hover { background: none; }
/* The firm table keeps its figures on one line. */
.psrp-findings .fmt td, .psrp-findings .fmt th { white-space: nowrap; }
.psrp-findings .fmt td:first-child { white-space: normal; }
.psrp-findings .key-f { margin-top: 14px; }
.psrp-findings .key-f b.k { display: inline-block; font-size: 10.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; background: var(--crit-soft); color: var(--crit-ink); border-radius: 99px; padding: 1px 8px; margin-right: 6px; }

/* The filter bar stays at the top on the same screens as on every other initiative page (shared styles). */
@container psrp (max-width: 1100px) {
  .psrp-findings .g2 { grid-template-columns: minmax(0, 1fr); }
  .psrp-findings .outs.four { grid-template-columns: repeat(2, 1fr); }
  .psrp-findings .tiles.three { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@container psrp (max-width: 720px) {
  .psrp-findings .tiles.three { grid-template-columns: 1fr; }
  .psrp-findings .iss-t .stack { min-width: 130px; }
  .psrp-findings.filterbar input[type=date] { min-width: 0; }
}
@container psrp (max-width: 420px) {
  .psrp-findings .outs.four { grid-template-columns: 1fr; }
}
</style>
