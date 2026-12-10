<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $logs = AuditLog::query()
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->when($request->query('search'), fn ($q, $s) => $q->where('audit_logs.action', 'like', "%{$s}%"))
            ->orderByDesc('audit_logs.id')
            ->select('audit_logs.id', 'audit_logs.action', 'audit_logs.entity_type', 'audit_logs.entity_id', 'audit_logs.ip_address', 'audit_logs.created_at', 'users.name as actor')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $logs]);
    }
}
