<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($request)]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $rules = ['name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30']];
        if ($user->role === 'student') {
            $rules += [
                'address' => ['nullable', 'string', 'max:2000'],
                'date_of_birth' => ['nullable', 'date', 'before:today'],
                'guardian_name' => ['nullable', 'string', 'max:120'],
                'guardian_phone' => ['nullable', 'string', 'max:30'],
            ];
        } elseif ($user->role === 'trainer') {
            $rules += ['specialization' => ['nullable', 'string', 'max:255'], 'bio' => ['nullable', 'string', 'max:5000']];
        }
        $data = $request->validate($rules);

        $user->update(['name' => $data['name']]);
        unset($data['name']);
        if ($user->role === 'student') {
            $user->studentProfile()->update($data);
        } elseif ($user->role === 'trainer') {
            $user->trainerProfile()->update($data);
        }

        return response()->json(['data' => $this->payload($request->setUserResolver(fn () => $user->fresh()))]);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(12)->mixedCase()->numbers()],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return response()->json(['message' => 'Password changed successfully.']);
    }

    private function payload(Request $request): array
    {
        $user = $request->user();
        $profile = match ($user->role) {
            'student' => $user->studentProfile,
            'trainer' => $user->trainerProfile,
            default => null,
        };

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'identifier' => $user->identifier,
            'profile' => $profile,
        ];
    }
}
