@extends('layouts.app')

@section('title', $initiative->name)

{{--
    Tertiary Hospitals Patient Feedback, a call center campaign. Until its design arrives the page has the topbar,
    the three uploads (call files, reports, department responses: there is no department list) and every call.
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

<div class="psrp-page" id="psrpPage">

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

    {{-- The uploads and every call on file, laid out as on the Honhaar page. --}}
    <div class="psrp-wrap">
        <section class="psrp-records" id="psrp-records" aria-labelledby="h-records">
            <div class="psrp-findings">
                <div class="sec-h">
                    <h2 id="h-records">Explore the records</h2>
                    <p>Every call in the call files, as written in them, with what the call status means. DATE is the patient's visit to the hospital. Sort by any column, search by name, phone, MRN, hospital or district, and click a call to see everything kept for it. Phone numbers are shown partly hidden.</p>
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
    </div>

    {{-- Filled from the clicked row by the script --}}
    @include('initiatives.school_education.psrp_shared.visit-dialog')
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">
@include('initiatives.school_education.psrp_shared.findings-styles')
@include('initiatives.school_education.psrp_shared.records-styles')
<style>
    /* The same font and headings as the other call center page (Honhaar). */
    .psrp-findings { --font: "Inter", "Segoe UI", system-ui, -apple-system, Roboto, sans-serif; font-optical-sizing: auto; }
    .psrp-findings h2 { letter-spacing: -0.02em; }

    /* Long values are cut short in the table; the call's window shows them in full. */
    #psrpRecordsBody .psrp-table td { max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
</style>
@endpush

@push('scripts')
@include('initiatives.school_education.psrp_shared.records-script')
@include('initiatives.school_education.psrp_shared.pdf-export')
@endpush
