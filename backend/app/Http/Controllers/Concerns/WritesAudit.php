<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

trait WritesAudit
{
    protected function audit(Request $request, string $action, Model $entity, ?array $old = null): void
    {
        $hidden = ['password', 'remember_token'];
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => $entity::class,
            'entity_id' => $entity->getKey(),
            'old_values' => $old ? array_diff_key($old, array_flip($hidden)) : null,
            'new_values' => array_diff_key($entity->fresh()?->toArray() ?? [], array_flip($hidden)),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);
    }
}
