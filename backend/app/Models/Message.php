<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = [
        'mission_id', 'user_id', 'body', 'original_body',
        'was_filtered', 'detection_score', 'detection',
    ];

    protected function casts(): array
    {
        return [
            'was_filtered' => 'boolean',
            'detection' => 'array',
        ];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Le frontend n'affiche que le pseudonyme, jamais l'identité. */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['author_alias'] = $this->relationLoaded('user') ? $this->user->public_alias : null;
        unset($data['user']);

        return $data;
    }
}
