{{-- The Submit response window's styles, shared by the one-row form (x-response-form) and the report form
     (x-response-report-form), and the reply photos shown on the pages. --}}
@once
    @push('styles')
        <style>
            .rform-dialog { max-width: 760px; }

            .rform { padding: 16px 20px 0; }

            .rform [hidden] { display: none !important; }

            .rform .ifile-error ul { margin: 6px 0 0; padding-left: 18px; }

            .rform-field { margin-bottom: 14px; }

            .rform-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                grid-auto-flow: row dense;
                gap: 0 14px;
            }

            .rform-wide { grid-column: 1 / -1; }

            .rform-input {
                display: block;
                width: 100%;
                min-height: 38px;
                padding: 8px 10px;
                color: var(--text);
                font: inherit;
                font-size: 13px;
                background: var(--white);
                border: 1px solid var(--border);
                border-radius: 8px;
            }

            textarea.rform-input { resize: vertical; line-height: 1.5; }

            .rform-input:focus { outline: 2px solid var(--primary); outline-offset: 0; border-color: var(--primary); }

            .rform-search { position: relative; }

            .rform-results {
                position: absolute;
                z-index: 5;
                top: calc(100% + 4px);
                left: 0;
                right: 0;
                max-height: 260px;
                overflow-y: auto;
                background: var(--white);
                border: 1px solid var(--border);
                border-radius: 8px;
                box-shadow: 0 8px 24px rgba(15, 23, 42, .12);
            }

            .rform-results button {
                display: block;
                width: 100%;
                padding: 8px 10px;
                color: var(--text);
                font-size: 12.5px;
                text-align: left;
                background: none;
                border: 0;
                border-bottom: 1px solid var(--border);
            }

            .rform-results button:last-child { border-bottom: 0; }

            .rform-results button small { display: block; color: var(--muted); font-size: 11px; }

            .rform-results button:hover,
            .rform-results button[aria-selected="true"] { background: var(--primary-light); }

            .rform-results p { margin: 0; padding: 9px 10px; color: var(--muted); font-size: 12px; }

            .rform-hint { margin: 5px 0 0; color: var(--muted); font-size: 11px; }

            .rform-school {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
                gap: 10px;
                margin: 10px 0 0;
                padding: 10px 12px;
                background: var(--primary-light);
                border-radius: 9px;
            }

            .rform-school dt { color: var(--muted); font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }

            .rform-school dd { margin: 2px 0 0; font-size: 13px; font-weight: 600; overflow-wrap: anywhere; }

            .rform-err { margin: 5px 0 0; color: #A61B1B; font-size: 11.5px; }

            .rform-drop {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 4px 8px;
                padding: 12px;
                font-size: 12.5px;
                font-weight: 600;
                cursor: pointer;
                background: var(--bg);
                border: 1px dashed var(--border);
                border-radius: 9px;
            }

            .rform-drop svg { width: 18px; height: 18px; color: var(--primary); }

            .rform-drop small { flex-basis: 100%; color: var(--muted); font-size: 11px; font-weight: 400; }

            .rform-drop:hover { border-color: var(--primary); }

            .rform-thumbs {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(92px, 1fr));
                gap: 8px;
                margin: 10px 0 0;
                padding: 0;
                list-style: none;
            }

            .rform-thumbs li { position: relative; }

            .rform-thumbs img {
                display: block;
                width: 100%;
                aspect-ratio: 1;
                object-fit: cover;
                border: 1px solid var(--border);
                border-radius: 8px;
            }

            .rform-thumbs button {
                position: absolute;
                top: 4px;
                right: 4px;
                padding: 2px 6px;
                color: #fff;
                font-size: 10.5px;
                background: rgba(15, 23, 42, .7);
                border: 0;
                border-radius: 6px;
            }

            .rform-thumbs small { display: block; margin-top: 3px; color: var(--muted); font-size: 10.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

            /* The evidence PDFs chosen in the form: one line each, with its name, size and a Remove button. */
            .rform-files {
                display: grid;
                gap: 6px;
                margin: 10px 0 0;
                padding: 0;
                list-style: none;
            }

            .rform-files li {
                display: flex;
                align-items: center;
                gap: 8px;
                min-width: 0;
                padding: 7px 10px;
                border: 1px solid var(--border);
                border-radius: 8px;
            }

            .rform-files li > span { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

            .rform-files small { flex: 0 0 auto; color: var(--muted); font-size: 10.5px; }

            .rform-files button {
                flex: 0 0 auto;
                padding: 2px 8px;
                color: #fff;
                font-size: 10.5px;
                background: rgba(15, 23, 42, .7);
                border: 0;
                border-radius: 6px;
            }

            @media (max-width: 560px) {
                .rform-grid { grid-template-columns: minmax(0, 1fr); }
                .rform-school { grid-template-columns: minmax(0, 1fr); }
            }

            /* A reply's photos where the page shows the reply (e.g. the map's school panel). */
            .resp-imgs {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(64px, 1fr));
                gap: 6px;
                margin-top: 8px;
            }

            .resp-imgs a { display: block; }

            .resp-imgs img {
                display: block;
                width: 100%;
                aspect-ratio: 1;
                object-fit: cover;
                border: 1px solid var(--border, #e2e8f0);
                border-radius: 7px;
            }

            /* A reply's evidence PDFs where the page shows the reply: links that open each PDF. */
            .resp-pdfs {
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                margin-top: 8px;
            }

            .resp-pdfs a {
                display: inline-block;
                padding: 4px 10px;
                font-size: 12px;
                font-weight: 600;
                text-decoration: none;
                border: 1px solid var(--border, #e2e8f0);
                border-radius: 7px;
            }

            .resp-pdfs a:hover, .resp-pdfs a:focus-visible { text-decoration: underline; }
        </style>
    @endpush
@endonce
