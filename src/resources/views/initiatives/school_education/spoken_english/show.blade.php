@extends('layouts.app')

@section('title', $initiative->name)

@section('content')
@php
    // Both are used by the shared upload result box (psrp_shared/import-result).
    $number = static fn ($value) => $value === null ? '—' : number_format((float) $value);
    $importResult = session('psrpImport');
@endphp

<div class="psrp-page" id="psrpPage" data-url="{{ route('initiatives.spoken-english.data', $initiative) }}" data-image-url="{{ route('initiatives.responses.image', [$initiative, '__id__']) }}" data-evidence-url="{{ route('initiatives.responses.evidence', [$initiative, '__id__']) }}">

    <nav class="psrp-breadcrumb psrp-wrap" aria-label="Breadcrumb">
        <a href="{{ route('departments.index') }}">Departments</a>
        <i data-lucide="chevron-right" aria-hidden="true"></i>
        <a href="{{ route('departments.show', $initiative->department_id) }}">
            {{ $initiative->department?->name ?? 'Department' }}
        </a>
        <i data-lucide="chevron-right" aria-hidden="true"></i>
        <span aria-current="page">{{ $initiative->name }}</span>
        {{-- The page as it is on the screen, as a PDF download (see psrp_shared/pdf-export) --}}
        <button type="button" class="psrp-pdf-btn" id="pdfExport" data-pdf-skip data-pdf-name="{{ $initiative->name }}">
            <i data-lucide="file-down" aria-hidden="true"></i>
            <span>Export to PDF</span>
        </button>
    </nav>

    {{-- The filters apply to the whole page: the district, as in the design, and the visit dates. --}}
    <div class="psrp-findings filterbar">
        {{-- Five section links (the shared styles share out the room between them). --}}
        <form class="psrp-wrap" id="psrpFilters" method="GET" action="{{ route('initiatives.show', $initiative) }}" style="--nav-pads: 10">
            <span class="fg">
                <label for="f-district">District</label>
                <select id="f-district" class="ctl" name="district">
                    <option value="">All districts</option>
                    @if ($filters['district'] !== '')
                        <option selected>{{ $filters['district'] }}</option>
                    @endif
                </select>
            </span>
            <span class="fg">
                <label for="f-from">From</label>
                <input id="f-from" class="ctl" type="date" name="from" value="{{ $filters['from'] }}" title="Visits on or after this date">
            </span>
            <span class="fg">
                <label for="f-to">To</label>
                <input id="f-to" class="ctl" type="date" name="to" value="{{ $filters['to'] }}" title="Visits on or before this date">
            </span>
            <noscript><button type="submit" class="ctl">Apply</button></noscript>
            <button type="button" class="link" id="f-clear" hidden>Clear filters</button>
            <div class="fb-meta">
                <nav class="nav" aria-label="Sections">
                    <a href="#issues">Issues</a><a href="#response">Department response</a><a href="#mapsec">Map</a><a href="#districts">Districts</a><a href="#psrp-records">Records</a>
                </nav>
            </div>
        </form>
    </div>

    <div class="psrp-findings psrp-wrap" id="psrpFindings">
        <p class="note" id="load-note" aria-live="polite">Loading the figures…</p>

        <section id="issues" aria-labelledby="h-issues">
            <div class="sec-h"><h2 id="h-issues">The issues that stand out</h2><p id="iss-sub"></p></div>
            <div class="tiles three" id="tiles"></div>
            <div class="g2 eq">
                <div class="card pad">
                    <h3>Students present on the visit day</h3>
                    <p class="sub">Schools by the share of registered students present. Click a row to see those schools on the map.</p>
                    <div class="rows" id="att-rows"></div>
                </div>
                <div class="card pad">
                    <h3>Students' average English score</h3>
                    <p class="sub">Schools by their average score, out of 10. Click a row to see those schools on the map.</p>
                    <div class="rows" id="sc-rows"></div>
                </div>
            </div>
            <div class="out-h"><h3>By training firm</h3><p>Each firm trains in its own set of schools and districts, so this is not a like-for-like contest.</p></div>
            <div class="card tablewrap"><table class="vt fmt" id="firm-t"></table></div>
        </section>

        <section id="response" aria-labelledby="h-resp">
            <div class="sec-h"><h2 id="h-resp">What the department says</h2><p id="ans-sub"></p></div>
            <div class="card ans-card">
                <div class="segbar" id="segbar" role="img"></div>
                <div class="outs four" id="outs"></div>
            </div>
            <div class="card tablewrap" style="margin-top:14px">
                <div class="pad" style="padding-bottom:4px"><h3>Issue by issue</h3><p class="sub">How the department answered each kind of issue. Click a row to see those schools on the map.</p></div>
                <table class="vt iss-t" id="iss-t"></table>
                <div class="legend-row" id="iss-key"></div>
            </div>
            <div class="callout key-f" id="keyf-box" hidden>
                <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1 .5 15h15L8 1Zm-.8 5h1.6v5H7.2V6Zm0 6h1.6v1.6H7.2V12Z"/></svg>
                <div id="keyf"></div>
            </div>
            <div class="out-h"><h3>School by school</h3><p>One line per school. Click a school to read every point and the department's full response on the map.</p></div>
            <div class="card tablewrap"><table class="vt sbs" id="acts"></table></div>
            <div class="callout">
                <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1 .5 15h15L8 1Zm-.8 5h1.6v5H7.2V6Zm0 6h1.6v1.6H7.2V12Z"/></svg>
                <div id="caveat"></div>
            </div>
        </section>

        <section id="mapsec" aria-labelledby="h-map">
            <div class="sec-h"><h2 id="h-map">Find any school on the map</h2><p>Click a pin to see that school's figures from the SMU visit and the department's response.</p></div>
            <div class="tools">
                <div class="seg" role="group" aria-label="Which schools to show">
                    <button type="button" data-show="all" aria-pressed="true">All</button>
                    <button type="button" data-show="i" aria-pressed="false">With an issue</button>
                    <button type="button" data-show="v" aria-pressed="false">Visited</button>
                    <button type="button" data-show="n" aria-pressed="false">Not visited</button>
                </div>
                <select id="f-find" class="ctl" aria-label="Show only schools with this finding or response"></select>
                <div class="search">
                    <input id="q" class="ctl" type="search" placeholder="Search school, tehsil or code" aria-label="Search school, tehsil or code" autocomplete="off">
                    <div class="results" id="results" hidden></div>
                </div>
                {{-- Shown by the script while a finding or response is chosen, as on the other pages --}}
                <form id="map-download" method="POST" action="{{ route('initiatives.spoken-english.map-download', $initiative) }}" hidden>
                    @csrf
                    <input type="hidden" name="ids" id="dl-ids">
                    <input type="hidden" name="file_name" id="dl-issue">
                    <button type="submit" class="ctl dl-btn">
                        <i data-lucide="download" aria-hidden="true"></i>
                        <span id="dl-label">Download</span>
                    </button>
                </form>
            </div>
            <div class="mapgrid">
                <div class="card mapcard">
                    <div id="map" role="application" aria-label="Map of Spoken English Programme schools"></div>
                    <div class="legend" id="legend"></div>
                </div>
                <aside class="card panel" id="panel" aria-live="polite"></aside>
            </div>
            <p class="map-note" id="map-note"></p>
        </section>

        <section id="districts" aria-labelledby="h-districts">
            <div class="sec-h">
                <div class="sec-h-row">
                    <h2 id="h-districts">How districts compare</h2>
                    {{-- This section only, with every district in the table, as a PDF download (see psrp_shared/pdf-export) --}}
                    <button type="button" class="psrp-pdf-btn" data-pdf-section="districts" data-pdf-skip title="Export this section, with every district in the table, to PDF">
                        <i data-lucide="file-down" aria-hidden="true"></i>
                        <span>Export to PDF</span>
                    </button>
                </div>
                <p>Click a district to focus the whole page on it. Click a column heading to sort.</p>
            </div>
            <div class="card tablewrap">
                <table class="dt" id="dt"></table>
                <div class="more-row" hidden><button type="button" class="link" id="d-more"></button></div>
            </div>
        </section>
    </div>

    {{-- In place of the design's "About the data": the uploads and every visit on file. --}}
    <div class="psrp-wrap">
        <section class="psrp-records" id="psrp-records" aria-labelledby="h-records">
            <div class="psrp-findings">
                <div class="sec-h">
                    <h2 id="h-records">Explore the records</h2>
                    <p>Every row of the visit file in the selection. Sort by any column, search by code, school, tehsil or district, and click a row to see everything recorded for it.</p>
                </div>
            </div>

            {{-- Result of the last upload --}}
            @include('initiatives.school_education.psrp_shared.import-result')

            <x-initiative-files
                :initiative="$initiative"
                :files="$files"
                :visits-upload-url="route('initiatives.spoken-english.import', $initiative)"
                match-note="Rows are matched by school code, so nothing is duplicated; a school listed more than once keeps each of its rows."
                list-items="schools"
            >
                <x-response-form :initiative="$initiative" />
            </x-initiative-files>

            <div id="psrpRecordsBody">
                @include('initiatives.school_education.psrp_shared.records')
            </div>
        </section>

        <p class="psrp-findings se-sources">Sources: department sheet (total schools), SMU monitoring data (students registered and present, average score, sessions held), and the department's response on the issues SMU reported.</p>
    </div>

    {{-- Filled from the clicked row by the script --}}
    @include('initiatives.school_education.psrp_shared.visit-dialog')
</div>

{{-- Outside the page's container, which would otherwise change where it can be placed --}}
<div class="psrp-findings psrp-tip" id="tip" hidden></div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
@include('initiatives.school_education.psrp_shared.findings-styles')
@include('initiatives.school_education.spoken_english.partials.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
@endpush

@push('scripts')
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
@include('initiatives.school_education.spoken_english.partials.findings-script')
@include('initiatives.school_education.psrp_shared.filterbar-one-row')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
