<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'province_id',
    'city_id',
    'city_name',
    'short_name',
    'is_reference',
    'is_active',
    'sort_order',
])]
class CiayumajakuningCity extends Model
{
    protected $table = 'ciayumajakuning_cities';

    protected function casts(): array
    {
        return [
            'city_id' => 'integer',
            'is_reference' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(HargaCiayumajakuning::class, 'city_id', 'city_id');
    }
}
