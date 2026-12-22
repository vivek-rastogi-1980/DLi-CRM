<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'original_filename', 'stored_path', 'sheet_name', 'status', 'column_mapping', 'options',
    'total', 'created', 'updated', 'skipped', 'failed', 'undone_at', 'undone_by',
])]
class Import extends Model
{
    protected $attributes = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'column_mapping' => 'array',
            'options' => 'array',
            'undone_at' => 'datetime',
        ];
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->where($query->qualifyColumn('user_id'), $user->id);
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function undoneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }

    public function processed(): int
    {
        return $this->created + $this->updated + $this->skipped + $this->failed;
    }
}
