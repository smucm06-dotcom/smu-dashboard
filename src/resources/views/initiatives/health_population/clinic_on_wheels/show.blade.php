@extends('layouts.app')

@section('title', $initiative->name)

@section('content')
@php
    // Both are used by the shared upload result box (psrp_shared/import-result).
    $number = static fn ($value) => $value === null ? '—' : number_format((float) $value);
    $importResult = session('psrpImport');
@endphp

<div class="psrp-page" id="psrpPage" data-url="{{ route('initiatives.clinic-on-wheels.data', $initiative) }}" data-visits-url="{{ route('initiatives.clinic-on-wheels.visits', $initiative) }}" data-places-url="{{ route('initiatives.clinic-on-wheels.places', $initiative) }}" data-evidence-url="{{ route('initiatives.responses.evidence', [$initiative, '__id__']) }}">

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
                    <a href="#issues">Issues</a><a href="#changed">Impact</a><a href="#mapsec">Map</a><a href="#districts">Districts</a><a href="#psrp-records">Records</a>
                </nav>
            </div>
        </form>
    </div>

    <div class="psrp-findings psrp-wrap" id="psrpFindings">
        <p class="note" id="load-note" aria-live="polite">Loading the figures…</p>

        <section id="issues" aria-labelledby="h-issues">
            <div class="sec-h"><h2 id="h-issues">The issues that stand out</h2><p id="iss-sub"></p></div>
            <div class="tiles" id="tiles"></div>
            <div class="g2 eq">
                <div class="card pad">
                    <h3>Other things the field teams found</h3>
                    <p class="sub">Share of visits. Click a row to see those clinics on the map.</p>
                    <div class="rows" id="other-rows"></div>
                </div>
                <div class="card pad">
                    <h3>Patients and medicines</h3>
                    <p class="sub" id="pm-sub"></p>
                    <div class="mini two" id="pm"></div>
                    <div class="medlist" id="meds"></div>
                </div>
            </div>
        </section>

        <section id="changed" aria-labelledby="h-changed">
            <div class="sec-h"><h2 id="h-changed">What changed, and what the department says</h2><p id="ch-sub"></p></div>
            {{-- The design's two Impact cards --}}
            <div class="impact two" aria-label="Impact of SMU monitoring">
                <div class="imp-card" id="imp-1"><span class="imp-tag">Impact</span><div class="imp-num">&ndash;</div><div class="imp-txt"><b>Loading the figures…</b></div></div>
                <div class="imp-card" id="imp-2"><span class="imp-tag">Impact</span><div class="imp-num">&ndash;</div><div class="imp-txt"><b>Loading the figures…</b></div></div>
            </div>
            <div class="out-h"><h3>Problem by problem, first visit to latest visit</h3><p>The same clinics (same vehicle number) at their first and their latest SMU visit. Click a row to see those clinics on the map.</p></div>
            <div class="card tablewrap"><table class="vt" id="rev-t"></table>
                <div class="key"><span><i class="s-more"></i>Problem gone at latest visit</span><span><i class="s-same"></i>No change</span><span><i class="s-less"></i>New problem at latest visit</span></div>
            </div>

            <div class="out-h" id="response"><h3>Department response on the issues SMU reported</h3><p id="ans-sub"></p></div>
            <div class="card ans-card">
                <div class="segbar" id="segbar" role="img"></div>
                <div class="outs three" id="outs"></div>
            </div>
            <div class="callout">
                <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1 .5 15h15L8 1Zm-.8 5h1.6v5H7.2V6Zm0 6h1.6v1.6H7.2V12Z"/></svg>
                <div id="gap-note"></div>
            </div>
            <div class="card tablewrap" style="margin-top:14px">
                <div class="pad" style="padding-bottom:4px"><h3>What the department says, by topic</h3><p class="sub">One response can cover several topics. Click a row to see those clinics on the map.</p></div>
                <table class="vt" id="th-t"></table>
            </div>
            <div class="out-h"><h3>Report by report</h3><p>One line per answered report. Click a line to read the full response and the next visit on the map.</p></div>
            <div class="card tablewrap">
                <table class="vt sbs" id="acts"></table>
                <div class="cow-pager" id="acts-pager" hidden></div>
            </div>
            <div class="callout">
                <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1 .5 15h15L8 1Zm-.8 5h1.6v5H7.2V6Zm0 6h1.6v1.6H7.2V12Z"/></svg>
                <div id="caveat"></div>
            </div>
        </section>

        <section id="mapsec" aria-labelledby="h-map">
            <div class="sec-h"><h2 id="h-map">Find any clinic on the map, with its photos</h2><p>Click a pin to see that clinic: every SMU visit to its vehicle, the problems found, the department's response and the visit photos.</p></div>
            <div class="tools">
                <div class="seg" role="group" aria-label="Which clinics to show">
                    <button type="button" data-show="all" aria-pressed="true">All</button>
                    <button type="button" data-show="b" aria-pressed="false">Fewer problems</button>
                    <button type="button" data-show="w" aria-pressed="false">More problems</button>
                    <button type="button" data-show="s" aria-pressed="false">No change</button>
                </div>
                <select id="f-find" class="ctl" aria-label="Show only clinics with this problem or response"></select>
                <div class="search">
                    <input id="q" class="ctl" type="search" placeholder="Search vehicle number, district or place" aria-label="Search vehicle number, district or place" autocomplete="off">
                    <div class="results" id="results" hidden></div>
                </div>
                {{-- Shown by the script while a problem or response is chosen, as on the other pages --}}
                <form id="map-download" method="POST" action="{{ route('initiatives.clinic-on-wheels.map-download', $initiative) }}" hidden>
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
                    <div id="map" role="application" aria-label="Map of Clinics on Wheels"></div>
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
                <div class="cow-pager" id="d-pager" hidden></div>
            </div>
        </section>
    </div>

    {{-- In place of the design's "About the data": the uploads and every visit on file. --}}
    <div class="psrp-wrap">
        <section class="psrp-records" id="psrp-records" aria-labelledby="h-records">
            <div class="psrp-findings">
                <div class="sec-h">
                    <h2 id="h-records">Explore the records</h2>
                    <p>Every visit in the selection. Sort by any column, search by district, place or vehicle number, and click a visit to see everything recorded for it.</p>
                </div>
            </div>

            {{-- Result of the last upload --}}
            @include('initiatives.school_education.psrp_shared.import-result')

            {{-- There is no department list for the Clinics on Wheels, so its button is left out. --}}
            <x-initiative-files
                :initiative="$initiative"
                :files="$files"
                :visits-upload-url="route('initiatives.clinic-on-wheels.import', $initiative)"
                match-note="Visits are matched by the form's Timestamp and District, so nothing is duplicated."
                list-items="visits"
                :type-overrides="[\App\Models\InitiativeFile::TYPE_DEPARTMENT_LIST => ['hidden' => true]]"
            >
                @include('initiatives.health_population.clinic_on_wheels.partials.response-form')
            </x-initiative-files>

            <div id="psrpRecordsBody">
                @include('initiatives.school_education.psrp_shared.records')
            </div>
        </section>

        <p class="psrp-findings fh-sources">Sources: SMU monitoring data (Clinic on Wheels visit form, with photos) and the department response sheet on the issues SMU reported.</p>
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
{{-- The design is built on the Field Hospitals one, so it shares its styles; only what it adds is its own. --}}
@include('initiatives.health_population.field_hospitals.partials.findings-styles')
@include('initiatives.health_population.clinic_on_wheels.partials.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
@endpush

@push('scripts')
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
@include('initiatives.health_population.clinic_on_wheels.partials.findings-script')
@include('initiatives.school_education.psrp_shared.filterbar-one-row')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
