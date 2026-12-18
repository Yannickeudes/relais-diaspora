<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = [
        'mission_id', 'amount', 'currency', 'status',
        'idempotency_key', 'psp_reference', 'escrowed_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'escrowed_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function dispute(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Dispute::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(PaymentMilestone::class);
    }
}
