<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SupportQuestionController extends Controller
{
    public function index()
    {
        return view('admin.support-questions.index', [
            'questions' => $this->questions(),
        ]);
    }

    public function create()
    {
        return view('admin.support-questions.create', [
            'question' => null,
        ]);
    }

    public function store(Request $request)
    {
        $questions = $this->questions();
        $questions[] = $this->validatedQuestion($request) + ['id' => (string) Str::uuid()];
        $this->saveQuestions($questions);

        return redirect()->route('admin.support-questions.index')->with('success', 'Help question created.');
    }

    public function show(string $id)
    {
        return view('admin.support-questions.show', [
            'question' => $this->findQuestion($id),
        ]);
    }

    public function edit(string $id)
    {
        return view('admin.support-questions.create', [
            'question' => $this->findQuestion($id),
        ]);
    }

    public function update(Request $request, string $id)
    {
        $questions = collect($this->questions())
            ->map(fn (array $question) => $question['id'] === $id
                ? array_merge($question, $this->validatedQuestion($request))
                : $question)
            ->values()
            ->all();

        $this->saveQuestions($questions);

        return redirect()->route('admin.support-questions.show', $id)->with('success', 'Help question updated.');
    }

    private function validatedQuestion(Request $request): array
    {
        $validated = $request->validate([
            'title' => 'required|string|max:180',
            'answer' => 'required|string|max:5000',
            'category' => 'nullable|string|max:80',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        return $validated;
    }

    private function findQuestion(string $id): array
    {
        $question = collect($this->questions())->firstWhere('id', $id);
        abort_unless($question, 404);

        return $question;
    }

    private function questions(): array
    {
        $raw = AppSetting::getValue('parcel_help_questions', '[]');
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function saveQuestions(array $questions): void
    {
        AppSetting::setValue('parcel_help_questions', json_encode(array_values($questions)));
    }
}
