<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/** Writes audit records. Call it inside the transaction that makes the change. */
class AuditLogger
{
    private const HIDDEN = ['password', 'remember_token', 'updated_at', 'created_at', 'id', 'organization_id'];

    public function __construct(private readonly Tenant $tenant) {}

    /** @param array<string, mixed> $changes */
    public function record(string $action, ?Model $subject = null, array $changes = []): void
    {
        AuditLog::create([
            'organization_id' => $this->tenant->active() ? $this->tenant->id() : null,
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject ? self::label($subject) : null,
            'changes' => $changes ?: null,
            'ip_address' => Request::ip(),
        ]);
    }

    /**
     * Save a model and record exactly which fields changed, with old and new values.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(string $action, Model $subject, array $values): Model
    {
        $subject->fill($values);
        $changes = [];
        foreach (array_keys(Arr::except($subject->getDirty(), self::HIDDEN)) as $field) {
            $changes[$field] = ['from' => $subject->getRawOriginal($field), 'to' => $subject->getAttributes()[$field]];
        }
        $subject->save();

        if ($changes !== []) {
            $this->record($action, $subject, $changes);
        }

        return $subject;
    }

    private static function label(Model $subject): ?string
    {
        foreach (['number', 'full_name', 'sku', 'name'] as $field) {
            if ($value = $subject->getAttribute($field)) {
                return (string) $value;
            }
        }

        return null;
    }
}
