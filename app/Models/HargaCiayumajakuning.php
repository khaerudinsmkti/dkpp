<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'city_id',
    'city_name',
    'bapanas_commodity_id',
    'commodity_name',
    'commodity_id',
    'unit',
    'date',
    'price',
    'yesterday_price',
    'gap',
    'gap_percentage',
    'gap_change',
    'synced_at',
])]
class HargaCiayumajakuning extends Model
{
    protected $table = 'harga_ciayumajakuning';

    protected function casts(): array
    {
        return [
            'city_id' => 'integer',
            'bapanas_commodity_id' => 'integer',
            'commodity_id' => 'integer',
            'date' => 'date:Y-m-d',
            'price' => 'float',
            'yesterday_price' => 'float',
            'gap' => 'float',
            'gap_percentage' => 'float',
            'synced_at' => 'datetime',
        ];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(CiayumajakuningCity::class, 'city_id', 'city_id');
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class);
    }
}
