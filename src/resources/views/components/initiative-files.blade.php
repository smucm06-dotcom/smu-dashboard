@props(['initiative', 'files', 'visitsUploadUrl', 'visitMatch' => 'visit date and time', 'matchNote' => null, 'listItems' => 'schools', 'typeOverrides' => [], 'backgroundUploads' => []])

@php
    // A page without EMIS codes says how its visits are matched (matchNote) and what its list holds (listItems).
    $visitsType = \App\Models\InitiativeFile::TYPE_OUR_VISITS;
    $listType = \App\Models\InitiativeFile::TYPE_DEPARTMENT_LIST;
    $reportType = \App\Models\InitiativeFile::TYPE_OUR_REPORT;
    $responseType = \App\Models\InitiativeFile::TYPE_DEPARTMENT_RESPONSE;

    $currentList = $files->get($listType)?->first();

    // Admins upload and delete. Everyone else sees the same lists, to download from, and may also upload
    // report PDFs, though not delete them.
    $canManage = auth()->user()?->can('manage', $initiative) ?? false;
    $canUploadReport = auth()->user()?->can('uploadReport', $initiative) ?? false;

    $types = [
        $visitsType => [
            'button' => 'Upload CSV',
            'viewButton' => 'Visit files',
            'icon' => 'upload',
            'viewIcon' => 'file-spreadsheet',
            'title' => 'Upload visit records',
            'hint' => 'CSV or Excel (.xlsx), up to 20 MB',
            'accept' => '.csv,.xlsx',
            'listTitle' => 'Uploaded visit files',
            'empty' => 'No visit files have been uploaded yet.',
            'showEntries' => true,
            'notes' => [
                'You can upload the same file again after adding rows. '.($matchNote ?? 'Visits are matched by EMIS code and '.$visitMatch.', so nothing is duplicated.'),
                'New visits are added and changed ones are updated. Visits not in the file are kept.',
                'Every row is checked first. If any row has a problem, nothing is saved and the problems are listed.',
            ],
            'deleteWarning' => 'Only the file is removed. Visit records already saved from it stay in the table.',
        ],
        $listType => [
            'button' => 'Department list',
            'icon' => 'file-spreadsheet',
            'title' => 'Upload department list',
            'hint' => 'CSV or Excel (.xlsx), up to 20 MB',
            'accept' => '.csv,.xlsx',
            'listTitle' => 'Current department list',
            'empty' => 'No department list has been uploaded yet.',
            'showEntries' => true,
            'deleteWarning' => 'The '.$listItems.' saved from it are removed from this page too.',
        ],
        $reportType => [
            'button' => 'Upload report',
            'viewButton' => 'Reports',
            'icon' => 'file-text',
            'title' => 'Upload report',
            'hint' => 'PDF only, up to 100 MB',
            'accept' => '.pdf',
            'listTitle' => 'Uploaded reports',
            'empty' => 'No reports have been uploaded yet.',
            // Several reports can be chosen at once and are sent one by one, each with its own progress bar.
            'multiple' => ['one' => 'report', 'many' => 'reports'],
        ],
        $responseType => [
            'button' => 'Department response',
            'viewButton' => 'Department responses',
            'icon' => 'file-check',
            'title' => 'Upload department response',
            'hint' => 'PDF, CSV or Excel (.xlsx), up to 100 MB',
            'accept' => '.pdf,.csv,.xlsx',
            'listTitle' => 'Uploaded department responses',
            'empty' => 'No department responses have been uploaded yet.',
            'showEntries' => true,
            'notes' => [
                'A CSV or Excel file replaces the earlier one, so the page always compares against the latest file. The earlier file and its replies are deleted.',
                'PDF letters from the department are kept beside it and replace nothing.',
                'If the new file cannot be read, nothing changes.',
            ],
            'deleteWarning' => 'Replies saved from it are removed from this page too.',
        ],
    ];

    // Where the response file adds to the replies already saved (School Education), each upload is kept and
    // none replaces another, so the window says how replies are matched and checked.
    $appendingResponses = \App\Support\Responses\ResponseFileUpload::importFor($initiative);

    if ($appendingResponses !== null) {
        $types[$responseType]['notes'] = [
            'Upload the department\'s same file each time they add replies. Replies are matched by '.$appendingResponses->matchedBy().', so nothing is added twice.',
            'New replies are added and changed ones are updated. Replies no longer in the file are kept, and every uploaded file stays in the list.',
            'The headings must be: '.implode(', ', $appendingResponses->headings()).'. The headings and every row are checked first. If anything is wrong, nothing is saved and each problem is listed.',
            'PDF letters from the department are kept beside them.',
        ];
        $types[$responseType]['deleteWarning'] = 'Only the file is removed. Replies already saved from it stay on this page.';
    }

    // A page can word a button's window its own way (the call center pages: typeOverrides), and have a
    // button's file read in the background with a progress bar (backgroundUploads: type => upload address,
    // see call_center/shared/upload-progress). Other pages pass neither and keep the wording above.
    foreach ($typeOverrides as $overriddenType => $override) {
        if (isset($types[$overriddenType])) {
            $types[$overriddenType] = array_merge($types[$overriddenType], $override);
        }

        // A page that has no such file leaves its button out ('hidden' => true): a campaign with no department list.
        if (! empty($override['hidden'])) {
            unset($types[$overriddenType]);
        }
    }

    // Only the buttons and files this user may see (InitiativePolicy): a department user gets the reports and,
    // of the department responses, the latest file and PDF letters; the visit files and department list are
    // left out. The download address checks the same rule.
    $viewer = auth()->user();
    $types = array_filter($types, fn ($config, $type) => $viewer?->can('seeFiles', [$initiative, $type]) ?? false, ARRAY_FILTER_USE_BOTH);

    if ($viewer?->isDepartmentUser()) {
        $files = $files->map(fn ($list) => $list->filter(fn ($file) => $viewer->can('downloadFile', [$initiative, $file]))->values());
    }

    // The response file whose replies the page uses now. A new CSV or Excel file replaces it.
    $currentResponse = $files->get($responseType, collect())
        ->first(fn ($file) => strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)) !== 'pdf');

    $failedUpload = session('initiativeFileError');
    $failedType = $failedUpload['type'] ?? null;
    $deletedFile = session('initiativeFileDeleted');
