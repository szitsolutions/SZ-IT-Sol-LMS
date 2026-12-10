<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PortalController extends Controller
{
    public function assignments(Request $request): JsonResponse
    {
        $studentId = $request->user()->id;
        $batchIds = Enrollment::where('student_id', $studentId)->where('status', 'active')->pluck('batch_id');
        $assignments = Assignment::whereIn('batch_id', $batchIds)
            ->where('status', 'published')
            ->with(['batch.course', 'submissions' => fn ($query) => $query->where('student_id', $studentId)])
            ->latest('due_at')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $assignments]);
    }

    public function submitAssignment(Request $request, Assignment $assignment): JsonResponse
    {
        abort_unless($assignment->status === 'published', 404);
        abort_if(now()->greaterThan($assignment->due_at), 422, 'The assignment deadline has passed.');
        $studentId = $request->user()->id;
        $enrolled = Enrollment::where('student_id', $studentId)->where('batch_id', $assignment->batch_id)->where('status', 'active')->exists();
        abort_unless($enrolled, 403);

        $data = $request->validate([
            'submission_text' => ['nullable', 'string', 'max:10000'],
            'drive_url' => ['nullable', 'url', 'max:2048'],
            'file' => ['nullable', 'file', 'mimetypes:application/pdf,text/plain,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,application/zip', 'max:10240'],
        ]);
        if (! ($data['submission_text'] ?? null) && ! ($data['drive_url'] ?? null) && ! $request->hasFile('file')) {
            throw ValidationException::withMessages(['submission' => 'Provide text, a Drive link, or a file.']);
        }

        $existing = Submission::where('assignment_id', $assignment->id)->where('student_id', $studentId)->first();
        abort_if($existing && $existing->status === 'graded', 422, 'This submission has already been graded and can no longer be changed.');

        $filePath = $existing?->file_path;
        $fileName = $existing?->file_name;
        $mimeType = $existing?->mime_type;
        $fileSize = $existing?->file_size;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $safeName = str_replace(['/', '\\'], '-', $file->hashName());
            $filePath = $file->storeAs("submissions/{$assignment->id}/{$studentId}", $safeName, 'local');
            $fileName = $file->getClientOriginalName();
            $mimeType = $file->getMimeType();
            $fileSize = $file->getSize();
        }

        $submission = Submission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $studentId],
            [
                'submission_text' => $data['submission_text'] ?? null,
                'drive_url' => $data['drive_url'] ?? null,
                'file_path' => $filePath,
                'file_name' => $fileName,
                'mime_type' => $mimeType,
                'file_size' => $fileSize,
                'status' => 'submitted',
                'submitted_at' => now(),
                'graded_at' => null,
                'marks' => null,
                'feedback' => null,
            ],
        );

        return response()->json(['data' => $submission->fresh('assignment')], 201);
    }

    public function attendance(Request $request): JsonResponse
    {
        $batchIds = Enrollment::where('student_id', $request->user()->id)->where('status', 'active')->pluck('batch_id');
        $sessions = AttendanceSession::whereIn('batch_id', $batchIds)
            ->with(['records' => fn ($query) => $query->where('student_id', $request->user()->id)])
            ->latest('session_date')
            ->get();
        $records = AttendanceRecord::where('student_id', $request->user()->id)
            ->whereHas('session', fn ($query) => $query->whereIn('batch_id', $batchIds))
            ->get();
        $total = $sessions->count();
        $present = $records->where('status', 'present')->count();
        $absent = $records->where('status', 'absent')->count();
        $leave = $records->where('status', 'leave')->count();

        return response()->json([
            'data' => [
                'summary' => [
                    'total_sessions' => $total,
                    'present' => $present,
                    'absent' => $absent,
                    'leave' => $leave,
                    'percentage' => $total > 0 ? round((($present + (\App\Support\Settings::get('leave_counts_as_present') ? $leave : 0)) / $total) * 100, 2) : 0,
                ],
                'history' => $sessions,
            ],
        ]);
    }

    public function quizzes(Request $request): JsonResponse
    {
        $batchIds = Enrollment::where('student_id', $request->user()->id)->where('status', 'active')->pluck('batch_id');
        $quizzes = Quiz::whereIn('batch_id', $batchIds)
            ->where('status', 'published')
            ->where('starts_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->with('batch.course:id,title')
            ->withCount(['questions', 'attempts as attempts_used' => fn ($query) => $query->where('student_id', $request->user()->id)])
            ->latest('starts_at')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $quizzes]);
    }

    public function startQuiz(Request $request, Quiz $quiz): JsonResponse
    {
        $studentId = $request->user()->id;
        abort_unless($quiz->status === 'published', 404);
        abort_if(now()->lessThan($quiz->starts_at), 422, 'The quiz is not available yet.');
        abort_if($quiz->ends_at && now()->greaterThan($quiz->ends_at), 422, 'The quiz has closed.');
        $enrolled = Enrollment::where('student_id', $studentId)->where('batch_id', $quiz->batch_id)->where('status', 'active')->exists();
        abort_unless($enrolled, 403);
        $attemptCount = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $studentId)->count();
        abort_if($attemptCount >= $quiz->attempt_limit, 422, 'The attempt limit has been reached.');

        $attempt = QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $studentId,
            'started_at' => now(),
            'status' => 'in_progress',
        ]);
        $questions = $quiz->questions()
            ->with(['options:id,question_id,option_text'])
            ->get(['id', 'quiz_id', 'question_text', 'question_type', 'marks', 'sort_order']);

        return response()->json(['data' => ['attempt_id' => $attempt->id, 'quiz' => $quiz, 'questions' => $questions]], 201);
    }

    public function submitQuiz(Request $request, QuizAttempt $attempt): JsonResponse
    {
        abort_unless($attempt->student_id === $request->user()->id, 403);
        abort_unless($attempt->status === 'in_progress', 422, 'This attempt is no longer active.');
        $quiz = $attempt->quiz;
        if ($quiz->duration_minutes) {
            abort_if(now()->greaterThan($attempt->started_at->copy()->addMinutes($quiz->duration_minutes)), 422, 'The quiz time has expired.');
        }
        abort_if($quiz->ends_at && now()->greaterThan($quiz->ends_at), 422, 'The quiz has closed.');
        $data = $request->validate([
            'answers' => ['required', 'array', 'max:500'],
            'answers.*.question_id' => ['required', 'integer', 'exists:quiz_questions,id'],
            'answers.*.option_id' => ['nullable', 'integer'],
            'answers.*.option_ids' => ['nullable', 'array', 'max:8'],
            'answers.*.option_ids.*' => ['integer'],
        ]);

        $questions = DB::table('quiz_questions')->where('quiz_id', $attempt->quiz_id)->get()->keyBy('id');
        $correctByQuestion = DB::table('quiz_options')->whereIn('question_id', $questions->keys())->where('is_correct', true)
            ->get(['id', 'question_id'])->groupBy('question_id')->map(fn ($g) => $g->pluck('id')->all());
        $validOptions = DB::table('quiz_options')->whereIn('question_id', $questions->keys())->get(['id', 'question_id'])
            ->groupBy('question_id')->map(fn ($g) => $g->pluck('id')->all());

        $score = 0;
        DB::transaction(function () use ($attempt, $data, $questions, $correctByQuestion, $validOptions, &$score) {
            $seen = [];
            foreach ($data['answers'] as $answer) {
                $qid = (int) $answer['question_id'];
                if (! $questions->has($qid) || isset($seen[$qid])) {
                    continue; // ignore foreign or duplicated questions
                }
                $seen[$qid] = true;
                $selected = collect($answer['option_ids'] ?? (isset($answer['option_id']) ? [$answer['option_id']] : []))
                    ->map(fn ($id) => (int) $id)->unique()->filter(fn ($id) => in_array($id, $validOptions[$qid] ?? [], true))->values()->all();
                $correct = $correctByQuestion[$qid] ?? [];
                sort($selected);
                sort($correct);
                $isCorrect = $selected !== [] && $selected === $correct;
                $marks = $isCorrect ? (float) $questions[$qid]->marks : 0;
                $score += $marks;
                DB::table('quiz_answers')->insert([
                    'attempt_id' => $attempt->id, 'question_id' => $qid, 'option_id' => $selected[0] ?? null,
                    'answer_text' => count($selected) > 1 ? implode(',', $selected) : null,
                    'marks' => $marks, 'is_correct' => $isCorrect, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $attempt->update(['submitted_at' => now(), 'status' => 'graded', 'score' => $score]);
        });

        $released = ! $quiz->release_results_at || now()->greaterThanOrEqualTo($quiz->release_results_at);

        return response()->json([
            'data' => [
                'attempt_id' => $attempt->id,
                'submitted' => true,
                'score_visible' => $released,
                'score' => $released ? (float) $attempt->score : null,
            ],
        ]);
    }

    public function announcements(Request $request): JsonResponse
    {
        $batchIds = Enrollment::where('student_id', $request->user()->id)
            ->where('status', 'active')
            ->pluck('batch_id');
        $courseIds = Batch::whereIn('id', $batchIds)->pluck('course_id');

        $announcements = Announcement::whereNotNull('published_at')
            ->where(fn ($query) => $query
                ->where('scope', 'global')
                ->orWhere(fn ($q) => $q->where('scope', 'course')->whereIn('course_id', $courseIds))
                ->orWhere(fn ($q) => $q->where('scope', 'batch')->whereIn('batch_id', $batchIds)))
            ->latest('published_at')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $announcements]);
    }

    public function certificates(Request $request): JsonResponse
    {
        $certificates = Certificate::where('student_id', $request->user()->id)
            ->where('status', 'issued')
            ->with(['batch.course', 'issuer:id,name'])
            ->latest('issued_at')
            ->get();

        return response()->json(['data' => $certificates]);
    }
}
