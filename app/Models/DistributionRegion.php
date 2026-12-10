<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'code',
    'province_code',
    'province_name',
    'name',
    'raw_name',
    'latitude',
    'longitude',
    'is_origin_default',
])]
class DistributionRegion extends Model
{
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_origin_default' => 'boolean',
        ];
    }
}
