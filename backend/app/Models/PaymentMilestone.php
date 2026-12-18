<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jalon de paiement (F16) : fraction du séquestre libérée au prestataire
 * après validation d'une étape de chantier par le client.
 */
class PaymentMilestone extends Model
{
    public const PENDING = 'en_attente';
    public const RELEASED = 'libere';
    public const CANCELLED = 'annule';

    protected $fillable = [
        'payment_id', 'mission_step_id', 'amount', 'label', 'status', 'released_at',
    ];

    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(MissionStep::class, 'mission_step_id');
    }
}
