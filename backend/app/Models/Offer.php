<?php

namespace App\Models;

use App\Enums\OfferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Offer extends Model
{
    protected $fillable = [
        'demand_id', 'provider_id', 'price', 'delay_days', 'message', 'status', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function demand(): BelongsTo
    {
        return $this->belongsTo(Demand::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function mission(): HasOne
    {
        return $this->hasOne(Mission::class);
    }
}
