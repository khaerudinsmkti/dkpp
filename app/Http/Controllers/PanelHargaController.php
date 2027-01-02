<?php

namespace App\Http\Controllers;

use App\Models\BapanasHoliday;
use App\Models\ConsumerPrice;
use App\Models\Market;
use App\Models\PanelHargaLog;
use App\Models\PanelHargaSetting;
use App\Services\PanelHargaSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PanelHargaController extends Controller
{
    /**
     * Master 27 komoditas eceran Panel Harga Badan Pangan Nasional.
     *
     * @var array<int, array{id: string, nama: string, satuan: string}>
     */
    public const MASTER_KOMODITAS = [
        ['id' => '34', 'nama' => 'Daging Sapi Murni', 'satuan' => 'Rp./Kg'],
        ['id' => '27', 'nama' => 'Beras Premium', 'satuan' => 'Rp./Kg'],
        ['id' => '28', 'nama' => 'Beras Medium', 'satuan' => 'Rp./Kg'],
        ['id' => '109', 'nama' => 'Beras SPHP', 'satuan' => 'Rp/kg'],
        ['id' => '165', 'nama' => 'Beras Medium Non SPHP', 'satuan' => 'Rp/kg'],
        ['id' => '166', 'nama' => 'Beras Khusus (Lokal)', 'satuan' => 'Rp/kg'],
        ['id' => '102', 'nama' => 'Jagung Tk Peternak', 'satuan' => 'Rp/kg'],
        ['id' => '29', 'nama' => 'Kedelai Biji Kering (Impor)', 'satuan' => 'Rp./Kg'],
        ['id' => '30', 'nama' => 'Bawang Merah', 'satuan' => 'Rp./Kg'],
        ['id' => '31', 'nama' => 'Bawang Putih Bonggol', 'satuan' => 'Rp./Kg'],
        ['id' => '32', 'nama' => 'Cabai Merah Keriting', 'satuan' => 'Rp./Kg'],
        ['id' => '126', 'nama' => 'Cabai Merah Besar', 'satuan' => 'Rp/kg'],
        ['id' => '33', 'nama' => 'Cabai Rawit Merah', 'satuan' => 'Rp./Kg'],
        ['id' => '35', 'nama' => 'Daging Ayam Ras', 'satuan' => 'Rp./Kg'],
        ['id' => '36', 'nama' => 'Telur Ayam Ras', 'satuan' => 'Rp./Kg'],
        ['id' => '37', 'nama' => 'Gula Konsumsi', 'satuan' => 'Rp./Kg'],
        ['id' => '38', 'nama' => 'Minyak Goreng Kemasan', 'satuan' => 'Rp./Liter'],
        ['id' => '101', 'nama' => 'Minyak Goreng Curah', 'satuan' => 'Rp./Liter'],
        ['id' => '40', 'nama' => 'Tepung Terigu (Curah)', 'satuan' => 'Rp./Kg'],
        ['id' => '127', 'nama' => 'Minyakita', 'satuan' => 'Rp/Liter'],
        ['id' => '108', 'nama' => 'Tepung Terigu Kemasan', 'satuan' => 'Rp/kg'],
        ['id' => '104', 'nama' => 'Ikan Kembung', 'satuan' => 'Rp./Kg'],
        ['id' => '105', 'nama' => 'Ikan Tongkol', 'satuan' => 'Rp./Kg'],
        ['id' => '106', 'nama' => 'Ikan Bandeng', 'satuan' => 'Rp./Kg'],
        ['id' => '107', 'nama' => 'Garam Konsumsi', 'satuan' => 'Rp/kg'],
        ['id' => '149', 'nama' => 'Daging Kerbau Beku (Impor Luar Negeri)', 'satuan' => 'Rp./Kg'],
        ['id' => '152', 'nama' => 'Daging Kerbau Segar (Lokal)', 'satuan' => 'Rp./Kg'],
    ];

    public function index(Request $request): Response
    {
        $consumerPerPage = (int) $request->query('consumer_per_page', 10);
        if (! in_array($consumerPerPage, [10, 25, 50, 100], true)) {
            $consumerPerPage = 10;
        }

        $setting = PanelHargaSetting::with('updater')->first();

        $settingData = [
            'api_url' => $setting?->api_url ?: PanelHargaSetting::DEFAULT_API_URL,
            'has_token' => (bool) ($setting && $setting->encrypted_token),
            'token_masked' => $setting?->token_masked,
            'token_expires_at' => $setting?->token_expires_at
                ? $setting->token_expires_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                : null,
            'token_is_expired' => $setting?->token_expires_at ? $setting->token_expires_at->isPast() : false,
            'token_subject' => $setting?->token_subject,
            'auto_send_enabled' => (bool) ($setting?->auto_send_enabled ?? false),
            'auto_send_start_time' => $setting?->auto_send_start_time ?: '06:00',
            'auto_send_end_time' => $setting?->auto_send_end_time ?: '07:00',
            'auto_copy_if_empty' => (bool) ($setting?->auto_copy_if_empty ?? true),
            'next_auto_send_at' => $setting?->next_auto_send_at
                ? $setting->next_auto_send_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                : null,
            'last_auto_send_at' => $setting?->last_auto_send_at
                ? $setting->last_auto_send_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                : null,
            'last_auto_send_summary' => $setting?->last_auto_send_summary,
            'auto_sync_consumer_enabled' => (bool) ($setting?->auto_sync_consumer_enabled ?? false),
            'auto_sync_consumer_time' => $setting?->auto_sync_consumer_time ?: '08:30',
            'auto_sync_market_id' => $setting?->auto_sync_market_id,
            'auto_sync_province_id' => $setting?->auto_sync_province_id ?: '12',
            'last_auto_sync_at' => $setting?->last_auto_sync_at
                ? $setting->last_auto_sync_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                : null,
            'last_auto_sync_summary' => $setting?->last_auto_sync_summary,
            'updated_by_name' => $setting?->updater?->name,
            'updated_at' => $setting?->updated_at
                ? $setting->updated_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                : null,
        ];

        $markets = Market::orderByDesc('is_active')
            ->orderBy('order')
            ->get(['id', 'name', 'is_active'])
            ->map(fn (Market $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'is_active' => (bool) $m->is_active,
            ])
            ->values();

        $logs = PanelHargaLog::with('user')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit(250)
            ->get()
            ->map(fn (PanelHargaLog $log) => $this->formatLog($log))
            ->values();

        $availableLogMonths = PanelHargaLog::query()
            ->select(['sent_at', 'created_at'])
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (PanelHargaLog $row): ?string {
                $ref = $row->sent_at ?? $row->created_at;

                return $ref ? $ref->copy()->timezone('Asia/Jakarta')->format('Y-m') : null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $appTz = (string) config('app.timezone', 'UTC');
        $todayStart = now('Asia/Jakarta')->startOfDay()->timezone($appTz);
        $todayEnd = now('Asia/Jakarta')->endOfDay()->timezone($appTz);

        $syncedConsumerPrices = ConsumerPrice::query()
            ->with(['commodity:id,name,unit', 'market:id,name'])
            ->where('notes', 'Sinkronisasi otomatis dari Panel Harga Bapanas')
            ->orderByDesc('recorded_date')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($consumerPerPage, ['*'], 'consumer_page')
            ->withQueryString()
            ->through(fn (ConsumerPrice $cp): array => [
                'id' => $cp->id,
                'recorded_date' => $cp->recorded_date instanceof Carbon
                    ? $cp->recorded_date->format('Y-m-d')
                    : (string) $cp->recorded_date,
                'commodity_name' => $cp->commodity?->name ?? '-',
                'unit' => $cp->commodity?->unit ?? 'Kg',
                'market_name' => $cp->market?->name ?? '-',
                'price' => (float) $cp->price,
                'updated_at' => $cp->updated_at
                    ? $cp->updated_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                    : '-',
            ]);

        $holidays = BapanasHoliday::query()
            ->orderBy('holiday_date')
            ->get()
            ->map(fn (BapanasHoliday $h): array => [
                'id' => $h->id,
                'holiday_date' => $h->holiday_date?->format('Y-m-d') ?? '',
                'name' => $h->name,
                'is_active' => (bool) $h->is_active,
            ])
            ->values();

        return Inertia::render('panel-harga/index', [
            'setting' => $settingData,
            'markets' => $markets,
            'masterKomoditas' => self::MASTER_KOMODITAS,
            'logs' => $logs,
            'availableLogMonths' => $availableLogMonths,
            'syncedConsumerPrices' => $syncedConsumerPrices,
            'consumerPerPage' => $consumerPerPage,
            'holidays' => $holidays,
            'todayHolidayStatus' => BapanasHoliday::checkDate(now('Asia/Jakarta')),
            'statistics' => [
                'total_logs' => PanelHargaLog::count(),
                'today_count' => PanelHargaLog::whereBetween('sent_at', [$todayStart, $todayEnd])->count(),
                'success_count' => PanelHargaLog::where('status', 'success')->count(),
                'failed_count' => PanelHargaLog::where('status', 'failed')->count(),
            ],
        ]);
    }

    public function saveToken(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'api_url' => ['required', 'url', 'max:500'],
            'token' => ['nullable', 'string', 'max:5000'],
        ]);

        $setting = PanelHargaSetting::first() ?? new PanelHargaSetting;
        $setting->api_url = trim($validated['api_url']);

        $rawToken = trim((string) ($validated['token'] ?? ''));
        if ($rawToken !== '') {
            // Hapus prefix "Bearer " jika user menyalin lengkap
            $rawToken = preg_replace('/^bearer\s+/i', '', $rawToken) ?? $rawToken;
            $rawToken = trim($rawToken);

            $meta = PanelHargaSetting::parseJwtMeta($rawToken);

            $setting->encrypted_token = Crypt::encryptString($rawToken);
            $setting->token_masked = PanelHargaSetting::maskToken($rawToken);
            $setting->token_expires_at = $meta['exp'] ? Carbon::createFromTimestamp($meta['exp']) : null;
            $setting->token_subject = $meta['sub'];
        }

        $setting->updated_by = $request->user()?->id;
        $setting->save();

        return back()->with('success', 'Pengaturan token Panel Harga berhasil disimpan secara terenkripsi.');
    }

    public function clearToken(Request $request): RedirectResponse
    {
        $setting = PanelHargaSetting::first();
        if ($setting) {
            $setting->update([
                'encrypted_token' => null,
                'token_masked' => null,
                'token_expires_at' => null,
                'token_subject' => null,
                'updated_by' => $request->user()?->id,
            ]);
        }

        return back()->with('success', 'Token Panel Harga berhasil dihapus.');
    }

    public function saveAutoSend(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'auto_send_enabled' => ['required', 'boolean'],
            'auto_send_start_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'auto_send_end_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'auto_copy_if_empty' => ['required', 'boolean'],
        ]);

        if ($validated['auto_send_end_time'] <= $validated['auto_send_start_time']) {
            return back()->withErrors([
                'auto_send_end_time' => 'Jam selesai harus lebih besar dari jam mulai.',
            ]);
        }

        $setting = PanelHargaSetting::first() ?? new PanelHargaSetting([
            'api_url' => PanelHargaSetting::DEFAULT_API_URL,
        ]);

        $setting->auto_send_enabled = (bool) $validated['auto_send_enabled'];
        $setting->auto_send_start_time = $validated['auto_send_start_time'];
        $setting->auto_send_end_time = $validated['auto_send_end_time'];
        $setting->auto_copy_if_empty = (bool) $validated['auto_copy_if_empty'];
        $setting->next_auto_send_at = $setting->auto_send_enabled
            ? $setting->generateNextRandomSchedule(now('Asia/Jakarta'), false)
            : null;
        $setting->updated_by = $request->user()?->id;
        $setting->save();

        $msg = $setting->auto_send_enabled && $setting->next_auto_send_at
            ? 'Kirim otomatis aktif! Jadwal acak berikutnya: '.$setting->next_auto_send_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB.'
            : 'Kirim otomatis harian berhasil dinonaktifkan.';

        return back()->with('success', $msg);
    }

    public function rerollAutoSend(Request $request): RedirectResponse
    {
        $setting = PanelHargaSetting::first();
        if (! $setting || ! $setting->auto_send_enabled) {
            return back()->withErrors([
                'error' => 'Aktifkan kirim otomatis terlebih dahulu sebelum mengacak ulang jadwal.',
            ]);
        }

        $next = $setting->generateNextRandomSchedule(now('Asia/Jakarta'), false);
        $setting->update([
            'next_auto_send_at' => $next,
            'updated_by' => $request->user()?->id,
        ]);

        return back()->with('success', 'Menit jadwal berhasil diacak ulang ke '.$next->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'holiday_date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        BapanasHoliday::updateOrCreate(
            ['holiday_date' => $validated['holiday_date']],
            [
                'name' => trim($validated['name']),
                'is_active' => true,
            ],
        );

        return back()->with('success', "Tanggal merah {$validated['holiday_date']} ({$validated['name']}) berhasil disimpan.");
    }

    public function toggleHoliday(BapanasHoliday $holiday): RedirectResponse
    {
        $holiday->update(['is_active' => ! $holiday->is_active]);

        return back()->with('success', 'Status tanggal merah berhasil diperbarui.');
    }

    public function destroyHoliday(BapanasHoliday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('success', 'Tanggal merah berhasil dihapus.');
    }

    /**
     * Sync Indonesian National Holidays & Cuti Bersama (SKB 3 Menteri) for a given year
     * using resilient multi-source public JSON feeds.
     */
    public function syncHolidays(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2025', 'max:2035'],
        ]);

        $year = (int) $validated['year'];
        $collected = [];
        $sourceLabel = '';

        // Source 1: APIHariLibur_V2 (GitHub CDN — kalender SKB 3 Menteri & Cuti Bersama)
        try {
            $res = Http::timeout(12)
                ->acceptJson()
                ->get('https://raw.githubusercontent.com/guangrei/APIHariLibur_V2/main/calendar.min.json');

            if ($res->successful() && is_array($res->json())) {
                $prefix = $year.'-';
                foreach ($res->json() as $dateKey => $meta) {
                    if (! is_string($dateKey) || ! str_starts_with($dateKey, $prefix) || ! is_array($meta)) {
                        continue;
                    }
                    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateKey)) {
                        continue;
                    }
                    $isHoliday = (bool) ($meta['holiday'] ?? false);
                    $summaries = is_array($meta['summary'] ?? null) ? $meta['summary'] : [];
                    $descriptions = is_array($meta['description'] ?? null) ? $meta['description'] : [];

                    if (! $isHoliday && empty($summaries)) {
                        continue;
                    }

                    $name = trim(implode(' / ', array_filter(array_map('strval', $summaries))));
                    if ($name === '') {
                        $name = trim(implode(' / ', array_filter(array_map('strval', $descriptions))));
                    }
                    if ($name !== '') {
                        $collected[$dateKey] = $name;
                    }
                }
                if (! empty($collected)) {
                    $sourceLabel = 'Kalender SKB 3 Menteri (APIHariLibur_V2)';
                }
            }
        } catch (\Throwable) {
            // Fall through to next source
        }

        // Source 2: api-harilibur.vercel.app
        if (empty($collected)) {
            try {
                $res = Http::timeout(12)
                    ->acceptJson()
                    ->get("https://api-harilibur.vercel.app/api?year={$year}");

                if ($res->successful() && is_array($res->json())) {
                    foreach ($res->json() as $item) {
                        if (! is_array($item)) {
                            continue;
                        }
                        if (isset($item['is_national_holiday']) && ! $item['is_national_holiday']) {
                            continue;
                        }
                        $rawDate = trim((string) ($item['holiday_date'] ?? ''));
                        $name = trim((string) ($item['holiday_name'] ?? ''));
                        if ($rawDate !== '' && $name !== '') {
                            try {
                                $normDate = Carbon::parse($rawDate)->format('Y-m-d');
                                if (str_starts_with($normDate, $year.'-')) {
                                    $collected[$normDate] = $name;
                                }
                            } catch (\Throwable) {
                                // Skip invalid date
                            }
                        }
                    }
                    if (! empty($collected)) {
                        $sourceLabel = 'API Hari Libur Nasional (api-harilibur)';
                    }
                }
            } catch (\Throwable) {
                // Fall through to next source
            }
        }

        // Source 3: Nager.Date Public Holidays Indonesia
        if (empty($collected)) {
            try {
                $res = Http::timeout(12)
                    ->acceptJson()
                    ->get("https://date.nager.at/api/v3/PublicHolidays/{$year}/ID");

                if ($res->successful() && is_array($res->json())) {
                    foreach ($res->json() as $item) {
                        if (! is_array($item)) {
                            continue;
                        }
                        $dateKey = trim((string) ($item['date'] ?? ''));
                        $name = trim((string) ($item['localName'] ?? $item['name'] ?? ''));
                        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateKey) && $name !== '') {
                            $collected[$dateKey] = $name;
                        }
                    }
                    if (! empty($collected)) {
                        $sourceLabel = 'Public Holidays ID (Nager.Date)';
                    }
                }
            } catch (\Throwable) {
                // All sources failed
            }
        }

        if (empty($collected)) {
            return back()->withErrors([
                'error' => "Data hari libur nasional tahun {$year} belum tersedia di sumber online atau koneksi internet server sedang terganggu. Anda tetap dapat menambah tanggal merah secara manual.",
            ]);
        }

        ksort($collected);
        foreach ($collected as $dateStr => $name) {
            BapanasHoliday::updateOrCreate(
                ['holiday_date' => $dateStr],
                [
                    'name' => mb_substr($name, 0, 255),
                    'is_active' => true,
                ],
            );
        }

        $total = count($collected);

        return back()->with('success', "Berhasil menyinkronkan {$total} hari libur nasional & cuti bersama tahun {$year} dari {$sourceLabel}.");
    }

    public function saveAutoSyncConsumer(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'auto_sync_consumer_enabled' => ['required', 'boolean'],
            'auto_sync_consumer_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'auto_sync_market_id' => ['nullable', 'integer', 'exists:markets,id'],
            'auto_sync_province_id' => ['required', 'string', 'max:10'],
        ]);

        $setting = PanelHargaSetting::first() ?? new PanelHargaSetting([
            'api_url' => PanelHargaSetting::DEFAULT_API_URL,
        ]);

        $setting->auto_sync_consumer_enabled = (bool) $validated['auto_sync_consumer_enabled'];
        $setting->auto_sync_consumer_time = $validated['auto_sync_consumer_time'];
        $setting->auto_sync_market_id = $validated['auto_sync_market_id'] ?? null;
        $setting->auto_sync_province_id = trim($validated['auto_sync_province_id']) ?: '12';
        $setting->updated_by = $request->user()?->id;
        $setting->save();

        return back()->with(
            'success',
            $setting->auto_sync_consumer_enabled
                ? "Tarik otomatis ke Harga Konsumen aktif setiap hari pukul {$setting->auto_sync_consumer_time} WIB."
                : 'Tarik otomatis ke Harga Konsumen dinonaktifkan.'
        );
    }

    public function syncConsumerNow(Request $request, PanelHargaSyncService $syncService): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'market_id' => ['nullable', 'integer', 'exists:markets,id'],
            'province_id' => ['nullable', 'string', 'max:10'],
        ]);

        $today = now('Asia/Jakarta')->toDateString();
        $startDate = $validated['start_date'] ?? $validated['date'] ?? $today;
        $endDate = $validated['end_date'] ?? $validated['date'] ?? $startDate;

        $setting = PanelHargaSetting::first();
        $marketId = isset($validated['market_id']) ? (int) $validated['market_id'] : $setting?->auto_sync_market_id;
        $provinceId = trim((string) ($validated['province_id'] ?? $setting?->auto_sync_province_id ?? '12')) ?: '12';

        $result = $syncService->syncDateRangeToConsumerPrices(
            $startDate,
            $endDate,
            $marketId,
            $provinceId,
            $request->user()?->id,
        );

        if ($setting) {
            $setting->update([
                'last_auto_sync_at' => now(),
                'last_auto_sync_summary' => mb_substr($result['message'], 0, 250),
                'updated_by' => $request->user()?->id,
            ]);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function downloadTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;

        // Sheet 1: Input Harian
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
        $headers = array_merge($baseHeaders, array_column(self::MASTER_KOMODITAS, 'nama'));

        foreach ($headers as $idx => $label) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $cell = "{$colLetter}1";
            $sheet->setCellValue($cell, $label);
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

        // Baris contoh
        $sheet->setCellValue('A2', '');
        $sheet->setCellValue('B2', 'Uut Beef');
        $sheet->setCellValue('C2', 'Pasar Indramayu');
        $sheet->setCellValue('D2', 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kab. Indramayu');
        $sheet->setCellValue('E2', 'Uut');
        $sheet->setCellValue('F2', '085224521065');
        $sheet->setCellValue('G2', '');
        $sheet->setCellValue('H2', 150000);

        // Sheet 2: Referensi Komoditas
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Referensi Komoditas');
        $refSheet->setCellValue('A1', 'ID API');
        $refSheet->setCellValue('B1', 'Nama Komoditas (Header Kolom)');
        $refSheet->setCellValue('C1', 'Satuan');

        $refSheet->getStyle('A1:C1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '006565']],
        ]);

        foreach (self::MASTER_KOMODITAS as $i => $kom) {
            $rowNum = $i + 2;
            $refSheet->setCellValue("A{$rowNum}", $kom['id']);
            $refSheet->setCellValue("B{$rowNum}", $kom['nama']);
            $refSheet->setCellValue("C{$rowNum}", $kom['satuan']);
        }

        $refSheet->getColumnDimension('A')->setWidth(12);
        $refSheet->getColumnDimension('B')->setWidth(42);
        $refSheet->getColumnDimension('C')->setWidth(16);

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'Template_Import_Panel_Harga_Bapanas.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function parseExcel(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);

        $file = $request->file('file');
        if (! $file) {
            return response()->json(['message' => 'File tidak ditemukan.'], 422);
        }

        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal membaca file Excel: '.$e->getMessage(),
            ], 422);
        }

        $sheet = $spreadsheet->getSheetByName('Input Harian') ?? $spreadsheet->getSheet(0);
        $rawRows = $sheet->toArray(null, true, false, false);

        if (count($rawRows) < 2) {
            return response()->json([
                'message' => 'File Excel kosong atau tidak memiliki baris data di bawah header.',
            ], 422);
        }

        // Cari baris header (mengandung "Nama Usaha")
        $headerRowIndex = 0;
        foreach ($rawRows as $idx => $r) {
            $normalizedCells = array_map(fn ($v) => strtolower(trim((string) $v)), $r);
            if (in_array('nama usaha', $normalizedCells, true)) {
                $headerRowIndex = $idx;
                break;
            }
        }

        $headerCells = $rawRows[$headerRowIndex];
        $headerMap = [];
        foreach ($headerCells as $colIdx => $label) {
            $key = strtolower(trim((string) $label));
            if ($key !== '') {
                $headerMap[$key] = $colIdx;
            }
        }

        if (! isset($headerMap['nama usaha'])) {
            return response()->json([
                'message' => 'Kolom "Nama Usaha" tidak ditemukan pada file Excel. Gunakan Template Excel resmi.',
            ], 422);
        }

        $getCell = function (array $row, string $headerName) use ($headerMap): string {
            $key = strtolower(trim($headerName));
            if (! isset($headerMap[$key])) {
                return '';
            }
            $val = $row[$headerMap[$key]] ?? '';

            return trim((string) $val);
        };

        $parsedRows = [];
        $skippedAlreadySent = 0;

        for ($i = $headerRowIndex + 1; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            $namaUsaha = $getCell($row, 'Nama Usaha');
            if ($namaUsaha === '') {
                continue;
            }

            $statusKirim = $getCell($row, 'STATUS_KIRIM');
            if (strtolower($statusKirim) === 'terkirim') {
                $skippedAlreadySent++;
                continue;
            }

            $prices = [];
            $filledCount = 0;
            foreach (self::MASTER_KOMODITAS as $kom) {
                $rawVal = $getCell($row, $kom['nama']);
                $clean = preg_replace('/[^0-9]/', '', $rawVal) ?? '';
                $numStr = $clean === '' ? '0' : (string) ((int) $clean);
                $prices[$kom['id']] = $numStr;
                if ((int) $numStr > 0) {
                    $filledCount++;
                }
            }

            $parsedRows[] = [
                'row_number' => $i + 1,
                'nama_usaha' => $namaUsaha,
                'location_name' => $getCell($row, 'Nama Lokasi') ?: 'Pasar Indramayu',
                'location' => $getCell($row, 'Alamat Lokasi'),
                'responden_name' => $getCell($row, 'Nama Kontak'),
                'responden_phone' => $getCell($row, 'Telepon'),
                'alasan_laporan' => $getCell($row, 'Alasan Laporan'),
                'prices' => $prices,
                'filled_count' => $filledCount,
            ];
        }

        if (count($parsedRows) === 0) {
            return response()->json([
                'message' => $skippedAlreadySent > 0
                    ? "Semua baris ({$skippedAlreadySent} baris) sudah berstatus \"Terkirim\"."
                    : 'Tidak ada baris pedagang yang valid untuk dikirim.',
            ], 422);
        }

        return response()->json([
            'filename' => $file->getClientOriginalName(),
            'sheet_name' => $sheet->getTitle(),
            'skipped_count' => $skippedAlreadySent,
            'rows' => $parsedRows,
        ]);
    }

    public function sendRow(Request $request): JsonResponse
    {
        $holidayCheck = BapanasHoliday::checkDate(now('Asia/Jakarta'));
        if ($holidayCheck['is_holiday']) {
            return response()->json([
                'ok' => false,
                'message' => "Pengiriman ke API Bapanas diblokir hari ini karena {$holidayCheck['reason']}. Mulai tahun 2027 pengiriman hanya dilakukan pada hari kerja (Senin–Jumat).",
            ], 422);
        }

        $validated = $request->validate([
            'batch_code' => ['required', 'string', 'max:50'],
            'nama_usaha' => ['required', 'string', 'max:255'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:500'],
            'responden_name' => ['nullable', 'string', 'max:255'],
            'responden_phone' => ['nullable', 'string', 'max:100'],
            'alasan_laporan' => ['nullable', 'string', 'max:500'],
            'prices' => ['required', 'array'],
        ]);

        $setting = PanelHargaSetting::first();
        $token = $setting?->getDecryptedToken();

        if (! $token) {
            return response()->json([
                'ok' => false,
                'message' => 'Token Bearer Panel Harga belum diatur. Silakan simpan token terlebih dahulu di Pengaturan Token.',
            ], 422);
        }

        $apiUrl = $setting->api_url ?: PanelHargaSetting::DEFAULT_API_URL;
        $pricesInput = $validated['prices'];

        $values = [];
        $filledCount = 0;
        foreach (self::MASTER_KOMODITAS as $kom) {
            $raw = (string) ($pricesInput[$kom['id']] ?? '0');
            $clean = preg_replace('/[^0-9]/', '', $raw) ?? '';
            $val = $clean === '' ? '0' : (string) ((int) $clean);
            $values[] = $val;
            if ((int) $val > 0) {
                $filledCount++;
            }
        }

        $payload = [
            'id' => array_column(self::MASTER_KOMODITAS, 'id'),
            'nama' => array_column(self::MASTER_KOMODITAS, 'nama'),
            'satuan' => array_column(self::MASTER_KOMODITAS, 'satuan'),
            'value' => $values,
            'location_name' => trim((string) ($validated['location_name'] ?? '')) ?: 'Pasar Indramayu',
            'responden_name' => trim((string) ($validated['responden_name'] ?? '')),
            'responden_phone' => trim((string) ($validated['responden_phone'] ?? '')),
            'location' => trim((string) ($validated['location'] ?? '')),
            'foto' => '',
            'nama_usaha' => trim($validated['nama_usaha']),
            'alasan_laporan' => trim((string) ($validated['alasan_laporan'] ?? '')),
            'penyebab' => '',
        ];

        $result = $this->dispatchToApi($apiUrl, $token, $payload);

        $log = PanelHargaLog::create([
            'batch_code' => $validated['batch_code'],
            'user_id' => $request->user()?->id,
            'nama_usaha' => $payload['nama_usaha'],
            'location_name' => $payload['location_name'],
            'location' => $payload['location'],
            'responden_name' => $payload['responden_name'],
            'responden_phone' => $payload['responden_phone'],
            'alasan_laporan' => $payload['alasan_laporan'],
            'filled_commodities_count' => $filledCount,
            'status' => $result['ok'] ? 'success' : 'failed',
            'http_status' => $result['http_status'],
            'response_message' => $result['message'],
            'payload' => $payload,
            'response_body' => $result['body'],
            'sent_at' => now(),
        ]);

        $log->load('user');

        return response()->json([
            'ok' => $result['ok'],
            'http_status' => $result['http_status'],
            'message' => $result['message'],
            'log' => $this->formatLog($log),
        ]);
    }

    public function retryLog(Request $request, PanelHargaLog $panelHargaLog): JsonResponse
    {
        $holidayCheck = BapanasHoliday::checkDate(now('Asia/Jakarta'));
        if ($holidayCheck['is_holiday']) {
            return response()->json([
                'ok' => false,
                'message' => "Pengiriman ulang ke API Bapanas diblokir hari ini karena {$holidayCheck['reason']}. Mulai tahun 2027 pengiriman hanya dilakukan pada hari kerja (Senin–Jumat).",
            ], 422);
        }

        $setting = PanelHargaSetting::first();
        $token = $setting?->getDecryptedToken();

        if (! $token) {
            return response()->json([
                'ok' => false,
                'message' => 'Token Bearer Panel Harga belum diatur.',
            ], 422);
        }

        $payload = $panelHargaLog->payload;
        if (! is_array($payload) || empty($payload)) {
            return response()->json([
                'ok' => false,
                'message' => 'Payload log tidak tersedia untuk dikirim ulang.',
            ], 422);
        }

        $apiUrl = $setting->api_url ?: PanelHargaSetting::DEFAULT_API_URL;
        $result = $this->dispatchToApi($apiUrl, $token, $payload);

        $panelHargaLog->update([
            'user_id' => $request->user()?->id ?? $panelHargaLog->user_id,
            'status' => $result['ok'] ? 'success' : 'failed',
            'http_status' => $result['http_status'],
            'response_message' => $result['message'],
            'response_body' => $result['body'],
            'sent_at' => now(),
        ]);

        $panelHargaLog->load('user');

        return response()->json([
            'ok' => $result['ok'],
            'http_status' => $result['http_status'],
            'message' => $result['message'],
            'log' => $this->formatLog($panelHargaLog),
        ]);
    }

    public function destroyLog(PanelHargaLog $panelHargaLog): RedirectResponse
    {
        $panelHargaLog->delete();

        return back()->with('success', 'Riwayat log pengiriman berhasil dihapus.');
    }

    public function destroyMonthlyLogs(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'status' => ['nullable', 'in:ALL,success,failed'],
        ], [
            'month.required' => 'Bulan wajib dipilih.',
            'month.regex' => 'Format bulan harus YYYY-MM.',
        ]);

        $appTz = (string) config('app.timezone', 'UTC');
        $jakartaMonth = Carbon::createFromFormat('Y-m', $validated['month'], 'Asia/Jakarta');
        $monthStart = $jakartaMonth->copy()->startOfMonth()->timezone($appTz);
        $monthEnd = $jakartaMonth->copy()->endOfMonth()->timezone($appTz);

        $status = $validated['status'] ?? 'ALL';

        $query = PanelHargaLog::query()->where(function ($q) use ($monthStart, $monthEnd): void {
            $q->whereBetween('sent_at', [$monthStart, $monthEnd])
                ->orWhere(function ($sub) use ($monthStart, $monthEnd): void {
                    $sub->whereNull('sent_at')
                        ->whereBetween('created_at', [$monthStart, $monthEnd]);
                });
        });

        if ($status !== 'ALL') {
            $query->where('status', $status);
        }

        $deletedCount = $query->delete();
        $bulanIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthLabel = ($bulanIndo[$jakartaMonth->month] ?? $jakartaMonth->format('F')).' '.$jakartaMonth->year;

        if ($deletedCount === 0) {
            return back()->with('error', "Tidak ada riwayat log pada bulan {$monthLabel} yang cocok untuk dihapus.");
        }

        return back()->with('success', "Berhasil menghapus {$deletedCount} riwayat log Panel Harga bulan {$monthLabel}.");
    }

    /**
     * Execute HTTP POST request to Panel Harga API.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, http_status: int|null, message: string, body: array<string, mixed>|null}
     */
    private function dispatchToApi(string $apiUrl, string $token, array $payload): array
    {
        try {
            $response = Http::withToken($token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Origin' => 'https://petugaspanelharga.badanpangan.go.id',
                    'Referer' => 'https://petugaspanelharga.badanpangan.go.id/',
                ])
                ->timeout(30)
                ->post($apiUrl, $payload);

            $status = $response->status();
            $json = $response->json();
            $body = is_array($json) ? $json : ['raw' => mb_substr($response->body(), 0, 1000)];

            if ($response->successful()) {
                $msg = is_array($json) && isset($json['message'])
                    ? (string) $json['message']
                    : 'Berhasil dikirim ke Panel Harga.';

                return [
                    'ok' => true,
                    'http_status' => $status,
                    'message' => $msg,
                    'body' => $body,
                ];
            }

            $errMsg = is_array($json) && isset($json['message'])
                ? (string) $json['message']
                : "HTTP {$status}: ".mb_substr($response->body(), 0, 200);

            return [
                'ok' => false,
                'http_status' => $status,
                'message' => $errMsg,
                'body' => $body,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'http_status' => null,
                'message' => 'Koneksi gagal: '.$e->getMessage(),
                'body' => ['exception' => $e->getMessage()],
            ];
        }
    }

    /**
     * Format PanelHargaLog model for Inertia/JSON response.
     *
     * @return array<string, mixed>
     */
    private function formatLog(PanelHargaLog $log): array
    {
        return [
            'id' => $log->id,
            'batch_code' => $log->batch_code,
            'user_name' => $log->user?->name ?? '-',
            'nama_usaha' => $log->nama_usaha,
            'location_name' => $log->location_name,
            'location' => $log->location,
            'responden_name' => $log->responden_name,
            'responden_phone' => $log->responden_phone,
            'alasan_laporan' => $log->alasan_laporan,
            'filled_commodities_count' => $log->filled_commodities_count,
            'status' => $log->status,
            'http_status' => $log->http_status,
            'response_message' => $log->response_message,
            'payload' => $log->payload,
            'response_body' => $log->response_body,
            'sent_at' => $log->sent_at
                ? $log->sent_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'
                : null,
        ];
    }
}
