<?php

namespace App\Models;

use App\Enums\ClientStatus;
use App\Support\PhoneNumber;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'company', 'phone', 'whatsapp', 'email', 'city', 'address', 'source', 'status', 'notes'])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['status' => 'Lead'];

    protected function casts(): array
    {
        return ['status' => ClientStatus::class];
    }

    protected static function booted(): void
    {
        static::saving(function (self $client) {
            $client->phone_normalized = PhoneNumber::normalize($client->phone);
            $client->whatsapp_normalized = PhoneNumber::normalize($client->whatsapp);
            $client->email = self::normalizeEmail($client->email);
        });
    }

    public static function normalizeEmail(?string $email): ?string
    {
        return mb_strtolower(trim((string) $email)) ?: null;
    }

    /** Limits a list to what this user is allowed to see. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->where($query->qualifyColumn('owner_id'), $user->id);
        }
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** Opens a chat with the WhatsApp number, or with the phone number when there is no separate one. */
    public function whatsappUrl(): ?string
    {
        $number = $this->whatsapp_normalized ?? $this->phone_normalized;

        return $number ? 'https://wa.me/'.ltrim($number, '+') : null;
    }
}
