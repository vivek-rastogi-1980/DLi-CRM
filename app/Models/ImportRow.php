<?php

namespace App\Models;

use App\Enums\ImportRowStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'row_number', 'raw_data', 'check_result', 'status', 'error_message',
    'client_id', 'previous_data', 'applied_data',
])]
class ImportRow extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'status' => ImportRowStatus::class,
            'previous_data' => 'array',
            'applied_data' => 'array',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }
}
