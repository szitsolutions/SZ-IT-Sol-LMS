<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseRequest extends FormRequest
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
        if ($this->isMethod('GET') || $this->isMethod('DELETE')) {
            return [];
        }

        return [
            'title' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('courses', 'code')->ignore($this->route('course'))],
            'description' => ['nullable', 'string', 'max:10000'],
            'learning_outcomes' => ['nullable', 'string', 'max:10000'],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'level' => ['nullable', 'string', 'max:30'],
            'category_id' => ['nullable', 'integer', 'exists:course_categories,id'],
            'thumbnail' => ['nullable', 'string', 'max:2048'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
        ];
    }
}
