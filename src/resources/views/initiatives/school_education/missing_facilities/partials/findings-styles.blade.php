<style>
/* What the Missing Facilities design adds to the findings styles shared with the other initiative pages. The
   design is built on the Special Education one, like the Saaf Pani page, so most of this follows that page's
   styles. Screen sizes follow the room beside the sidebar (the "psrp" container), as on the other pages. */
.psrp-findings {
  /* The design's font. Optical sizing sharpens the big numbers. */
  --font: "Inter", "Segoe UI", system-ui, -apple-system, Roboto, sans-serif;
  /* The stage of work: completed, under construction, not started, and not visited yet. */
  --st-c: #0ca30c; --st-p: #e09b06; --st-n: #d03b3b; --st-u: #9aa8a0;
  font-optical-sizing: auto;
}
.psrp-findings h2 { letter-spacing: -0.02em; }
.psrp-findings .tile b, .psrp-findings .out-num, .psrp-findings .imp-num { letter-spacing: -0.02em; }
.psrp-findings.filterbar input[type=date] { min-width: 142px; }
.psrp-tip { position: fixed; z-index: 2000; pointer-events: none; background: var(--surface); color: var(--ink); border: 1px solid var(--line-strong); border-radius: var(--radius-sm); box-shadow: var(--shadow); padding: 6px 10px; font-size: 13px; line-height: 1.35; max-width: 280px; }
.psrp-tip b { display: block; }

/* The department's claim against SMU's field check */
.psrp-findings .impact { display: grid; gap: 16px; }
.psrp-findings .impact.two { grid-template-columns: repeat(2, minmax(0, 1fr)); margin: 0 0 14px; }
.psrp-findings .imp-card { background: var(--surface); color: var(--ink); border: 0; border-radius: var(--radius); border-left: 5px solid var(--accent); padding: 16px 20px; display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; box-shadow: var(--shadow); text-align: left; font: inherit; cursor: pointer; }
.psrp-findings .imp-card:hover { background: var(--surface-2); }
.psrp-findings .imp-card.kcard { border-left-color: var(--st-n); }
.psrp-findings .imp-tag { grid-column: 1 / -1; justify-self: start; font-size: 11.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--accent); background: var(--accent-soft); border-radius: 99px; padding: 2px 10px; margin-bottom: 8px; }
.psrp-findings .imp-num { font-size: 40px; font-weight: 800; line-height: 1; color: var(--accent); margin-bottom: 6px; }
.psrp-findings .imp-txt b { display: block; font-size: 16px; line-height: 1.3; font-weight: 750; }
.psrp-findings .imp-txt small { display: block; color: var(--ink-2); font-size: 13.5px; line-height: 1.45; margin-top: 4px; }

