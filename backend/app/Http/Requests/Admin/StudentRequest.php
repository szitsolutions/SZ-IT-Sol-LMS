<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StudentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin' && $this->user()?->status === 'active';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->isMethod('DELETE') || $this->isMethod('GET')) {
            return [];
        }
        if (str_ends_with($this->path(), '/reset-password')) {
            return [
                'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers()],
            ];
        }

        $studentId = $this->route('student');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($studentId)],
            'identifier' => ['required', 'string', 'max:40', Rule::unique('users', 'identifier')->ignore($studentId)],
            'password' => $this->isMethod('post')
                ? ['required', 'string', Password::min(12)->mixedCase()->numbers()]
                : ['nullable', 'string', Password::min(12)->mixedCase()->numbers()],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ];
    }
}