@endphp

<div class="ifile-section" id="initiative-files">
    @if (session('initiativeFileSaved'))
        <p class="ifile-saved" role="status">
            <i data-lucide="circle-check" aria-hidden="true"></i>
            {{ session('initiativeFileSaved') }}
        </p>
    @endif

    <div class="ifile-buttons">
        @foreach ($types as $type => $config)
            @php
                $count = $files->get($type, collect())->count();
                $canUpload = $canManage || ($type === $reportType && $canUploadReport);
                $buttonText = $canUpload ? $config['button'] : ($config['viewButton'] ?? $config['button']);
                $buttonIcon = $canUpload ? $config['icon'] : ($config['viewIcon'] ?? $config['icon']);
            @endphp
            <button
                type="button"
                class="ifile-btn"
                data-file-dialog="initiativeFileDialog-{{ $type }}"
                aria-label="{{ $buttonText }}, {{ number_format($count) }} uploaded"
            >
                <i data-lucide="{{ $buttonIcon }}" aria-hidden="true"></i>
                {{ $buttonText }}
                <span class="ifile-count" aria-hidden="true">{{ number_format($count) }}</span>
            </button>
        @endforeach

        {{-- More buttons a page adds after these, such as Submit response (x-response-form). --}}
        {{ $slot }}
    </div>
</div>

