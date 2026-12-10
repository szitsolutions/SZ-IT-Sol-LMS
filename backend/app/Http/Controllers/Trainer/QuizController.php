<?php

namespace App\Http\Controllers\Trainer;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $quizzes = Quiz::query()
            ->whereHas('batch', fn ($q) => $q->where('trainer_id', $request->user()->id))
            ->with('batch.course:id,title')
            ->withCount(['questions', 'attempts'])
            ->latest()
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $quizzes]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(true));
        abort_unless(Batch::whereKey($data['batch_id'])->where('trainer_id', $request->user()->id)->exists(), 403);
        $this->guardPublish($data['status'] ?? 'draft', 0);
        $quiz = Quiz::create([...$data, 'created_by' => $request->user()->id]);

        return response()->json(['data' => $quiz], 201);
    }

    public function show(Request $request, Quiz $quiz): JsonResponse
    {
        $this->own($request, $quiz);

        return response()->json(['data' => $quiz->load(['batch.course:id,title', 'questions.options'])->loadCount('attempts')]);
    }

    public function update(Request $request, Quiz $quiz): JsonResponse
    {
        $this->own($request, $quiz);
        $data = $request->validate($this->rules(false));
        if (isset($data['status'])) {
            $this->guardPublish($data['status'], $quiz->questions()->count());
        }
        $quiz->update($data);

        return response()->json(['data' => $quiz->fresh()]);
    }

    public function destroy(Request $request, Quiz $quiz): JsonResponse
    {
        $this->own($request, $quiz);
        $quiz->update(['status' => 'archived']);

        return response()->json(['message' => 'Quiz archived.']);
    }

    public function storeQuestion(Request $request, Quiz $quiz): JsonResponse
    {
        $this->own($request, $quiz);
        abort_if($quiz->attempts()->exists(), 422, 'Questions cannot change after students have attempted the quiz.');
        $data = $this->validateQuestion($request);
        $question = DB::transaction(function () use ($quiz, $data) {
            $question = $quiz->questions()->create([
                'question_text' => $data['question_text'],
                'question_type' => $data['question_type'],
                'marks' => $data['marks'],
                'sort_order' => (int) $quiz->questions()->max('sort_order') + 1,
            ]);
            $question->options()->createMany($data['options']);

            return $question;
        });

        return response()->json(['data' => $question->load('options')], 201);
    }

    public function updateQuestion(Request $request, QuizQuestion $question): JsonResponse
    {
        $this->own($request, $question->quiz);
        abort_if($question->quiz->attempts()->exists(), 422, 'Questions cannot change after students have attempted the quiz.');
        $data = $this->validateQuestion($request);
        DB::transaction(function () use ($question, $data) {
            $question->update(['question_text' => $data['question_text'], 'question_type' => $data['question_type'], 'marks' => $data['marks']]);
            $question->options()->delete();
            $question->options()->createMany($data['options']);
        });

        return response()->json(['data' => $question->fresh('options')]);
    }

    public function destroyQuestion(Request $request, QuizQuestion $question): JsonResponse
    {
        $this->own($request, $question->quiz);
        abort_if($question->quiz->attempts()->exists(), 422, 'Questions cannot change after students have attempted the quiz.');
        $question->delete();

        return response()->json(['message' => 'Question removed.']);
    }

    public function results(Request $request, Quiz $quiz): JsonResponse
    {
        $this->own($request, $quiz);
        $total = (float) $quiz->questions()->sum('marks');
        $attempts = $quiz->attempts()->with('student:id,name,identifier')->whereNotNull('submitted_at')->latest('submitted_at')->get()
            ->map(fn ($a) => [
                'id' => $a->id, 'student' => $a->student, 'score' => (float) $a->score, 'total' => $total,
                'percentage' => $total > 0 ? round($a->score / $total * 100, 1) : 0, 'submitted_at' => $a->submitted_at,
            ]);

        return response()->json(['data' => ['total_marks' => $total, 'attempts' => $attempts]]);
    }

    private function own(Request $request, Quiz $quiz): void
    {
        abort_unless($quiz->batch->trainer_id === $request->user()->id, 403);
    }

    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'batch_id' => $creating ? ['required', 'integer', 'exists:batches,id'] : ['prohibited'],
            'title' => [$req, 'string', 'max:180'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'starts_at' => [$req, 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'attempt_limit' => [$req, 'integer', 'min:1', 'max:20'],
            'release_results_at' => ['nullable', 'date'],
            'status' => [$req, Rule::in(['draft', 'published', 'closed', 'archived'])],
        ];
    }

    private function guardPublish(string $status, int $questionCount): void
    {
        if ($status === 'published' && $questionCount < 1) {
            throw ValidationException::withMessages(['status' => 'Add at least one question before publishing.']);
        }
    }

    private function validateQuestion(Request $request): array
    {
        $data = $request->validate([
            'question_text' => ['required', 'string', 'max:5000'],
            'question_type' => ['required', Rule::in(['single_choice', 'multiple_choice'])],
            'marks' => ['required', 'numeric', 'min:0.5', 'max:1000'],
            'options' => ['required', 'array', 'min:2', 'max:8'],
            'options.*.option_text' => ['required', 'string', 'max:1000'],
            'options.*.is_correct' => ['required', 'boolean'],
        ]);
        $correct = collect($data['options'])->where('is_correct', true)->count();
        if ($correct < 1) {
            throw ValidationException::withMessages(['options' => 'Mark at least one option as correct.']);
        }
        if ($data['question_type'] === 'single_choice' && $correct !== 1) {
            throw ValidationException::withMessages(['options' => 'A single-choice question needs exactly one correct option.']);
        }
        $data['options'] = collect($data['options'])->map(fn ($o) => ['option_text' => $o['option_text'], 'is_correct' => (bool) $o['is_correct']])->all();

        return $data;
    }
}
