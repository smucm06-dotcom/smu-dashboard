<?php

namespace App\Http\Controllers;

use App\Models\DepartmentResponseImage;
use App\Models\Initiative;
use App\Support\Responses\Forms\ResponseForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

// Department replies submitted on an initiative's page (Submit response), which also go into the department's
// latest response file, and their photos. Only for initiatives listed in config/response_forms.php.
class DepartmentResponseController extends Controller
{
    // "Today" for the dates on the form is today in Pakistan, as the department sees it.
    private const TIMEZONE = 'Asia/Karachi';

    // The schools a search finds, for the form's EMIS / school name box.
    public function schools(Request $request, Initiative $initiative): JsonResponse
    {
        $form = $this->form($initiative);

        return response()->json($form->searchSchools(mb_substr((string) $request->query('q', ''), 0, 100)));
    }

    // The form sends the reply in the background (fetch), so problems show in its window without the page
    // reloading; it reloads only once the reply is saved. Without JavaScript it falls back to a normal redirect.
    public function store(Request $request, Initiative $initiative): RedirectResponse|JsonResponse
    {
        $form = $this->form($initiative);
        $page = route('initiatives.show', $initiative).'#initiative-files';
        $today = now(self::TIMEZONE)->toDateString();
        $rules = [];
        $names = [];

        foreach ($form->fields() as $column => $field) {
            $names[$column] = $field['heading'];
            $rules[$column] = match ($field['kind']) {
                'emis' => ['required', 'string', 'regex:/^\d{1,20}$/'],
                // Filled in from the chosen school.
                'district', 'name' => ['nullable'],
                'date' => array_values(array_filter([
                    'required', 'date_format:Y-m-d', 'after_or_equal:'.ResponseForm::FIRST_DATE, 'before_or_equal:'.$today,
                    isset($field['after']) ? 'after_or_equal:'.$field['after'] : null,
                ])),
                // Excel reads text starting with "=" as a formula, so such a reply would come back blank from the
                // response file; Excel itself won't take it typed either.
                default => ['required', 'string', 'max:60000', 'not_regex:/^\s*=/'],
            };
        }

        // At least one photo as evidence, every time.
        $rules['images'] = ['required', 'array', 'min:1', 'max:'.ResponseForm::MAX_IMAGES];
        $rules['images.*'] = ['file', 'extensions:'.implode(',', ResponseForm::IMAGE_TYPES), 'mimes:'.implode(',', ResponseForm::IMAGE_TYPES), 'max:'.ResponseForm::MAX_IMAGE_KB];
        $names['images'] = 'Photos';

        $validator = Validator::make($request->all(), $rules, [
            'required' => ':attribute is required.',
            'emis_code.required' => 'Choose the school: search for it by its EMIS code or name.',
            'emis_code.regex' => 'Choose the school from the search results.',
            'date_format' => ':attribute must be a date.',
            'not_regex' => ':attribute can\'t start with "=".',
            'before_or_equal' => ':attribute can\'t be in the future.',
            'after_or_equal' => ':attribute can\'t be before :date.',
            'images.required' => 'Attach at least one photo as evidence.',
            'images.min' => 'Attach at least one photo as evidence.',
            'images.max' => 'Attach at most '.ResponseForm::MAX_IMAGES.' photos.',
            'images.*.max' => 'Each photo must be '.(ResponseForm::MAX_IMAGE_KB / 1024).' MB or smaller.',
            'images.*.extensions' => 'Photos must be JPG or PNG files.',
            'images.*.mimes' => 'Photos must be JPG or PNG files.',
            'images.*.file' => 'A photo could not be uploaded. Choose it again.',
            'images.*.uploaded' => 'A photo could not be uploaded. Each must be '.(ResponseForm::MAX_IMAGE_KB / 1024).' MB or smaller.',
        ], $names);

        $validator->after(function ($validator) use ($form, $request) {
            if ($validator->errors()->has('emis_code')) {
                return;
            }

            $emis = (string) $request->input('emis_code');

            if ($form->findSchool($emis) === null) {
                $validator->errors()->add('emis_code', 'No school with this EMIS code is on this page\'s list. Choose the school from the search results.');

                return;
            }

            $dateColumn = $form->import()->keyDateColumn();
            $reportDate = $validator->errors()->has($dateColumn) ? null : $request->input($dateColumn);
            $already = $form->imageCount($emis, $reportDate);
            $adding = count($request->file('images', []));

            if ($already + $adding > ResponseForm::MAX_IMAGES) {
                $validator->errors()->add('images', 'This reply already has '.$already.' photo'.($already === 1 ? '' : 's')
                    .'. A reply can have at most '.ResponseForm::MAX_IMAGES.', so attach at most '.max(0, ResponseForm::MAX_IMAGES - $already).' more.');
            }
        });

        if ($validator->fails()) {
            return $this->failed($request, $page, $validator->errors()->toArray());
        }

        $values = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $validator->validated());

        try {
            $result = $form->save($initiative, $values, $request->file('images', []), $request->user());
        } catch (Throwable $e) {
            if (! ($e instanceof RuntimeException && $e->getMessage() === 'busy')) {
                report($e);
            }

            return $this->failed($request, $page, ['form' => [
                $e instanceof RuntimeException && $e->getMessage() === 'busy'
                    ? 'Replies are being saved from a response file just now. Wait a moment, then submit again.'
                    : 'The reply could not be saved, so nothing was changed. Please try again.',
            ]]);
        }

        $school = $result['school'];
        $photos = $result['images'] === 0 ? '' : ', with '.$result['images'].' photo'.($result['images'] === 1 ? '' : 's');

        $request->session()->flash('initiativeFileSaved',
            ($result['added'] ? 'Reply added' : 'Reply updated').' for '.($school['n'] !== '' ? $school['n'].', ' : '').'EMIS '.$school['e'].$photos
            .($result['added'] ? '. It was added to the end of ' : '. Its row was updated in ').$result['file'].'.');

        return $request->expectsJson() ? response()->json(['redirect' => $page]) : redirect()->to($page);
    }

    // [field => [message, …]] back to the form: as JSON for the window to show, or as a redirect.
    private function failed(Request $request, string $page, array $errors): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['errors' => $errors], 422);
        }

        return redirect()->to($page)->withErrors($errors, 'responseForm')->withInput($request->except('images'));
    }

    // A photo attached to a reply, for anyone who can open the page.
    public function image(Initiative $initiative, DepartmentResponseImage $image)
    {
        abort_unless($image->initiative_id === $initiative->id && Storage::disk('local')->exists($image->stored_path), 404);

        return Storage::disk('local')->response($image->stored_path, $image->original_name, [
            'Cache-Control' => 'private, max-age=86400',
        ], 'inline');
    }

    private function form(Initiative $initiative): ResponseForm
    {
        $form = $initiative->is_active ? ResponseForm::for($initiative) : null;

        abort_if($form === null, 404);

        return $form;
    }
}
