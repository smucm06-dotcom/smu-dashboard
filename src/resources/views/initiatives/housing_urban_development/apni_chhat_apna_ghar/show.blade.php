@extends('layouts.app')

@section('title', $initiative->name)

{{--
    Apni Chhat Apna Ghar, a call center campaign: the "Apni Chhat Apna Ghar Call Center Feedback" design, worked out
    on the server from the uploads (see ApniChhatApnaGharDashboard), with the four uploads and every call below it in
    place of the design's "About the data".
--}}

@section('content')
@php
    // Used by the upload result boxes (call_center/shared/upload-result and psrp_shared/import-result).
    $number = static fn ($value) => $value === null ? '—' : number_format((float) $value);
    $importResult = null;
    $listSavedLabel = 'List rows saved';
    $listType = \App\Models\InitiativeFile::TYPE_DEPARTMENT_LIST;
    $callsType = \App\Models\InitiativeFile::TYPE_OUR_VISITS;
    $responseType = \App\Models\InitiativeFile::TYPE_DEPARTMENT_RESPONSE;
    $backgroundUrl = route('initiatives.call-center.uploads.store', $initiative);
    $maxMb = (int) config('call_center.max_upload_mb', 100);
    $backgroundNote = 'The file is read in the background, with a bar showing how far it has got. You can leave the page meanwhile.';
@endphp

