@extends('layouts.app')

@section('title', $initiative->name)

{{--
    CM Punjab Asaan Karobar Card, a call center campaign: the "Asaan Karobar Card Call Center Feedback" design,
    worked out on the server from the uploads (see AsaanKarobarCardDashboard), with the four uploads and every call
    below it in place of the design's "About the data".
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

<div class="psrp-page" id="psrpPage" data-url="{{ route('initiatives.asaan-karobar-card.data', $initiative) }}">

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

    {{-- Filters: these apply to the whole page. The dates choose which calls count. --}}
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
                <input id="f-from" class="ctl" type="date" name="from" value="{{ $filters['from'] }}" title="Calls on or after this date. The dates apply once both are chosen.">
            </span>
            <span class="fg">
                <label for="f-to">To</label>
                <input id="f-to" class="ctl" type="date" name="to" value="{{ $filters['to'] }}" title="Calls on or before this date. The dates apply once both are chosen.">
            </span>
            <noscript><button type="submit" class="ctl">Apply</button></noscript>
            <button type="button" class="link" id="f-clear" hidden>Clear filters</button>
            <div class="fb-meta">
                <nav class="nav" aria-label="Sections">
                    <a href="#satisfaction">Satisfaction</a><a href="#impact">Impact</a><a href="#answers">Survey questions</a><a href="#issues">Issues</a><a href="#business">Business</a><a href="#districts">Districts</a><a href="#calls">Calls</a><a href="#psrp-records">Records</a>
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
            <div class="sec-h"><h2 id="h-sat">Calls and satisfaction</h2><p>The satisfaction rate is taken from the issues beneficiaries told us about. A beneficiary who raised any issue (2nd installment not received, card not activating, less amount, and so on) counts as not satisfied. Everyone else who was reached counts as satisfied. The answer to "Are you satisfied with the programme?" is not used.</p></div>
            <div class="g2">
                <div class="card pad">
                    <h3>Did the call get through?</h3>
                    <p class="sub">All calls made, including repeat calls to the same beneficiary.</p>
                    <div id="out-rows"></div>
                </div>
                <div class="card pad">
                    <h3>Satisfaction of the beneficiaries reached</h3>
                    <div class="sbar" id="s-bar" role="img"></div>
                    <div class="skey">
                        <div><span><i class="sw g"></i>No issue reported: satisfied</span><b id="s-ok"></b></div>
                        <div><span><i class="sw c"></i>Reported an issue: not satisfied</span><b id="s-iss"></b></div>
                    </div>
                    <p class="note" id="s-note"></p>
                </div>
            </div>
        </section>

        <section id="impact" aria-labelledby="h-impact">
            <div class="sec-h"><h2 id="h-impact">What the follow-up calls show</h2><p>Most beneficiaries were reached more than once. A repeat call checks whether a problem reported earlier has been solved.</p></div>
            <div class="impact two" aria-label="Impact of the follow-up calls">
                <div class="imp-card" id="imp-1"></div>
                <div class="imp-card" id="imp-2"></div>
            </div>
            <p class="imp-note">The call files do not record what action was taken after a problem was reported, so these changes cannot be credited to the calls alone.</p>
        </section>

        <section id="answers" aria-labelledby="h-ans">
            <div class="sec-h"><h2 id="h-ans">Survey questions asked on the call</h2><p>The questions the call center asked every beneficiary it reached. Each beneficiary's latest answer; shares are of those who answered the question.</p></div>
            <div class="g2">
                <div class="card pad">
                    <h3>Have you received the loan?</h3>
                    <div class="yn" id="ln-bar" role="img"></div>
                    <div class="ynk" id="ln-key"></div>
                </div>
                <div class="card pad">
                    <h3>Has the card / finance benefited you?</h3>
                    <div class="yn" id="bf-bar" role="img"></div>
                    <div class="ynk" id="bf-key"></div>
                </div>
            </div>
        </section>

        <section id="issues" aria-labelledby="h-iss">
            <div class="sec-h"><h2 id="h-iss">Issues beneficiaries told us about</h2><p>Problems the beneficiaries raised on the call, beyond the survey questions. Each beneficiary is counted once, from their latest call that got through. Shares are of all beneficiaries reached. Some raised more than one issue, so the rows add up to more than the total.</p></div>
            <div class="card pad" id="iss-rows"></div>
            <div class="card pad" style="margin-top:14px">
                <h3>Every issue, in detail</h3>
                <p class="sub">The same beneficiaries, by each issue exactly as recorded, grouped under the headings above.</p>
                <div class="rmk" id="rmk-rows"></div>
            </div>
        </section>

        <section id="business" aria-labelledby="h-bus">
            <div class="sec-h"><h2 id="h-bus">Business-wise analysis</h2><p>Type of business as the beneficiary told the call center, for the beneficiaries reached. The shaded columns show what share of each business type raised each of the five most common issues; darker means more.</p></div>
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
                <p>Each beneficiary's district from the department's list. Lowest satisfaction first. Click a district to focus the whole page on it. Click a column heading to sort.</p>
            </div>
            <div class="card tablewrap">
                <table class="dt" id="dt"></table>
                <div class="more-row"><button type="button" class="link" id="d-more"></button></div>
            </div>
        </section>

        <section id="calls" aria-labelledby="h-calls">
            <div class="sec-h"><h2 id="h-calls">How many times each beneficiary was called</h2><p>Many beneficiaries were called more than once: some because the first call did not connect, some for a follow-up.</p></div>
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
                    <p>Every call in the selection, as in the call files, with whether it was found in the department's list. Sort by any column, search by name, CNIC, phone, business or district, and click a call to see everything kept for it. CNIC and phone numbers are shown partly hidden.</p>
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
                            'Every row is checked first. If any row has a problem, nothing is saved and the problems are listed.',
                            $backgroundNote,
                        ],
                        'deleteWarning' => 'The beneficiaries saved from it are removed from this page too, so each call counts in the district written in the call file until a new list is uploaded.',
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

        <p class="psrp-findings akc-sources">Sources: Asaan Karobar Card call center feedback (the call files) and the department's list of Asaan Karobar Card beneficiaries, which gives each beneficiary's district and approved loan amount.</p>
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
@include('initiatives.industries_commerce_investment.asaan_karobar_card.partials.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
<style>
    /* Long values are cut short in the table; the call's window shows them in full. */
    #psrpRecordsBody .psrp-table td { max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
</style>
@endpush

@push('scripts')
@include('initiatives.industries_commerce_investment.asaan_karobar_card.partials.findings-script')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
