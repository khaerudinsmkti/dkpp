<?php

namespace App\Http\Controllers;

use App\Models\BapanasHoliday;
use App\Models\PanelHargaEntry;
use App\Models\PanelHargaLog;
use App\Models\PanelHargaSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HargaPanganController extends Controller
{
    public function index(Request $request): Response
    {
        $requestedDate = (string) $request->query('date', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)) {
            $requestedDate = now('Asia/Jakarta')->toDateString();
        }

        $entries = PanelHargaEntry::whereDate('entry_date', $requestedDate)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (PanelHargaEntry $e) => $this->formatEntry($e))
            ->values();

        $availableDates = PanelHargaEntry::query()
            ->selectRaw('entry_date, COUNT(*) as total_rows, SUM(CASE WHEN status_kirim = ? THEN 1 ELSE 0 END) as sent_rows', ['Terkirim'])
            ->groupBy('entry_date')
            ->orderByDesc('entry_date')
            ->limit(60)
            ->get()
            ->map(fn ($row) => [
                'date' => is_string($row->entry_date) ? substr($row->entry_date, 0, 10) : $row->entry_date->format('Y-m-d'),
                'total_rows' => (int) $row->total_rows,
                'sent_rows' => (int) $row->sent_rows,
            ])
            ->values();

        $previousDate = BapanasHoliday::findLastWorkingDaySourceDate($requestedDate, false);
        $holidayStatus = BapanasHoliday::checkDate($requestedDate);

        $previousAverages = [];
        if ($previousDate) {
            $prevEntries = PanelHargaEntry::whereDate('entry_date', $previousDate)->get(['prices']);
            foreach (PanelHargaController::MASTER_KOMODITAS as $kom) {
                $sum = 0;
                $count = 0;
                foreach ($prevEntries as $pe) {
                    $pMap = is_array($pe->prices) ? $pe->prices : [];
                    $val = (int) preg_replace('/[^0-9]/', '', (string) ($pMap[$kom['id']] ?? ''));
                    if ($val > 0) {
                        $sum += $val;
                        $count++;
                    }
                }
                $previousAverages[$kom['id']] = $count > 0 ? (int) round($sum / $count) : null;
            }
        }

        $setting = PanelHargaSetting::first();
        $tokenStatus = [
            'has_token' => (bool) ($setting && $setting->encrypted_token),
            'token_masked' => $setting?->token_masked,
            'token_expires_at' => $setting?->token_expires_at?->format('d M Y H:i'),
            'token_is_expired' => $setting?->token_expires_at ? $setting->token_expires_at->isPast() : false,
        ];

        $autoCopySetting = [
            'enabled' => (bool) ($setting?->auto_copy_if_empty ?? true),
            'time' => $setting?->auto_copy_time ?: '05:30',
            'target' => ($setting?->auto_copy_target === 'today') ? 'today' : 'tomorrow',
            'last_date' => $setting?->last_auto_copy_date?->format('Y-m-d'),
            'last_at' => $setting?->last_auto_copy_at
                ? $setting->last_auto_copy_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                : null,
            'last_summary' => $setting?->last_auto_copy_summary,
        ];

        return Inertia::render('harga-pangan/index', [
            'selectedDate' => $requestedDate,
            'previousDate' => $previousDate,
            'previousAverages' => $previousAverages,
            'availableDates' => $availableDates,
            'entries' => $entries,
            'masterKomoditas' => PanelHargaController::MASTER_KOMODITAS,
            'tokenStatus' => $tokenStatus,
            'autoCopySetting' => $autoCopySetting,
            'holidayStatus' => $holidayStatus,
        ]);
    }

    public function saveAll(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'rows' => ['required', 'array'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.status_kirim' => ['nullable', 'string', 'max:30'],
            'rows.*.nama_usaha' => ['required', 'string', 'max:255'],
            'rows.*.location_name' => ['nullable', 'string', 'max:255'],
            'rows.*.location' => ['nullable', 'string', 'max:500'],
            'rows.*.responden_name' => ['nullable', 'string', 'max:255'],
            'rows.*.responden_phone' => ['nullable', 'string', 'max:100'],
            'rows.*.alasan_laporan' => ['nullable', 'string', 'max:500'],
            'rows.*.prices' => ['nullable', 'array'],
            'deleted_ids' => ['nullable', 'array'],
            'deleted_ids.*' => ['integer'],
        ]);

        $entryDate = $validated['entry_date'];
        $userId = $request->user()?->id;

        DB::transaction(function () use ($validated, $entryDate, $userId) {
            if (! empty($validated['deleted_ids'])) {
                PanelHargaEntry::whereDate('entry_date', $entryDate)
                    ->whereIn('id', $validated['deleted_ids'])
                    ->delete();
            }

            foreach ($validated['rows'] as $idx => $row) {
                $cleanPrices = [];
                $rawPrices = is_array($row['prices'] ?? null) ? $row['prices'] : [];
                foreach (PanelHargaController::MASTER_KOMODITAS as $kom) {
                    $raw = (string) ($rawPrices[$kom['id']] ?? '');
                    $digits = preg_replace('/[^0-9]/', '', $raw) ?? '';
                    if ($digits !== '' && (int) $digits > 0) {
                        $cleanPrices[$kom['id']] = (string) ((int) $digits);
                    }
                }

                $attributes = [
                    'entry_date' => $entryDate,
                    'sort_order' => $idx + 1,
                    'nama_usaha' => trim($row['nama_usaha']),
                    'location_name' => trim((string) ($row['location_name'] ?? '')) ?: 'Pasar Indramayu',
                    'location' => trim((string) ($row['location'] ?? '')),
                    'responden_name' => trim((string) ($row['responden_name'] ?? '')),
                    'responden_phone' => trim((string) ($row['responden_phone'] ?? '')),
                    'alasan_laporan' => trim((string) ($row['alasan_laporan'] ?? '')),
                    'prices' => $cleanPrices,
                    'updated_by' => $userId,
                ];

                if (! empty($row['id'])) {
                    $existing = PanelHargaEntry::where('id', $row['id'])
                        ->whereDate('entry_date', $entryDate)
                        ->first();
                    if ($existing) {
                        $existing->update($attributes);

                        continue;
                    }
                }

                $attributes['status_kirim'] = in_array($row['status_kirim'] ?? '', ['Belum', 'Terkirim', 'Gagal'], true)
                    ? $row['status_kirim']
                    : 'Belum';
                PanelHargaEntry::create($attributes);
            }
        });

        $freshEntries = PanelHargaEntry::whereDate('entry_date', $entryDate)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (PanelHargaEntry $e) => $this->formatEntry($e))
            ->values();

        return response()->json([
            'ok' => true,
            'message' => 'Perubahan tabel Harga Pangan berhasil disimpan.',
            'entries' => $freshEntries,
        ]);
    }

    public function copyFromDate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'target_date' => ['required', 'date_format:Y-m-d'],
            'source_date' => ['nullable', 'date_format:Y-m-d'],
            'replace_existing' => ['nullable', 'boolean'],
        ]);

        $targetDate = $validated['target_date'];
        $sourceDate = $validated['source_date'] ?? null;

        if (! $sourceDate) {
            $sourceDate = BapanasHoliday::findLastWorkingDaySourceDate($targetDate, false);
        }

        if (! $sourceDate) {
            return back()->withErrors([
                'error' => 'Tidak ditemukan data dari hari sebelumnya untuk disalin.',
            ]);
        }

        if ($sourceDate === $targetDate) {
            return back()->withErrors([
                'error' => 'Tanggal sumber dan tanggal tujuan tidak boleh sama.',
            ]);
        }

        $sourceRows = PanelHargaEntry::whereDate('entry_date', $sourceDate)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($sourceRows->isEmpty()) {
            return back()->withErrors([
                'error' => "Tidak ada data pada tanggal {$sourceDate} untuk disalin.",
            ]);
        }

        $replace = (bool) ($validated['replace_existing'] ?? false);
        $userId = $request->user()?->id;
        $targetHoliday = BapanasHoliday::checkDate($targetDate);
        $isTargetHoliday = $targetHoliday['is_holiday'];

        DB::transaction(function () use ($sourceRows, $targetDate, $replace, $userId, $isTargetHoliday) {
            if ($replace) {
                PanelHargaEntry::whereDate('entry_date', $targetDate)->delete();
            }

            $maxOrder = (int) PanelHargaEntry::whereDate('entry_date', $targetDate)->max('sort_order');

            foreach ($sourceRows as $idx => $src) {
                PanelHargaEntry::create([
                    'entry_date' => $targetDate,
                    'sort_order' => $maxOrder + $idx + 1,
                    'status_kirim' => $isTargetHoliday ? 'Libur' : 'Belum',
                    'nama_usaha' => $src->nama_usaha,
                    'location_name' => $src->location_name,
                    'location' => $src->location,
                    'responden_name' => $src->responden_name,
                    'responden_phone' => $src->responden_phone,
                    'alasan_laporan' => $src->alasan_laporan,
                    'prices' => $src->prices ?? [],
                    'updated_by' => $userId,
                ]);
            }
        });

        $msg = $isTargetHoliday
            ? "Tanggal {$targetDate} adalah {$targetHoliday['reason']}. Berhasil menyalin {$sourceRows->count()} data pedagang dari {$sourceDate} (status Libur, tidak dikirim ke Bapanas)."
            : "Berhasil menyalin {$sourceRows->count()} data pedagang dari tanggal {$sourceDate} ke {$targetDate}.";

        return redirect()
            ->route('harga-pangan.index', ['date' => $targetDate])
            ->with('success', $msg);
    }

    public function setHolidayZero(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entry_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $targetDate = $validated['entry_date'];
        $holidayCheck = BapanasHoliday::checkDate($targetDate);

        if (! $holidayCheck['is_holiday']) {
            return back()->withErrors([
                'error' => "Tanggal {$targetDate} adalah hari kerja, bukan Sabtu/Minggu/Tanggal Merah.",
            ]);
        }

        $zeroPrices = BapanasHoliday::zeroPricesMap();
        $userId = $request->user()?->id;
        $existing = PanelHargaEntry::whereDate('entry_date', $targetDate)->get();

        if ($existing->isNotEmpty()) {
            foreach ($existing as $row) {
                $row->update([
                    'prices' => $zeroPrices,
                    'status_kirim' => 'Libur',
                    'updated_by' => $userId,
                ]);
            }
            $count = $existing->count();
        } else {
            $sourceDate = BapanasHoliday::findLastWorkingDaySourceDate($targetDate, false);
            if (! $sourceDate) {
                return back()->withErrors([
                    'error' => 'Belum ada daftar pedagang dari hari kerja sebelumnya untuk di-set 0.',
                ]);
            }
            $sourceRows = PanelHargaEntry::whereDate('entry_date', $sourceDate)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
            foreach ($sourceRows as $idx => $src) {
                PanelHargaEntry::create([
                    'entry_date' => $targetDate,
                    'sort_order' => $idx + 1,
                    'status_kirim' => 'Libur',
                    'nama_usaha' => $src->nama_usaha,
                    'location_name' => $src->location_name,
                    'location' => $src->location,
                    'responden_name' => $src->responden_name,
                    'responden_phone' => $src->responden_phone,
                    'alasan_laporan' => $src->alasan_laporan,
                    'prices' => $zeroPrices,
                    'updated_by' => $userId,
                ]);
            }
            $count = $sourceRows->count();
        }

        return redirect()
            ->route('harga-pangan.index', ['date' => $targetDate])
            ->with('success', "Berhasil mengatur harga seluruh komoditas menjadi 0 pada {$count} pedagang untuk {$holidayCheck['reason']} ({$targetDate}).");
    }

    public function sendEntry(Request $request, PanelHargaEntry $entry): JsonResponse
    {
        $entryDateStr = $entry->entry_date?->format('Y-m-d') ?? now('Asia/Jakarta')->toDateString();
        $holidayCheck = BapanasHoliday::checkDate($entryDateStr);
        if ($holidayCheck['is_holiday']) {
            return response()->json([
                'ok' => false,
                'message' => "Pengiriman ke API Bapanas diblokir karena tanggal {$entryDateStr} adalah {$holidayCheck['reason']}. Mulai tahun 2027 pengiriman hanya dilakukan pada hari kerja (Senin–Jumat).",
            ], 422);
        }

        $batchCode = trim((string) $request->input('batch_code', ''))
            ?: 'HP-'.now()->format('Ymd-His');

        $setting = PanelHargaSetting::first();
        $token = $setting?->getDecryptedToken();

        if (! $token) {
            return response()->json([
                'ok' => false,
                'message' => 'Token Bearer Panel Harga belum diatur. Silakan atur token terlebih dahulu di menu Panel Harga (Bapanas).',
            ], 422);
        }

        $apiUrl = $setting->api_url ?: PanelHargaSetting::DEFAULT_API_URL;
        $pricesMap = is_array($entry->prices) ? $entry->prices : [];

        $values = [];
        $filledCount = 0;
        foreach (PanelHargaController::MASTER_KOMODITAS as $kom) {
            $raw = (string) ($pricesMap[$kom['id']] ?? '0');
            $clean = preg_replace('/[^0-9]/', '', $raw) ?? '';
            $val = $clean === '' ? '0' : (string) ((int) $clean);
            $values[] = $val;
            if ((int) $val > 0) {
                $filledCount++;
            }
        }

        $payload = [
            'id' => array_column(PanelHargaController::MASTER_KOMODITAS, 'id'),
            'nama' => array_column(PanelHargaController::MASTER_KOMODITAS, 'nama'),
            'satuan' => array_column(PanelHargaController::MASTER_KOMODITAS, 'satuan'),
            'value' => $values,
            'location_name' => trim((string) ($entry->location_name ?? '')) ?: 'Pasar Indramayu',
            'responden_name' => trim((string) ($entry->responden_name ?? '')),
            'responden_phone' => trim((string) ($entry->responden_phone ?? '')),
            'location' => trim((string) ($entry->location ?? '')),
            'foto' => '',
            'nama_usaha' => trim($entry->nama_usaha),
            'alasan_laporan' => trim((string) ($entry->alasan_laporan ?? '')),
            'penyebab' => '',
        ];

        $ok = false;
        $httpStatus = null;
        $message = '';
        $responseBody = null;

        try {
            $response = Http::withToken($token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Origin' => 'https://petugaspanelharga.badanpangan.go.id',
                    'Referer' => 'https://petugaspanelharga.badanpangan.go.id/',
                ])
                ->timeout(30)
                ->post($apiUrl, $payload);

            $httpStatus = $response->status();
            $json = $response->json();
            $responseBody = is_array($json) ? $json : ['raw' => mb_substr($response->body(), 0, 1000)];

            if ($response->successful()) {
                $ok = true;
                $message = is_array($json) && isset($json['message'])
                    ? (string) $json['message']
                    : 'Berhasil dikirim ke API Panel Harga.';
            } else {
                $message = is_array($json) && isset($json['message'])
                    ? (string) $json['message']
                    : "HTTP {$httpStatus}: ".mb_substr($response->body(), 0, 200);
            }
        } catch (\Throwable $e) {
            $message = 'Koneksi gagal: '.$e->getMessage();
            $responseBody = ['exception' => $e->getMessage()];
        }

        $now = now();

        $entry->update([
            'status_kirim' => $ok ? 'Terkirim' : 'Gagal',
            'last_http_status' => $httpStatus,
            'last_response_message' => $message,
            'last_sent_at' => $now,
            'updated_by' => $request->user()?->id,
        ]);

        PanelHargaLog::create([
            'batch_code' => $batchCode,
            'user_id' => $request->user()?->id,
            'nama_usaha' => $payload['nama_usaha'],
            'location_name' => $payload['location_name'],
            'location' => $payload['location'],
            'responden_name' => $payload['responden_name'],
            'responden_phone' => $payload['responden_phone'],
            'alasan_laporan' => $payload['alasan_laporan'],
            'filled_commodities_count' => $filledCount,
            'status' => $ok ? 'success' : 'failed',
            'http_status' => $httpStatus,
            'response_message' => $message,
            'payload' => $payload,
            'response_body' => $responseBody,
            'sent_at' => $now,
        ]);

        return response()->json([
            'ok' => $ok,
            'http_status' => $httpStatus,
            'message' => $message,
            'entry' => $this->formatEntry($entry->fresh()),
        ]);
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $requestedDate = (string) $request->query('date', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)) {
            $requestedDate = now('Asia/Jakarta')->toDateString();
        }

        $entries = PanelHargaEntry::whereDate('entry_date', $requestedDate)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Input Harian');

        $baseHeaders = [
            'STATUS_KIRIM',
            'Nama Usaha',
            'Nama Lokasi',
            'Alamat Lokasi',
            'Nama Kontak',
            'Telepon',
            'Alasan Laporan',
        ];
        $headers = array_merge($baseHeaders, array_column(PanelHargaController::MASTER_KOMODITAS, 'nama'));

        foreach ($headers as $idx => $label) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$colLetter}1", $label);
            $sheet->getColumnDimension($colLetter)->setWidth($idx < 7 ? 20 : 18);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '006565']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->freezePane('C2');

        foreach ($entries as $rIdx => $entry) {
            $rowNum = $rIdx + 2;
            $sheet->setCellValue("A{$rowNum}", $entry->status_kirim === 'Terkirim' ? 'Terkirim' : '');
            $sheet->setCellValue("B{$rowNum}", $entry->nama_usaha);
            $sheet->setCellValue("C{$rowNum}", $entry->location_name);
            $sheet->setCellValue("D{$rowNum}", $entry->location);
            $sheet->setCellValue("E{$rowNum}", $entry->responden_name);
            $sheet->setCellValue("F{$rowNum}", $entry->responden_phone);
            $sheet->setCellValue("G{$rowNum}", $entry->alasan_laporan);

            $prices = is_array($entry->prices) ? $entry->prices : [];
            foreach (PanelHargaController::MASTER_KOMODITAS as $kIdx => $kom) {
                $colLetter = Coordinate::stringFromColumnIndex(8 + $kIdx);
                $val = $prices[$kom['id']] ?? '';
                if ($val !== '' && (int) $val > 0) {
                    $sheet->setCellValue("{$colLetter}{$rowNum}", (int) $val);
                }
            }
        }

        $filename = "Harga_Pangan_Panel_Bapanas_{$requestedDate}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Format PanelHargaEntry for frontend.
     *
     * @return array<string, mixed>
     */
    private function formatEntry(PanelHargaEntry $entry): array
    {
        $prices = is_array($entry->prices) ? $entry->prices : [];
        $normalizedPrices = [];
        foreach (PanelHargaController::MASTER_KOMODITAS as $kom) {
            $val = (string) ($prices[$kom['id']] ?? '');
            $normalizedPrices[$kom['id']] = $val === '0' ? '' : $val;
        }

        return [
            'id' => $entry->id,
            'entry_date' => $entry->entry_date?->format('Y-m-d'),
            'sort_order' => $entry->sort_order,
            'status_kirim' => $entry->status_kirim ?: 'Belum',
            'nama_usaha' => $entry->nama_usaha,
            'location_name' => $entry->location_name ?? 'Pasar Indramayu',
            'location' => $entry->location ?? '',
            'responden_name' => $entry->responden_name ?? '',
            'responden_phone' => $entry->responden_phone ?? '',
            'alasan_laporan' => $entry->alasan_laporan ?? '',
            'prices' => $normalizedPrices,
            'last_http_status' => $entry->last_http_status,
            'last_response_message' => $entry->last_response_message,
            'last_sent_at' => $entry->last_sent_at
                ? $entry->last_sent_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'
                : null,
        ];
    }

    public function updateAutoCopySchedule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'time' => ['required', 'date_format:H:i'],
            'target' => ['required', 'in:today,tomorrow'],
        ]);

        $setting = PanelHargaSetting::first();
        if (! $setting) {
            $setting = PanelHargaSetting::create([
                'api_url' => PanelHargaSetting::DEFAULT_API_URL,
                'auto_send_enabled' => false,
                'auto_send_start_time' => '06:00',
                'auto_send_end_time' => '07:00',
                'auto_copy_if_empty' => (bool) $validated['enabled'],
                'auto_copy_time' => $validated['time'],
                'auto_copy_target' => $validated['target'],
                'updated_by' => auth()->id(),
            ]);
        } else {
            $setting->update([
                'auto_copy_if_empty' => (bool) $validated['enabled'],
                'auto_copy_time' => $validated['time'],
                'auto_copy_target' => $validated['target'],
                'updated_by' => auth()->id(),
            ]);
        }

        $targetLabel = $validated['target'] === 'tomorrow' ? 'untuk besok' : 'untuk hari ini';
        $statusLabel = $validated['enabled']
            ? "diaktifkan setiap hari pukul {$validated['time']} WIB ({$targetLabel})"
            : 'dinonaktifkan';

        return back()->with('success', "Jadwal auto salin berhasil {$statusLabel}.");
    }
}
