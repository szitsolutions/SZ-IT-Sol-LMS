<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => CourseCategory::query()->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('course_categories', 'name')],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $category = CourseCategory::create([...$data, 'slug' => $this->slug($data['name'])]);

        return response()->json(['data' => $category], 201);
    }

    public function update(Request $request, CourseCategory $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('course_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $category->update($data);

        return response()->json(['data' => $category]);
    }

    public function destroy(CourseCategory $category): JsonResponse
    {
        $category->delete();

        return response()->json(['message' => 'Category removed. Courses keep working without a category.']);
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        for ($i = 2; CourseCategory::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
