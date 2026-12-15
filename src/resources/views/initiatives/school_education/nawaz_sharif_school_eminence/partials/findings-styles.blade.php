<style>
/* What the NSSE design adds to the findings styles shared with the PSRP pages. The NSSE design is built on the
   Special Education one, as the ECCE design is, so most of this is the same as the ECCE page's styles; the NSSE
   additions (the school-by-school table, Round 1 and Round 2 side by side, the visit photos) are at the end. */
.psrp-findings {
  /* The design's font. Optical sizing sharpens the big numbers. */
  --font: "Inter", "Segoe UI", system-ui, -apple-system, Roboto, sans-serif;
  /* Response types: green acted, grey pending, amber no problem or a reason, red no action stated. */
  --r-fixed: #0b6b45; --r-plan: #c4cbc7; --r-disp: #e8a53a; --r-nota: #c9452f;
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
.psrp-findings .s-less { background: var(--crit); }
.psrp-findings .s-same { background: var(--line-strong); }
.psrp-findings .s-more { background: var(--good); }
.psrp-findings .key { display: flex; gap: 16px; flex-wrap: wrap; color: var(--ink-2); font-size: 13px; padding: 10px 14px 12px; border-top: 1px solid var(--grid); }
.psrp-findings .key span { display: inline-flex; align-items: center; gap: 6px; }
.psrp-findings .key i { width: 11px; height: 11px; border-radius: 3px; display: inline-block; }
.psrp-findings .dt { min-width: 1040px; }
.psrp-findings .up { color: var(--good-ink); font-weight: 700; }
.psrp-findings .dn { color: var(--crit-ink); font-weight: 700; }
.psrp-findings .empty { color: var(--muted); font-size: 14px; padding: 6px 0; }

/* The issues */
.psrp-findings .tiles { grid-template-columns: repeat(4, 1fr); }
.psrp-findings .g2 { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 14px; margin-top: 14px; align-items: start; }
.psrp-findings .g2.eq { align-items: stretch; }
.psrp-findings .g2.eq > .card { height: 100%; }
.psrp-findings .ans-card .sub, .psrp-findings .pad .sub { color: var(--muted); font-size: 13.5px; margin: 2px 0 8px; }
.psrp-findings .irow .num b { font-weight: 700; }
.psrp-findings .mini { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 12px; }
.psrp-findings .mini > div { background: var(--surface-2); border-radius: var(--radius-sm); padding: 10px 12px; }
.psrp-findings .mini b { display: block; font-size: 22px; font-weight: 800; color: var(--ink); letter-spacing: -0.02em; font-variant-numeric: tabular-nums; }
.psrp-findings .mini span { font-size: 13px; color: var(--ink-2); }
.psrp-findings .iss-t td.lab { font-weight: 650; }
.psrp-findings .iss-t .stack { height: 14px; min-width: 220px; }
.psrp-findings .iss-t .stack i { min-width: 0; }
.psrp-findings .legend-row { display: flex; gap: 14px; flex-wrap: wrap; color: var(--ink-2); font-size: 13px; padding: 10px 14px 12px; border-top: 1px solid var(--grid); }
.psrp-findings .legend-row span { display: inline-flex; align-items: center; gap: 6px; }
.psrp-findings .sw { display: inline-block; width: 11px; height: 11px; border-radius: 3px; flex: none; }
.psrp-findings .r-fixed { background: var(--r-fixed); }
.psrp-findings .r-plan { background: var(--r-plan); }
.psrp-findings .r-disp { background: var(--r-disp); }
.psrp-findings .r-nota { background: var(--r-nota); }

/* What changed */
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
.psrp-findings .acts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.psrp-findings .acts.one { grid-template-columns: minmax(0, 1fr); max-width: 560px; }
.psrp-findings .acts .act-col.hide { display: none; }
.psrp-findings .act-col { padding: 16px 18px; }
.psrp-findings .act-col > p { color: var(--muted); font-size: 13px; margin: 2px 0 6px; }
.psrp-findings .act-col .link { margin-top: 10px; font-size: 13.5px; font-weight: 650; }
.psrp-findings .showall { margin-top: 12px; }

/* Back at the same schools */
.psrp-findings .chg { display: flex; align-items: center; gap: 10px; }
.psrp-findings .chg .stack { flex: 1; min-width: 120px; }
.psrp-findings .chg span { font-size: 12.5px; color: var(--ink-2); white-space: nowrap; min-width: 92px; }

/* Map and school report: a dark pin with a green ring has a department response; not visited is a small
   grey dot. */
.psrp-findings .pin.r { width: 11px; height: 11px; margin: 0 1px; background: var(--deep); box-shadow: 0 0 0 2px var(--surface), 0 0 0 3.5px var(--good); }
.psrp-findings .pin.o { background: var(--muted); width: 8px; height: 8px; margin: 0 2px; opacity: .7; }
.psrp-findings .chip.ok { background: var(--good-soft); color: var(--good-ink); }
.psrp-findings .ritem { padding: 8px 0; border-top: 1px solid var(--grid); }
.psrp-findings .ritem:first-of-type { border-top: 0; }
.psrp-findings .ritem + .ritem { margin-top: 6px; }
.psrp-findings .ri-h { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 4px 8px; }
.psrp-findings .rlab { display: block; font-size: 11.5px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; margin: 6px 0 1px; }
/* The kind of response sits on the "Issue" line and the point below it, across the panel: NSSE points are long. */
.psrp-findings .ri-h .rlab { margin: 0; }
.psrp-findings .ri-is { margin: 4px 0 0; font-size: 13.5px; font-weight: 650; line-height: 1.4; overflow-wrap: anywhere; }
.psrp-findings .ri-h .badge { flex: none; font-size: 12px; padding: 2px 8px; }
.psrp-findings .rresp { font-size: 13px; color: var(--ink-2); margin-top: 6px; cursor: pointer; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.psrp-findings .rresp.open { display: block; }
.psrp-findings .rresp.na { cursor: default; font-style: italic; }
.psrp-findings .rmore { display: inline-block; margin-top: 4px; padding: 0; background: none; border: 0; color: var(--accent); font: inherit; font-size: 12.5px; font-weight: 650; cursor: pointer; }
.psrp-findings .rmore[hidden] { display: none; }
.psrp-findings .rmore:hover, .psrp-findings .rmore:focus-visible { text-decoration: underline; }
.psrp-findings .rep { background: var(--surface-2); border-left: 3px solid var(--s1); border-radius: var(--radius-sm); padding: 10px 12px; margin-top: 8px; }
.psrp-findings .rep-h { font-size: 12.5px; color: var(--muted); font-weight: 650; margin-bottom: 4px; }
.psrp-findings details.visit > summary { cursor: pointer; color: var(--accent); font-weight: 650; font-size: 14px; margin-top: 12px; }

/* Map tools: four show buttons, the list and the search, with room for the Download button on the same line on
   laptops. A long choice is cut short in the closed list; the map legend and the open list show it in full. */
@container psrp (min-width: 721px) {
  .psrp-findings #f-find { max-width: 260px; }
  .psrp-findings #mapsec .search { flex-basis: 200px; min-width: 160px; }
}

/* Sources line at the end of the page */
.psrp-findings.nsse-sources { color: var(--muted); font-size: 13px; padding: 18px 0 36px; margin-top: 26px; border-top: 1px solid var(--line); }

/* The one-row filter bar (filters and section links together) is in the shared findings styles. */

/* The design's two Impact cards, at the top of "Impact and Department Response". A card whose figure went the
   wrong way has a red edge. */
.psrp-findings .impact { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-bottom: 14px; }
.psrp-findings .imp-card { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; background: var(--surface); color: var(--ink); border: 1px solid var(--line); border-left: 5px solid var(--accent); border-radius: var(--radius); padding: 16px 20px; box-shadow: var(--shadow); }
.psrp-findings .imp-card.neg { border-left-color: var(--crit); }
.psrp-findings .imp-tag { grid-column: 1 / -1; justify-self: start; margin-bottom: 8px; font-size: 11.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--accent); background: var(--accent-soft); border-radius: 99px; padding: 2px 10px; }
.psrp-findings .imp-num { font-size: 40px; font-weight: 800; line-height: 1; color: var(--accent); letter-spacing: -0.02em; margin-bottom: 6px; }
.psrp-findings .imp-txt b { display: block; font-size: 16px; font-weight: 750; line-height: 1.3; }
.psrp-findings .imp-txt small { display: block; color: var(--ink-2); font-size: 13.5px; line-height: 1.45; margin-top: 4px; }

/* The filter bar stays at the top on the same screens as on every other initiative page (shared styles). */
@container psrp (max-width: 1100px) {
  .psrp-findings .tiles { grid-template-columns: repeat(2, 1fr); }
  .psrp-findings .g2 { grid-template-columns: minmax(0, 1fr); }
  .psrp-findings .acts { grid-template-columns: minmax(0, 1fr); }
  .psrp-findings .outs.four { grid-template-columns: repeat(2, 1fr); }
  .psrp-findings .impact { grid-template-columns: minmax(0, 1fr); }
}
@container psrp (max-width: 720px) {
  .psrp-findings .mini { grid-template-columns: 1fr 1fr; }
  .psrp-findings .chg span { min-width: 0; }
  .psrp-findings .iss-t .stack { min-width: 130px; }
  .psrp-findings.filterbar input[type=date] { min-width: 0; }
  .psrp-findings .impact { gap: 10px; }
  .psrp-findings .imp-num { font-size: 34px; }
}
@container psrp (max-width: 420px) {
  .psrp-findings .tiles, .psrp-findings .outs.four, .psrp-findings .mini { grid-template-columns: 1fr; }
  .psrp-findings .imp-card { padding: 12px 14px; }
  .psrp-findings .imp-num { font-size: 30px; }
  .psrp-findings .imp-txt b { font-size: 14.5px; }
  .psrp-findings .imp-txt small { font-size: 12.5px; }
}

/* NSSE additions (the design's own block) */
/* An amber pin: a campus SMU visited that is not on the department's list. */
.psrp-findings .pin.amb { background: var(--warn); }
.psrp-findings details.visit > summary { font-size: 13.5px; margin-top: 10px; }
/* The note under "Problem by problem" is hidden while no school was visited in both rounds. */
.psrp-findings .callout[hidden] { display: none; }
/* The school-by-school table: one line per campus, which opens it on the map. */
.psrp-findings .sbs tbody tr { cursor: pointer; }
.psrp-findings .sbs tbody tr:hover { background: var(--surface-2); }
.psrp-findings .sbs td { vertical-align: top; }
.psrp-findings .sbs small { display: block; color: var(--muted); font-size: 12.5px; }
.psrp-findings .sbs .badge { margin: 0 4px 4px 0; display: inline-block; }
/* Round 1 and Round 2 side by side in the campus report. */
.psrp-findings .cmpt { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.psrp-findings .cmpt th, .psrp-findings .cmpt td { padding: 5px 6px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.psrp-findings .cmpt th { font-size: 12px; color: var(--muted); font-weight: 650; }
.psrp-findings .cmpt td:first-child { color: var(--ink-2); }
.psrp-findings .fnb { font-weight: 650; }
.psrp-findings .fnb.y { color: var(--good-ink); }
.psrp-findings .fnb.p { color: var(--warn-ink); }
.psrp-findings .fnb.n { color: var(--crit-ink); }
/* Each visit's photos, under its round and date: small pictures three to a row that open the photo, or a
   "Photo 1" link where Drive can't show it (as on the Saaf Pani and Missing Facilities pages). */
.psrp-findings .ph-h { font-size: 13px; font-weight: 700; margin-top: 12px; }
.psrp-findings .photos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; margin-top: 6px; }
.psrp-findings .photos a { position: relative; display: block; color: var(--accent); text-decoration: none; font-size: 13px; }
.psrp-findings .photos a.thumb { aspect-ratio: 4 / 3; border-radius: var(--radius-sm); overflow: hidden; background: var(--surface-3); }
.psrp-findings .photos a.thumb img { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .15s ease; }
.psrp-findings .photos a.thumb:hover img { transform: scale(1.04); }
.psrp-findings .photos a.thumb:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
.psrp-findings .photos a.thumb span { position: absolute; left: 4px; bottom: 4px; background: rgba(6, 61, 40, 0.78); color: #fff; border-radius: 99px; padding: 0 7px; font-size: 11.5px; font-weight: 650; line-height: 1.6; }
.psrp-findings .photos a.nothumb { align-self: start; justify-self: start; background: var(--surface-2); border-radius: 99px; padding: 2px 10px; }
.psrp-findings .photos a.nothumb:hover { background: var(--accent-soft); }
.psrp-findings .photos-more { margin-top: 6px; font-size: 13px; }
/* "Other things the field teams found" sits beside the students card, which leaves its rows a little less room
   than the design on laptops with the sidebar open: the finding's name gives way first, so the counts stay in the
   card. Narrower screens use the shared three-column rows. */
@container psrp (min-width: 721px) {
  .psrp-findings .g2 .irow { grid-template-columns: minmax(0, 245px) minmax(40px, 1fr) 96px 92px; }
}
/* Districts: the first fifteen, then all of them on request. */
.psrp-findings .more-row { padding: 10px 14px; border-top: 1px solid var(--grid); }
.psrp-findings .more-row .link { font-weight: 650; font-size: 14px; }
</style>
