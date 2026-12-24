<style>
/* What the Clinic on Wheels page adds to the Field Hospitals styles. */

/* The two medicine lists, one under the other. */
.psrp-findings .medlist h4 + div, .psrp-findings .medlist div + div { border-top: 0; }
.psrp-findings .medlist div + h4 { margin-top: 12px; }

/* Pages of a long table: the count on the left, the records table's own buttons on the right. */
.psrp-findings .cow-pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 14px; padding: 10px 14px; border-top: 1px solid var(--grid); color: var(--ink-2); font-size: 13px; position: sticky; left: 0; }
.psrp-findings .cow-pager[hidden] { display: none; }
.psrp-findings .cow-pager .psrp-pagination { gap: 8px 10px; }
.psrp-findings .cow-pager .psrp-btn:disabled { cursor: default; opacity: .55; }
.psrp-findings .cow-pager .link { font-weight: 650; }

/* A visit's place and response, while they are being fetched. */
.psrp-findings .cow-wait { color: var(--muted); font-style: italic; }
</style>
