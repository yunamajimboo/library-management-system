<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    public function typedValue(): mixed
    {
        return match ($this->type) {
            'int' => (int) $this->value,
            'decimal' => round((float) $this->value, 2),
            'bool' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            default => $this->value,
        };
    }
}
