<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Settings::all()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'organization_name' => ['required', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'leave_counts_as_present' => ['required', 'boolean'],
            'certificate_min_attendance' => ['required', 'integer', 'between:0,100'],
        ]);
        $old = Settings::all();
        foreach ($data as $key => $value) {
            Settings::put($key, $value);
        }
        AuditLog::create([
            'user_id' => $request->user()->id, 'action' => 'settings.updated', 'entity_type' => 'settings',
            'old_values' => $old, 'new_values' => $data, 'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return response()->json(['data' => Settings::all()]);
    }
}
