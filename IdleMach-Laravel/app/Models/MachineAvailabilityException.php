<?php

namespace App\Models;

use App\Models\Machine;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * User-editable: exception date, type, time range, and reason.
 * Server-assigned: machine_id.
 */
#[Fillable([
    'exception_date',
    'exception_type',
    'start_time',
    'end_time',
    'reason',
])]
class MachineAvailabilityException extends Model
{
    public const TYPE_CLOSED = 'closed';
    public const TYPE_REPLACE_HOURS = 'replace_hours';
    public const TYPE_ADDITIONAL_HOURS = 'additional_hours';
    public const TYPE_UNAVAILABLE_PERIOD = 'unavailable_period';

    /**
     * @var list<string>
     */
    public const TYPES = [
        self::TYPE_CLOSED,
        self::TYPE_REPLACE_HOURS,
        self::TYPE_ADDITIONAL_HOURS,
        self::TYPE_UNAVAILABLE_PERIOD,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exception_date' => 'date',
        ];
    }

    /**
     * Get the machine that owns the availability exception.
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }
}
