<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WritesAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class TrainerController extends Controller
{
    use WritesAudit;

    public function index(Request $request): JsonResponse
    {
        $trainers = User::query()
            ->where('role', 'trainer')
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('identifier', 'like', "%{$s}%")))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->with('trainerProfile')
            ->withCount('teachingBatches')
            ->orderBy('name')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $trainers]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $trainer = DB::transaction(function () use ($data, $request) {
            $trainer = User::create([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'identifier' => strtoupper($data['identifier']),
                'password' => $data['password'],
                'role' => 'trainer',
                'status' => $data['status'] ?? 'active',
                'email_verified_at' => now(),
            ]);
            $trainer->trainerProfile()->create($this->profile($data));
            $this->audit($request, 'trainer.created', $trainer);

            return $trainer->load('trainerProfile');
        });

        return response()->json(['data' => $trainer], 201);
    }

    public function show(User $trainer): JsonResponse
    {
        abort_unless($trainer->role === 'trainer', 404);

        return response()->json(['data' => $trainer->load(['trainerProfile', 'teachingBatches.course'])]);
    }

    public function update(Request $request, User $trainer): JsonResponse
    {
        abort_unless($trainer->role === 'trainer', 404);
        $data = $request->validate($this->rules($trainer));
        $old = $trainer->toArray();
        DB::transaction(function () use ($data, $trainer, $request, $old) {
            $trainer->update([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'identifier' => strtoupper($data['identifier']),
                'status' => $data['status'] ?? $trainer->status,
            ]);
            if (! empty($data['password'])) {
                $trainer->update(['password' => $data['password']]);
            }
            $trainer->trainerProfile()->updateOrCreate(['user_id' => $trainer->id], $this->profile($data));
            $this->audit($request, 'trainer.updated', $trainer, $old);
        });

        return response()->json(['data' => $trainer->fresh('trainerProfile')]);
    }

    public function destroy(Request $request, User $trainer): JsonResponse
    {
        abort_unless($trainer->role === 'trainer', 404);
        $trainer->update(['status' => 'inactive']);
        $this->audit($request, 'trainer.deactivated', $trainer);

        return response()->json(['message' => 'Trainer account deactivated.']);
    }

    public function resetPassword(Request $request, User $trainer): JsonResponse
    {
        abort_unless($trainer->role === 'trainer', 404);
        $data = $request->validate(['password' => ['required', 'string', Password::min(12)->mixedCase()->numbers()]]);
        $trainer->update(['password' => $data['password']]);
        $this->audit($request, 'trainer.password_reset', $trainer);

        return response()->json(['message' => 'Trainer password reset.']);
    }

    private function rules(?User $trainer = null): array
    {
        $profileId = $trainer?->trainerProfile?->id;

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($trainer?->id)],
            'identifier' => [
                'required', 'string', 'max:40',
                Rule::unique('users', 'identifier')->ignore($trainer?->id),
                Rule::unique('trainer_profiles', 'employee_number')->ignore($profileId),
            ],
            'password' => [$trainer ? 'nullable' : 'required', 'string', Password::min(12)->mixedCase()->numbers()],
            'phone' => ['nullable', 'string', 'max:30'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }

    private function profile(array $data): array
    {
        return [
            'employee_number' => strtoupper($data['identifier']),
            'phone' => $data['phone'] ?? null,
            'specialization' => $data['specialization'] ?? null,
            'bio' => $data['bio'] ?? null,
        ];
    }
}
