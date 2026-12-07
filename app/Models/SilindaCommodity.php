<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'commodity_id',
    'name',
    'unit',
    'image',
    'order',
    'is_active',
])]
class SilindaCommodity extends Model
{
    protected $table = 'silinda_commodities';

    /**
     * @var list<string>
     */
    protected $appends = [
        'image_url',
    ];

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
            return $this->image;
        }

        return asset('storage/'.$this->image);
    }

    protected function casts(): array
    {
        return [
            'commodity_id' => 'integer',
            'order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
