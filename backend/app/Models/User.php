<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'public_alias', 'password', 'role', 'status',
        'id_document_path', 'validated_at',
    ];

    protected $hidden = ['password', 'remember_token', 'id_document_path', 'phone'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'validated_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function canAccessMission(Mission $mission): bool
    {
        return $this->id === $mission->client_id
            || $this->id === $mission->provider_id
            || in_array($this->role, [UserRole::Manager, UserRole::Admin], true);
    }

    public function demands(): HasMany
    {
        return $this->hasMany(Demand::class, 'client_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'provider_id');
    }

    public function missionsAsClient(): HasMany
    {
        return $this->hasMany(Mission::class, 'client_id');
    }

    public function missionsAsProvider(): HasMany
    {
        return $this->hasMany(Mission::class, 'provider_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'author_id');
    }
}
