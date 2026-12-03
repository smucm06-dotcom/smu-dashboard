@extends('layouts.app')

@section('title', $initiative->name)

{{--
    Board of Revenue Arazi Record Centers, a call center campaign: the "BOR Arazi Record Centers Call Center
    Feedback" design, worked out on the server from the uploads (see AraziRecordCentersDashboard), with the four
    uploads and every call below it in place of the design's "About the data".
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

<div class="psrp-page" id="psrpPage" data-url="{{ route('initiatives.arazi-record-centers.data', $initiative) }}">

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

    {{-- Filters: these apply to the whole page. The call files have no call date, so the dates choose calls by
         the citizen's Service Date. --}}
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
                <input id="f-from" class="ctl" type="date" name="from" value="{{ $filters['from'] }}" title="Calls for visits on or after this Service Date. The dates apply once both are chosen.">
            </span>
            <span class="fg">
                <label for="f-to">To</label>
                <input id="f-to" class="ctl" type="date" name="to" value="{{ $filters['to'] }}" title="Calls for visits on or before this Service Date. The dates apply once both are chosen.">
            </span>
            <noscript><button type="submit" class="ctl">Apply</button></noscript>
            <button type="button" class="link" id="f-clear" hidden>Clear filters</button>
            <div class="fb-meta">
                <nav class="nav" aria-label="Sections">
                    <a href="#satisfaction">Satisfaction</a><a href="#impact">Impact</a><a href="#answers">Survey questions</a><a href="#issues">Issues</a><a href="#service">Services</a><a href="#districts">Districts</a><a href="#calls">Calls</a><a href="#psrp-records">Records</a>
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
            <div class="sec-h"><h2 id="h-sat">Satisfaction</h2><p>The satisfaction rate is taken from the issues citizens told us about. A citizen who raised any issue (documents not received, bribe, staff behaviour, long wait and so on) counts as not satisfied. Everyone else who gave feedback counts as satisfied. The answer to "Are you satisfied?" is not used.</p></div>
            <div class="card pad">
                <div class="sbar" id="s-bar" role="img"></div>
                <div class="skey">
                    <div><span><i class="sw g"></i>No issue reported: satisfied</span><b id="s-ok"></b></div>
                    <div><span><i class="sw c"></i>Reported an issue: not satisfied</span><b id="s-iss"></b></div>
                </div>
                <p class="note" id="s-note"></p>
            </div>
        </section>

        <section id="impact" aria-labelledby="h-impact">
            <div class="sec-h"><h2 id="h-impact">SMU impact</h2><p>Every problem found on a call is sent to the Board of Revenue. Citizens who went to the center again were called again, which shows whether their problem was solved.</p></div>
            <div class="impact two" aria-label="SMU impact">
                <div class="imp-card" id="imp-1"></div>
                <div class="imp-card" id="imp-2"></div>
            </div>
            <div class="kf-line" id="kf" hidden></div>
            <p class="imp-note">The call file does not record what action the department took on each problem, so these changes cannot be credited to the calls alone.</p>
        </section>

        <section id="answers" aria-labelledby="h-ans">
            <div class="sec-h"><h2 id="h-ans">Survey questions asked on the call</h2><p>The questions the call center asked every citizen it reached. Each citizen's latest answer; shares are of those who answered the question.</p></div>
            <div class="g2" id="ans-cards"></div>
        </section>

        <section id="issues" aria-labelledby="h-iss">
            <div class="sec-h"><h2 id="h-iss">Issues citizens told us about</h2><p>Each citizen counted once, from their latest call. An issue comes from the survey answers (documents not received, staff behaviour not OK, bribe demanded) or from the remarks written on the call. Shares are of all citizens who gave feedback. Some raised more than one issue, so the rows add up to more than the total.</p></div>
            <div class="card pad" id="iss-rows"></div>
            <div class="card pad" style="margin-top:14px">
                <h3>Every issue, in detail</h3>
                <p class="sub">What the citizens said in the remarks written on the call, grouped under the headings above (the survey answers are shown in the section above). For bribes, who asked; names of individuals are not shown.</p>
                <div class="rmk" id="rmk-rows"></div>
            </div>
        </section>

        <section id="service" aria-labelledby="h-svc">
            <div class="sec-h"><h2 id="h-svc">Service-wise analysis</h2><p>The service the citizen went to the center for. The shaded columns show what share of each service raised each of the main issues; darker means more.</p></div>
            <div class="card tablewrap"><table class="dt bx" id="bt"></table></div>
        </section>

        <section id="districts" aria-labelledby="h-dist">
            <div class="sec-h">
                <div class="sec-h-row">
                    <h2 id="h-dist">District-wise analysis</h2>
                    {{-- This section only, with every district in the table, as a PDF download (see psrp_shared/pdf-export) --}}
                    <button type="button" class="psrp-pdf-btn" data-pdf-section="districts" data-pdf-skip title="Export this section, with every district in the table, to PDF">
                        <i data-lucide="file-down" aria-hidden="true"></i>
                        <span>Export to PDF</span>
                    </button>
                </div>
                <p>Lowest satisfaction first. Click a district to focus the whole page on it; its tehsils and mauzas then appear below the table. Click a column heading to sort.</p>
            </div>
            <div class="card tablewrap">
                <table class="dt" id="dt"></table>
                <div class="more-row"><button type="button" class="link" id="d-more"></button></div>
            </div>
            <div id="places-body"></div>
        </section>

        <section id="calls" aria-labelledby="h-calls">
            <div class="sec-h"><h2 id="h-calls">How many times each citizen was called</h2><p>A citizen is called again after a later visit to the center.</p></div>
            <div class="card pad">
                <p class="sub" id="nc-sub" style="margin-top:0"></p>
                <div id="nc-rows"></div>
            </div>
        </section>
    </div>

    {{-- In place of the design's "About the data": the uploads and every call on file. --}}
    <div class="psrp-wrap">
        <section class="psrp-records" id="psrp-records" aria-labelledby="h-records">
            <div class="psrp-findings">
                <div class="sec-h">
                    <h2 id="h-records">Explore the records</h2>
                    <p>Every call in the selection, as in the call files, with whether the citizen was found in the department's list. Sort by any column, search by name, CNIC, phone, district, tehsil, mauza or remarks, and click a call to see everything kept for it. CNIC and phone numbers are shown partly hidden; the names of people said to have asked for a bribe are not shown.</p>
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
                            'Each file adds its calls to the earlier files, and every call counts: the same citizen may be called again. Its Compiled Sr. No may start again at 1.',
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
                            'A call with no mauza takes the mauza of the same CNIC in the list.',
                            'Every row is checked first. If any row has a problem, nothing is saved and the problems are listed.',
                            $backgroundNote,
                        ],
                        'deleteWarning' => 'The citizens saved from it are removed from this page too, so mauzas missing in the call files stay missing until a new list is uploaded.',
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

        <p class="psrp-findings arc-sources">Sources: SMU call center feedback on the Board of Revenue Arazi Record Centers (the call files) and the department's list of citizens who used the centers, used only to fill in missing mauzas.</p>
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
@include('initiatives.board_of_revenue.arazi_record_centers.partials.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
<style>
    /* Long values are cut short in the table; the call's window shows them in full. */
    #psrpRecordsBody .psrp-table td { max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
</style>
@endpush

@push('scripts')
@include('initiatives.board_of_revenue.arazi_record_centers.partials.findings-script')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
