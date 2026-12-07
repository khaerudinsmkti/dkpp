<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'nama_kegiatan',
    'tanggal_pelaksanaan',
    'kecamatan',
    'desa',
    'latitude',
    'longitude',
    'sumber_dana',
    'keterangan',
    'dokumentasi',
    'created_by',
])]
class GpmActivity extends Model
{
    public const SUMBER_DANA_OPTIONS = [
        'APBD Kabupaten Indramayu',
        'APBD Provinsi Jawa Barat',
        'APBN (Badan Pangan Nasional)',
        'Dana Desa',
        'CSR / BUMN / BUMD',
        'Lainnya',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pelaksanaan' => 'date:Y-m-d',
            'latitude' => 'float',
            'longitude' => 'float',
            'dokumentasi' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Format stored documentation paths to public URLs.
     *
     * @return array<int, array{path: string, url: string}>
     */
    public function getDokumentasiList(): array
    {
        $paths = is_array($this->dokumentasi) ? $this->dokumentasi : [];
        $items = [];

        foreach ($paths as $path) {
            if (! is_string($path) || trim($path) === '') {
                continue;
            }
            $clean = ltrim($path, '/');
            $url = str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')
                ? $clean
                : '/storage/'.$clean;

            $items[] = [
                'path' => $clean,
                'url' => $url,
            ];
        }

        return $items;
    }
}
