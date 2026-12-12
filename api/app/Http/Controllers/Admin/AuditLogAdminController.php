<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;

/** The platform-wide audit log: customer and admin actions together, newest first. */
class AuditLogAdminController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'workspace' => ['nullable', 'uuid'],
            'actor' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $page = AuditLog::query()->with(['actor', 'workspace:id,name'])
            ->when($data['workspace'] ?? null, fn ($q, $w) => $q->where('workspace_id', $w))
            ->when($data['actor'] ?? null, fn ($q, $a) => $q->where('actor_id', $a))
            // "container" matches every container.* action; "container.created" matches exactly.
            ->when($data['action'] ?? null, fn ($q, $a) => str_contains($a, '.') ? $q->where('action', $a) : $q->where('action', 'like', addcslashes($a, '%_\\').'.%'))
            ->when($data['from'] ?? null, fn ($q, $f) => $q->where('created_at', '>=', now()->parse($f)->startOfDay()))
            ->when($data['to'] ?? null, fn ($q, $t) => $q->where('created_at', '<=', now()->parse($t)->endOfDay()))
            ->latest('id')
            ->paginate(50)->withQueryString();

        return AuditLogResource::collection($page);
    }
}
