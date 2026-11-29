<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

#[Fillable([
    'api_url',
    'encrypted_token',
    'token_masked',
    'token_expires_at',
    'token_subject',
    'updated_by',
])]
class PanelHargaSetting extends Model
{
    public const DEFAULT_API_URL = 'https://api-panelhargav2.badanpangan.go.id/api/cms/report/eceran/store';

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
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
