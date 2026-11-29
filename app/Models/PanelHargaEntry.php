<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'entry_date',
    'sort_order',
    'status_kirim',
    'nama_usaha',
    'location_name',
    'location',
    'responden_name',
    'responden_phone',
    'alasan_laporan',
    'prices',
    'last_http_status',
    'last_response_message',
    'last_sent_at',
    'updated_by',
])]
class PanelHargaEntry extends Model
{
    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'sort_order' => 'integer',
            'prices' => 'array',
            'last_http_status' => 'integer',
            'last_sent_at' => 'datetime',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
