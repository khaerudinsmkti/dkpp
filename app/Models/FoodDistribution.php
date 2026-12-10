<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'commodity_id',
    'direction',
    'origin_region_id',
    'destination_region_id',
    'distribution_date',
    'volume',
    'unit',
    'transport_mode',
    'notes',
    'created_by',
])]
class FoodDistribution extends Model
{
    protected function casts(): array
    {
        return [
            'commodity_id' => 'integer',
            'origin_region_id' => 'integer',
            'destination_region_id' => 'integer',
            'distribution_date' => 'date:Y-m-d',
            'volume' => 'float',
        ];
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class);
    }

    public function originRegion(): BelongsTo
    {
        return $this->belongsTo(DistributionRegion::class, 'origin_region_id');
    }

    public function destinationRegion(): BelongsTo
    {
        return $this->belongsTo(DistributionRegion::class, 'destination_region_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
