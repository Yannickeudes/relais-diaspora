<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MissionStep extends Model
{
    protected $fillable = ['mission_id', 'author_id', 'type', 'note', 'file_path', 'occurred_at', 'amount'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'amount' => 'integer'];
    }

    public function milestone(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PaymentMilestone::class, 'mission_step_id');
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function proofUrl(): ?string
    {
        return $this->file_path
            ? route('api.v1.missions.steps.file', [$this->mission_id, $this->id])
            : null;
    }
}
