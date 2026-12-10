<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudentRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class StudentController extends Controller
{
    public function index(): JsonResponse
    {
        $students = User::query()
            ->where('role', 'student')
            ->when(request('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('identifier', 'like', "%{$search}%");
                });
            })
            ->when(request()->has('status'), fn ($query) => $query->where('status', request('status')))
            ->with('studentProfile')
            ->orderBy('name')
            ->paginate(min(min((int) request('per_page', 25), 100), 100));

        return response()->json(['data' => $students]);
    }

    public function store(StudentRequest $request): JsonResponse
    {
        $student = DB::transaction(function () use ($request) {
            $student = User::create([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->lower()->toString(),
                'identifier' => $request->string('identifier')->upper()->toString(),
                'password' => Hash::make($request->string('password')->toString()),
                'role' => 'student',
                'status' => $request->input('status', 'active'),
                'email_verified_at' => now(),
            ]);

            $student->studentProfile()->create([
                'student_identifier' => $request->string('identifier')->upper()->toString(),
                'phone' => $request->input('phone'),
                'address' => $request->input('address'),
                'date_of_birth' => $request->input('date_of_birth'),
                'guardian_name' => $request->input('guardian_name'),
                'guardian_phone' => $request->input('guardian_phone'),
            ]);

            $this->audit($request, 'student.created', $student);

            return $student->load('studentProfile');
        });

        return response()->json(['data' => $student], 201);
    }

    public function show(StudentRequest $request, User $student): JsonResponse
    {
        abort_unless($student->role === 'student', 404);

        return response()->json([
            'data' => $student->load([
                'studentProfile',
                'enrollments.batch.course',
                'enrollments.batch.trainer',
            ]),
        ]);
    }

    public function update(StudentRequest $request, User $student): JsonResponse
    {
        abort_unless($student->role === 'student', 404);
        $old = $student->toArray();

        $student = DB::transaction(function () use ($request, $student) {
            $student->update([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->lower()->toString(),
                'identifier' => $request->string('identifier')->upper()->toString(),
                'status' => $request->input('status', $student->status),
            ]);

            if ($request->filled('password')) {
                $student->update(['password' => Hash::make($request->string('password')->toString())]);
            }

            $student->studentProfile()->updateOrCreate(
                ['user_id' => $student->id],
                [
                    'student_identifier' => $request->string('identifier')->upper()->toString(),
                    'phone' => $request->input('phone'),
                    'address' => $request->input('address'),
                    'date_of_birth' => $request->input('date_of_birth'),
                    'guardian_name' => $request->input('guardian_name'),
                    'guardian_phone' => $request->input('guardian_phone'),
                ],
            );

            $this->audit($request, 'student.updated', $student, $old);

            return $student->load('studentProfile');
        });

        return response()->json(['data' => $student]);
    }

    public function destroy(StudentRequest $request, User $student): JsonResponse
    {
        abort_unless($student->role === 'student', 404);
        $student->update(['status' => 'inactive']);
        $this->audit($request, 'student.deactivated', $student);

        return response()->json(['message' => 'Student account deactivated.']);
    }

    public function resetPassword(StudentRequest $request, User $student): JsonResponse
    {
        abort_unless($student->role === 'student', 404);
        $request->validate([
            'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers()],
        ]);
        $student->update(['password' => Hash::make($request->string('password')->toString())]);
        $this->audit($request, 'student.password_reset', $student);

        return response()->json(['message' => 'Student password reset securely.']);
    }

    private function audit(StudentRequest $request, string $action, User $user, ?array $old = null): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => User::class,
            'entity_id' => $user->id,
            'old_values' => $old,
            'new_values' => $user->fresh()?->toArray(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