@foreach ($types as $type => $config)
    @php
        $isVisits = $type === $visitsType;
        $hasFailed = $failedType === $type;
        $hasDeleted = ($deletedFile['type'] ?? null) === $type;
        $showEntries = $config['showEntries'] ?? false;
        $uploadedFiles = $files->get($type, collect());
        $canUpload = $canManage || ($type === $reportType && $canUploadReport);
        // Upload report: many files at once, sent in the background (see the script below).
        $isMulti = ! empty($config['multiple']) && ! isset($backgroundUploads[$type]);
    @endphp

    <dialog
        class="ifile-dialog"
        id="initiativeFileDialog-{{ $type }}"
        aria-labelledby="initiativeFileTitle-{{ $type }}"
        @if ($hasFailed || $hasDeleted) data-open-on-load @endif
    >
        <div class="ifile-dialog-header">
            <div>
                <h4 id="initiativeFileTitle-{{ $type }}">{{ $canUpload ? $config['title'] : $config['listTitle'].' ('.number_format($uploadedFiles->count()).')' }}</h4>
                @if ($canUpload)
                    <p>{{ $config['hint'] }}</p>
                @endif
            </div>
            <button type="button" class="ifile-dialog-close" data-file-dialog-close aria-label="Close">
                <i data-lucide="x" aria-hidden="true"></i>
            </button>
        </div>

        @if ($canUpload)
        <form
            class="ifile-form"
            method="POST"
            action="{{ $backgroundUploads[$type] ?? ($isVisits ? $visitsUploadUrl : route('initiatives.files.store', $initiative)) }}"
            enctype="multipart/form-data"
            @isset($backgroundUploads[$type]) data-background-upload @endisset
            @if ($isMulti)
                data-multi-upload
                data-multi-one="{{ $config['multiple']['one'] }}"
                data-multi-many="{{ $config['multiple']['many'] }}"
            @endif
            @if ($type === $listType && $currentList)
                data-confirm="Replace &quot;{{ $currentList->original_name }}&quot; with the new file? The current list will be permanently deleted."
            @elseif ($type === $responseType && $currentResponse && $appendingResponses === null)
                data-confirm="A CSV or Excel file replaces &quot;{{ $currentResponse->original_name }}&quot;, and its replies will be permanently deleted. A PDF is only added. Continue?"
            @endif
        >
            @csrf

            @if (! $isVisits || isset($backgroundUploads[$type]))
                <input type="hidden" name="type" value="{{ $type }}">
            @endif

            @if ($hasFailed)
                <p class="ifile-error" role="alert">{{ $failedUpload['message'] }}</p>
            @endif

            @if ($hasDeleted)
                <p class="ifile-saved" role="status">
                    <i data-lucide="circle-check" aria-hidden="true"></i>
                    {{ $deletedFile['message'] }}
                </p>
            @endif

            @if ($isMulti)
                {{-- Files are chosen (or dropped) into a list, checked, then sent one by one with a bar each. --}}
                <div class="ifile-drop" data-multi-drop>
                    <i data-lucide="upload" aria-hidden="true"></i>
                    <p class="ifile-drop-title">
                        Drag PDF files here, or
                        <label class="ifile-drop-pick" for="initiativeFileInput-{{ $type }}">choose files</label>
                    </p>
                    <p class="ifile-drop-hint">Choose as many as you need, and add more while others upload.</p>
                    <input
                        class="ifile-sr-only"
                        id="initiativeFileInput-{{ $type }}"
                        type="file"
                        name="file"
                        accept="{{ $config['accept'] }}"
                        data-max-mb="100"
                        multiple
                    >
                </div>

                <p class="ifile-multi-notice" data-multi-notice role="status" aria-live="polite" hidden></p>

                <div class="ifile-queue" data-multi-queue hidden>
                    <div class="ifile-queue-head">
                        <span class="ifile-queue-summary" data-multi-summary aria-live="polite"></span>
                        <div class="ifile-bar ifile-bar--total" aria-hidden="true"><span data-multi-total></span></div>
                    </div>
                    <ul class="ifile-queue-list" data-multi-list></ul>
                </div>

                <div class="ifile-actions">
                    <button type="button" class="ifile-btn" data-multi-clear hidden>Clear finished</button>
                    <button type="button" class="ifile-btn" data-file-dialog-close>Close</button>
                    <button type="button" class="ifile-btn ifile-btn--primary" data-multi-start disabled>Upload</button>
                </div>
            @else
            <label class="ifile-label" for="initiativeFileInput-{{ $type }}">File</label>
            <input
                class="ifile-file-input"
                id="initiativeFileInput-{{ $type }}"
                type="file"
                name="file"
                accept="{{ $config['accept'] }}"
                required
            >
            @endif

            @if (! $isMulti && ! empty($config['notes']))
                <ul class="ifile-notes">
                    @foreach ($config['notes'] as $note)
                        <li>{{ $note }}</li>
                    @endforeach
                </ul>
            @endif

            @unless ($isMulti)
            <div class="ifile-actions">
                <button type="button" class="ifile-btn" data-file-dialog-close>Cancel</button>
                <button type="submit" class="ifile-btn ifile-btn--primary">Upload</button>
            </div>
            @endunless
        </form>
        @endif

        <section class="ifile-uploaded" aria-labelledby="{{ $canUpload ? 'initiativeFileList-'.$type : 'initiativeFileTitle-'.$type }}">
            @if ($canUpload)
                <h5 id="initiativeFileList-{{ $type }}">{{ $config['listTitle'] }} ({{ number_format($uploadedFiles->count()) }})</h5>
            @endif

            @if ($uploadedFiles->isEmpty())
                <p class="ifile-empty">{{ $config['empty'] }}</p>
            @else
                <div class="ifile-table-wrapper" role="region" aria-label="{{ $config['listTitle'] }}" tabindex="0">
                    <table class="ifile-table">
                        <thead>
                            <tr>
                                <th scope="col">File</th>
                                <th scope="col">Uploaded</th>
                                @if ($showEntries)
                                    <th scope="col" class="is-numeric">Entries</th>
                                @endif
                                <th scope="col">Uploaded by</th>
                                @if ($canManage)
                                    <th scope="col" class="ifile-action-cell" aria-label="Delete"></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($uploadedFiles as $file)
                                <tr>
                                    <td>
                                        <a href="{{ route('initiatives.files.download', [$initiative, $file]) }}" title="Download {{ $file->original_name }}">
                                            <i data-lucide="download" aria-hidden="true"></i>
                                            {{ $file->original_name }}
                                        </a>
                                    </td>
                                    {{-- Stored in UTC, shown in local time so the date is not a day behind. --}}
                                    <td class="is-nowrap">{{ $file->created_at->timezone('Asia/Karachi')->format('j M Y') }}</td>
                                    @if ($showEntries)
                                        <td class="is-numeric">{{ $file->row_count === null ? '—' : number_format($file->row_count) }}</td>
                                    @endif
                                    <td>{{ $file->uploader?->name ?? '—' }}</td>
                                    @if ($canManage)
                                        <td class="ifile-action-cell">
                                            <form
                                                class="ifile-delete-form"
                                                method="POST"
                                                action="{{ route('initiatives.files.destroy', [$initiative, $file]) }}"
                                                data-confirm="Delete &quot;{{ $file->original_name }}&quot;? {{ $config['deleteWarning'] ?? '' }} This cannot be undone."
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="ifile-delete-btn"
                                                    aria-label="Delete {{ $file->original_name }}"
                                                    title="Delete"
                                                >
                                                    <i data-lucide="trash-2" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($isVisits && $canManage)
                    <p class="ifile-list-note">{{ $config['listNote'] ?? 'Deleting a file here removes only the file, not the visit records saved from it.' }}</p>
                @endif
            @endif
        </section>
    </dialog>
@endforeach