<div class="psrp-page" id="psrpPage" data-url="{{ route('initiatives.apni-chhat-apna-ghar.data', $initiative) }}">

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

    {{-- Filters: these apply to the whole page, the banner's cards included. The dates choose calls by their
         Call Date. --}}
    <div class="psrp-findings filterbar">
        <form class="psrp-wrap" id="psrpFilters" method="GET" action="{{ route('initiatives.show', $initiative) }}" style="--nav-pads: 10">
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
                <input id="f-from" class="ctl" type="date" name="from" value="{{ $filters['from'] }}" title="Calls made on or after this date. The dates apply once both are chosen.">
            </span>
            <span class="fg">
                <label for="f-to">To</label>
                <input id="f-to" class="ctl" type="date" name="to" value="{{ $filters['to'] }}" title="Calls made on or before this date. The dates apply once both are chosen.">
            </span>
            <noscript><button type="submit" class="ctl">Apply</button></noscript>
            <button type="button" class="link" id="f-clear" hidden>Clear filters</button>
            <div class="fb-meta">
                <nav class="nav" aria-label="Sections">
                    <a href="#impact">Impact</a><a href="#sets">Survey questions</a><a href="#districts">Districts</a><a href="#calls">Repeat calls</a><a href="#psrp-records">Records</a>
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

        <section id="impact" aria-labelledby="h-impact">
            <div class="sec-h"><h2 id="h-impact">SMU impact</h2><p>Every problem found on a call is sent to the department. The same beneficiaries are called again later, which shows whether their problem was solved and how far their house has got.</p></div>
            <div class="impact four" aria-label="SMU impact">
                <div class="imp-card" id="imp-1"></div>
                <div class="imp-card" id="imp-2"></div>
                <div class="imp-card" id="imp-3"></div>
                <div class="imp-card" id="imp-4"></div>
            </div>
            <div class="kf-line" id="kf"></div>
            <p class="imp-note">The call file does not record what action the department took on each problem, so these changes cannot be credited to the calls alone.</p>
        </section>

        <section id="sets" aria-labelledby="h-sets">
            <div class="sec-h"><h2 id="h-sets">Survey questions: what was asked on each round of calls</h2><p>Beneficiaries were called in three rounds, and each round asked different questions; questions added in a round are marked "New". Every figure for a round comes only from that round's calls, and every call counts on its own. Satisfaction = calls with no issue &divide; calls that gave feedback; a call with any issue counts as not satisfied.</p></div>
            <div class="tabs" role="tablist" id="tabs"></div>
            <h3 class="ans-h" id="ans-h"></h3>
            <div class="card pad" id="set-head"></div>
            <div class="g2 qcards" id="ans-cards"></div>
            <div class="card pad" style="margin-top:14px">
                <h3>Issues raised in this round</h3>
                <p class="sub">Share of the round's feedback calls. A call can raise more than one issue, so the rows add up to more than the total.</p>
                <div id="iss-rows"></div>
            </div>
        </section>

        <section id="districts" aria-labelledby="h-dist">
            <div class="sec-h">
                <div class="sec-h-row">
                    <h2 id="h-dist">District-wise analysis</h2>
                    {{-- This section only, as a PDF download (see psrp_shared/pdf-export) --}}
                    <button type="button" class="psrp-pdf-btn" data-pdf-section="districts" data-pdf-skip title="Export this section to PDF">
                        <i data-lucide="file-down" aria-hidden="true"></i>
                        <span>Export to PDF</span>
                    </button>
                </div>
                <p>Lowest satisfaction in the latest round first. Click a district to focus the whole page on it; click a column heading to sort.</p>
            </div>
            <div class="card tablewrap"><table class="dt" id="dt"></table></div>
        </section>

        <section id="calls" aria-labelledby="h-calls">
            <div class="sec-h"><h2 id="h-calls">Repeat calls</h2><p>How many times each beneficiary was called, and in how many rounds.</p></div>
            <div class="g2">
                <div class="card pad"><h3>Times each beneficiary was called</h3><div id="nc-rows"></div></div>
                <div class="card pad"><h3>Rounds each beneficiary was reached in</h3><div id="ns-rows"></div><p class="note" id="ns-note"></p></div>
            </div>
        </section>
    </div>

    {{-- In place of the design's "About the data": the uploads and every call on file. --}}
    <div class="psrp-wrap">
        <section class="psrp-records" id="psrp-records" aria-labelledby="h-records">
            <div class="psrp-findings">
                <div class="sec-h">
                    <h2 id="h-records">Explore the records</h2>
                    <p>Every call in the selection, as in the call files, with whether the beneficiary was found in the department's list and the district the call counts in. Sort by any column, search by name, CNIC, phone, application number, district, MFI or remarks, and click a call to see everything kept for it. CNIC and phone numbers are shown partly hidden; the details of people said to have asked for a bribe are not shown.</p>
                </div>
            </div>

            {{-- A file being read in the background, then the result of the last upload --}}
            @include('call_center.shared.upload-progress')
            @include('call_center.shared.upload-result')

            <x-initiative-files
                :initiative="$initiative"
                :files="$files"
                :visits-upload-url="$backgroundUrl"
                list-items="list rows"
                :background-uploads="[$callsType => $backgroundUrl, $listType => $backgroundUrl]"
                :type-overrides="[
                    $callsType => [
                        'viewButton' => 'Call files',
                        'title' => 'Upload call records',
                        'hint' => 'CSV or Excel (.xlsx), up to '.$maxMb.' MB',
                        'listTitle' => 'Uploaded call files',
                        'empty' => 'No call files have been uploaded yet.',
                        'notes' => [
                            'Each file adds its calls to the earlier files, and every call counts: the same beneficiary may be called again. Its Sr. No may start again at 1.',
                            'The same file cannot be added twice.',
                            'Every row is checked first. If any row has a problem, nothing is saved and the problems are listed.',
                            $backgroundNote,
                        ],
                        'deleteWarning' => 'The calls saved from it are removed from this page too.',
                        'listNote' => 'Deleting a file here removes it and the calls saved from it.',
                    ],
                    $listType => [
                        'hint' => 'CSV or Excel (.xlsx), up to '.$maxMb.' MB',
                        'notes' => [
                            'A new list replaces the earlier one, and every call is linked to the new list.',
                            'A call counts in the district the list gives for the same CNIC. Calls to people not in the list are kept but not counted.',
                            'Every row is checked first. If any row has a problem, nothing is saved and the problems are listed.',
                            $backgroundNote,
                        ],
                        'deleteWarning' => 'The beneficiaries saved from it are removed from this page too, so no call is counted until a new list is uploaded.',
                    ],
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

        <p class="psrp-findings acag-sources">Sources: SMU call center feedback on Apni Chhat Apna Ghar (all three question sets) and the department's list of loan beneficiaries.</p>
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
@include('initiatives.housing_urban_development.apni_chhat_apna_ghar.partials.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
<style>
    /* Long values are cut short in the table; the call's window shows them in full. */
    #psrpRecordsBody .psrp-table td { max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
</style>
@endpush

@push('scripts')
@include('initiatives.housing_urban_development.apni_chhat_apna_ghar.partials.findings-script')
@include('initiatives.school_education.psrp_shared.filterbar-one-row')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
