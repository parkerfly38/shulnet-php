<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only views of the audit log. There are deliberately no routes to edit or delete entries.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'user_id' => 'nullable|integer',
            'category' => 'nullable|in:'.implode(',', AuditLog::categories()),
            'event' => 'nullable|string|max:50',
            'type' => 'nullable|in:'.implode(',', array_keys(AuditLog::auditableTypes())),
            'record_id' => 'nullable|integer',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $types = AuditLog::auditableTypes();

        $logs = AuditLog::query()
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('description', 'like', "%{$search}%")
                ->orWhere('user_name', 'like', "%{$search}%")
                ->orWhere('ip_address', 'like', "%{$search}%")))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->when($filters['event'] ?? null, fn ($q, $event) => $q->where('event', $event))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('auditable_type', (new $types[$type])->getMorphClass()))
            ->when($filters['record_id'] ?? null, fn ($q, $id) => $q->where('auditable_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<', now()->parse($to)->addDay()))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AuditLog $log) => $this->present($log));

        return Inertia::render('admin/audit-log/index', [
            'logs' => $logs,
            'filters' => $filters,
            'options' => [
                'categories' => AuditLog::categories(),
                'events' => AuditLog::query()->distinct()->orderBy('event')->pluck('event'),
                'types' => collect($types)->map(fn ($class, $key) => ['value' => $key, 'label' => Str::headline(class_basename($class))])->values(),
                'users' => AuditLog::query()->whereNotNull('user_id')
                    ->selectRaw('user_id, max(user_name) as user_name')
                    ->groupBy('user_id')->orderBy('user_name')->limit(500)->get()
                    ->map(fn ($row) => ['value' => $row->user_id, 'label' => $row->user_name]),
            ],
        ]);
    }

    /**
     * Recent history for one record, for the history panel on record pages.
     */
    public function record(Request $request): JsonResponse
    {
        $types = AuditLog::auditableTypes();

        $validated = $request->validate([
            'type' => 'required|in:'.implode(',', array_keys($types)),
            'id' => 'required|integer',
        ]);

        $logs = AuditLog::query()
            ->where('auditable_type', (new $types[$validated['type']])->getMorphClass())
            ->where('auditable_id', $validated['id'])
            ->latest('created_at')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (AuditLog $log) => $this->present($log));

        return response()->json(['data' => $logs]);
    }

    /** Morph class => short type key, built once per request. */
    private ?array $typeKeys = null;

    private function present(AuditLog $log): array
    {
        $this->typeKeys ??= array_flip(array_map(fn ($class) => (new $class)->getMorphClass(), AuditLog::auditableTypes()));
        $typeKey = $log->auditable_type !== null ? ($this->typeKeys[$log->auditable_type] ?? null) : null;

        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'user_id' => $log->user_id,
            'user_name' => $log->user_name,
            'category' => $log->category,
            'event' => $log->event,
            'type' => $typeKey ?: null,
            'type_label' => $log->auditable_type ? Str::headline(class_basename($log->auditable_type)) : null,
            'auditable_id' => $log->auditable_id,
            'description' => $log->description,
            'changes' => $log->changes,
            'metadata' => $log->metadata,
            'source' => $log->source,
            'ip_address' => $log->ip_address,
        ];
    }
}
