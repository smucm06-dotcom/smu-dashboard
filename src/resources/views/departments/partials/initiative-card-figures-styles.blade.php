{{--
    Styles for the figures on the initiative cards of a department's page and the campaign cards of the
    Call Center page. A card with figures is taller: its icon, name and arrow stay on top, and the figures
    sit at the bottom, so on cards side by side they line up whatever the length of the name.
--}}
<style>
    .initiative-card.has-figures,
    .cc-card.has-figures {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        grid-template-rows: auto 1fr;
        align-items: start;
        column-gap: 15px;
        row-gap: 16px;
    }

    .initiative-card.has-figures .initiative-details h4 { margin-bottom: 6px; }
    .cc-card.has-figures .cc-details h4 { margin-bottom: 0; }

    .initiative-figures {
        grid-column: 1 / -1;
        align-self: end;
        border-top: 1px solid #E6EFE9;
    }

    .initiative-figure {
        display: grid;
        grid-template-columns: 30px minmax(0, 1fr) auto;
        align-items: center;
        gap: 10px;
        padding: 8px 0;
        border-top: 1px solid #EEF3EF;
    }

    .initiative-figure:first-child { border-top: 0; padding-top: 12px; }
    .initiative-figure:last-child { padding-bottom: 0; }

    .initiative-figure.is-blue { --figure: #1F5FA8; --figure-bg: #E7F0FA; }
    .initiative-figure.is-green { --figure: #1E7B4F; --figure-bg: #E5F4EC; }
    .initiative-figure.is-amber { --figure: #A8650F; --figure-bg: #FCF1DF; }
    .initiative-figure.is-red { --figure: #C0392B; --figure-bg: #FCEAE8; }
    .initiative-figure.is-teal { --figure: #0F6E66; --figure-bg: #E1F3F1; }

    .initiative-figure-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        background: var(--figure-bg);
        color: var(--figure);
    }

    .initiative-figure-icon svg { width: 15px; height: 15px; }

    .initiative-figure-label {
        font-size: 12px;
        line-height: 1.35;
        color: #687D73;
    }

    .initiative-figure-value {
        font-size: 17px;
        font-weight: 600;
        color: var(--figure);
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    /* A rate's bar, under its label and number. */
    .initiative-figure-bar {
        grid-column: 2 / -1;
        height: 5px;
        margin-top: -4px;
        border-radius: 3px;
        background: #E6EFE9;
        overflow: hidden;
    }

    .initiative-figure-bar i { display: block; height: 100%; border-radius: 3px; background: var(--figure); }

    @media (max-width: 650px) {
        .initiative-card.has-figures,
        .cc-card.has-figures { column-gap: 12px; row-gap: 12px; }
        .initiative-figure { padding: 7px 0; }
        .initiative-figure-value { font-size: 16px; }
    }
</style>
