<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

#[Fillable([
    'api_url',
    'encrypted_token',
    'token_masked',
    'token_expires_at',
    'token_subject',
    'auto_send_enabled',
    'auto_send_start_time',
    'auto_send_end_time',
    'auto_copy_if_empty',
    'auto_copy_time',
    'auto_copy_target',
    'last_auto_copy_date',
    'last_auto_copy_at',
    'last_auto_copy_summary',
    'next_auto_send_at',
    'last_auto_send_date',
    'last_auto_send_at',
    'last_auto_send_summary',
    'auto_sync_consumer_enabled',
    'auto_sync_consumer_time',
    'auto_sync_market_id',
    'auto_sync_province_id',
    'last_auto_sync_date',
    'last_auto_sync_at',
    'last_auto_sync_summary',
    'auto_sync_ciayumajakuning_enabled',
    'auto_sync_ciayumajakuning_time',
    'last_auto_sync_ciayumajakuning_date',
    'last_auto_sync_ciayumajakuning_at',
    'last_auto_sync_ciayumajakuning_summary',
    'producer_api_url',
    'producer_encrypted_token',
    'producer_token_masked',
    'producer_token_expires_at',
    'producer_token_subject',
    'auto_sync_producer_enabled',
    'auto_sync_producer_time',
    'last_auto_sync_producer_date',
    'last_auto_sync_producer_at',
    'last_auto_sync_producer_summary',
    'updated_by',
])]
class PanelHargaSetting extends Model
{
    public const DEFAULT_API_URL = 'https://api-panelhargav2.badanpangan.go.id/api/cms/report/eceran/store';

    public const DEFAULT_REPORT_API_URL = 'https://api-panelhargav2.badanpangan.go.id/api/cms/report/eceran';

    public const DEFAULT_PRODUCER_REPORT_API_URL = 'https://api-panelhargav2.badanpangan.go.id/api/cms/report/produsen';

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'auto_send_enabled' => 'boolean',
            'auto_copy_if_empty' => 'boolean',
            'last_auto_copy_date' => 'date:Y-m-d',
            'last_auto_copy_at' => 'datetime',
            'next_auto_send_at' => 'datetime',
            'last_auto_send_date' => 'date:Y-m-d',
            'last_auto_send_at' => 'datetime',
            'auto_sync_consumer_enabled' => 'boolean',
            'auto_sync_market_id' => 'integer',
            'last_auto_sync_date' => 'date:Y-m-d',
            'last_auto_sync_at' => 'datetime',
            'auto_sync_ciayumajakuning_enabled' => 'boolean',
            'last_auto_sync_ciayumajakuning_date' => 'date:Y-m-d',
            'last_auto_sync_ciayumajakuning_at' => 'datetime',
            'producer_token_expires_at' => 'datetime',
            'auto_sync_producer_enabled' => 'boolean',
            'last_auto_sync_producer_date' => 'date:Y-m-d',
            'last_auto_sync_producer_at' => 'datetime',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getDecryptedToken(): ?string
    {
        if (! $this->encrypted_token) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_token);
        } catch (\Throwable) {
            return null;
        }
    }

    public function getDecryptedProducerToken(): ?string
    {
        if (! $this->producer_encrypted_token) {
            return null;
        }

        try {
            return Crypt::decryptString($this->producer_encrypted_token);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Generate a random scheduled time between start_time and end_time in WIB (Asia/Jakarta).
     */
    public function generateNextRandomSchedule(?CarbonInterface $referenceWib = null, bool $forceTomorrow = false): Carbon
    {
        $nowWib = Carbon::instance($referenceWib ?? now('Asia/Jakarta'))->timezone('Asia/Jakarta');
        $startStr = $this->auto_send_start_time ?: '06:00';
        $endStr = $this->auto_send_end_time ?: '07:00';

        $targetDay = $nowWib->copy()->startOfDay();
        if ($forceTomorrow || $this->last_auto_send_date?->format('Y-m-d') === $nowWib->toDateString()) {
            $targetDay->addDay();
        }

        // Mulai tahun 2027: lewati Sabtu, Minggu, dan Tanggal Merah
        $targetDay = BapanasHoliday::nextWorkingDay($targetDay);

        $windowStart = Carbon::parse($targetDay->toDateString().' '.$startStr.':00', 'Asia/Jakarta');
        $windowEnd = Carbon::parse($targetDay->toDateString().' '.$endStr.':00', 'Asia/Jakarta');

        if ($windowEnd->lte($windowStart)) {
            $windowEnd = $windowStart->copy()->addHour();
        }

        // Jika hari ini jendela waktu sudah lewat, pindahkan ke hari kerja berikutnya
        if (! $forceTomorrow && $nowWib->gte($windowEnd)) {
            $nextWorkDay = BapanasHoliday::nextWorkingDay($windowStart->copy()->addDay()->startOfDay());
            $windowStart = Carbon::parse($nextWorkDay->toDateString().' '.$startStr.':00', 'Asia/Jakarta');
            $windowEnd = Carbon::parse($nextWorkDay->toDateString().' '.$endStr.':00', 'Asia/Jakarta');
            if ($windowEnd->lte($windowStart)) {
                $windowEnd = $windowStart->copy()->addHour();
            }
        }

        // Jika masih di tengah-tengah jendela hari ini, pilih sisa waktu yang masih di depan
        $effectiveStart = $windowStart->copy();
        if (! $forceTomorrow && $nowWib->gt($windowStart) && $nowWib->lt($windowEnd)) {
            $effectiveStart = $nowWib->copy()->addMinute()->startOfMinute();
            if ($effectiveStart->gte($windowEnd)) {
                $nextWorkDay = BapanasHoliday::nextWorkingDay($windowStart->copy()->addDay()->startOfDay());
                $windowStart = Carbon::parse($nextWorkDay->toDateString().' '.$startStr.':00', 'Asia/Jakarta');
                $windowEnd = Carbon::parse($nextWorkDay->toDateString().' '.$endStr.':00', 'Asia/Jakarta');
                if ($windowEnd->lte($windowStart)) {
                    $windowEnd = $windowStart->copy()->addHour();
                }
                $effectiveStart = $windowStart->copy();
            }
        }

        $diffSeconds = max(60, (int) $effectiveStart->diffInSeconds($windowEnd));
        $randomOffset = random_int(0, max(0, $diffSeconds - 1));

        return $effectiveStart->copy()
            ->addSeconds($randomOffset)
            ->timezone((string) config('app.timezone', 'UTC'));
    }

    public static function maskToken(string $token): string
    {
        $len = strlen($token);
        if ($len <= 16) {
            return str_repeat('•', max(8, $len));
        }

        return substr($token, 0, 10).'••••••••••••'.substr($token, -8);
    }

    /**
     * Decode JWT payload without verifying signature to extract exp & sub metadata.
     *
     * @return array{exp: int|null, sub: string|null}
     */
    public static function parseJwtMeta(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) < 2) {
            return ['exp' => null, 'sub' => null];
        }

        $payloadB64 = strtr($parts[1], '-_', '+/');
        $padding = strlen($payloadB64) % 4;
        if ($padding > 0) {
            $payloadB64 .= str_repeat('=', 4 - $padding);
        }

        $decoded = json_decode((string) base64_decode($payloadB64, true), true);
        if (! is_array($decoded)) {
            return ['exp' => null, 'sub' => null];
        }

        return [
            'exp' => isset($decoded['exp']) && is_numeric($decoded['exp']) ? (int) floor((float) $decoded['exp']) : null,
            'sub' => isset($decoded['sub']) ? (string) $decoded['sub'] : null,
        ];
    }
}
