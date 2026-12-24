@props(['initiative'])

@php
    // The Submit response button and window for an initiative whose department can reply on the page
    // (config/response_forms.php). A submitted reply is saved and written into the latest uploaded response
    // file. Placed among the upload buttons (x-initiative-files), whose script opens and closes the window
    // like theirs. Other pages show nothing.
    $form = \App\Support\Responses\Forms\ResponseForm::for($initiative);
    $canSubmit = $form !== null && (auth()->user()?->can('submitResponse', $initiative) ?? false);
    $bag = $errors->getBag('responseForm');
    $fields = $form?->fields() ?? [];
    $headingOf = fn (string $kind) => collect($fields)->first(fn ($field) => $field['kind'] === $kind)['heading'] ?? null;
    $columnOf = fn (string $kind) => collect($fields)->search(fn ($field) => $field['kind'] === $kind);
    $emisColumn = $columnOf('emis');
    // A report over several rows has its own window (x-response-report-form).
    $isReport = $form instanceof \App\Support\Responses\Forms\ReportResponseForm;
    $oldSchool = ! $isReport && $canSubmit && $emisColumn && old($emisColumn) ? $form->findSchool((string) old($emisColumn)) : null;
    $today = now('Asia/Karachi')->toDateString();
@endphp

@if ($isReport)
    <x-response-report-form :initiative="$initiative" />
