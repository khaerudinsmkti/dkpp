<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'auto_sync_enabled',
    'sync_time',
    'push_token',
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
        $setting = self::first();

        if (! $setting) {
            return self::create([
                'auto_sync_enabled' => true,
                'sync_time' => '12:30',
                'push_token' => Str::random(48),
            ]);
        }

        if (! $setting->push_token) {
            $setting->update(['push_token' => Str::random(48)]);
        }

        return $setting;
    }
}
