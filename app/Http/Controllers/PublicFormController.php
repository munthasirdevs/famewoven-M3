<?php

namespace App\Http\Controllers;

use App\Services\FormBuilderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PublicFormController extends Controller
{
    public function __construct(private readonly FormBuilderService $forms) {}

    public function show(Request $request, string $slug): View
    {
        $form = DB::table('forms')->where('slug', $slug)->whereNull('deleted_at')->firstOrFail();
        $effective = $this->forms->resolveEffectiveStatus($form);
        $version = $form->active_version_id
            ? DB::table('form_versions')->where('id', $form->active_version_id)->first()
            : null;
        $questions = $version
            ? (json_decode($version->schema_json, true, 512, JSON_THROW_ON_ERROR)['questions'] ?? [])
            : [];
        foreach ($questions as $question) {
            if (! in_array($question['type'], FormBuilderService::FIELD_TYPES, true)
                || (in_array($question['type'], FormBuilderService::CHOICE_TYPES, true) && empty($question['options']))) {
                $effective = 'unavailable';
                break;
            }
        }
        $submissionId = old('submission_id');

        return view('forms.show', [
            'form' => $form,
            'effectiveStatus' => $effective,
            'questions' => $questions,
            'submissionId' => is_string($submissionId) && mb_strlen($submissionId) <= 100
                ? $submissionId
                : (string) Str::uuid(),
        ]);
    }

    public function submit(Request $request, string $slug): RedirectResponse
    {
        $form = DB::table('forms')->where('slug', $slug)->whereNull('deleted_at')->firstOrFail();

        $input = $request->validate([
            'submission_id' => ['nullable', 'string', 'max:100'],
            'answers' => ['nullable', 'array'],
            'respondent_email' => ['nullable', 'email', 'max:191'],
        ]);

        $answers = $input['answers'] ?? [];
        unset($answers['_respondent_email']);
        if (isset($input['respondent_email'])) {
            $answers['_respondent_email'] = $input['respondent_email'];
        }

        $res = $this->forms->submitResponse(
            $form,
            $answers,
            $input['submission_id'] ?? '',
            $request->user(),
            $request->ip(),
            ['website_hp' => $request->input('website_hp')]
        );

        return back()->with('status', $res['duplicate_retry']
            ? 'Your response was already received (idempotent retry protected).'
            : 'Thank you! Your response has been recorded.');
    }
}
