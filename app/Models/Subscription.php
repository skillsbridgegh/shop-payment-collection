<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use HasUuids;

    public const PENDING = 'pending';       // waiting for the OTP

    public const PROCESSING = 'processing'; // OTP accepted, waiting for Hubtel's callback

    public const ACTIVE = 'active';         // paid

    public const PAST_DUE = 'past_due';     // a renewal failed

    public const FAILED = 'failed';         // the first payment failed

    public const CANCELLED = 'cancelled';

    public const CHANNELS = [
        'mtn_gh_rec' => 'MTN MoMo',
        'vodafone_gh_rec' => 'Telecel Cash',
    ];

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'submitted_at' => 'datetime',
        'started_at' => 'datetime',
        'paid_until' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Other subscriptions for the same shop paid from the same wallet. */
    public function scopeSameShop(Builder $query, string $momoNumber, string $shopName): void
    {
        $query->where('momo_number', $momoNumber)
            ->whereRaw('LOWER(shop_name) = ?', [mb_strtolower($shopName)]);
    }

    /** Paid up, or a first payment that is probably still on its way. */
    public function scopeBlocksNewSignup(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where('status', self::ACTIVE)->where('paid_until', '>', now()))
            ->orWhere(fn (Builder $q) => $q->where('status', self::PROCESSING)->where('submitted_at', '>', now()->subMinutes(15))));
    }

    public function isOverdue(): bool
    {
        return $this->status === self::PAST_DUE
            || ($this->status === self::ACTIVE && $this->paid_until?->isPast());
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, [self::PROCESSING, self::ACTIVE, self::PAST_DUE], true);
    }

    public function statusLabel(): string
    {
        return $this->isOverdue() ? 'Overdue' : match ($this->status) {
            self::PENDING => 'Not verified',
            self::PROCESSING => 'Processing',
            self::ACTIVE => 'Active',
            self::FAILED => 'Failed',
            default => 'Cancelled',
        };
    }

    public static function localNumber(string $number): string
    {
        return preg_replace('/^233(\d{2})(\d{3})(\d{4})$/', '0$1 $2 $3', $number);
    }
}
