<?php

namespace App\Models;

use App\Enums\DealStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['from_stage', 'to_stage', 'user_id', 'changed_at'])]
class DealStageHistory extends Model
{
    protected $table = 'deal_stage_history';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'from_stage' => DealStage::class,
            'to_stage' => DealStage::class,
            'changed_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
