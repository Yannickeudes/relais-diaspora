<?php

namespace App\Models;

use App\Enums\DemandStatus;
use App\Enums\DemandType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Demand extends Model
{
    protected $fillable = [
        'client_id', 'type', 'title', 'description', 'budget_max',
        'city', 'deadline', 'payload', 'status',
    ];

    protected function casts(): array
    {
        return [
            'type' => DemandType::class,
            'status' => DemandStatus::class,
            'payload' => 'array',
            'deadline' => 'date',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function mission(): HasOne
    {
        return $this->hasOne(Mission::class);
    }

    /** Champs spécifiques validés par type de demande. */
    public static function payloadRules(DemandType $type): array
    {
        return match ($type) {
            DemandType::Groceries => [
                'items' => ['required', 'array', 'min:1'],
                'items.*.name' => ['required', 'string', 'max:120'],
                'items.*.quantity' => ['required', 'integer', 'min:1'],
                'store' => ['nullable', 'string', 'max:120'],
                'receipt_required' => ['boolean'],
            ],
            DemandType::Service => [
                'category' => ['required', 'string', 'max:60'],
                'appointment_at' => ['nullable', 'date'],
                'report_required' => ['boolean'],
            ],
            DemandType::House => [
                'address' => ['nullable', 'string', 'max:200'], // visible seulement après choix
                'period_start' => ['nullable', 'date'],
                'period_end' => ['nullable', 'date', 'after_or_equal:payload.period_start'],
                'photos_required' => ['boolean'],
            ],
            DemandType::Construction => [
                'quote_amount' => ['nullable', 'integer', 'min:0'],
                'milestones' => ['nullable', 'array'],
                'milestones.*.label' => ['required_with:milestones', 'string', 'max:120'],
                'milestones.*.amount' => ['required_with:milestones', 'integer', 'min:0'],
            ],
        };
    }
}
