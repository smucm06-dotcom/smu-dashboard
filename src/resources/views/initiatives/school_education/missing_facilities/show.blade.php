@extends('layouts.app')

@section('title', $initiative->name)

@section('content')
@php
    // Both are used by the shared upload result box (psrp_shared/import-result).
    $number = static fn ($value) => $value === null ? '—' : number_format((float) $value);
    $importResult = session('psrpImport');
@endphp

<div class="psrp-page" id="psrpPage" data-url="{{ route('initiatives.missing-facilities.data', $initiative) }}">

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

    {{-- Filters: these apply to the whole page. The dates choose which visits count. --}}
    <div class="psrp-findings filterbar">
        {{-- Six section links (the shared styles share out the room between them). --}}
        <form class="psrp-wrap" id="psrpFilters" method="GET" action="{{ route('initiatives.show', $initiative) }}" style="--nav-pads: 12">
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
                    <a href="#impact">Claim vs field</a><a href="#progress">Progress</a><a href="#issues">Issues</a><a href="#mapsec">Map</a><a href="#districts">Districts</a><a href="#psrp-records">Records</a>
                </nav>
            </div>
        </form>
    </div>

    <div class="psrp-findings psrp-wrap" id="psrpFindings">
        <p class="note" id="load-note" aria-live="polite">Loading the figures…</p>

        <section id="impact" aria-labelledby="h-impact">
            <div class="sec-h"><h2 id="h-impact">The department's claim against SMU's field check</h2><p>The department's sheet says work has started at its schools. SMU went to the schools to see for itself. Click a figure to see those schools on the map.</p></div>
            <div class="impact two">
                <button type="button" class="imp-card" id="imp-1" data-filter="x:claim"><span class="imp-tag">Department's claim vs field</span><div class="imp-num">&ndash;</div><div class="imp-txt"><b>Loading the figures…</b></div></button>
                <button type="button" class="imp-card kcard" id="imp-2" data-filter="x:idle"><span class="imp-tag">Key finding</span><div class="imp-num">&ndash;</div><div class="imp-txt"><b>Loading the figures…</b></div></button>
            </div>
            <div class="callout">
                <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1 .5 15h15L8 1Zm-.8 5h1.6v5H7.2V6Zm0 6h1.6v1.6H7.2V12Z"/></svg>
                <div id="caveat"></div>
            </div>
        </section>

        <section id="progress" aria-labelledby="h-progress">
            <div class="sec-h"><h2 id="h-progress">How far has construction got?</h2><p>The stage of work the field team saw at each school visited, for the facility it checked.</p></div>
            <div class="prog">
                <div class="card pad" id="pg-W"></div>
                <div class="card pad" id="pg-B"></div>
            </div>
        </section>

        <section id="issues" aria-labelledby="h-issues">
            <div class="sec-h"><h2 id="h-issues">What field teams found at the schools</h2><p>Counted once per school visited. Click a figure to see those schools on the map.</p></div>
            <div class="tiles nine" id="tiles"></div>
            <div class="card pad" id="why-card" style="margin-top:14px">
                <h3>Why work had not started, as told at the school</h3>
                <p class="sub" id="why-sub"></p>
                <div class="rows" id="why-rows"></div>
            </div>
        </section>

        <section id="mapsec" aria-labelledby="h-map">
            <div class="sec-h"><h2 id="h-map">Find any school on the map, with its photos</h2><p>Each pin is a school SMU visited, coloured by the stage of work. Click a pin to see what the department says, what SMU found and the visit photos.</p></div>
            <div class="tools">
                <div class="seg" role="group" aria-label="Which schools to show">
                    <button type="button" data-show="all" aria-pressed="true">All visited</button>
                    <button type="button" data-show="C" aria-pressed="false">Completed</button>
                    <button type="button" data-show="P" aria-pressed="false">Under construction</button>
                    <button type="button" data-show="N" aria-pressed="false">Not started</button>
                    <button type="button" data-show="u" aria-pressed="false">Not visited yet</button>
                </div>
                <select id="fac" class="ctl" aria-label="Facility">
                    <option value="">Both facilities</option><option value="W">Washrooms</option><option value="B">Boundary wall</option>
                </select>
                <select id="f-find" class="ctl" aria-label="Show only schools with this finding"></select>
                <div class="search">
                    <input id="q" class="ctl" type="search" placeholder="Search school name, EMIS or tehsil" aria-label="Search school name, EMIS or tehsil" autocomplete="off">
                    <div class="results" id="results" hidden></div>
                </div>
                {{-- Shown by the script while a finding or stage is chosen, as on the other pages --}}
                <form id="map-download" method="POST" action="{{ route('initiatives.missing-facilities.map-download', $initiative) }}" hidden>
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
                    <div id="map" role="application" aria-label="Map of schools"></div>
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
                <p><span id="dt-sub"></span>Shares are of the schools visited in each district. Click a district to focus the whole page on it. Click a column heading to sort.</p>
            </div>
            <div class="card tablewrap">
                <table class="dt" id="dt"></table>
                <div class="more-row" hidden><button type="button" class="link" id="d-more"></button></div>
            </div>
        </section>
    </div>

    {{-- In place of the design's "About the data": the uploads and every visit on file. There is no department
         response file yet, so only the visit and department sheet buttons show. --}}
    <div class="psrp-wrap">
        <section class="psrp-records" id="psrp-records" aria-labelledby="h-records">
            <div class="psrp-findings">
                <div class="sec-h">
                    <h2 id="h-records">Explore the records</h2>
                    <p>Every visit in the selection. Sort by any column, search by EMIS code, school or district, and click a visit to see everything recorded for it.</p>
                </div>
            </div>

            {{-- Result of the last upload --}}
            @include('initiatives.school_education.psrp_shared.import-result')

            <x-initiative-files
                :initiative="$initiative"
                :files="$files"
                :visits-upload-url="route('initiatives.missing-facilities.import', $initiative)"
                visit-match="visit date"
                :type-overrides="[
                    \App\Models\InitiativeFile::TYPE_OUR_REPORT => ['hidden' => true],
                    \App\Models\InitiativeFile::TYPE_DEPARTMENT_RESPONSE => ['hidden' => true],
                ]"
            />

            <div id="psrpRecordsBody">
                @include('initiatives.school_education.psrp_shared.records')
            </div>
        </section>

        <p class="psrp-findings mf-sources">Sources: the School Education Department's sheet of schools needing a boundary wall or washrooms (total schools), and SMU monitoring data (school visits, with photos).</p>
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
@include('initiatives.school_education.missing_facilities.partials.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
@endpush

@push('scripts')
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
@include('initiatives.school_education.missing_facilities.partials.findings-script')
@include('initiatives.school_education.psrp_shared.filterbar-one-row')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
