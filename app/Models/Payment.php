<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    // Hubtel reported success, but for less than the subscription price.
    public const REVIEW = 'review';

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'amount' => 'decimal:2', 'charges' => 'decimal:2'];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
