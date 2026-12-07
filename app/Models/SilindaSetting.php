<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'auto_sync_enabled',
    'sync_time',
    'last_auto_sync_date',
    'last_auto_sync_status',
    'last_auto_sync_message',
])]
class SilindaSetting extends Model
{
    protected $table = 'silinda_settings';

    protected function casts(): array
    {
        return [
            'auto_sync_enabled' => 'boolean',
            'last_auto_sync_date' => 'date:Y-m-d',
        ];
    }

    public static function getOrCreate(): self
    {
        return self::first() ?? self::create([
            'auto_sync_enabled' => true,
            'sync_time' => '12:30',
        ]);
    }
}
