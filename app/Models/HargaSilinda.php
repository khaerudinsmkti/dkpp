<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'location_id',
    'location_name',
    'commodity_id',
    'commodity_name',
    'unit',
    'date',
    'price',
    'synced_at',
])]
class HargaSilinda extends Model
{
    protected $table = 'harga_silinda';

    protected function casts(): array
    {
        return [
            'commodity_id' => 'integer',
            'date' => 'date:Y-m-d',
            'price' => 'float',
            'synced_at' => 'datetime',
        ];
    }
}
