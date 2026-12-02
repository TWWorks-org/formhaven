<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CancellationFeedback extends Model
{
    protected $table = 'cancellation_feedback';

    protected $fillable = [
        'user_id',
        'stripe_subscription_id',
        'reason_code',
        'comment',
        'plan',
        'was_trial',
        'tenure_days',
        'activation_count',
        'source',
        'canceled_at',
    ];

    protected function casts(): array
    {
        return [
            'was_trial' => 'boolean',
            'tenure_days' => 'integer',
            'activation_count' => 'integer',
            'canceled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
