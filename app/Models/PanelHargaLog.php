<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'batch_code',
    'user_id',
    'nama_usaha',
    'location_name',
    'location',
    'responden_name',
    'responden_phone',
    'alasan_laporan',
    'filled_commodities_count',
    'status',
    'http_status',
    'response_message',
    'payload',
    'response_body',
    'sent_at',
])]
class PanelHargaLog extends Model
{
    protected function casts(): array
    {
        return [
            'filled_commodities_count' => 'integer',
            'http_status' => 'integer',
            'payload' => 'array',
            'response_body' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
