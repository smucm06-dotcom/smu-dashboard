<?php

namespace App\Http\Controllers\Initiatives\HealthPopulation;

use App\Http\Controllers\Controller;
use App\Models\Initiative;
use App\Support\Responses\Forms\FieldHospitalsResponseForm;
use App\Support\Responses\Forms\ResponseForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

// The Field Hospitals page's Submit response window: the district's visit reports in the response file, and the
// department's reply to one of them (FieldHospitalsResponseForm). Department users only (the routes' middleware).
class FieldHospitalsResponseController extends Controller
{
    // The visit reports of a district, for the window's visit list.
    public function reports(Request $request, Initiative $initiative): JsonResponse
    {
        $form = $this->form($initiative);
        $district = mb_substr((string) $request->query('district', ''), 0, 100);

        return response()->json(in_array($district, $form->districts(), true) ? $form->reportsOf($district) : []);
    }

    // The window sends the reply in the background (fetch), so problems show in it without the page reloading; it
    // reloads only once the reply is saved. Without JavaScript it falls back to a normal redirect.
    public function store(Request $request, Initiative $initiative): RedirectResponse|JsonResponse
    {
        $form = $this->form($initiative);
        $page = route('initiatives.show', $initiative).'#initiative-files';

        $validator = Validator::make($request->all(), [
            'district' => ['required', 'string', Rule::in($form->districts())],
            'visit' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/'],
            // Excel reads text starting with "=" as a formula, so such a reply would come back blank from the file.
            'department_response' => ['required', 'string', 'max:60000', 'not_regex:/^\s*=/'],
            'action_status' => ['required', 'string', Rule::in(FieldHospitalsResponseForm::STATUSES)],
            'images' => ['required', 'array', 'min:1', 'max:'.ResponseForm::MAX_IMAGES],
            'images.*' => ['file', 'extensions:'.implode(',', ResponseForm::IMAGE_TYPES), 'mimes:'.implode(',', ResponseForm::IMAGE_TYPES), 'max:'.ResponseForm::MAX_IMAGE_KB],
        ], [
            'district.required' => 'Choose the district.',
            'district.in' => 'Choose the district from the list.',
            'visit.required' => 'Choose the visit report you are replying to.',
            'visit.regex' => 'Choose the visit report from the list.',
            'department_response.required' => 'Write the department response.',
            'department_response.not_regex' => 'The department response can\'t start with "=".',
            'department_response.max' => 'The department response must be 60,000 characters or fewer.',
            'action_status.required' => 'Choose the action status.',
            'action_status.in' => 'Choose the action status from the list.',
            'images.required' => 'Attach at least one photo as evidence.',
            'images.min' => 'Attach at least one photo as evidence.',
            'images.max' => 'Attach at most '.ResponseForm::MAX_IMAGES.' photos.',
            'images.*.max' => 'Each photo must be '.(ResponseForm::MAX_IMAGE_KB / 1024).' MB or smaller.',
            'images.*.extensions' => 'Photos must be JPG or PNG files.',
            'images.*.mimes' => 'Photos must be JPG or PNG files.',
            'images.*.file' => 'A photo could not be uploaded. Choose it again.',
            'images.*.uploaded' => 'A photo could not be uploaded. Each must be '.(ResponseForm::MAX_IMAGE_KB / 1024).' MB or smaller.',
        ]);

        $validator->after(function ($validator) use ($form, $request) {
            if ($validator->errors()->hasAny(['district', 'visit'])) {
                return;
            }

            $reply = $form->reply((string) $request->input('visit'));

            if ($reply === null || (string) $reply->district !== (string) $request->input('district')) {
                $validator->errors()->add('visit', 'This visit report is not in the district\'s response file. Choose it from the list.');

                return;
            }

            $already = $form->photoCount((int) $reply->id);
            $adding = count($request->file('images', []));

            if ($already + $adding > ResponseForm::MAX_IMAGES) {
                $validator->errors()->add('images', 'This reply already has '.$already.' photo'.($already === 1 ? '' : 's')
                    .'. A reply can have at most '.ResponseForm::MAX_IMAGES.', so attach at most '.max(0, ResponseForm::MAX_IMAGES - $already).' more.');
            }
        });

        if ($validator->fails()) {
            return $this->failed($request, $page, $validator->errors()->toArray());
        }

        $values = $validator->validated();

        try {
            $result = $form->saveReply(
                $initiative,
                $values['visit'],
                trim($values['department_response']),
                $values['action_status'],
                $request->file('images', []),
                $request->user()
            );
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

        $reply = $result['reply'];
        $photos = ', with '.$result['images'].' photo'.($result['images'] === 1 ? '' : 's');

        $request->session()->flash('initiativeFileSaved',
            'Reply saved for the '.$reply->district.' field hospital visit of '.date('j M Y', strtotime((string) $reply->visit_timestamp)).$photos
            .'. It was written into '.$result['file'].'.');

        return $request->expectsJson() ? response()->json(['redirect' => $page]) : redirect()->to($page);
    }

    // [field => [message, …]] back to the window: as JSON for it to show, or as a redirect.
    private function failed(Request $request, string $page, array $errors): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['errors' => $errors], 422);
        }

        return redirect()->to($page)->withErrors($errors, 'fhResponseForm')->withInput($request->except('images'));
    }

    private function form(Initiative $initiative): FieldHospitalsResponseForm
    {
        $form = $initiative->is_active ? ResponseForm::for($initiative) : null;

        abort_unless($form instanceof FieldHospitalsResponseForm, 404);

        return $form;
    }
}