@elseif ($form !== null)
    @if ($canSubmit)
        <button type="button" class="ifile-btn" data-file-dialog="responseFormDialog">
            <i data-lucide="send" aria-hidden="true"></i>
            Submit response
        </button>
    @endif

    @if ($canSubmit)
        <dialog class="ifile-dialog rform-dialog" id="responseFormDialog" aria-labelledby="responseFormTitle" @if ($bag->any()) data-open-on-load @endif>
            <div class="ifile-dialog-header">
                <div>
                    <h4 id="responseFormTitle">Submit department response</h4>
                    <p>The reply as it would be written on the response sheet. Every field and at least one evidence PDF are needed.</p>
                </div>
                <button type="button" class="ifile-dialog-close" data-file-dialog-close aria-label="Close">
                    <i data-lucide="x" aria-hidden="true"></i>
                </button>
            </div>

            <form
                class="rform"
                method="POST"
                action="{{ route('initiatives.responses.store', $initiative) }}"
                enctype="multipart/form-data"
                data-schools-url="{{ route('initiatives.responses.schools', $initiative) }}"
                data-max-files="{{ \App\Support\Responses\Forms\ResponseEvidence::MAX_FILES }}"
                data-max-kb="{{ \App\Support\Responses\Forms\ResponseEvidence::MAX_KB }}"
            >
                @csrf

                {{-- What stopped the reply being saved. Filled in by the script when the form is sent in the background. --}}
                <div class="ifile-error" role="alert" data-rform-summary @unless ($bag->any()) hidden @endunless>
                    @if ($bag->any())
                        {{ $bag->count() === 1 ? 'The reply was not saved. Please correct this:' : 'The reply was not saved. Please correct these:' }}
                        <ul>
                            @foreach (array_unique($bag->all()) as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                {{-- The school: found by its EMIS code or name, which fills in its district and name. --}}
                <div class="rform-field">
                    <label class="ifile-label" for="rformSchool">{{ $headingOf('emis') }} or {{ $headingOf('name') ?? 'school name' }}</label>
                    <div class="rform-search">
                        <input
                            id="rformSchool"
                            class="rform-input"
                            type="search"
                            autocomplete="off"
                            placeholder="Type an EMIS code or school name"
                            role="combobox"
                            aria-autocomplete="list"
                            aria-expanded="false"
                            aria-controls="rformResults"
                            value="{{ $oldSchool ? $oldSchool['e'].' – '.$oldSchool['n'] : '' }}"
                            data-school-search
                        >
                        <div class="rform-results" id="rformResults" role="listbox" hidden data-school-results></div>
                    </div>
                    <input type="hidden" name="{{ $emisColumn }}" value="{{ $oldSchool['e'] ?? '' }}" data-school-emis>
                    <p class="rform-hint" data-school-hint>Choose the school from the list that appears as you type.</p>

                    <dl class="rform-school" data-school-card @unless ($oldSchool) hidden @endunless>
                        @foreach ($fields as $column => $field)
                            @if (in_array($field['kind'], ['emis', 'name', 'district'], true))
                                <div>
                                    <dt>{{ $field['heading'] }}</dt>
                                    <dd data-school-value="{{ $field['kind'] }}">{{ $oldSchool[['emis' => 'e', 'name' => 'n', 'district' => 'd'][$field['kind']]] ?? '' }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                    <p class="rform-err" data-error-for="{{ $emisColumn }}" @unless ($bag->has($emisColumn)) hidden @endunless>{{ $bag->first($emisColumn) }}</p>
                </div>

                {{-- The rest of the response sheet's fields, under its own headings and in its order. --}}
                <div class="rform-grid">
                    @foreach ($fields as $column => $field)
                        @continue(in_array($field['kind'], ['emis', 'name', 'district'], true))

                        <div class="rform-field {{ $field['kind'] === 'date' ? '' : 'rform-wide' }}">
                            <label class="ifile-label" for="rform-{{ $column }}">{{ $field['heading'] }}</label>
                            @if ($field['kind'] === 'date')
                                <input
                                    id="rform-{{ $column }}"
                                    class="rform-input"
                                    type="date"
                                    name="{{ $column }}"
                                    value="{{ old($column) }}"
                                    min="{{ \App\Support\Responses\Forms\ResponseForm::FIRST_DATE }}"
                                    max="{{ $today }}"
                                    required
                                    @isset($field['after']) data-not-before="rform-{{ $field['after'] }}" @endisset
                                >
                            @else
                                <textarea id="rform-{{ $column }}" class="rform-input" name="{{ $column }}" rows="{{ $field['kind'] === 'response' ? 5 : 3 }}" maxlength="60000" required>{{ old($column) }}</textarea>
                            @endif
                            <p class="rform-err" data-error-for="{{ $column }}" @unless ($bag->has($column)) hidden @endunless>{{ $bag->first($column) }}</p>
                        </div>
                    @endforeach
                </div>

                {{-- Evidence PDFs (photos, statements or explanations): chosen in one go or a few at a time, each shown
                     with a Remove button. At least one. --}}
                <div class="rform-field">
                    <span class="ifile-label">Evidence PDF (at least one)</span>
                    <label class="rform-drop" for="rformEvidence">
                        <i data-lucide="file-plus" aria-hidden="true"></i>
                        <span>Choose PDF files</span>
                        <small>Up to {{ \App\Support\Responses\Forms\ResponseEvidence::MAX_FILES }} PDFs, {{ \App\Support\Responses\Forms\ResponseEvidence::MAX_KB / 1024 }} MB each. A PDF can hold photos, a statement or an explanation.</small>
                    </label>
                    <input class="ifile-sr-only" id="rformEvidence" type="file" name="evidence[]" accept=".pdf,application/pdf" multiple data-evidence>
                    <p class="rform-err" data-evidence-error role="alert" hidden></p>
                    <ul class="rform-files" data-evidence-list></ul>
                    <p class="rform-err" data-error-for="evidence" @unless ($bag->has('evidence') || $bag->has('evidence.*')) hidden @endunless>{{ $bag->first('evidence') ?: $bag->first('evidence.*') }}</p>
                </div>

                <ul class="ifile-notes">
                    <li>Submitting again for the same school and {{ $form->fields()[$form->import()->keyDateColumn()]['heading'] }} updates that reply instead of adding a second one. New PDFs are added to it.</li>
                    <li>The reply shows on this page straight away. It is also written into the latest file under Uploaded department responses (a new row at the end, or its own row updated), with links to its evidence PDFs in Evidence PDF 1, Evidence PDF 2, … columns.</li>
                </ul>

                <div class="ifile-actions">
                    <button type="button" class="ifile-btn" data-file-dialog-close>Cancel</button>
                    <button type="submit" class="ifile-btn ifile-btn--primary" data-rform-submit>Submit response</button>
                </div>
            </form>
        </dialog>
    @endif

    @once
        @include('components.partials.response-form-styles')


        @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const form = document.querySelector('.rform');

                if (! form) {
                    return;
                }

                const search = form.querySelector('[data-school-search]');
                const results = form.querySelector('[data-school-results]');
                const emis = form.querySelector('[data-school-emis]');
                const card = form.querySelector('[data-school-card]');
                const hint = form.querySelector('[data-school-hint]');
                let timer = null;
                let found = [];
                let active = -1;
                let asked = 0;

                function showResults(open) {
                    results.hidden = ! open;
                    search.setAttribute('aria-expanded', open ? 'true' : 'false');
                }

                function choose(school) {
                    emis.value = school.e;
                    search.value = school.e + ' – ' + school.n;
                    card.querySelector('[data-school-value="emis"]').textContent = school.e;
                    const name = card.querySelector('[data-school-value="name"]');
                    const district = card.querySelector('[data-school-value="district"]');
                    if (name) name.textContent = school.n || '—';
                    if (district) district.textContent = school.d || '—';
                    card.hidden = false;
                    hint.hidden = true;
                    showResults(false);
                }

                function render() {
                    results.replaceChildren();

                    if (found.length === 0) {
                        const none = document.createElement('p');
                        none.textContent = 'No school found. Check the EMIS code or try part of the name.';
                        results.append(none);
                    }

                    found.forEach(function (school, index) {
                        const option = document.createElement('button');
                        option.type = 'button';
                        option.setAttribute('role', 'option');
                        option.setAttribute('aria-selected', index === active ? 'true' : 'false');
                        option.textContent = school.e + ' – ' + school.n;
                        const where = document.createElement('small');
                        where.textContent = school.d;
                        option.append(where);
                        option.addEventListener('mousedown', function (event) { event.preventDefault(); });
                        option.addEventListener('click', function () { choose(school); });
                        results.append(option);
                    });

                    showResults(true);
                }

                search.addEventListener('input', function () {
                    // Typing again clears the chosen school until a new one is picked.
                    emis.value = '';
                    card.hidden = true;
                    hint.hidden = false;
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
                                // Only the latest search counts.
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

                // A reply date can't be before the date of the report it answers.
                form.querySelectorAll('[data-not-before]').forEach(function (input) {
                    const earlier = document.getElementById(input.dataset.notBefore);
                    if (! earlier) return;
                    const update = function () { input.min = earlier.value || earlier.min; };
                    earlier.addEventListener('change', update);
                    update();
                });

                // Evidence PDFs are kept in a list that more can be added to, each with a Remove button.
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
                        const item = document.createElement('li');
                        const name = document.createElement('span');
                        name.textContent = file.name;
                        name.title = file.name;
                        const size = document.createElement('small');
                        size.textContent = sizeOf(file.size);
                        const remove = document.createElement('button');
                        remove.type = 'button';
                        remove.textContent = 'Remove';
                        remove.setAttribute('aria-label', 'Remove ' + file.name);
                        remove.addEventListener('click', function () {
                            chosen.splice(index, 1);
                            sync();
                        });
                        item.append(name, size, remove);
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
                    sync();
                });

                // Sending: in the background, so any problem shows here in the window and nothing typed is lost.
                // Only a saved reply reloads the page, to show it and the saved message.
                const summary = form.querySelector('[data-rform-summary]');
                const submit = form.querySelector('[data-rform-submit]');

                function busy(on) {
                    submit.disabled = on;
                    submit.textContent = on ? 'Submitting…' : 'Submit response';
                }

                function clearErrors() {
                    summary.hidden = true;
                    summary.replaceChildren();
                    form.querySelectorAll('[data-error-for]').forEach(function (slot) {
                        slot.hidden = true;
                        slot.textContent = '';
                    });
                }

                // errors: { field: [message, …] }, as Laravel sends them ("evidence.0" belongs to "evidence").
                function showErrors(errors) {
                    const messages = [];

                    Object.keys(errors).forEach(function (key) {
                        const list = [].concat(errors[key]);
                        const slot = form.querySelector('[data-error-for="' + key.split('.')[0] + '"]');

                        list.forEach(function (message) {
                            if (messages.indexOf(message) === -1) messages.push(message);
                        });

                        if (slot && slot.hidden) {
                            slot.textContent = list[0];
                            slot.hidden = false;
                        }
                    });

                    const ul = document.createElement('ul');
                    messages.forEach(function (message) {
                        const li = document.createElement('li');
                        li.textContent = message;
                        ul.append(li);
                    });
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
                    if (emis.value === '') missing[emis.name] = ['Choose the school: search for it by its EMIS code or name.'];
                    if (chosen.length === 0) missing.evidence = ['Attach at least one PDF as evidence.'];

                    if (Object.keys(missing).length > 0) {
                        showErrors(missing);
                        return;
                    }

                    busy(true);

                    fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    })
                        .then(function (response) {
                            return response.json().catch(function () { return null; }).then(function (data) {
                                if (response.ok && data && data.redirect) {
                                    goTo(data.redirect);
                                    return;
                                }

                                busy(false);

                                if (response.status === 422 && data && data.errors) {
                                    showErrors(data.errors);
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

                // Coming back with the browser's Back button must not leave the button stuck.
                window.addEventListener('pageshow', function () { busy(false); });
            });
        </script>
        @endpush
    @endonce
@endif
