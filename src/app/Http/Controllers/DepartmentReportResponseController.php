<?php

namespace App\Http\Controllers;

use App\Models\Initiative;
use App\Support\Responses\Forms\ReportResponseForm;
use App\Support\Responses\Forms\ResponseForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

// Department replies to a whole SMU report submitted on the page, for initiatives whose response file has one
// report over several rows (ReportResponseForm, such as Special Education). As with one-row replies
// (DepartmentResponseController), the form is sent in the background and its problems shown in its window.
class DepartmentReportResponseController extends Controller
{
    private const TIMEZONE = 'Asia/Karachi';

    // The saved reports on the chosen institute, for the form to offer: the department answers one of them, or
    // a new report.
    public function reports(Request $request, Initiative $initiative): JsonResponse
    {
        $form = $this->form($initiative);
        $school = $form->findSchool((string) $request->query('e', ''));

        if ($school === null) {
            return response()->json([]);
        }

        return response()->json(array_map(fn (array $report) => [
            'key' => $report['key'],
            'sr' => $report['sr'],
            'name' => $report['name'],
            'date' => $report['date'],
            'replied' => $report['replied'],
            'photos' => $report['photos'],
            'items' => $report['items'],
        ], $form->reportsOf($school)));
    }

    public function store(Request $request, Initiative $initiative): RedirectResponse|JsonResponse
    {
        $form = $this->form($initiative);
        $page = route('initiatives.show', $initiative).'#initiative-files';
        $today = now(self::TIMEZONE)->toDateString();
        $reportDate = $form->reportDateColumn();
        $replyDate = $form->replyDateColumn();
        $date = ['date_format:Y-m-d', 'after_or_equal:'.ResponseForm::FIRST_DATE, 'before_or_equal:'.$today];
        $text = ['string', 'max:60000', 'not_regex:/^\s*=/'];

        $rules = [
            'emis_code' => ['required', 'string', 'regex:'.$form->codePattern()],
            'report' => ['required', 'string', 'max:255'],
            $reportDate => ['required_if:report,new', 'nullable', ...$date],
            $replyDate => ['required', ...$date],
            'items' => ['required', 'array', 'min:1', 'max:'.ReportResponseForm::MAX_ITEMS],
            'items.*' => ['array'],
            'items.*.issue' => ['nullable', ...$text],
            'items.*.response' => ['required', ...$text],
            'images' => ['required', 'array', 'min:1', 'max:'.ResponseForm::MAX_IMAGES],
            'images.*' => ['file', 'extensions:'.implode(',', ResponseForm::IMAGE_TYPES), 'mimes:'.implode(',', ResponseForm::IMAGE_TYPES), 'max:'.ResponseForm::MAX_IMAGE_KB],
        ];

        $names = [
            $reportDate => $form->headingOf($reportDate),
            $replyDate => $form->headingOf($replyDate),
            'images' => 'Photos',
        ];

        [$issueColumn, $responseColumn] = $form->itemColumns();

        $validator = Validator::make($request->all(), $rules, [
            'required' => ':attribute is required.',
            'emis_code.required' => 'Choose the '.$form->placeWord().': search for it by its name or '.$form->codeWords().'.',
            'emis_code.regex' => 'Choose the '.$form->placeWord().' from the search results.',
            'report.required' => 'Choose which SMU report this reply is for.',
            $reportDate.'.required_if' => $form->headingOf($reportDate).' is required for a new report.',
            'date_format' => ':attribute must be a date.',
            'before_or_equal' => ':attribute can\'t be in the future.',
            'after_or_equal' => ':attribute can\'t be before :date.',
            'items.required' => 'Add at least one issue.',
            'items.min' => 'Add at least one issue.',
            'items.max' => 'A report can have at most '.ReportResponseForm::MAX_ITEMS.' issues.',
            'items.*.response.required' => 'Write the department\'s response to issue :position.',
            'items.*.response.not_regex' => 'The response to issue :position can\'t start with "=".',
            'items.*.issue.not_regex' => 'Issue :position can\'t start with "=".',
            'items.*.response.max' => 'The response to issue :position is too long.',
            'items.*.issue.max' => 'Issue :position is too long.',
            'images.required' => 'Attach at least one photo as evidence.',
            'images.min' => 'Attach at least one photo as evidence.',
            'images.max' => 'Attach at most '.ResponseForm::MAX_IMAGES.' photos.',
            'images.*.max' => 'Each photo must be '.(ResponseForm::MAX_IMAGE_KB / 1024).' MB or smaller.',
            'images.*.extensions' => 'Photos must be JPG or PNG files.',
            'images.*.mimes' => 'Photos must be JPG or PNG files.',
            'images.*.file' => 'A photo could not be uploaded. Choose it again.',
            'images.*.uploaded' => 'A photo could not be uploaded. Each must be '.(ResponseForm::MAX_IMAGE_KB / 1024).' MB or smaller.',
        ], $names);

        $validator->after(function ($validator) use ($form, $request, $reportDate, $replyDate) {
            $errors = $validator->errors();

            if ($errors->has('emis_code') || $errors->has('report')) {
                return;
            }

            $school = $form->findSchool((string) $request->input('emis_code'));

            if ($school === null) {
                $errors->add('emis_code', 'No '.$form->placeWord().' with this '.$form->codeWords().' is on this page\'s list. Choose it from the search results.');

                return;
            }

            $saved = null;
            $reports = $form->reportsOf($school);

            if ($request->input('report') !== 'new') {
                foreach ($reports as $report) {
                    if ($report['key'] === $request->input('report')) {
                        $saved = $report;
                    }
                }

                if ($saved === null) {
                    $errors->add('report', 'This report is no longer in the sheet as it was. Close the window, reload the page and choose it again.');

                    return;
                }
            } elseif (! $errors->has($reportDate)) {
                $key = $form->newReportKey($school, (string) $request->input($reportDate));

                if (in_array($key, array_column($reports, 'key'), true)) {
                    $errors->add($reportDate, 'A report of this date on this '.$form->placeWord().' is already in the sheet. Choose it above to answer it.');
                }
            }

            // Issues already in the sheet stay as they are; the department types only those it adds.
            $locked = count($saved['items'] ?? []);
            $items = array_values((array) $request->input('items', []));

            if (count($items) < $locked) {
                $errors->add('items', 'Every issue of the report needs a response.');
            }

            foreach ($items as $index => $item) {
                if ($index >= $locked && trim((string) ($item['issue'] ?? '')) === '') {
                    $errors->add('items.'.$index.'.issue', 'Write issue '.($index + 1).'.');
                }
            }

            $date = $saved['date'] ?? ($errors->has($reportDate) ? null : $request->input($reportDate));

            if ($date !== null && ! $errors->has($replyDate) && (string) $request->input($replyDate) < $date) {
                $errors->add($replyDate, $form->headingOf($replyDate).' can\'t be before '.$form->headingOf($reportDate).' ('.date('d-M-Y', strtotime($date)).').');
            }

            $already = $saved === null ? 0 : $form->imagesOfReport($saved['key']);
            $adding = count($request->file('images', []));

            if ($already + $adding > ResponseForm::MAX_IMAGES) {
                $errors->add('images', 'This report already has '.$already.' photo'.($already === 1 ? '' : 's')
                    .'. A report can have at most '.ResponseForm::MAX_IMAGES.', so attach at most '.max(0, ResponseForm::MAX_IMAGES - $already).' more.');
            }
        });

        if ($validator->fails()) {
            return $this->failed($request, $page, $validator->errors()->toArray());
        }

        $values = $validator->validated();

        // The validator returns the items with typed issues first; they go back in the order they were sent.
        ksort($values['items']);
        $values['items'] = array_map(fn (array $item) => [
            'issue' => trim((string) ($item['issue'] ?? '')),
            'response' => trim((string) $item['response']),
        ], array_values($values['items']));

        try {
            $result = $form->saveReport($initiative, $values, $request->file('images', []), $request->user());
        } catch (Throwable $e) {
            $busy = $e instanceof RuntimeException && $e->getMessage() === 'busy';

            if (! $busy) {
                report($e);
            }

            return $this->failed($request, $page, ['form' => [
                $busy
                    ? 'Replies are being saved from a response file just now. Wait a moment, then submit again.'
                    : 'The reply could not be saved, so nothing was changed. Please try again.',
            ]]);
        }

        $school = $result['school'];
        $issues = $result['items'].' issue'.($result['items'] === 1 ? '' : 's');
        $photos = $result['images'].' photo'.($result['images'] === 1 ? '' : 's');

        $request->session()->flash('initiativeFileSaved',
            ($result['added'] ? 'Reply added' : 'Reply updated').' for '.$school['n'].', '.$form->codeLabel().' '.$school['e'].': '.$issues.', with '.$photos
            .($result['added'] ? '. It was added to the end of ' : '. Its rows were updated in ').$result['file'].'.');

        return $request->expectsJson() ? response()->json(['redirect' => $page]) : redirect()->to($page);
    }

    private function failed(Request $request, string $page, array $errors): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['errors' => $errors], 422);
        }

        return redirect()->to($page)->withErrors($errors, 'responseForm');
    }

    private function form(Initiative $initiative): ReportResponseForm
    {
        $form = $initiative->is_active ? ResponseForm::for($initiative) : null;

        abort_unless($form instanceof ReportResponseForm, 404);

        return $form;
    }
}
