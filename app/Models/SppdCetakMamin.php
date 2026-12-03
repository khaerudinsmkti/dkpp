<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'sub_kegiatan_id',
    'dpa_id',
    'kepala_dinas_id',
    'jenis',
    'kode_rekening',
    'uraian',
    'jumlah',
    'created_by',
])]
class SppdCetakMamin extends Model
{
    public const JENIS_CETAK = 'cetak';

    public const JENIS_MAMIN_BIASA = 'mamin_biasa';

    public const JENIS_MAMIN_LAPANGAN = 'mamin_lapangan';

    /**
     * Master pemetaan jenis belanja Cetak & Mamin -> kode rekening & uraian SPTJB.
     *
     * @return array<string, array{label: string, kode_rekening: string, uraian: string}>
     */
    public static function jenisOptions(): array
    {
        return [
            self::JENIS_CETAK => [
                'label' => 'Cetak',
                'kode_rekening' => '5.1.02.01.001.00026',
                'uraian' => 'Belanja Alat/Bahan untuk Kegiatan Kantor- Bahan Cetak',
            ],
            self::JENIS_MAMIN_BIASA => [
                'label' => 'Mamin Biasa',
                'kode_rekening' => '5.1.02.01.001.00052',
                'uraian' => 'Belanja Makanan dan Minuman Rapat',
            ],
            self::JENIS_MAMIN_LAPANGAN => [
                'label' => 'Mamin Lapangan',
                'kode_rekening' => '5.1.02.01.001.00058',
                'uraian' => 'Belanja Makanan dan Minuman Aktivitas Lapangan',
            ],
        ];
    }

    protected function casts(): array
    {
        return [
            'jumlah' => 'float',
        ];
    }

    public function subKegiatan(): BelongsTo
    {
        return $this->belongsTo(SppdSubKegiatan::class, 'sub_kegiatan_id');
    }

    public function dpa(): BelongsTo
    {
        return $this->belongsTo(SppdDpa::class, 'dpa_id');
    }

    public function kepalaDinas(): BelongsTo
    {
        return $this->belongsTo(SppdPejabat::class, 'kepala_dinas_id');
    }
}
