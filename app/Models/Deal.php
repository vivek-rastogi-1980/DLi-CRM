<?php

namespace App\Models;

use App\Enums\DealStage;
use Database\Factories\DealFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'value', 'expected_close_date', 'next_action', 'next_action_at'])]
class Deal extends Model
{
    /** @use HasFactory<DealFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['stage' => 'New', 'value' => 0];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'stage' => DealStage::class,
            'expected_close_date' => 'date',
            'next_action_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** Limits a list to the deals this user owns. The admin sees every deal. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->where($query->qualifyColumn('owner_id'), $user->id);
        }
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn($query->qualifyColumn('stage'), DealStage::closed());
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function stageHistory(): HasMany
    {
        return $this->hasMany(DealStageHistory::class);
    }

    public function isOverdue(): bool
    {
        return $this->stage->isOpen() && $this->next_action_at?->isPast() === true;
    }
}
