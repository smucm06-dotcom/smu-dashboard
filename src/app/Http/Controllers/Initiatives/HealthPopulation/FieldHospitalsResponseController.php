<?php

namespace App\Http\Controllers\Initiatives\HealthPopulation;

use App\Http\Controllers\Controller;
use App\Models\Initiative;
use App\Support\Responses\Forms\FieldHospitalsResponseForm;
use App\Support\Responses\Forms\ResponseEvidence;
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
        ] + ResponseEvidence::rules(), [
            'district.required' => 'Choose the district.',
            'district.in' => 'Choose the district from the list.',
            'visit.required' => 'Choose the visit report you are replying to.',
            'visit.regex' => 'Choose the visit report from the list.',
            'department_response.required' => 'Write the department response.',
            'department_response.not_regex' => 'The department response can\'t start with "=".',
            'department_response.max' => 'The department response must be 60,000 characters or fewer.',
            'action_status.required' => 'Choose the action status.',
            'action_status.in' => 'Choose the action status from the list.',
        ] + ResponseEvidence::messages());

        $validator->after(function ($validator) use ($form, $request) {
            if ($validator->errors()->hasAny(['district', 'visit'])) {
                return;
            }

            $reply = $form->reply((string) $request->input('visit'));

            if ($reply === null || (string) $reply->district !== (string) $request->input('district')) {
                $validator->errors()->add('visit', 'This visit report is not in the district\'s response file. Choose it from the list.');

                return;
            }

            $tooMany = ResponseEvidence::tooMany($form->pdfCount((int) $reply->id), count($request->file(ResponseEvidence::FIELD, [])));

            if ($tooMany !== null) {
                $validator->errors()->add(ResponseEvidence::FIELD, $tooMany);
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
                $request->file(ResponseEvidence::FIELD, []),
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
        $photos = ResponseEvidence::withCount($result['documents']);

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

        return redirect()->to($page)->withErrors($errors, 'fhResponseForm')->withInput($request->except(ResponseEvidence::FIELD));
    }

    private function form(Initiative $initiative): FieldHospitalsResponseForm
    {
        $form = $initiative->is_active ? ResponseForm::for($initiative) : null;

        abort_unless($form instanceof FieldHospitalsResponseForm, 404);

        return $form;
    }
}
