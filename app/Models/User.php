<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (self $user) => $user->email = mb_strtolower(trim($user->email)));
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class, 'owner_id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'owner_id');
    }

    /**
     * Clients that still need someone to look after them: leads, active clients,
     * and any client with an open deal.
     */
    public function openClients(): HasMany
    {
        return $this->clients()->where(fn (Builder $query) => $query
            ->where('status', '!=', 'Inactive')
            ->orWhereHas('deals', fn (Builder $deals) => $deals->open()));
    }
}
