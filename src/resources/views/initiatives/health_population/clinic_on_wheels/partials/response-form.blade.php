@php
    // The Submit response button and window (department users): the department picks the district and the visit
    // report it is replying to, reads SMU's observation, and writes its response with the action status and at least
    // one evidence PDF (ClinicOnWheelsResponseForm). The upload buttons' script opens and closes the window like theirs.
    $cowForm = \App\Support\Responses\Forms\ResponseForm::for($initiative);
    $cowCanSubmit = $cowForm instanceof \App\Support\Responses\Forms\ClinicOnWheelsResponseForm
        && (auth()->user()?->can('submitResponse', $initiative) ?? false);
    $cowBag = $errors->getBag('cowResponseForm');
    $cowMax = \App\Support\Responses\Forms\ResponseEvidence::MAX_FILES;
    $cowMaxKb = \App\Support\Responses\Forms\ResponseEvidence::MAX_KB;
@endphp

{{-- Also styles the evidence links shown on the page, for everyone. --}}
@include('components.partials.response-form-styles')

@if ($cowCanSubmit)
    <button type="button" class="ifile-btn" data-file-dialog="cowResponseDialog">
        <i data-lucide="send" aria-hidden="true"></i>
        Submit response
    </button>

    <dialog class="ifile-dialog rform-dialog" id="cowResponseDialog" aria-labelledby="cowResponseTitle" @if ($cowBag->any()) data-open-on-load @endif>
        <div class="ifile-dialog-header">
            <div>
                <h4 id="cowResponseTitle">Submit department response</h4>
                <p>Choose the SMU visit report you are replying to, then write the response as it would be written on the response sheet. Every field and at least one evidence PDF are needed.</p>
            </div>
            <button type="button" class="ifile-dialog-close" data-file-dialog-close aria-label="Close">
                <i data-lucide="x" aria-hidden="true"></i>
            </button>
        </div>

        <form
            class="rform"
            id="cowResponseForm"
            method="POST"
            action="{{ route('initiatives.clinic-on-wheels.responses.store', $initiative) }}"
            enctype="multipart/form-data"
            data-reports-url="{{ route('initiatives.clinic-on-wheels.responses.reports', $initiative) }}"
            data-max-files="{{ $cowMax }}"
            data-max-kb="{{ $cowMaxKb }}"
            data-old-visit="{{ old('visit') }}"
        >
            @csrf

            {{-- What stopped the reply being saved. Filled in by the script when the form is sent in the background. --}}
            <div class="ifile-error" role="alert" data-rform-summary @unless ($cowBag->any()) hidden @endunless>
                @if ($cowBag->any())
                    {{ $cowBag->count() === 1 ? 'The reply was not saved. Please correct this:' : 'The reply was not saved. Please correct these:' }}
                    <ul>
                        @foreach (array_unique($cowBag->all()) as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="rform-grid">
                <div class="rform-field">
                    <label class="ifile-label" for="cowDistrict">District</label>
                    <select id="cowDistrict" class="rform-input" name="district" required data-cow-district>
                        <option value="">Choose the district</option>
                        @foreach ($cowForm->districts() as $district)
                            <option @selected(old('district') === $district)>{{ $district }}</option>
                        @endforeach
                    </select>
                    <p class="rform-err" data-error-for="district" @unless ($cowBag->has('district')) hidden @endunless>{{ $cowBag->first('district') }}</p>
                </div>

                <div class="rform-field">
                    <label class="ifile-label" for="cowVisit">SMU visit report</label>
                    <select id="cowVisit" class="rform-input" name="visit" required disabled data-cow-visit>
                        <option value="">Choose the district first</option>
                    </select>
                    <p class="rform-err" data-error-for="visit" @unless ($cowBag->has('visit')) hidden @endunless>{{ $cowBag->first('visit') }}</p>
                </div>
            </div>

            {{-- The report as SMU sent it, from the response file. --}}
            <dl class="rform-school cow-report" data-cow-report hidden>
                <div><dt>COW Location | Vehicle Number</dt><dd data-cow="lv"></dd></div>
                <div><dt>Action Status now</dt><dd data-cow="now"></dd></div>
                <div class="rform-wide"><dt>On-Ground Observations</dt><dd data-cow="o"></dd></div>
                <div class="rform-wide" data-cow-saved hidden><dt>Saved so far</dt><dd data-cow="saved"></dd></div>
            </dl>

            <div class="rform-grid">
                <div class="rform-field rform-wide">
                    <label class="ifile-label" for="cowResponse">Department Response</label>
                    <textarea id="cowResponse" class="rform-input" name="department_response" rows="6" maxlength="60000" required>{{ old('department_response') }}</textarea>
                    <p class="rform-err" data-error-for="department_response" @unless ($cowBag->has('department_response')) hidden @endunless>{{ $cowBag->first('department_response') }}</p>
                </div>

                <div class="rform-field">
                    <label class="ifile-label" for="cowStatus">Action Status</label>
                    <select id="cowStatus" class="rform-input" name="action_status" required>
                        <option value="">Choose the action status</option>
                        @foreach (\App\Support\Responses\Forms\ClinicOnWheelsResponseForm::STATUSES as $status)
                            <option @selected(old('action_status') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                    <p class="rform-err" data-error-for="action_status" @unless ($cowBag->has('action_status')) hidden @endunless>{{ $cowBag->first('action_status') }}</p>
                </div>
            </div>

            {{-- Evidence PDFs (photos, statements or explanations): chosen in one go or a few at a time, each shown with a
                 Remove button. At least one. --}}
            <div class="rform-field">
                <span class="ifile-label">Evidence PDF (at least one)</span>
                <label class="rform-drop" for="cowEvidence">
                    <i data-lucide="file-plus" aria-hidden="true"></i>
                    <span>Choose PDF files</span>
                    <small>Up to {{ $cowMax }} PDFs, {{ $cowMaxKb / 1024 }} MB each. A PDF can hold photos, a statement or an explanation.</small>
                </label>
                <input class="ifile-sr-only" id="cowEvidence" type="file" name="evidence[]" accept=".pdf,application/pdf" multiple data-evidence>
                <p class="rform-err" data-evidence-error role="alert" hidden></p>
                <ul class="rform-files" data-evidence-list></ul>
                <p class="rform-err" data-error-for="evidence" @unless ($cowBag->has('evidence') || $cowBag->has('evidence.*')) hidden @endunless>{{ $cowBag->first('evidence') ?: $cowBag->first('evidence.*') }}</p>
            </div>

            <ul class="ifile-notes">
                <li>Only visit reports already in the department's response file can be answered. Submitting again for the same visit updates its reply; new PDFs are added to it.</li>
                <li>The reply shows on this page straight away. It is also written into the latest file under Uploaded department responses, on the visit's own row, with links to its evidence PDFs in Evidence PDF 1, Evidence PDF 2, … columns.</li>
            </ul>

            <div class="ifile-actions">
                <button type="button" class="ifile-btn" data-file-dialog-close>Cancel</button>
                <button type="submit" class="ifile-btn ifile-btn--primary" data-rform-submit>Submit response</button>
            </div>
        </form>
    </dialog>

    @push('styles')
    <style>
        .cow-report { margin-top: 0; }
        .cow-report dd { white-space: pre-line; overflow-wrap: anywhere; }
    </style>
    @endpush

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('cowResponseForm');

            if (! form) {
                return;
            }

            const district = form.querySelector('[data-cow-district]');
            const visit = form.querySelector('[data-cow-visit]');
            const report = form.querySelector('[data-cow-report]');
            const response = document.getElementById('cowResponse');
            const status = document.getElementById('cowStatus');
            let asked = 0;
            // The saved reply put in the fields for the visit chosen.
            let shown = { response: '', status: '' };
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

            function day(iso) {
                if (! iso) return 'Date not on file';
                const p = iso.split('-');
                return Number(p[2]) + ' ' + months[Number(p[1]) - 1] + ' ' + p[0];
            }

            function fill(key, text) {
                report.querySelector('[data-cow="' + key + '"]').textContent = text || '—';
            }

            // The chosen report, fetched when it is chosen: SMU's observation, and the reply saved so far, which the
            // department can correct.
            function showReport() {
                const wanted = visit.value;
                const problem = form.querySelector('[data-error-for="visit"]');
                report.hidden = true;
                problem.hidden = true;

                // A saved reply shown for another visit goes, unless it was changed; it is not this visit's reply.
                if (response.value === shown.response) response.value = '';
                if (status.value === shown.status) status.value = '';
                shown = { response: '', status: '' };

                if (! wanted) {
                    return;
                }

                get({ district: district.value, visit: wanted }).then(function (chosen) {
                    if (! chosen || visit.value !== wanted) return;

                    fill('lv', chosen.lv);
                    fill('now', chosen.now);
                    fill('o', chosen.o);
                    const saved = report.querySelector('[data-cow-saved]');
                    saved.hidden = ! chosen.x && ! chosen.s;
                    fill('saved', [chosen.s, chosen.x].filter(Boolean).join(': ') + (chosen.pd ? ' (' + chosen.pd + ' PDF' + (chosen.pd === 1 ? '' : 's') + ')' : ''));
                    report.hidden = false;

                    if (chosen.x && response.value.trim() === '') {
                        response.value = chosen.x;
                        shown.response = response.value;
                    }
                    if (chosen.s && status.value === '' && Array.from(status.options).some(function (o) { return o.value === chosen.s; })) {
                        status.value = shown.status = chosen.s;
                    }
                }).catch(function () {
                    if (visit.value !== wanted) return;
                    problem.textContent = 'The visit report could not be loaded. Choose it again.';
                    problem.hidden = false;
                });
            }

            function get(query) {
                return fetch(form.dataset.reportsUrl + '?' + new URLSearchParams(query), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { if (! r.ok) throw new Error('The visit reports failed to load: ' + r.status); return r.json(); });
            }

            function loadReports(keep) {
                const ask = ++asked;
                visit.replaceChildren(new Option(district.value ? 'Loading the visit reports…' : 'Choose the district first', ''));
                visit.disabled = true;
                report.hidden = true;

                if (! district.value) {
                    return;
                }

                get({ district: district.value })
                    .then(function (list) {
                        if (ask !== asked) return;
                        visit.replaceChildren(new Option(list.length ? 'Choose the visit report' : 'No visit report for this district', ''));
                        list.forEach(function (r) {
                            const now = { F: ' · answered', P: ' · partly answered', I: ' · no issue reported' }[r.s] || ' · no response yet';
                            visit.append(new Option(day(r.dt) + ' – ' + (r.loc || 'place not written') + now, r.t));
                        });
                        visit.disabled = list.length === 0;

                        if (keep && list.some(function (r) { return r.t === keep; })) {
                            visit.value = keep;
                            showReport();
                        }
                    })
                    .catch(function () {
                        if (ask !== asked) return;
                        visit.replaceChildren(new Option('The visit reports could not be loaded. Choose the district again.', ''));
                    });
            }

            district.addEventListener('change', function () { loadReports(''); });
            visit.addEventListener('change', showReport);

            if (district.value) {
                loadReports(form.dataset.oldVisit);
            }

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
                    const found = [].concat(errors[key]);
                    const slot = form.querySelector('[data-error-for="' + key.split('.')[0] + '"]');

                    found.forEach(function (message) {
                        if (messages.indexOf(message) === -1) messages.push(message);
                    });

                    if (slot && slot.hidden) {
                        slot.textContent = found[0];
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
                if (! district.value) missing.district = ['Choose the district.'];
                else if (! visit.value) missing.visit = ['Choose the visit report you are replying to.'];
                if (response.value.trim() === '') missing.department_response = ['Write the department response.'];
                if (! status.value) missing.action_status = ['Choose the action status.'];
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
                    .then(function (r) {
                        return r.json().catch(function () { return null; }).then(function (data) {
                            if (r.ok && data && data.redirect) {
                                goTo(data.redirect);
                                return;
                            }

                            busy(false);

                            if (r.status === 422 && data && data.errors) {
                                showErrors(data.errors);
                            } else if (r.status === 413) {
                                showErrors({ form: ['The PDFs are too large to send together. Attach fewer or smaller PDFs.'] });
                            } else if (r.status === 419) {
                                showErrors({ form: ['This page has been open too long. Reload the page, then submit again.'] });
                            } else if (r.status === 403) {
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
@endif
