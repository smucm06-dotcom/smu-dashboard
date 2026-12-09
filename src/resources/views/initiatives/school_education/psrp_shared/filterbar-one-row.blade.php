{{--
    The filter bar on one row, as the call center pages have it (the user, 3 Dec 2026: "it should be one line
    filterbar along with sticky"). The filters keep their room; the section links that do not fit beside them
    go, from the last one back, under "More". Phones keep the stacked filters every page has.

    Include it in a page's scripts, after its findings script. A page whose markup already has #nav-more (the
    call center pages) does not need it: this adds "More" itself, so no page's filter bar markup changes.
--}}
<style>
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
</style>
<script>
(function () {
  var bar = document.querySelector('.psrp-findings.filterbar');
  var linkArea = bar && bar.querySelector('.fb-meta');
  var links = linkArea && linkArea.querySelector('.nav');
  if (!links || document.getElementById('nav-more')) return;

  var more = document.createElement('details');
  more.className = 'nav-more';
  more.id = 'nav-more';
  more.hidden = true;
  more.innerHTML = '<summary>More <i data-lucide="chevron-down" aria-hidden="true"></i></summary><div class="nav-more-menu" id="nav-more-list"></div>';
  linkArea.appendChild(more);
  if (window.lucide) window.lucide.createIcons();
  var moreList = more.querySelector('.nav-more-menu');
  var navLinks = Array.prototype.slice.call(links.querySelectorAll('a'));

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
  fitLinks();
})();
</script>
