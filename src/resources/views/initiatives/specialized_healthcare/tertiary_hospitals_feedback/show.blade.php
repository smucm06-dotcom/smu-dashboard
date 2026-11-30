@extends('layouts.app')

@section('title', $initiative->name)

{{--
    Tertiary Hospitals Patient Feedback, a call center campaign: what the patients said on the calls, worked out
    on the server from the call files (see TertiaryHospitalsDashboard) and laid out as the Honhaar page, with the
    three uploads (call files, reports, department responses: there is no department list) and every call below.
--}}

@section('content')
@php
    // Used by the upload result boxes (call_center/shared/upload-result and psrp_shared/import-result).
    $number = static fn ($value) => $value === null ? '—' : number_format((float) $value);
    $importResult = null;
    $listType = \App\Models\InitiativeFile::TYPE_DEPARTMENT_LIST;
    $callsType = \App\Models\InitiativeFile::TYPE_OUR_VISITS;
    $responseType = \App\Models\InitiativeFile::TYPE_DEPARTMENT_RESPONSE;
    $backgroundUrl = route('initiatives.call-center.uploads.store', $initiative);
    $maxMb = (int) config('call_center.max_upload_mb', 100);
@endphp

<div class="psrp-page" id="psrpPage" data-url="{{ route('initiatives.tertiary-hospitals-feedback.data', $initiative) }}">

    <nav class="psrp-breadcrumb psrp-wrap" aria-label="Breadcrumb">
        <a href="{{ route('call-center.index') }}">Call Center</a>
        <i data-lucide="chevron-right" aria-hidden="true"></i>
        <span aria-current="page">{{ $initiative->name }}</span>
        {{-- The page as it is on the screen, as a PDF download (see psrp_shared/pdf-export) --}}
        <button type="button" class="psrp-pdf-btn" id="pdfExport" data-pdf-skip data-pdf-name="{{ $initiative->name }}">
            <i data-lucide="file-down" aria-hidden="true"></i>
            <span>Export to PDF</span>
        </button>
    </nav>

    {{-- Filters: these apply to the whole page. The dates are the patients' visits to the hospital. --}}
    <div class="psrp-findings filterbar">
        <form class="psrp-wrap" id="psrpFilters" method="GET" action="{{ route('initiatives.show', $initiative) }}" style="--nav-pads: 14">
            <span class="fg">
                <label for="f-district">District</label>
                <select id="f-district" class="ctl" name="district">
                    <option value="">All Punjab</option>
                    @if ($filters['district'] !== '')
                        <option selected>{{ $filters['district'] }}</option>
                    @endif
                </select>
            </span>
            <span class="fg">
                <label for="f-from">From</label>
                <input id="f-from" class="ctl" type="date" name="from" value="{{ $filters['from'] }}" title="Patients who visited the hospital on or after this date. The dates apply once both are chosen.">
            </span>
            <span class="fg">
                <label for="f-to">To</label>
                <input id="f-to" class="ctl" type="date" name="to" value="{{ $filters['to'] }}" title="Patients who visited the hospital on or before this date. The dates apply once both are chosen.">
            </span>
            <noscript><button type="submit" class="ctl">Apply</button></noscript>
            <button type="button" class="link" id="f-clear" hidden>Clear filters</button>
            <div class="fb-meta">
                <nav class="nav" aria-label="Sections">
                    <a href="#satisfaction">Satisfaction</a><a href="#answers">Answers</a><a href="#issues">Issues</a><a href="#hospitals">Hospitals</a><a href="#districts">Districts</a><a href="#calls">Repeat calls</a><a href="#psrp-records">Records</a>
                </nav>
                {{-- The section links that do not fit beside the filters, so the bar keeps one row (see the script) --}}
                <details class="nav-more" id="nav-more" hidden>
                    <summary>More <i data-lucide="chevron-down" aria-hidden="true"></i></summary>
                    <div class="nav-more-menu" id="nav-more-list"></div>
                </details>
            </div>
        </form>
    </div>

    <div class="psrp-findings psrp-wrap" id="psrpFindings">
        <p class="note" id="load-note" aria-live="polite">Loading the figures…</p>
        <p class="note" id="scope-note" hidden></p>
        <p class="note" id="date-hint" aria-live="polite" hidden></p>

        <section id="satisfaction" aria-labelledby="h-sat">
            <div class="sec-h"><h2 id="h-sat">Calls and satisfaction</h2><p>Every call counts, including repeat calls to the same patient. Satisfaction is the share of calls answering "Satisfied with the hospital's service?" with yes.</p></div>
            <div class="g2">
                <div class="card pad">
                    <h3>Did the call reach the patient?</h3>
                    <p class="sub">All calls made, by their call status.</p>
                    <div id="out-rows"></div>
                </div>
                <div class="card pad">
                    <h3>Satisfied with the hospital's service?</h3>
                    <div class="sbar" id="s-bar" role="img"></div>
                    <div class="skey">
                        <div><span><i class="sw g"></i>Yes: satisfied</span><b id="s-ok"></b></div>
                        <div><span><i class="sw c"></i>No: not satisfied</span><b id="s-iss"></b></div>
                    </div>
                    <p class="note" id="s-note"></p>
                </div>
            </div>
        </section>

        <section id="answers" aria-labelledby="h-ans">
            <div class="sec-h"><h2 id="h-ans">Answers to the other call questions</h2><p>Each call that reached the patient asked about the doctor and the free medicines. The answers are counted as they were chosen on the call.</p></div>
            <div class="g2">
                <div class="card pad">
                    <h3>Was the doctor's behaviour good?</h3>
                    <div class="yn" id="dc-bar" role="img"></div>
                    <div class="ynk" id="dc-key"></div>
                    <p class="note" id="dc-note"></p>
                </div>
                <div class="card pad">
                    <h3>Did the patient get free medicines?</h3>
                    <p class="sub" id="md-sub"></p>
                    <div id="md-rows"></div>
                </div>
            </div>
        </section>

        <section id="issues" aria-labelledby="h-iss">
            <div class="sec-h"><h2 id="h-iss">Issues patients reported</h2><p>The Remarks chosen on the calls. Shares are of the calls where the patient gave feedback.</p></div>
            <div class="card pad" id="iss-rows"></div>
        </section>

        <section id="hospitals" aria-labelledby="h-hosp">
            <div class="sec-h">
                <div class="sec-h-row">
                    <h2 id="h-hosp">Hospitals</h2>
                    {{-- This section only, with every hospital in the table, as a PDF download (see psrp_shared/pdf-export) --}}
                    <button type="button" class="psrp-pdf-btn" data-pdf-section="hospitals" data-pdf-skip title="Export this section, with every hospital in the table, to PDF">
                        <i data-lucide="file-down" aria-hidden="true"></i>
                        <span>Export to PDF</span>
                    </button>
                </div>
                <p>Each hospital as named in the call files, under its district. Rates are of the calls that answered each question.</p>
            </div>
            <div class="card tablewrap">
                <div class="tbl-tools">
                    <div class="seg" role="group" aria-label="Sort hospitals">
                        <button type="button" data-u="calls" aria-pressed="true">Most calls</button>
                        <button type="button" data-u="iss" aria-pressed="false">Most issues</button>
                        <button type="button" data-u="low" aria-pressed="false">Lowest satisfaction</button>
                    </div>
                    <span class="note" id="u-note" style="margin-top:0"></span>
                </div>
                <table class="dt ut" id="ut"></table>
                <div class="more-row"><button type="button" class="link" id="u-more"></button></div>
            </div>
        </section>

        <section id="districts" aria-labelledby="h-dist">
            <div class="sec-h">
                <div class="sec-h-row">
                    <h2 id="h-dist">District-wise analysis</h2>
                    {{-- This section only, as a PDF download (see psrp_shared/pdf-export) --}}
                    <button type="button" class="psrp-pdf-btn" data-pdf-section="districts" data-pdf-skip title="Export only this section to PDF">
                        <i data-lucide="file-down" aria-hidden="true"></i>
                        <span>Export to PDF</span>
                    </button>
                </div>
                <p>Each hospital is counted under its own district, worked out from its name and its calls (not the patient's home district). Lowest satisfaction first. Click a district to focus the whole page on it. Click a column heading to sort.</p>
            </div>
            <div class="card tablewrap">
                <table class="dt" id="dt"></table>
                <div class="more-row"><button type="button" class="link" id="d-more"></button></div>
            </div>
        </section>

        <section id="calls" aria-labelledby="h-calls">
            <div class="sec-h"><h2 id="h-calls">Repeat calls and visit months</h2><p>The same patient may be called more than once, on another visit or because an earlier call did not connect. A phone number is one patient.</p></div>
            <div class="g2">
                <div class="card pad">
                    <h3>How many times each patient was called</h3>
                    <p class="sub" id="nc-sub"></p>
                    <div id="nc-rows"></div>
                </div>
                <div class="card pad">
                    <h3>Calls by the month of the patient's visit</h3>
                    <p class="sub" id="mo-sub"></p>
                    <div id="mo-rows"></div>
                </div>
            </div>
        </section>
    </div>

    {{-- The uploads and every call on file, as on the Honhaar page. --}}
    <div class="psrp-wrap">
        <section class="psrp-records" id="psrp-records" aria-labelledby="h-records">
            <div class="psrp-findings">
                <div class="sec-h">
                    <h2 id="h-records">Explore the records</h2>
                    <p>Every call in the selection, as written in the call files, with what the call status means. DATE is the patient's visit to the hospital. Sort by any column, search by name, phone, MRN, hospital or district, and click a call to see everything kept for it. Phone numbers are shown partly hidden.</p>
                </div>
            </div>

            {{-- A file being read in the background, then the result of the last upload --}}
            @include('call_center.shared.upload-progress')
            @include('call_center.shared.upload-result')

            <x-initiative-files
                :initiative="$initiative"
                :files="$files"
                :visits-upload-url="$backgroundUrl"
                :background-uploads="[$callsType => $backgroundUrl]"
                :type-overrides="[
                    $callsType => [
                        'viewButton' => 'Call files',
                        'title' => 'Upload call records',
                        'hint' => 'CSV or Excel (.xlsx), up to '.$maxMb.' MB',
                        'listTitle' => 'Uploaded call files',
                        'empty' => 'No call files have been uploaded yet.',
                        'notes' => [
                            'Each file adds its calls to the earlier files, and every call counts: the same patient may be called again on another date. Its SR. NO may start again at 1.',
                            'The same file cannot be added twice.',
                            'Every row is checked first. If any row has a problem, nothing is saved and the problems are listed.',
                            'The file is read in the background, with a bar showing how far it has got. You can leave the page meanwhile.',
                        ],
                        'deleteWarning' => 'The calls saved from it are removed from this page too.',
                        'listNote' => 'Deleting a file here removes it and the calls saved from it.',
                    ],
                    $listType => ['hidden' => true],
                    $responseType => [
                        'hint' => 'PDF only, up to 100 MB',
                        'accept' => '.pdf',
                        'showEntries' => false,
                        'notes' => [
                            'Letters from the department are kept here and replace nothing.',
                            'A response file in CSV or Excel can be added once the department sends one and its columns are set up.',
                        ],
                        'deleteWarning' => '',
                    ],
                ]"
            />

            <div id="psrpRecordsBody">
                @include('call_center.shared.records')
            </div>
        </section>

        <p class="psrp-findings thf-sources">Source: the call center's feedback calls to patients of the tertiary care hospitals (the call files).</p>
    </div>

    {{-- Filled from the clicked row by the script --}}
    @include('initiatives.school_education.psrp_shared.visit-dialog')
</div>

{{-- Outside the page's container, which would otherwise change where it can be placed --}}
<div class="psrp-findings psrp-tip" id="tip" hidden></div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">
@include('initiatives.school_education.psrp_shared.findings-styles')
@include('initiatives.specialized_healthcare.tertiary_hospitals_feedback.partials.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
<style>
    /* Long values are cut short in the table; the call's window shows them in full. */
    #psrpRecordsBody .psrp-table td { max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
</style>
@endpush

@push('scripts')
@include('initiatives.specialized_healthcare.tertiary_hospitals_feedback.partials.findings-script')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