/* How far has construction got? */
.psrp-findings .pad .sub { color: var(--muted); font-size: 13.5px; margin: 2px 0 8px; }
.psrp-findings .prog { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.psrp-findings .segbar { display: flex; gap: 2px; height: 30px; margin: 4px 0 12px; }
.psrp-findings .segbar i { display: block; height: 100%; min-width: 3px; }
.psrp-findings .segbar i:first-child { border-radius: 6px 0 0 6px; } .psrp-findings .segbar i:last-child { border-radius: 0 6px 6px 0; }
.psrp-findings .prog .outs { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.psrp-findings .prog .out { background: var(--surface-2); border-radius: var(--radius-sm); padding: 10px 12px; text-align: left; font: inherit; color: inherit; border: 0; cursor: pointer; display: flex; flex-direction: column; gap: 2px; }
.psrp-findings .prog .out:hover { background: var(--accent-soft); }
.psrp-findings .prog .rows { margin-top: 12px; }
.psrp-findings .out-lbl { display: flex; align-items: center; gap: 7px; }
.psrp-findings .out-num { color: var(--ink); }
.psrp-findings .out-num span { font-size: 14px; font-weight: 600; color: var(--muted); }
.psrp-findings .sw { display: inline-block; width: 11px; height: 11px; border-radius: 3px; flex: none; }
.psrp-findings .sw.st-C, .psrp-findings .seg-C { background: var(--st-c); }
.psrp-findings .sw.st-P, .psrp-findings .seg-P { background: var(--st-p); }
.psrp-findings .sw.st-N, .psrp-findings .seg-N { background: var(--st-n); }
.psrp-findings details.more { margin-top: 14px; }
.psrp-findings details.more > summary { cursor: pointer; color: var(--accent); font-weight: 650; font-size: 14px; }
.psrp-findings .irow .num b { font-weight: 700; }

/* What field teams found */
.psrp-findings .tiles.nine { grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom: 0; }

/* Map pins, badges and the school report */
.psrp-findings .pin.sC { background: var(--st-c); } .psrp-findings .pin.sP { background: var(--st-p); } .psrp-findings .pin.sN { background: var(--st-n); }
.psrp-findings .pin.su { background: var(--surface); box-shadow: 0 0 0 1.5px var(--st-u); width: 8px; height: 8px; margin: 0 2px; }
.psrp-findings .b-st-C { background: var(--good-soft); color: var(--good-ink); }
.psrp-findings .b-st-P { background: var(--warn-soft); color: var(--warn-ink); }
.psrp-findings .b-st-N { background: var(--crit-soft); color: var(--crit-ink); }
.psrp-findings .kv { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 3px 12px; font-size: 14px; margin: 6px 0 0; }
.psrp-findings .kv dt { color: var(--muted); }
.psrp-findings .kv dd { margin: 0; text-align: right; font-weight: 600; font-variant-numeric: tabular-nums; }
.psrp-findings .kv dd.bad { color: var(--crit-ink); } .psrp-findings .kv dd.ok { color: var(--good-ink); }
.psrp-findings .flag-box { background: var(--crit-soft); color: var(--crit-ink); border-radius: var(--radius-sm); padding: 8px 10px; font-size: 13.5px; margin-top: 8px; }
.psrp-findings details.visit > summary { cursor: pointer; color: var(--accent); font-weight: 650; font-size: 14px; margin-top: 12px; }
/* The visit's photos: small pictures three to a row that open the photo, or a "Photo 1" link where Drive can't
   show one (as on the Saaf Pani page). */
.psrp-findings .photos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; margin-top: 8px; }
.psrp-findings .photos a { position: relative; display: block; color: var(--accent); text-decoration: none; font-size: 13px; }
.psrp-findings .photos a.thumb { aspect-ratio: 4 / 3; border-radius: var(--radius-sm); overflow: hidden; background: var(--surface-3); }
.psrp-findings .photos a.thumb img { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .15s ease; }
.psrp-findings .photos a.thumb:hover img { transform: scale(1.04); }
.psrp-findings .photos a.thumb:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
.psrp-findings .photos a.thumb span { position: absolute; left: 4px; bottom: 4px; background: rgba(6, 61, 40, 0.78); color: #fff; border-radius: 99px; padding: 0 7px; font-size: 11.5px; font-weight: 650; line-height: 1.6; }
.psrp-findings .photos a.nothumb { align-self: start; justify-self: start; background: var(--surface-2); border-radius: 99px; padding: 2px 10px; }
.psrp-findings .photos a.nothumb:hover { background: var(--accent-soft); }
@media (prefers-reduced-motion: reduce) { .psrp-findings .photos a.thumb img { transition: none; } .psrp-findings .photos a.thumb:hover img { transform: none; } }
.psrp-findings #fac { min-width: 150px; }
/* The finding list is as wide as its longest choice; capped, the map's tools share one row on wide screens. */
.psrp-findings #f-find { max-width: 260px; }

/* Districts: the first districts, and "Show all" for the rest. */
.psrp-findings .dt { min-width: 1040px; }
.psrp-findings .more-row { padding: 10px 14px; border-top: 1px solid var(--grid); }
.psrp-findings .more-row .link { font-weight: 650; font-size: 14px; }

/* Where the records end, a line on the sources. */
.psrp-findings.mf-sources { color: var(--muted); font-size: 13px; padding: 18px 0 36px; margin-top: 26px; border-top: 1px solid var(--line); }

@container psrp (max-width: 1100px) {
  .psrp-findings .impact.two, .psrp-findings .prog { grid-template-columns: minmax(0, 1fr); }
}
@container psrp (max-width: 720px) {
  .psrp-findings .imp-num { font-size: 34px; }
  .psrp-findings .tiles.nine { grid-template-columns: 1fr 1fr; }
  /* Five map buttons share the full width, three to a row. */
  .psrp-findings .tools .seg { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); width: 100%; border-radius: 12px; }
  .psrp-findings .tools .seg button { padding: 6px 4px; font-size: 13px; border-left: 0; border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); }
  .psrp-findings .tools .seg button + button { border-left: 0; }
  .psrp-findings #f-find, .psrp-findings #fac { width: 100%; max-width: 100%; }
}
@container psrp (max-width: 420px) {
  .psrp-findings .tiles.nine, .psrp-findings .prog .outs { grid-template-columns: 1fr; }
}
</style>
