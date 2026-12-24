@props(['initiative'])

@php
    // The Submit response button and window for a response file with one report over several rows (Special
    // Education): the institute, which SMU report the reply is for, the dates, then each issue with the
    // department's response, and evidence PDFs. A report already in the sheet shows its issues as they are (locked)
    // with its responses to write or correct; issues of its own can be added below. Shown by x-response-form.
    $form = \App\Support\Responses\Forms\ResponseForm::for($initiative);
    $canSubmit = $form instanceof \App\Support\Responses\Forms\ReportResponseForm
        && (auth()->user()?->can('submitResponse', $initiative) ?? false);
    $today = now('Asia/Karachi')->toDateString();
@endphp

@if ($canSubmit)
    @php
        $reportDate = $form->reportDateColumn();
        $replyDate = $form->replyDateColumn();
        [$issueColumn, $responseColumn] = $form->itemColumns();
        $import = $form->reportImport();
        // "institute" (Special Education) or "school" (ECCE).
        $place = $form->placeWord();
    @endphp

    <button type="button" class="ifile-btn" data-file-dialog="responseFormDialog">
        <i data-lucide="send" aria-hidden="true"></i>
        Submit response
    </button>

    <dialog class="ifile-dialog rform-dialog rrep-dialog" id="responseFormDialog" aria-labelledby="responseFormTitle">
        <div class="ifile-dialog-header">
            <div>
                <h4 id="responseFormTitle">Submit department response</h4>
                <p>The reply as it is written on the response sheet: the {{ $place }}{{ $import->repeatsReportColumns() ? '' : ' once' }}, then each issue with the department's response. Every response and at least one evidence PDF are needed.</p>
            </div>
            <button type="button" class="ifile-dialog-close" data-file-dialog-close aria-label="Close">
                <i data-lucide="x" aria-hidden="true"></i>
            </button>
        </div>

        <form
            class="rform rrep"
            method="POST"
            action="{{ route('initiatives.responses.report.store', $initiative) }}"
            enctype="multipart/form-data"
            data-schools-url="{{ route('initiatives.responses.schools', $initiative) }}"
            data-reports-url="{{ route('initiatives.responses.reports', $initiative) }}"
            data-max-files="{{ \App\Support\Responses\Forms\ResponseEvidence::MAX_FILES }}"
            data-max-kb="{{ \App\Support\Responses\Forms\ResponseEvidence::MAX_KB }}"
            data-max-items="{{ \App\Support\Responses\Forms\ReportResponseForm::MAX_ITEMS }}"
            data-issue-heading="{{ $form->headingOf($issueColumn) }}"
            data-response-heading="{{ $form->headingOf($responseColumn) }}"
            data-report-date="{{ $reportDate }}"
            data-place="{{ $place }}"
            data-code-words="{{ $form->codeWords() }}"
        >
            @csrf

            <div class="ifile-error" role="alert" data-rform-summary hidden></div>

            {{-- The institute: found by its name or code (EMIS, or the page's own), which fills in its district. --}}
            <div class="rform-field">
                <label class="ifile-label" for="rformSchool">{{ $form->searchLabel() }}</label>
                <div class="rform-search">
                    <input
                        id="rformSchool"
                        class="rform-input"
                        type="search"
                        autocomplete="off"
                        placeholder="Type {{ $place === 'institute' ? 'an' : 'a' }} {{ $place }} name or {{ $form->codeWords() }}"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-expanded="false"
                        aria-controls="rformResults"
                        data-school-search
                    >
                    <div class="rform-results" id="rformResults" role="listbox" hidden data-school-results></div>
                </div>
                <input type="hidden" name="emis_code" value="" data-school-emis>
                <p class="rform-hint" data-school-hint>Choose the {{ $place }} from the list that appears as you type.</p>

                <dl class="rform-school" data-school-card hidden>
                    <div><dt>{{ $form->headingOf('district') }}</dt><dd data-school-value="district"></dd></div>
                    <div><dt>{{ $form->codeLabel() }}</dt><dd data-school-value="emis"></dd></div>
                </dl>
                <p class="rform-err" data-error-for="emis_code" hidden></p>
            </div>

            {{-- Which SMU report: one already in the sheet, or a new one. Filled in once the institute is chosen. --}}
            <fieldset class="rform-field rrep-reports" data-reports hidden>
                <legend class="ifile-label">Which SMU report is this reply for?</legend>
                <div data-report-options></div>
                <p class="rform-err" data-error-for="report" hidden></p>
            </fieldset>

            <div class="rform-grid">
                <div class="rform-field">
                    <label class="ifile-label" for="rform-{{ $reportDate }}">{{ $form->headingOf($reportDate) }}</label>
                    <input id="rform-{{ $reportDate }}" class="rform-input" type="date" name="{{ $reportDate }}"
                        min="{{ \App\Support\Responses\Forms\ResponseForm::FIRST_DATE }}" max="{{ $today }}" data-report-date-input>
                    <p class="rform-hint" data-report-date-hint hidden>The date of the report in the sheet. It can't be changed here.</p>
                    <p class="rform-err" data-error-for="{{ $reportDate }}" hidden></p>
                </div>
                <div class="rform-field">
                    <label class="ifile-label" for="rform-{{ $replyDate }}">{{ $form->headingOf($replyDate) }}</label>
                    <input id="rform-{{ $replyDate }}" class="rform-input" type="date" name="{{ $replyDate }}"
                        min="{{ \App\Support\Responses\Forms\ResponseForm::FIRST_DATE }}" max="{{ $today }}" required data-reply-date-input>
                    <p class="rform-err" data-error-for="{{ $replyDate }}" hidden></p>
                </div>
            </div>

            {{-- The issues and the department's responses, one per row of the sheet. --}}
            <div class="rform-field">
                <p class="rrep-note" data-items-note hidden></p>
                <div class="rrep-head" aria-hidden="true">
                    <span></span>
                    <span>{{ $form->headingOf($issueColumn) }}</span>
                    <span>{{ $form->headingOf($responseColumn) }}</span>
                    <span></span>
                </div>
                <ol class="rrep-items" data-items>
                    <li class="rrep-empty">Choose the {{ $place }} and the report first.</li>
                </ol>
                <button type="button" class="ifile-btn rrep-add" data-add-item hidden>
                    <i data-lucide="plus" aria-hidden="true"></i>
                    <span data-add-label>Add another issue</span>
                </button>
                <p class="rform-err" data-error-for="items" hidden></p>
            </div>

            {{-- Evidence PDFs for the whole report (photos, statements or explanations). At least one. --}}
            <div class="rform-field">
                <span class="ifile-label">Evidence PDF (at least one)</span>
                <label class="rform-drop" for="rformEvidence">
                    <i data-lucide="file-plus" aria-hidden="true"></i>
                    <span>Choose PDF files</span>
                    <small>Up to {{ \App\Support\Responses\Forms\ResponseEvidence::MAX_FILES }} PDFs for the report, {{ \App\Support\Responses\Forms\ResponseEvidence::MAX_KB / 1024 }} MB each. A PDF can hold photos, a statement or an explanation.</small>
                </label>
                <input class="ifile-sr-only" id="rformEvidence" type="file" name="evidence[]" accept=".pdf,application/pdf" multiple data-evidence>
                <p class="rform-hint" data-evidence-had hidden></p>
                <p class="rform-err" data-evidence-error role="alert" hidden></p>
                <ul class="rform-files" data-evidence-list></ul>
                <p class="rform-err" data-error-for="evidence" hidden></p>
            </div>

            <ul class="ifile-notes">
                <li>A report already in the sheet keeps its issues as they are; the department writes or corrects the response to each, and can add issues of its own below. New PDFs are added to the report's evidence.</li>
                <li>The reply shows on this page straight away. It is also written into the latest file under Uploaded department responses, laid out like the sheet: {{ $import->repeatsReportColumns() ? 'the '.$form->headingOf('source_sr').', '.$form->headingOf('district').' and '.$form->headingOf($import->nameColumnName()).' on every row' : $form->headingOf($import->nameColumnName()).' once, merged down the report\'s rows' }}, and one issue per row, with links to the evidence PDFs in Evidence PDF 1, Evidence PDF 2, … columns.</li>
            </ul>

            <div class="ifile-actions">
                <button type="button" class="ifile-btn" data-file-dialog-close>Cancel</button>
                <button type="submit" class="ifile-btn ifile-btn--primary" data-rform-submit>Submit response</button>
            </div>
        </form>
    </dialog>

    @include('components.partials.response-form-styles')

    @once
        @push('styles')
        <style>
            .rrep-dialog { max-width: 860px; }

            .rrep-reports { margin: 0 0 14px; padding: 0; border: 0; }

            .rrep-reports label {
                display: flex;
                gap: 8px;
                align-items: flex-start;
                margin: 6px 0 0;
                padding: 8px 10px;
                font-size: 12.5px;
                border: 1px solid var(--border);
                border-radius: 8px;
                cursor: pointer;
            }

            .rrep-reports label:has(input:checked) { border-color: var(--primary); background: var(--primary-light); }

            .rrep-reports small { display: block; color: var(--muted); font-size: 11px; }

            .rrep-note { margin: 0 0 8px; padding: 8px 10px; font-size: 12px; background: var(--primary-light); border-radius: 8px; }

            .rrep-head,
            .rrep-items li {
                display: grid;
                grid-template-columns: 22px minmax(0, 1fr) minmax(0, 1.3fr) 30px;
                gap: 8px;
                align-items: start;
            }

            .rrep-head { padding: 0 0 4px; color: var(--muted); font-size: 11px; font-weight: 600; }

            .rrep-items { margin: 0; padding: 0; list-style: none; }

            .rrep-items li { padding: 8px 0; border-top: 1px solid var(--border); }

            .rrep-items li.rrep-empty { display: block; color: var(--muted); font-size: 12px; }

            .rrep-num { padding-top: 9px; color: var(--muted); font-size: 12px; text-align: center; }

            .rrep-locked {
                min-height: 38px;
                padding: 8px 10px;
                font-size: 12.5px;
                line-height: 1.5;
                white-space: pre-wrap;
                overflow-wrap: anywhere;
                background: var(--bg);
                border: 1px solid var(--border);
                border-radius: 8px;
            }

            .rrep-locked svg { width: 12px; height: 12px; margin-right: 4px; vertical-align: -1px; color: var(--muted); }

            .rrep-locked em { color: var(--muted); }

            .rrep-remove { padding: 6px; color: #A61B1B; background: none; border: 1px solid var(--border); border-radius: 8px; }

            .rrep-remove svg { width: 15px; height: 15px; }

            .rrep-add { margin-top: 8px; }

            @media (max-width: 640px) {
                .rrep-head { display: none; }
                .rrep-items li { grid-template-columns: 22px minmax(0, 1fr) 30px; }
                .rrep-items li > :nth-child(3) { grid-column: 2; }
            }
        </style>
        @endpush

        @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const form = document.querySelector('.rrep');

                if (! form) {
                    return;
                }

                // "institute" or "school", as the page calls the place a report is on.
                const place = form.dataset.place || 'institute';
                const codeWords = form.dataset.codeWords || 'EMIS code';
                const search = form.querySelector('[data-school-search]');
                const results = form.querySelector('[data-school-results]');
                const emis = form.querySelector('[data-school-emis]');
                const card = form.querySelector('[data-school-card]');
                const hint = form.querySelector('[data-school-hint]');
                const reportsBox = form.querySelector('[data-reports]');
                const reportOptions = form.querySelector('[data-report-options]');
                const reportDate = form.querySelector('[data-report-date-input]');
                const reportDateHint = form.querySelector('[data-report-date-hint]');
                const replyDate = form.querySelector('[data-reply-date-input]');
                const itemsList = form.querySelector('[data-items]');
                const itemsNote = form.querySelector('[data-items-note]');
                const addItem = form.querySelector('[data-add-item]');
                const evidenceHad = form.querySelector('[data-evidence-had]');
                const maxItems = Number(form.dataset.maxItems);
                const issueHeading = form.dataset.issueHeading;
                let timer = null;
                let found = [];
                let active = -1;
                let asked = 0;
                let reports = [];
                let report = null;
                let items = [];

                function el(tag, className, text) {
                    const node = document.createElement(tag);
                    if (className) node.className = className;
                    if (text !== undefined) node.textContent = text;
                    return node;
                }

                function icon(name) {
                    const i = el('i');
                    i.setAttribute('data-lucide', name);
                    i.setAttribute('aria-hidden', 'true');
                    return i;
                }

                function drawIcons() {
                    if (window.lucide) window.lucide.createIcons();
                }

                function day(iso) {
                    if (! iso) return '';
                    const d = new Date(iso + 'T00:00:00');
                    return d.getDate() + '-' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][d.getMonth()] + '-' + d.getFullYear();
                }

                /* The institute */

                function showResults(open) {
                    results.hidden = ! open;
                    search.setAttribute('aria-expanded', open ? 'true' : 'false');
                }

                function clearSchool() {
                    emis.value = '';
                    card.hidden = true;
                    hint.hidden = false;
                    reportsBox.hidden = true;
                    reportOptions.replaceChildren();
                    reports = [];
                    chooseReport(null);
                }

                function choose(school) {
                    emis.value = school.e;
                    search.value = school.n + ' – ' + school.e;
                    card.querySelector('[data-school-value="emis"]').textContent = school.e;
                    card.querySelector('[data-school-value="district"]').textContent = school.d || '—';
                    card.hidden = false;
                    hint.hidden = true;
                    showResults(false);
                    loadReports(school.e);
                }

                function render() {
                    results.replaceChildren();

                    if (found.length === 0) {
                        results.append(el('p', '', 'No ' + place + ' found. Try part of the name or the ' + codeWords + '.'));
                    }

                    found.forEach(function (school, index) {
                        const option = el('button', '', school.n + ' – ' + school.e);
                        option.type = 'button';
                        option.setAttribute('role', 'option');
                        option.setAttribute('aria-selected', index === active ? 'true' : 'false');
                        option.append(el('small', '', school.d));
                        option.addEventListener('mousedown', function (event) { event.preventDefault(); });
                        option.addEventListener('click', function () { choose(school); });
                        results.append(option);
                    });

                    showResults(true);
                }

                search.addEventListener('input', function () {
                    clearSchool();
                    clearTimeout(timer);
                    const term = search.value.trim();

                    if (term.length < 2) {
                        showResults(false);
                        return;
                    }

                    timer = setTimeout(function () {
                        const ask = ++asked;

                        fetch(form.dataset.schoolsUrl + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } })
                            .then(function (response) { return response.ok ? response.json() : []; })
                            .then(function (schools) {
                                if (ask !== asked) return;
                                found = schools;
                                active = -1;
                                render();
                            })
                            .catch(function () {});
                    }, 250);
                });

                search.addEventListener('keydown', function (event) {
                    if (results.hidden || found.length === 0) return;

                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        active = (active + (event.key === 'ArrowDown' ? 1 : found.length - 1)) % found.length;
                        render();
                    } else if (event.key === 'Enter' && active >= 0) {
                        event.preventDefault();
                        choose(found[active]);
                    } else if (event.key === 'Escape') {
                        event.stopPropagation();
                        showResults(false);
                    }
                });

                search.addEventListener('blur', function () { setTimeout(function () { showResults(false); }, 150); });

                /* Which report */

                function loadReports(code) {
                    reportOptions.replaceChildren(el('p', 'rform-hint', 'Looking for this ' + place + '\'s reports in the sheet…'));
                    reportsBox.hidden = false;

                    fetch(form.dataset.reportsUrl + '?e=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } })
                        .then(function (response) { return response.ok ? response.json() : []; })
                        .then(function (list) {
                            if (emis.value !== code) return;
                            reports = list;
                            drawReports();
                        })
                        .catch(function () {
                            reportOptions.replaceChildren(el('p', 'rform-err', 'The ' + place + '\'s reports could not be loaded. Choose the ' + place + ' again.'));
                        });
                }

                function option(value, title, detail) {
                    const label = el('label');
                    const radio = el('input');
                    radio.type = 'radio';
                    radio.name = 'report';
                    radio.value = value;
                    radio.addEventListener('change', function () {
                        chooseReport(value === 'new' ? 'new' : reports.find(function (r) { return r.key === value; }));
                    });
                    const text = el('span', '', title);
                    if (detail) text.append(el('small', '', detail));
                    label.append(radio, text);
                    return label;
                }

                function drawReports() {
                    reportOptions.replaceChildren();

                    reports.forEach(function (r) {
                        const issues = r.items.length + (r.items.length === 1 ? ' issue' : ' issues');
                        reportOptions.append(option(r.key, 'SMU report of ' + (r.date ? day(r.date) : 'an unknown date') + (r.sr ? ' (Sr. ' + r.sr + ')' : ''),
                            'In the sheet: ' + issues + (r.replied ? ', response dated ' + day(r.replied) : ', no response date') + (r.pdfs ? ', ' + r.pdfs + (r.pdfs === 1 ? ' PDF' : ' PDFs') : '') + (r.photos ? ', ' + r.photos + (r.photos === 1 ? ' photo' : ' photos') : '')));
                    });

                    reportOptions.append(option('new', 'A new report, not in the sheet yet', 'Type each issue from SMU\'s report and the department\'s response to it.'));

                    if (reports.length === 0) {
                        reportOptions.querySelector('input').checked = true;
                        chooseReport('new');
                    } else {
                        chooseReport(null);
                    }
                }

                function chooseReport(choice) {
                    report = choice;
                    items = [];

                    if (choice === null) {
                        reportDate.disabled = false;
                        reportDate.readOnly = false;
                        reportDateHint.hidden = true;
                        itemsNote.hidden = true;
                        addItem.hidden = true;
                        drawItems();
                        return;
                    }

                    if (choice === 'new') {
                        reportDate.readOnly = false;
                        reportDate.disabled = false;
                        reportDate.value = '';
                        reportDateHint.hidden = true;
                        itemsNote.textContent = 'A new report: type each issue from SMU\'s report, and the department\'s response next to it.';
                        items.push({ issue: '', response: '', locked: false });
                    } else {
                        reportDate.value = choice.date || '';
                        reportDate.readOnly = true;
                        reportDateHint.hidden = false;
                        itemsNote.textContent = 'The ' + (choice.items.length === 1 ? 'issue is' : choice.items.length + ' issues are') + ' copied from the sheet and locked. Write or correct the response to each. Issues the department raises itself can be added below.';
                        choice.items.forEach(function (item) { items.push({ issue: item.issue, response: item.response, locked: true }); });
                        evidenceHad.textContent = choice.pdfs ? 'This report already has ' + choice.pdfs + (choice.pdfs === 1 ? ' evidence PDF' : ' evidence PDFs') + '; new ones are added to them.' : '';
                    }

                    evidenceHad.hidden = ! (choice !== 'new' && choice.pdfs);
                    replyDate.min = reportDate.value || reportDate.min;
                    itemsNote.hidden = false;
                    addItem.hidden = false;
                    drawItems();
                }

                reportDate.addEventListener('change', function () { replyDate.min = reportDate.value || reportDate.min; });

                /* Issues and responses */

                function textarea(name, value, placeholder, label) {
                    const box = el('textarea', 'rform-input');
                    box.name = name;
                    box.value = value;
                    box.rows = 3;
                    box.maxLength = 60000;
                    box.placeholder = placeholder;
                    box.setAttribute('aria-label', label);
                    return box;
                }

                function drawItems() {
                    itemsList.replaceChildren();

                    if (report === null) {
                        itemsList.append(el('li', 'rrep-empty', 'Choose the ' + place + ' and the report first.'));
                        return;
                    }

                    items.forEach(function (item, index) {
                        const row = el('li');
                        row.append(el('span', 'rrep-num', String(index + 1)));

                        const issueCell = el('div');
                        if (item.locked) {
                            const locked = el('div', 'rrep-locked');
                            locked.append(icon('lock'));
                            if (item.issue.trim() === '') {
                                locked.append(el('em', '', 'No issue on this row (a further response)'));
                            } else {
                                locked.append(document.createTextNode(item.issue));
                            }
                            issueCell.append(locked);
                        } else {
                            const box = textarea('items[' + index + '][issue]', item.issue, issueHeading, issueHeading + ' ' + (index + 1));
                            box.addEventListener('input', function () { item.issue = box.value; clearError('items.' + index + '.issue'); });
                            issueCell.append(box);
                        }
                        const issueError = el('p', 'rform-err');
                        issueError.dataset.errorFor = 'items.' + index + '.issue';
                        issueError.hidden = true;
                        issueCell.append(issueError);

                        const responseCell = el('div');
                        const answer = textarea('items[' + index + '][response]', item.response, 'The department\'s response', form.dataset.responseHeading + ' to issue ' + (index + 1));
                        answer.addEventListener('input', function () { item.response = answer.value; clearError('items.' + index + '.response'); });
                        const responseError = el('p', 'rform-err');
                        responseError.dataset.errorFor = 'items.' + index + '.response';
                        responseError.hidden = true;
                        responseCell.append(answer, responseError);

                        row.append(issueCell, responseCell);

                        if (item.locked) {
                            row.append(el('span'));
                        } else {
                            const remove = el('button', 'rrep-remove');
                            remove.type = 'button';
                            remove.setAttribute('aria-label', 'Remove issue ' + (index + 1));
                            remove.append(icon('trash-2'));
                            remove.addEventListener('click', function () {
                                items.splice(index, 1);
                                if (items.length === 0) items.push({ issue: '', response: '', locked: false });
                                drawItems();
                            });
                            row.append(remove);
                        }

                        itemsList.append(row);
                    });

                    addItem.disabled = items.length >= maxItems;
                    drawIcons();
                }

                addItem.addEventListener('click', function () {
                    if (report === null || items.length >= maxItems) return;
                    items.push({ issue: '', response: '', locked: false });
                    drawItems();
                    const boxes = itemsList.querySelectorAll('textarea');
                    boxes[boxes.length - 2].focus();
                });

                /* Evidence PDFs */

                const picker = form.querySelector('[data-evidence]');
                const list = form.querySelector('[data-evidence-list]');
                const fileError = form.querySelector('[data-evidence-error]');
                const maxFiles = Number(form.dataset.maxFiles);
                const maxBytes = Number(form.dataset.maxKb) * 1024;
                let chosen = [];

                function sizeOf(bytes) {
                    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
                }

                function sync() {
                    const transfer = new DataTransfer();
                    chosen.forEach(function (file) { transfer.items.add(file); });
                    picker.files = transfer.files;

                    list.replaceChildren();
                    chosen.forEach(function (file, index) {
                        const item = el('li');
                        const name = el('span', '', file.name);
                        name.title = file.name;
                        const remove = el('button', '', 'Remove');
                        remove.type = 'button';
                        remove.setAttribute('aria-label', 'Remove ' + file.name);
                        remove.addEventListener('click', function () { chosen.splice(index, 1); sync(); });
                        item.append(name, el('small', '', sizeOf(file.size)), remove);
                        list.append(item);
                    });
                }

                picker.addEventListener('change', function () {
                    const refused = [];

                    Array.from(picker.files).forEach(function (file) {
                        if (! /\.pdf$/i.test(file.name)) {
                            refused.push(file.name + ' is not a PDF file');
                        } else if (file.size > maxBytes) {
                            refused.push(file.name + ' is larger than ' + (maxBytes / 1048576) + ' MB');
                        } else if (chosen.length >= maxFiles) {
                            refused.push(file.name + ' was not added: at most ' + maxFiles + ' PDFs');
                        } else if (! chosen.some(function (kept) { return kept.name === file.name && kept.size === file.size; })) {
                            chosen.push(file);
                        }
                    });

                    fileError.hidden = refused.length === 0;
                    fileError.textContent = refused.join('. ') + (refused.length ? '.' : '');
                    clearError('evidence');
                    sync();
                });

                /* Sending: in the background, so problems show here and nothing typed is lost. */

                const summary = form.querySelector('[data-rform-summary]');
                const submit = form.querySelector('[data-rform-submit]');

                function busy(on) {
                    submit.disabled = on;
                    submit.textContent = on ? 'Submitting…' : 'Submit response';
                }

                function clearError(key) {
                    const slot = form.querySelector('[data-error-for="' + key + '"]');
                    if (slot) {
                        slot.hidden = true;
                        slot.textContent = '';
                    }
                }

                function clearErrors() {
                    summary.hidden = true;
                    summary.replaceChildren();
                    form.querySelectorAll('[data-error-for]').forEach(function (slot) {
                        slot.hidden = true;
                        slot.textContent = '';
                    });
                }

                // errors: { field: [message, …] }; "items.2.response" has its own place, "evidence.0" goes with "evidence".
                function showErrors(errors) {
                    const messages = [];

                    Object.keys(errors).forEach(function (key) {
                        const texts = [].concat(errors[key]);
                        const slot = form.querySelector('[data-error-for="' + key + '"]') || form.querySelector('[data-error-for="' + key.split('.')[0] + '"]');

                        texts.forEach(function (message) {
                            if (messages.indexOf(message) === -1) messages.push(message);
                        });

                        if (slot && slot.hidden) {
                            slot.textContent = texts[0];
                            slot.hidden = false;
                        }
                    });

                    const ul = el('ul');
                    messages.forEach(function (message) { ul.append(el('li', '', message)); });
                    summary.replaceChildren(
                        document.createTextNode(messages.length === 1 ? 'The reply was not saved. Please correct this:' : 'The reply was not saved. Please correct these:'),
                        ul
                    );
                    summary.hidden = false;
                    summary.scrollIntoView({ block: 'start', behavior: 'smooth' });
                }

                function goTo(url) {
                    const target = new URL(url, window.location.href);

                    if (target.pathname + target.search === window.location.pathname + window.location.search) {
                        window.location.hash = target.hash;
                        window.location.reload();
                    } else {
                        window.location.assign(target.href);
                    }
                }

                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    clearErrors();

                    const missing = {};
                    if (emis.value === '') missing.emis_code = ['Choose the ' + place + ': search for it by its name or ' + codeWords + '.'];
                    else if (report === null) missing.report = ['Choose which SMU report this reply is for.'];
                    items.forEach(function (item, index) {
                        if (! item.locked && item.issue.trim() === '') missing['items.' + index + '.issue'] = ['Write issue ' + (index + 1) + '.'];
                        if (item.response.trim() === '') missing['items.' + index + '.response'] = ['Write the department\'s response to issue ' + (index + 1) + '.'];
                    });
                    if (chosen.length === 0) missing.evidence = ['Attach at least one PDF as evidence.'];

                    if (Object.keys(missing).length > 0) {
                        showErrors(missing);
                        return;
                    }

                    busy(true);
                    const data = new FormData(form);

                    // A report already in the sheet: its date is the sheet's.
                    if (report !== 'new') data.delete(form.dataset.reportDate);

                    fetch(form.action, {
                        method: 'POST',
                        body: data,
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    })
                        .then(function (response) {
                            return response.json().catch(function () { return null; }).then(function (result) {
                                if (response.ok && result && result.redirect) {
                                    goTo(result.redirect);
                                    return;
                                }

                                busy(false);

                                if (response.status === 422 && result && result.errors) {
                                    showErrors(result.errors);
                                } else if (response.status === 413) {
                                    showErrors({ form: ['The PDFs are too large to send together. Attach fewer or smaller PDFs.'] });
                                } else if (response.status === 419) {
                                    showErrors({ form: ['This page has been open too long. Reload the page, then submit again.'] });
                                } else if (response.status === 403) {
                                    showErrors({ form: ['You are not allowed to submit replies on this page.'] });
                                } else {
                                    showErrors({ form: ['The reply could not be saved. Please try again.'] });
                                }
                            });
                        })
                        .catch(function () {
                            busy(false);
                            showErrors({ form: ['The reply could not be sent. Check the internet connection and try again.'] });
                        });
                });

                window.addEventListener('pageshow', function () { busy(false); });
            });
        </script>
        @endpush
    @endonce
@endif
