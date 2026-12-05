<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Records create / update / delete of a model into audit_logs with old and new values.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            AuditLog::record('created', $model, null, null, $model->auditValues($model->getAttributes()));
        });

        static::updated(function (Model $model) {
            $changes = $model->auditValues($model->getChanges());
            if (empty($changes)) {
                return;
            }
            $old = array_intersect_key($model->auditValues($model->getOriginal()), $changes);
            $event = (array_key_exists('is_active', $changes) && ! $model->is_active) ? 'deactivated' : 'updated';
            AuditLog::record($event, $model, null, $old, $changes);
        });

        static::deleted(function (Model $model) {
            AuditLog::record('deleted', $model, null, $model->auditValues($model->getOriginal()), null);
        });
    }

    protected function auditValues(array $values): array
    {
        $exclude = array_merge(['created_at', 'updated_at', 'password', 'remember_token', 'active_copy_id'], $this->auditExclude ?? []);

        return collect($values)->except($exclude)->map(function ($v) {
            if ($v instanceof \DateTimeInterface) {
                return $v->format('Y-m-d H:i:s');
            }
            if ($v instanceof \BackedEnum) {
                return $v->value;
            }

            return is_scalar($v) || $v === null ? $v : json_encode($v);
        })->all();
    }
}
