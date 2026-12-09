<?php

namespace App\Support\InitiativeCards;

use App\Models\Initiative;

// An initiative page whose card on its department's page shows the page's own top figures.
interface HasCardFigures
{
    // The page's banner figures for every district and date, as the page shows them before any
    // filter is chosen: each with its label, value and id (c-total, c-visited, c-reports, c-replied, …).
    public function cardFigures(Initiative $initiative): array;

    // Changes whenever an upload changes the page's data, so the figures can be kept until then.
    public function cardFiguresVersion(): string;
}
