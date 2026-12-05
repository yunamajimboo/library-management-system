<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new RuntimeException('Audit records are append-only.'));
        static::deleting(fn () => throw new RuntimeException('Audit records are append-only.'));
    }

    public static function record(string $event, Model|string $subject, ?string $description = null, ?array $old = null, ?array $new = null): self
    {
        $request = app()->runningInConsole() ? null : request();

        return static::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => is_string($subject) ? $subject : class_basename($subject),
            'auditable_id' => is_string($subject) ? null : $subject->getKey(),
            'description' => $description ? mb_substr($description, 0, 255) : null,
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
