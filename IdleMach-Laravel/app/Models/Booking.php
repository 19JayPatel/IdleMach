<?php

namespace App\Models;

use App\Support\BookingTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * User-editable: requested machine, schedule, hours, work details, material,
 * quantity, and special requirements.
 * Server-assigned: booking_number, buyer_id, status, pricing, and all
 * lifecycle/payment/deadline fields.
 */
#[Fillable([
    'machine_id',
    'required_date',
    'start_time',
    'end_time',
    'required_hours',
    'work_description',
    'material',
    'quantity',
    'special_requirements',
])]
class Booking extends Model
{
    public const STATUS_EXPIRED = 'expired';

    public function canReschedule(): bool
    {
        return $this->status === self::STATUS_CONFIRMED && ! $this->work_started_at
            && BookingTime::parseStart($this->required_date->toDateString(), substr($this->start_time, 0, 5))?->gt(BookingTime::now());
    }

    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_PENDING && $this->created_at?->lte(now()->subDay());
    }

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PAYMENT_PENDING = 'payment_pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public static function statusLabel(string $status): string
    {
        return match (strtolower(trim($status))) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_EXPIRED => 'Expired',
            self::STATUS_ACCEPTED => 'Accepted (legacy)',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_PAYMENT_PENDING => 'Payment Pending (legacy)',
            self::STATUS_CONFIRMED => 'Confirmed',
            self::STATUS_IN_PROGRESS => $status === self::STATUS_IN_PROGRESS ? 'In Progress' : 'In Progress',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
            default => str_replace('_', ' ', ucfirst($status)),
        };
    }

    public function displayStatusLabel(): string
    {
        if ($this->isOverdue()) {
            return self::statusLabel(self::STATUS_EXPIRED);
        }

        if ($this->status === self::STATUS_IN_PROGRESS && $this->work_completed_at !== null && $this->completion_confirmed_at === null) {
            return 'Awaiting Buyer Confirmation';
        }

        return self::statusLabel((string) $this->status);
    }

    /**
     * MVP capacity policy: these statuses reserve a slot. Completed bookings
     * remain in historical conflict checks. Expired requests release their slots.
     *
     * @var list<string>
     */
    public const BINDING_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACCEPTED,
        self::STATUS_PAYMENT_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
    ];

    /** @var list<string> */
    public const NON_BINDING_STATUSES = [
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
        self::STATUS_EXPIRED,
    ];

    /**
     * Single source of truth for capacity checks. Unknown or malformed status
     * values are treated conservatively as binding.
     */
    public static function isCapacityBindingStatus(mixed $status): bool
    {
        if (! is_string($status) || trim($status) === '') {
            return true;
        }

        return ! in_array(strtolower(trim($status)), self::NON_BINDING_STATUSES, true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required_date' => 'date',
            'required_hours' => 'decimal:2',
            'quantity' => 'decimal:2',
            'hourly_rate' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'proposal' => 'array',
            'schedule_history' => 'array',
            'expired_at' => 'datetime',
            'accepted_at' => 'datetime',
            'payment_deadline_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'work_started_at' => 'datetime',
            'work_completed_at' => 'datetime',
            'completion_confirmed_at' => 'datetime',
            'disputed_at' => 'datetime',
        ];
    }

    /**
     * Get the machine that is booked.
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * Get the user who made the booking.
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * Get the documents for the booking.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(BookingDocument::class);
    }

    /**
     * Get the payments for the booking.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get the single successful payment that confirms this booking, if any.
     */
    public function successfulPayment(): HasOne
    {
        return $this->hasOne(Payment::class, 'successful_booking_id');
    }

    /**
     * Get the user who cancelled the booking.
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * Get the review for the booking.
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