@push('styles')
<style>
    .ifile-section {
        margin-bottom: 16px;
        scroll-margin-top: var(--psrp-anchor-offset, 16px);
    }

    .ifile-saved {
        display: flex;
        align-items: flex-start;
        gap: 7px;
        margin: 0 0 10px;
        padding: 10px 12px;
        font-size: 12px;
        line-height: 1.5;
        background: #EEF8F1;
        border: 1px solid #A9D8B8;
        border-radius: 9px;
        overflow-wrap: anywhere;
    }

    .ifile-saved svg {
        width: 16px;
        height: 16px;
        color: #146C2E;
    }

    .ifile-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .ifile-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        height: 36px;
        padding: 0 12px;
        color: var(--text);
        font-size: 12px;
        font-weight: 500;
        white-space: nowrap;
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: 8px;
        transition: background .2s, border-color .2s;
    }

    .ifile-btn svg {
        width: 14px;
        height: 14px;
    }

    .ifile-btn:hover:not(:disabled) {
        background: var(--primary-light);
        border-color: var(--primary);
    }

    .ifile-btn:disabled {
        cursor: not-allowed;
        opacity: .6;
    }

    .ifile-btn--primary {
        color: #fff;
        font-weight: 600;
        background: var(--primary);
        border-color: var(--primary);
    }

    .ifile-btn--primary:hover:not(:disabled) {
        background: var(--primary-dark);
        border-color: var(--primary-dark);
    }

    .ifile-count {
        min-width: 20px;
        padding: 0 6px;
        color: var(--primary);
        font-size: 10px;
        font-weight: 600;
        line-height: 18px;
        text-align: center;
        background: var(--primary-light);
        border-radius: 999px;
    }

    .ifile-dialog {
        width: calc(100% - 32px);
        max-width: 680px;
        max-height: calc(100vh - 48px);
        max-height: calc(100dvh - 32px);
        padding: 0;
        color: var(--text);
        border: none;
        border-radius: 14px;
    }

    /* Below a long list of uploaded files: how many are shown, while more come into view on scrolling. */
    .ifile-more {
        margin: 10px 0 0;
        color: var(--muted, #64748b);
        font-size: 12.5px;
        text-align: center;
    }

    .ifile-dialog::backdrop {
        background: rgba(11, 69, 52, .45);
    }

    .ifile-dialog-header {
        position: sticky;
        top: 0;
        z-index: 2;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 16px 20px;
        background: var(--white);
        border-bottom: 1px solid var(--border);
    }

    .ifile-dialog-header h4 {
        margin: 0 0 3px;
        font-size: 15px;
        font-weight: 700;
    }

    .ifile-dialog-header p {
        margin: 0;
        color: var(--muted);
        font-size: 11px;
    }

    .ifile-dialog-close {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        width: 36px;
        height: 36px;
        padding: 0;
        color: var(--text);
        background: none;
        border: 1px solid var(--border);
        border-radius: 8px;
    }

    .ifile-dialog-close svg {
        width: 16px;
        height: 16px;
    }

    .ifile-form {
        padding: 16px 20px 0;
    }

    .ifile-error {
        margin: 0 0 12px;
        padding: 9px 12px;
        color: #A61B1B;
        font-size: 12px;
        line-height: 1.5;
        background: #FDF0F0;
        border: 1px solid #EDB9B9;
        border-radius: 9px;
        overflow-wrap: anywhere;
    }

    .ifile-label {
        display: block;
        margin-bottom: 5px;
        font-size: 12px;
        font-weight: 600;
    }

    .ifile-file-input {
        display: block;
        width: 100%;
        padding: 9px;
        font-size: 12px;
        background: var(--bg);
        border: 1px dashed var(--border);
        border-radius: 9px;
    }

    .ifile-notes {
        margin: 12px 0 0;
        padding-left: 18px;
        color: var(--muted);
        font-size: 11px;
        line-height: 1.6;
        overflow-wrap: anywhere;
    }

    .ifile-notes li + li {
        margin-top: 4px;
    }

    .ifile-actions {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 14px 0 16px;
    }

    .ifile-uploaded {
        padding: 14px 20px 20px;
        background: var(--bg);
        border-top: 1px solid var(--border);
    }

    .ifile-uploaded h5 {
        margin: 0 0 10px;
        font-size: 12px;
        font-weight: 600;
    }

    .ifile-empty {
        margin: 0;
        color: var(--muted);
        font-size: 12px;
    }

    .ifile-table-wrapper {
        overflow-x: auto;
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: 9px;
    }

    .ifile-table {
        width: 100%;
        font-size: 11px;
        text-align: left;
        border-collapse: collapse;
    }

    .ifile-table th {
        padding: 8px 10px;
        font-weight: 600;
        white-space: nowrap;
        background: var(--primary-light);
    }

    .ifile-table td {
        padding: 8px 10px;
        vertical-align: top;
        border-top: 1px solid var(--border);
        overflow-wrap: anywhere;
    }

    .ifile-table td:first-child {
        min-width: 170px;
    }

    .ifile-table a {
        display: inline-flex;
        align-items: flex-start;
        gap: 5px;
        color: var(--primary);
        font-weight: 600;
    }

    .ifile-table a:hover {
        text-decoration: underline;
    }

    .ifile-table a svg {
        width: 13px;
        height: 13px;
        margin-top: 1px;
    }

    .ifile-table .is-numeric {
        text-align: right;
        white-space: nowrap; /* a number such as 1,018,631 stays on one line */
    }

    .ifile-table .is-nowrap {
        white-space: nowrap;
    }

    /* Stays in view while the table scrolls sideways on small screens. */
    .ifile-table .ifile-action-cell {
        position: sticky;
        right: 0;
        width: 1%;
        padding: 4px 8px;
        vertical-align: middle;
        background: var(--white);
        box-shadow: -1px 0 0 var(--border);
    }

    .ifile-table th.ifile-action-cell {
        background: var(--primary-light);
    }

    .ifile-delete-form {
        margin: 0;
    }

    .ifile-delete-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        padding: 0;
        color: #A61B1B;
        background: none;
        border: 1px solid transparent;
        border-radius: 7px;
        transition: background .2s, border-color .2s;
    }

    .ifile-delete-btn svg {
        width: 15px;
        height: 15px;
    }

    .ifile-delete-btn:hover {
        background: #FDF0F0;
        border-color: #EDB9B9;
    }

    .ifile-list-note {
        margin: 8px 0 0;
        color: var(--muted);
        font-size: 11px;
        line-height: 1.5;
    }

    /* Upload report: many files at once. Choose or drop files into a list, then upload them, each with a bar. */
    .ifile-form[data-multi-upload] [hidden] {
        display: none !important;
    }

    .ifile-sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .ifile-drop {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        padding: 18px 14px;
        text-align: center;
        background: var(--bg);
        border: 1.5px dashed var(--border);
        border-radius: 10px;
        transition: background .15s, border-color .15s;
    }

    .ifile-drop > svg {
        width: 22px;
        height: 22px;
        color: var(--primary);
    }

    .ifile-drop.is-over {
        background: var(--primary-light);
        border-color: var(--primary);
    }

    .ifile-drop-title {
        margin: 0;
        font-size: 13px;
        font-weight: 600;
    }

    .ifile-drop-pick {
        color: var(--primary);
        text-decoration: underline;
        text-underline-offset: 2px;
        cursor: pointer;
    }

    .ifile-drop:focus-within .ifile-drop-pick {
        outline: 2px solid var(--gold);
        outline-offset: 2px;
        border-radius: 3px;
    }

    .ifile-drop-hint {
        margin: 0;
        color: var(--muted);
        font-size: 11px;
    }

    .ifile-multi-notice {
        margin: 10px 0 0;
        padding: 8px 12px;
        color: #7A4B00;
        font-size: 12px;
        line-height: 1.5;
        background: #FFF7E6;
        border: 1px solid #F0D49A;
        border-radius: 9px;
        overflow-wrap: anywhere;
    }

    .ifile-queue {
        margin-top: 12px;
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: 10px;
    }

    .ifile-queue-head {
        display: flex;
        flex-direction: column;
        gap: 6px;
        padding: 10px 12px;
        border-bottom: 1px solid var(--border);
    }

    .ifile-queue-summary {
        font-size: 12px;
        font-weight: 600;
    }

    .ifile-queue-list {
        max-height: 300px;
        margin: 0;
        padding: 0;
        overflow-y: auto;
        list-style: none;
    }

    .ifile-qitem {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 4px 10px;
        align-items: center;
        padding: 9px 12px;
        font-size: 12px;
    }

    .ifile-qitem + .ifile-qitem {
        border-top: 1px solid var(--border);
    }

    .ifile-qname {
        min-width: 0;
        overflow: hidden;
        font-weight: 600;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    .ifile-qname a {
        color: var(--primary);
    }

    .ifile-qname a:hover {
        text-decoration: underline;
    }

    .ifile-qactions {
        display: flex;
        gap: 4px;
        grid-row: span 2;
    }

    .ifile-qbtn {
        height: 28px;
        padding: 0 9px;
        color: var(--text);
        font-size: 11px;
        font-weight: 500;
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: 7px;
    }

    .ifile-qbtn:hover {
        background: var(--primary-light);
        border-color: var(--primary);
    }

    .ifile-qmeta {
        display: flex;
        flex-wrap: wrap;
        gap: 2px 8px;
        align-items: center;
        min-width: 0;
        color: var(--muted);
        font-size: 11px;
        overflow-wrap: anywhere;
    }

    .ifile-qitem.is-done .ifile-qstatus {
        color: #146C2E;
        font-weight: 600;
    }

    .ifile-qitem.is-failed .ifile-qstatus {
        color: #A61B1B;
        font-weight: 600;
    }

    .ifile-qitem .ifile-bar {
        grid-column: 1 / -1;
    }

    .ifile-bar {
        height: 5px;
        overflow: hidden;
        background: var(--bg);
        border-radius: 999px;
    }

    .ifile-bar > span {
        display: block;
        width: 0;
        height: 100%;
        background: var(--primary);
        border-radius: inherit;
        transition: width .2s ease;
    }

    .ifile-qitem.is-done .ifile-bar > span {
        background: #2F9E55;
    }

    .ifile-qitem.is-failed .ifile-bar > span {
        background: #D64545;
    }

    /* Sent, now being saved: the bar moves without a figure. */
    .ifile-qitem.is-saving .ifile-bar > span {
        width: 40% !important;
        animation: ifile-saving 1.1s ease-in-out infinite;
    }

    @keyframes ifile-saving {
        from { transform: translateX(-100%); }
        to { transform: translateX(250%); }
    }

    @media (prefers-reduced-motion: reduce) {
        .ifile-qitem.is-saving .ifile-bar > span {
            width: 100% !important;
            animation: none;
            opacity: .6;
        }
    }

    .ifile-section button:focus-visible,
    .ifile-dialog a:focus-visible,
    .ifile-dialog button:focus-visible,
    .ifile-dialog input:focus-visible,
    .ifile-table-wrapper:focus-visible {
        outline: 2px solid var(--gold);
        outline-offset: 2px;
    }

    @media (max-width: 650px) {
        .ifile-buttons {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .ifile-buttons .ifile-btn {
            padding: 0 8px;
            white-space: normal;
            line-height: 1.2;
        }
    }
</style>
@endpush

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Uploaded files shown at first, and added each time the list is scrolled to its end.
        const FILES_AT_ONCE = 8;

        // Upload report: files sent at the same time; the rest wait their turn.
        const UPLOADS_AT_ONCE = 3;

        // After reports are uploaded the page reloads, so its counts include them; this says how many there were.
        const SAVED_NOTE = 'ifile-multi-saved';

        const savedNote = sessionStorage.getItem(SAVED_NOTE);
        const filesSection = document.getElementById('initiative-files');

        if (savedNote && filesSection) {
            sessionStorage.removeItem(SAVED_NOTE);

            const note = document.createElement('p');
            note.className = 'ifile-saved';
            note.setAttribute('role', 'status');
            note.textContent = savedNote;
            filesSection.prepend(note);
        }

        // Upload report: many files chosen (or dropped) at once go into a list. "Upload" sends them one by one in
        // the background, each with its own bar, and more can be added while they go. A file that fails can be
        // tried again; the others are not affected. Each file is saved exactly as one chosen on its own would be.
        function setUpMultiUpload(dialog, form) {
            const input = form.querySelector('input[type="file"]');
            const notice = form.querySelector('[data-multi-notice]');
            const queueBox = form.querySelector('[data-multi-queue]');
            const list = form.querySelector('[data-multi-list]');
            const summary = form.querySelector('[data-multi-summary]');
            const totalBar = form.querySelector('[data-multi-total]');
            const startButton = form.querySelector('[data-multi-start]');
            const clearButton = form.querySelector('[data-multi-clear]');
            const drop = form.querySelector('[data-multi-drop]');
            const token = form.querySelector('input[name="_token"]').value;
            const type = form.querySelector('input[name="type"]').value;
            const one = form.dataset.multiOne;
            const many = form.dataset.multiMany;
            const maxMb = Number(input.dataset.maxMb);
            const extensions = input.accept.split(',').map(function (e) { return e.trim().toLowerCase(); }).filter(Boolean);
            const items = [];
            let saved = 0;
            let closed = false;
            let dragDepth = 0;

            const ACTIVE = ['waiting', 'uploading', 'saving'];

            function plural(n, singular, several) {
                return n.toLocaleString() + ' ' + (n === 1 ? singular : several);
            }

            function size(bytes) {
                if (bytes < 1024 * 1024) {
                    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
                }

                return (bytes / 1024 / 1024).toFixed(1) + ' MB';
            }

            function count(states) {
                return items.filter(function (item) { return states.includes(item.state); }).length;
            }

            // Why the file can't be sent, checked before it is.
            function problemWith(file) {
                const extension = '.' + (file.name.split('.').pop() || '').toLowerCase();

                if (! extensions.includes(extension)) {
                    return 'Only ' + extensions.map(function (e) { return e.slice(1).toUpperCase(); }).join(', ') + ' files can be uploaded here.';
                }

                if (file.size === 0) {
                    return 'This file is empty.';
                }

                if (file.size > maxMb * 1024 * 1024) {
                    return 'Larger than ' + maxMb + ' MB, the most that can be uploaded.';
                }

                return null;
            }

            function addFiles(files) {
                let repeated = 0;

                Array.from(files).forEach(function (file) {
                    const key = [file.name, file.size, file.lastModified].join('|');

                    // The same file chosen twice is sent once.
                    if (items.some(function (item) { return item.key === key; })) {
                        repeated++;
                        return;
                    }

                    const problem = problemWith(file);
                    const item = { file: file, key: key, state: problem ? 'failed' : 'ready', loaded: 0, message: problem, final: problem !== null };

                    items.push(item);
                    build(item);
                });

                notice.hidden = repeated === 0;
                notice.textContent = repeated === 0 ? '' : plural(repeated, 'file was', 'files were') + ' already in the list, so ' + (repeated === 1 ? 'it was' : 'they were') + ' not added again.';

                // The same file can be chosen again once it is taken off the list.
                input.value = '';
                update();
            }

            function build(item) {
                const row = document.createElement('li');
                row.className = 'ifile-qitem';

                const name = document.createElement('span');
                name.className = 'ifile-qname';
                name.title = item.file.name;
                name.textContent = item.file.name;

                const actions = document.createElement('span');
                actions.className = 'ifile-qactions';

                const meta = document.createElement('span');
                meta.className = 'ifile-qmeta';

                const fileSize = document.createElement('span');
                fileSize.textContent = size(item.file.size);

                const status = document.createElement('span');
                status.className = 'ifile-qstatus';

                meta.append(fileSize, status);

                const bar = document.createElement('div');
                bar.className = 'ifile-bar';
                bar.setAttribute('aria-hidden', 'true');
                bar.append(document.createElement('span'));

                row.append(name, actions, meta, bar);
                list.append(row);

                item.row = row;
                item.name = name;
                item.actions = actions;
                item.status = status;
                item.bar = bar;

                paint(item);
            }

            function action(item, label, handler) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'ifile-qbtn';
                button.textContent = label;
                button.setAttribute('aria-label', label + ' ' + item.file.name);
                button.addEventListener('click', handler);
                item.actions.append(button);
            }

            function remove(item) {
                items.splice(items.indexOf(item), 1);
                item.row.remove();
                update();
            }

            function paint(item) {
                const percent = item.file.size === 0 ? 0 : Math.min(100, Math.round(item.loaded / item.file.size * 100));

                item.row.classList.toggle('is-done', item.state === 'done');
                item.row.classList.toggle('is-failed', item.state === 'failed');
                item.row.classList.toggle('is-saving', item.state === 'saving');

                item.status.textContent = {
                    ready: 'Ready to upload',
                    waiting: 'Waiting…',
                    uploading: 'Uploading ' + percent + '%',
                    saving: 'Saving…',
                    done: 'Uploaded',
                    failed: item.message,
                }[item.state];

                // A file that was never sent has no bar.
                item.bar.hidden = item.state === 'ready' || (item.state === 'failed' && item.final);
                item.bar.firstElementChild.style.width = (item.state === 'done' ? 100 : percent) + '%';

                // Once saved, its name downloads it, as in the list below.
                if (item.state === 'done' && item.url && ! item.name.querySelector('a')) {
                    const link = document.createElement('a');
                    link.href = item.url;
                    link.textContent = item.file.name;
                    item.name.replaceChildren(link);
                }

                item.actions.replaceChildren();

                if (item.state === 'ready' || item.state === 'waiting') {
                    action(item, 'Remove', function () { remove(item); });
                } else if (item.state === 'uploading') {
                    // Only while it is still being sent: once sent, the server may already be saving it.
                    action(item, 'Cancel', function () { item.xhr?.abort(); });
                } else if (item.state === 'failed') {
                    if (! item.final) {
                        action(item, 'Retry', function () {
                            item.state = 'waiting';
                            item.loaded = 0;
                            paint(item);
                            pump();
                            update();
                        });
                    }

                    // Only takes the message off this list: nothing was saved, so there is nothing to delete.
                    action(item, 'Dismiss', function () { remove(item); });
                }
            }

            function update() {
                const ready = count(['ready']);
                const active = count(ACTIVE);
                const done = count(['done']);
                const failed = count(['failed']);
                const copies = items.filter(function (item) { return item.duplicate; }).length;
                const refused = items.filter(function (item) { return item.final; }).length - copies;
                const sent = items.filter(function (item) { return item.state !== 'ready' && ! item.final; });
                const totalBytes = sent.reduce(function (sum, item) { return sum + item.file.size; }, 0);
                const loadedBytes = sent.reduce(function (sum, item) { return sum + (item.state === 'done' ? item.file.size : item.loaded); }, 0);

                queueBox.hidden = items.length === 0;
                startButton.disabled = ready === 0;
                startButton.textContent = ready === 0 ? 'Upload' : 'Upload ' + plural(ready, 'file', 'files');
                clearButton.hidden = active > 0 || done + failed === 0;

                const parts = [];

                if (sent.length > 0) {
                    parts.push((active > 0 ? 'Uploading: ' : '') + done.toLocaleString() + ' of ' + sent.length.toLocaleString() + ' uploaded');
                }

                // Failed on the way (can be retried), and refused before sending (wrong type, too large).
                if (failed - refused - copies > 0) {
                    parts.push((failed - refused - copies).toLocaleString() + ' failed');
                }

                if (copies > 0) {
                    parts.push(copies.toLocaleString() + ' already uploaded');
                }

                if (refused > 0) {
                    parts.push(plural(refused, 'file', 'files') + ' can’t be uploaded');
                }

                if (ready > 0) {
                    parts.push(plural(ready, 'file', 'files') + ' ready to upload');
                }

                summary.textContent = parts.join(' · ');
                totalBar.parentElement.hidden = sent.length === 0;
                totalBar.style.width = (totalBytes === 0 ? 0 : Math.round(loadedBytes / totalBytes * 100)) + '%';
            }

            // Starts waiting files while fewer than UPLOADS_AT_ONCE are being sent.
            function pump() {
                let running = count(['uploading', 'saving']);

                items.forEach(function (item) {
                    if (item.state === 'waiting' && running < UPLOADS_AT_ONCE) {
                        running++;
                        send(item);
                    }
                });
            }

            function send(item) {
                const xhr = new XMLHttpRequest();
                const data = new FormData();

                data.append('type', type);
                data.append('file', item.file, item.file.name);

                item.xhr = xhr;
                item.state = 'uploading';
                item.loaded = 0;
                paint(item);

                xhr.open('POST', form.action);
                xhr.setRequestHeader('X-CSRF-TOKEN', token);
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                xhr.setRequestHeader('Accept', 'application/json');

                xhr.upload.addEventListener('progress', function (event) {
                    if (event.lengthComputable && item.state === 'uploading') {
                        item.loaded = event.loaded / event.total * item.file.size;
                        paint(item);
                        update();
                    }
                });

                // Everything is sent; the server checks and saves it now.
                xhr.upload.addEventListener('load', function () {
                    if (item.state === 'uploading') {
                        item.loaded = item.file.size;
                        item.state = 'saving';
                        paint(item);
                        update();
                    }
                });

                xhr.addEventListener('load', function () { finish(item, xhr); });
                xhr.addEventListener('error', function () { fail(item, 'The connection was lost. Check the network, then retry.'); });
                xhr.addEventListener('abort', function () { fail(item, 'Cancelled.'); });

                xhr.send(data);
            }

            function finish(item, xhr) {
                let body = null;

                try {
                    body = JSON.parse(xhr.responseText);
                } catch (error) {
                    body = null;
                }

                if (xhr.status === 201 && body && body.file) {
                    item.state = 'done';
                    item.url = body.file.downloadUrl;
                    item.xhr = null;
                    saved++;
                    paint(item);
                    pump();
                    update();
                    reloadIfFinished();

                    return;
                }

                // Refused for the file itself (not a real PDF, or already on the page): sending it again would be
                // refused again.
                item.final = xhr.status === 422 || xhr.status === 409;
                item.duplicate = xhr.status === 409;

                fail(item, {
                    401: 'You have been signed out. Sign in again, then upload this file again.',
                    403: 'You are not allowed to upload files here.',
                    409: body && body.message,
                    413: 'Larger than the server accepts (' + maxMb + ' MB).',
                    419: 'This page has been open too long. Refresh it, then upload this file again.',
                    422: body && body.message,
                    429: 'Too many uploads at once. Wait a moment, then retry.',
                }[xhr.status] || 'The file could not be uploaded. Please retry.');
            }

            function fail(item, message) {
                item.state = 'failed';
                item.message = message;
                item.xhr = null;
                paint(item);
                pump();
                update();
                reloadIfFinished();
            }

            function reloadIfFinished() {
                if (! closed || saved === 0 || count(ACTIVE) > 0) {
                    return;
                }

                sessionStorage.setItem(SAVED_NOTE, plural(saved, one + ' was', many + ' were') + ' uploaded.');
                window.location.hash = 'initiative-files';
                window.location.reload();
            }

            input.addEventListener('change', function () {
                addFiles(input.files);
            });

            startButton.addEventListener('click', function () {
                items.forEach(function (item) {
                    if (item.state === 'ready') {
                        item.state = 'waiting';
                        paint(item);
                    }
                });

                pump();
                update();
            });

            clearButton.addEventListener('click', function () {
                items.slice().forEach(function (item) {
                    if (item.state === 'done' || item.state === 'failed') {
                        remove(item);
                    }
                });

                notice.hidden = true;
            });

            // Files can be dropped anywhere on the window.
            dialog.addEventListener('dragenter', function (event) {
                if (Array.from(event.dataTransfer?.types || []).includes('Files')) {
                    event.preventDefault();
                    dragDepth++;
                    drop.classList.add('is-over');
                }
            });

            dialog.addEventListener('dragover', function (event) {
                if (Array.from(event.dataTransfer?.types || []).includes('Files')) {
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'copy';
                }
            });

            dialog.addEventListener('dragleave', function () {
                dragDepth = Math.max(0, dragDepth - 1);
                drop.classList.toggle('is-over', dragDepth > 0);
            });

            dialog.addEventListener('drop', function (event) {
                if (event.dataTransfer?.files?.length) {
                    event.preventDefault();
                    addFiles(event.dataTransfer.files);
                }

                dragDepth = 0;
                drop.classList.remove('is-over');
            });

            // Closing while files are still going, or chosen but not sent, asks first.
            dialog.ifileCanClose = function () {
                const sending = count(['waiting', 'uploading']);
                const ready = count(['ready']);

                if (sending > 0) {
                    const question = plural(sending, 'file is', 'files are') + ' still uploading. Stop and close?'
                        + (saved > 0 ? ' The ' + plural(saved, one, many) + ' already uploaded will be kept.' : '');

                    if (! window.confirm(question)) {
                        return false;
                    }

                    items.forEach(function (item) {
                        if (item.state === 'waiting') {
                            item.state = 'failed';
                            item.message = 'Cancelled.';
                        } else if (item.state === 'uploading') {
                            item.xhr?.abort();
                        }
                    });

                    return true;
                }

                return ready === 0 || window.confirm(plural(ready, 'chosen file has', 'chosen files have') + ' not been uploaded. Close without uploading ' + (ready === 1 ? 'it' : 'them') + '?');
            };

            dialog.addEventListener('cancel', function (event) {
                if (! dialog.ifileCanClose()) {
                    event.preventDefault();
                }
            });

            // Once the window is closed, the page reloads so its counts and list include the new files. A file
            // already sent and being saved is waited for first.
            dialog.addEventListener('close', function () {
                closed = true;
                reloadIfFinished();
            });

            window.addEventListener('beforeunload', function (event) {
                if (count(['waiting', 'uploading', 'saving']) > 0) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
        }

        document.querySelectorAll('[data-file-dialog]').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById(button.dataset.fileDialog).showModal();
            });
        });

        document.querySelectorAll('.ifile-dialog').forEach(function (dialog) {
            // Admins get the upload form, and everyone who can open the page gets it for reports.
            const uploadForm = dialog.querySelector('.ifile-form');

            dialog.addEventListener('click', function (event) {
                if (event.target === dialog || event.target.closest('[data-file-dialog-close]')) {
                    // The reports window asks first while files are still being sent (setUpMultiUpload).
                    if (dialog.ifileCanClose && ! dialog.ifileCanClose()) {
                        return;
                    }

                    dialog.close();
                }
            });

            if (uploadForm?.hasAttribute('data-multi-upload')) {
                setUpMultiUpload(dialog, uploadForm);
            }

            uploadForm?.addEventListener('submit', function (event) {
                // The reports window sends its files itself, one by one.
                if (uploadForm.hasAttribute('data-multi-upload')) {
                    event.preventDefault();
                    return;
                }

                if (uploadForm.dataset.confirm && ! window.confirm(uploadForm.dataset.confirm)) {
                    event.preventDefault();
                    return;
                }

                const submit = uploadForm.querySelector('button[type="submit"]');

                submit.disabled = true;
                submit.dataset.uploading = '1';
                submit.textContent = 'Uploading…';
            });

            dialog.querySelectorAll('.ifile-delete-form').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    if (! window.confirm(form.dataset.confirm)) {
                        event.preventDefault();
                    }
                });
            });

            // A long list shows its first files, and more come into view as it is scrolled to its end.
            const rows = Array.from(dialog.querySelectorAll('.ifile-table tbody tr'));
            const wrapper = dialog.querySelector('.ifile-table-wrapper');

            if (rows.length > FILES_AT_ONCE && wrapper && 'IntersectionObserver' in window) {
                let shown = FILES_AT_ONCE;
                const more = document.createElement('p');
                more.className = 'ifile-more';
                more.setAttribute('aria-live', 'polite');
                const showMore = function () {
                    rows.forEach(function (row, i) {
                        row.hidden = i >= shown;
                    });
                    more.textContent = shown < rows.length
                        ? 'Showing ' + shown + ' of ' + rows.length + ' files. Scroll down for more.'
                        : 'All ' + rows.length + ' files are shown.';
                };

                wrapper.after(more);
                showMore();

                const watcher = new IntersectionObserver(function (entries) {
                    if (! entries.some(function (entry) { return entry.isIntersecting; })) {
                        return;
                    }

                    shown = Math.min(shown + FILES_AT_ONCE, rows.length);
                    showMore();

                    if (shown >= rows.length) {
                        watcher.disconnect();
                    }
                }, { root: dialog, rootMargin: '0px 0px 40px 0px' });

                watcher.observe(more);
            }

            if (dialog.hasAttribute('data-open-on-load')) {
                dialog.showModal();
            }
        });

        // Coming back with the browser's Back button must not leave a button stuck.
        window.addEventListener('pageshow', function () {
            document.querySelectorAll('.ifile-dialog button[data-uploading]').forEach(function (submit) {
                submit.disabled = false;
                submit.removeAttribute('data-uploading');
                submit.textContent = 'Upload';
            });
        });
    });
</script>
@endpush
