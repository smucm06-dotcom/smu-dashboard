@php
    // The Submit response button and window (department users): the department picks the district and the visit
    // report it is replying to, reads SMU's observation, and writes its response with the action status and at least
    // one evidence PDF (FieldHospitalsResponseForm). The upload buttons' script opens and closes the window like theirs.
    $fhForm = \App\Support\Responses\Forms\ResponseForm::for($initiative);
    $fhCanSubmit = $fhForm instanceof \App\Support\Responses\Forms\FieldHospitalsResponseForm
        && (auth()->user()?->can('submitResponse', $initiative) ?? false);
    $fhBag = $errors->getBag('fhResponseForm');
    $fhMax = \App\Support\Responses\Forms\ResponseEvidence::MAX_FILES;
    $fhMaxKb = \App\Support\Responses\Forms\ResponseEvidence::MAX_KB;
@endphp

{{-- Also styles the reply photos shown on the page, for everyone. --}}
@include('components.partials.response-form-styles')

@if ($fhCanSubmit)
    <button type="button" class="ifile-btn" data-file-dialog="fhResponseDialog">
        <i data-lucide="send" aria-hidden="true"></i>
        Submit response
    </button>

    <dialog class="ifile-dialog rform-dialog" id="fhResponseDialog" aria-labelledby="fhResponseTitle" @if ($fhBag->any()) data-open-on-load @endif>
        <div class="ifile-dialog-header">
            <div>
                <h4 id="fhResponseTitle">Submit department response</h4>
                <p>Choose the SMU visit report you are replying to, then write the response as it would be written on the response sheet. Every field and at least one evidence PDF are needed.</p>
            </div>
            <button type="button" class="ifile-dialog-close" data-file-dialog-close aria-label="Close">
                <i data-lucide="x" aria-hidden="true"></i>
            </button>
        </div>

        <form
            class="rform"
            id="fhResponseForm"
            method="POST"
            action="{{ route('initiatives.field-hospitals.responses.store', $initiative) }}"
            enctype="multipart/form-data"
            data-reports-url="{{ route('initiatives.field-hospitals.responses.reports', $initiative) }}"
            data-max-files="{{ $fhMax }}"
            data-max-kb="{{ $fhMaxKb }}"
            data-old-visit="{{ old('visit') }}"
        >
            @csrf

            {{-- What stopped the reply being saved. Filled in by the script when the form is sent in the background. --}}
            <div class="ifile-error" role="alert" data-rform-summary @unless ($fhBag->any()) hidden @endunless>
                @if ($fhBag->any())
                    {{ $fhBag->count() === 1 ? 'The reply was not saved. Please correct this:' : 'The reply was not saved. Please correct these:' }}
                    <ul>
                        @foreach (array_unique($fhBag->all()) as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="rform-grid">
                <div class="rform-field">
                    <label class="ifile-label" for="fhDistrict">District</label>
                    <select id="fhDistrict" class="rform-input" name="district" required data-fh-district>
                        <option value="">Choose the district</option>
                        @foreach ($fhForm->districts() as $district)
                            <option @selected(old('district') === $district)>{{ $district }}</option>
                        @endforeach
                    </select>
                    <p class="rform-err" data-error-for="district" @unless ($fhBag->has('district')) hidden @endunless>{{ $fhBag->first('district') }}</p>
                </div>

                <div class="rform-field">
                    <label class="ifile-label" for="fhVisit">SMU visit report</label>
                    <select id="fhVisit" class="rform-input" name="visit" required disabled data-fh-visit>
                        <option value="">Choose the district first</option>
                    </select>
                    <p class="rform-err" data-error-for="visit" @unless ($fhBag->has('visit')) hidden @endunless>{{ $fhBag->first('visit') }}</p>
                </div>
            </div>

            {{-- The report as SMU sent it, from the response file. --}}
            <dl class="rform-school fh-report" data-fh-report hidden>
                <div><dt>Location | Vehicle Number</dt><dd data-fh="lv"></dd></div>
                <div><dt>Action Status now</dt><dd data-fh="now"></dd></div>
                <div class="rform-wide"><dt>On-Ground Observations</dt><dd data-fh="o"></dd></div>
                <div class="rform-wide"><dt>Unavailable Medicines</dt><dd data-fh="m"></dd></div>
                <div class="rform-wide" data-fh-saved hidden><dt>Saved so far</dt><dd data-fh="saved"></dd></div>
            </dl>

            <div class="rform-grid">
                <div class="rform-field rform-wide">
                    <label class="ifile-label" for="fhResponse">Department Response</label>
                    <textarea id="fhResponse" class="rform-input" name="department_response" rows="6" maxlength="60000" required>{{ old('department_response') }}</textarea>
                    <p class="rform-err" data-error-for="department_response" @unless ($fhBag->has('department_response')) hidden @endunless>{{ $fhBag->first('department_response') }}</p>
                </div>

                <div class="rform-field">
                    <label class="ifile-label" for="fhStatus">Action Status</label>
                    <select id="fhStatus" class="rform-input" name="action_status" required>
                        <option value="">Choose the action status</option>
                        @foreach (\App\Support\Responses\Forms\FieldHospitalsResponseForm::STATUSES as $status)
                            <option @selected(old('action_status') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                    <p class="rform-err" data-error-for="action_status" @unless ($fhBag->has('action_status')) hidden @endunless>{{ $fhBag->first('action_status') }}</p>
                </div>
            </div>

            {{-- Evidence PDFs (photos, statements or explanations): chosen in one go or a few at a time, each shown with a
                 Remove button. At least one. --}}
            <div class="rform-field">
                <span class="ifile-label">Evidence PDF (at least one)</span>
                <label class="rform-drop" for="fhEvidence">
                    <i data-lucide="file-plus" aria-hidden="true"></i>
                    <span>Choose PDF files</span>
                    <small>Up to {{ $fhMax }} PDFs, {{ $fhMaxKb / 1024 }} MB each. A PDF can hold photos, a statement or an explanation.</small>
                </label>
                <input class="ifile-sr-only" id="fhEvidence" type="file" name="evidence[]" accept=".pdf,application/pdf" multiple data-evidence>
                <p class="rform-err" data-evidence-error role="alert" hidden></p>
                <ul class="rform-files" data-evidence-list></ul>
                <p class="rform-err" data-error-for="evidence" @unless ($fhBag->has('evidence') || $fhBag->has('evidence.*')) hidden @endunless>{{ $fhBag->first('evidence') ?: $fhBag->first('evidence.*') }}</p>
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
        .fh-report { margin-top: 0; }
        .fh-report dd { white-space: pre-line; overflow-wrap: anywhere; }
    </style>
    @endpush

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('fhResponseForm');

            if (! form) {
                return;
            }

            const district = form.querySelector('[data-fh-district]');
            const visit = form.querySelector('[data-fh-visit]');
            const report = form.querySelector('[data-fh-report]');
            const response = document.getElementById('fhResponse');
            const status = document.getElementById('fhStatus');
            let reports = [];
            let asked = 0;
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

            function day(iso) {
                if (! iso) return 'Date not on file';
                const p = iso.split('-');
                return Number(p[2]) + ' ' + months[Number(p[1]) - 1] + ' ' + p[0];
            }

            function fill(key, text) {
                report.querySelector('[data-fh="' + key + '"]').textContent = text || '—';
            }

            // The chosen report: SMU's observation, the medicines not available, and the reply saved so far, which
            // the department can correct.
            function showReport() {
                const chosen = reports.find(function (r) { return r.t === visit.value; });
                report.hidden = ! chosen;

                if (! chosen) {
                    return;
                }

                fill('lv', chosen.lv);
                fill('now', chosen.now);
                fill('o', chosen.o);
                fill('m', chosen.m);
                const saved = report.querySelector('[data-fh-saved]');
                saved.hidden = ! chosen.x && ! chosen.s;
                fill('saved', [chosen.s, chosen.x].filter(Boolean).join(': ') + ([chosen.pd ? chosen.pd + ' PDF' + (chosen.pd === 1 ? '' : 's') : '', chosen.ph ? chosen.ph + ' photo' + (chosen.ph === 1 ? '' : 's') : ''].filter(Boolean).join(', ').replace(/^(.+)$/, ' ($1)')));

                if (chosen.x && response.value.trim() === '') response.value = chosen.x;
                if (chosen.s && status.value === '' && Array.from(status.options).some(function (o) { return o.value === chosen.s; })) status.value = chosen.s;
            }

            function loadReports(keep) {
                const ask = ++asked;
                reports = [];
                visit.replaceChildren(new Option(district.value ? 'Loading the visit reports…' : 'Choose the district first', ''));
                visit.disabled = true;
                report.hidden = true;

                if (! district.value) {
                    return;
                }

                fetch(form.dataset.reportsUrl + '?district=' + encodeURIComponent(district.value), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : []; })
                    .then(function (list) {
                        if (ask !== asked) return;
                        reports = list;
                        visit.replaceChildren(new Option(list.length ? 'Choose the visit report' : 'No visit report for this district', ''));
                        list.forEach(function (r) {
                            const now = r.s ? ' · answered' : /^\s*no issue/i.test(r.now) ? ' · no issue reported' : ' · no response yet';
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
