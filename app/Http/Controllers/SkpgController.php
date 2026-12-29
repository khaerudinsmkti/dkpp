<?php

namespace App\Http\Controllers;

use App\Models\Skpg;
use App\Services\SimpleExcelService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SkpgController extends Controller
{
    /**
     * Display public SKPG monitoring page with interactive map, hero banner, and indicator status cards.
     */
    public function publicIndex(Request $request): Response
    {
        $requestedYear = $request->filled('year') ? (int) $request->query('year') : null;
        $requestedMonth = $request->filled('month') ? (int) $request->query('month') : null;

        $resolved = $this->resolveDefaultPeriod($requestedYear, $requestedMonth);
        $selectedYear = $resolved['year'];
        $selectedMonth = $resolved['month'];

        $selectedIndicator = (string) $request->query('indicator', 'ikb');
        if (! array_key_exists($selectedIndicator, Skpg::INDICATORS)) {
            $selectedIndicator = 'ikb';
        }

        // Fetch records for the selected year and month
        $records = Skpg::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->get()
            ->keyBy(fn (Skpg $item) => Skpg::normalizeName($item->kecamatan));

        // Format all 31 kecamatan in standardized order
        $kecamatanItems = [];
        $indicatorCounts = [
            'ikb' => ['AMAN' => 0, 'WASPADA' => 0, 'RENTAN' => 0],
            'ik' => ['AMAN' => 0, 'WASPADA' => 0, 'RENTAN' => 0],
            'ia' => ['AMAN' => 0, 'WASPADA' => 0, 'RENTAN' => 0],
            'ip' => ['AMAN' => 0, 'WASPADA' => 0, 'RENTAN' => 0],
            'potensi_kering' => ['AMAN' => 0, 'WASPADA' => 0, 'SIAGA' => 0, 'AWAS' => 0],
            'potensi_basah' => ['AMAN' => 0, 'WASPADA' => 0, 'SIAGA' => 0, 'AWAS' => 0],
            'kondisi_iklim' => ['AMAN' => 0, 'WASPADA' => 0, 'SIAGA' => 0, 'AWAS' => 0],
        ];

        foreach (Skpg::KECAMATAN_LIST as $kecName) {
            $normName = Skpg::normalizeName($kecName);
            $record = $records->get($normName);
            if (! $record) {
                continue;
            }

            $code = Skpg::KECAMATAN_CODES[$kecName] ?? '';

            $ik = $record->ik ?? Skpg::STATUS_AMAN;
            $ia = $record->ia ?? Skpg::STATUS_AMAN;
            $ip = $record->ip ?? Skpg::STATUS_AMAN;
            $ikb = $record->ikb ?? Skpg::STATUS_AMAN;
            $potensiKering = $record->potensi_kering ?? Skpg::STATUS_AMAN;
            $potensiBasah = $record->potensi_basah ?? Skpg::STATUS_AMAN;
            $kondisiIklim = $record->kondisi_iklim ?? Skpg::STATUS_AMAN;

            $item = [
                'id' => $record->id,
                'kecamatan' => $kecName,
                'kode_kecamatan' => $code,
                'year' => $selectedYear,
                'month' => $selectedMonth,
                'ik' => $ik,
                'ia' => $ia,
                'ip' => $ip,
                'ikb' => $ikb,
                'potensi_kering' => $potensiKering,
                'potensi_basah' => $potensiBasah,
                'kondisi_iklim' => $kondisiIklim,
                'keterangan' => $record->keterangan ?? '',
                'is_recorded' => true,
                'current_indicator_status' => match ($selectedIndicator) {
                    'ik' => $ik,
                    'ia' => $ia,
                    'ip' => $ip,
                    'potensi_kering' => $potensiKering,
                    'potensi_basah' => $potensiBasah,
                    'kondisi_iklim' => $kondisiIklim,
                    default => $ikb,
                },
            ];

            // Tally counts
            foreach (array_keys($indicatorCounts) as $indKey) {
                $statusVal = $item[$indKey] ?? Skpg::STATUS_AMAN;
                if (isset($indicatorCounts[$indKey][$statusVal])) {
                    $indicatorCounts[$indKey][$statusVal]++;
                }
            }

            $kecamatanItems[] = $item;
        }

        // Available years and months for navigation
        $availableYears = Skpg::distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->toArray();

        $currentYear = (int) now()->year;
        if (! in_array($currentYear, $availableYears, true)) {
            $availableYears[] = $currentYear;
            rsort($availableYears);
        }

        $availableMonths = Skpg::where('year', $selectedYear)
            ->distinct()
            ->orderBy('month')
            ->pluck('month')
            ->toArray();

        if (empty($availableMonths)) {
            $availableMonths = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
        } elseif (! in_array($selectedMonth, $availableMonths, true)) {
            $availableMonths[] = $selectedMonth;
            sort($availableMonths);
        }

        // Summary for current selected indicator
        $isClimate = in_array($selectedIndicator, Skpg::CLIMATE_INDICATORS, true);
        $currentCounts = $indicatorCounts[$selectedIndicator] ?? [];

        $overallStatus = 'AMAN';
        if ($isClimate) {
            if (($currentCounts['AWAS'] ?? 0) > 0) {
                $overallStatus = 'AWAS';
            } elseif (($currentCounts['SIAGA'] ?? 0) > 2) {
                $overallStatus = 'SIAGA';
            } elseif (($currentCounts['WASPADA'] ?? 0) > 5) {
                $overallStatus = 'WASPADA';
            }
        } else {
            if (($currentCounts['RENTAN'] ?? 0) > 3) {
                $overallStatus = 'RENTAN';
            } elseif (($currentCounts['WASPADA'] ?? 0) > 5) {
                $overallStatus = 'WASPADA';
            }
        }

        $summary = [
            'year' => $selectedYear,
            'month' => $selectedMonth,
            'month_name' => $this->getMonthName($selectedMonth),
            'selected_indicator' => $selectedIndicator,
            'indicator_label' => Skpg::INDICATORS[$selectedIndicator] ?? 'Komposit (IKB)',
            'total_kecamatan' => count($kecamatanItems),
            'is_climate' => $isClimate,
            'count_aman' => $currentCounts['AMAN'] ?? 0,
            'count_waspada' => $currentCounts['WASPADA'] ?? 0,
            'count_rentan' => $currentCounts['RENTAN'] ?? 0,
            'count_siaga' => $currentCounts['SIAGA'] ?? 0,
            'count_awas' => $currentCounts['AWAS'] ?? 0,
            'overall_status' => $overallStatus,
            'indicator_counts' => $indicatorCounts,
        ];

        // Prepare 12-month annual calendar data for the selected year
        $annualRecords = Skpg::where('year', $selectedYear)->get();
        $annualCalendar = [];

        if ($annualRecords->isNotEmpty()) {
            foreach (Skpg::KECAMATAN_LIST as $kecName) {
                $normName = Skpg::normalizeName($kecName);
                $annualCalendar[$normName] = [
                    'kecamatan' => $kecName,
                    'kode_kecamatan' => Skpg::KECAMATAN_CODES[$kecName] ?? '',
                    'months' => array_fill(1, 12, null),
                ];
            }

            foreach ($annualRecords as $rec) {
                $normRec = Skpg::normalizeName($rec->kecamatan);
                if (isset($annualCalendar[$normRec])) {
                    $annualCalendar[$normRec]['months'][(int) $rec->month] = [
                        'ik' => $rec->ik,
                        'ia' => $rec->ia,
                        'ip' => $rec->ip,
                        'ikb' => $rec->ikb,
                        'potensi_kering' => $rec->potensi_kering,
                        'potensi_basah' => $rec->potensi_basah,
                        'kondisi_iklim' => $rec->kondisi_iklim,
                        'keterangan' => $rec->keterangan,
                    ];
                }
            }
        }

        return Inertia::render('skpg', [
            'kecamatanItems' => $kecamatanItems,
            'calendarData' => array_values($annualCalendar),
            'summary' => $summary,
            'indicators' => Skpg::INDICATORS,
            'availableYears' => $availableYears,
            'availableMonths' => $availableMonths,
            'filters' => [
                'year' => $selectedYear,
                'month' => $selectedMonth,
                'indicator' => $selectedIndicator,
            ],
        ]);
    }

    /**
     * Display SKPG management and bulk input/edit in admin dashboard.
     */
    public function index(Request $request): Response
    {
        $search = (string) $request->query('search', '');
        $requestedYear = $request->filled('year') ? (int) $request->query('year') : null;
        $requestedMonth = $request->filled('month') ? (int) $request->query('month') : null;

        $resolved = $this->resolveDefaultPeriod($requestedYear, $requestedMonth);
        $selectedYear = $resolved['year'];
        $selectedMonth = $resolved['month'];

        $filterStatus = (string) $request->query('status', '');
        $filterIndicator = (string) $request->query('indicator', 'ikb');

        // Records for list view with creator
        $query = Skpg::with('creator:id,name')
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('kecamatan', 'like', "%{$search}%")
                    ->orWhere('kode_kecamatan', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%");
            });
        }

        if ($filterStatus !== '') {
            $column = array_key_exists($filterIndicator, Skpg::INDICATORS) ? $filterIndicator : 'ikb';
            $validStatuses = in_array($column, Skpg::CLIMATE_INDICATORS, true)
                ? Skpg::CLIMATE_STATUS_LIST
                : Skpg::STATUS_LIST;

            if (in_array($filterStatus, $validStatuses, true)) {
                $query->where($column, $filterStatus);
            }
        }

        $records = $query->orderBy('kecamatan')->get();

        // 31 subdistricts mapped for bulk editor
        $existingRecords = Skpg::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->get()
            ->keyBy(fn (Skpg $item) => Skpg::normalizeName($item->kecamatan));

        $bulkItems = [];
        foreach (Skpg::KECAMATAN_LIST as $kecName) {
            $norm = Skpg::normalizeName($kecName);
            $rec = $existingRecords->get($norm);

            $bulkItems[] = [
                'id' => $rec?->id,
                'kecamatan' => $kecName,
                'kode_kecamatan' => Skpg::KECAMATAN_CODES[$kecName] ?? '',
                'year' => $selectedYear,
                'month' => $selectedMonth,
                'ik' => $rec?->ik ?? Skpg::STATUS_AMAN,
                'ia' => $rec?->ia ?? Skpg::STATUS_AMAN,
                'ip' => $rec?->ip ?? Skpg::STATUS_AMAN,
                'ikb' => $rec?->ikb ?? Skpg::STATUS_AMAN,
                'potensi_kering' => $rec?->potensi_kering ?? Skpg::STATUS_AMAN,
                'potensi_basah' => $rec?->potensi_basah ?? Skpg::STATUS_AMAN,
                'kondisi_iklim' => $rec?->kondisi_iklim ?? Skpg::STATUS_AMAN,
                'keterangan' => $rec?->keterangan ?? '',
                'is_recorded' => $rec !== null,
            ];
        }

        // Summary statistics for selected month
        $allCurrentMonth = $existingRecords->values();
        $statistics = [
            'total_kecamatan' => count(Skpg::KECAMATAN_LIST),
            'recorded_count' => $allCurrentMonth->count(),
            'missing_count' => count(Skpg::KECAMATAN_LIST) - $allCurrentMonth->count(),
            'count_aman' => $allCurrentMonth->where('ikb', Skpg::STATUS_AMAN)->count(),
            'count_waspada' => $allCurrentMonth->where('ikb', Skpg::STATUS_WASPADA)->count(),
            'count_rentan' => $allCurrentMonth->where('ikb', Skpg::STATUS_RENTAN)->count(),
        ];

        $availableYears = Skpg::distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->toArray();

        if (! in_array((int) now()->year, $availableYears, true)) {
            $availableYears[] = (int) now()->year;
            rsort($availableYears);
        }

        return Inertia::render('skpg/index', [
            'records' => $records,
            'bulkItems' => $bulkItems,
            'kecamatanList' => Skpg::KECAMATAN_LIST,
            'indicators' => Skpg::INDICATORS,
            'statuses' => Skpg::STATUS_LIST,
            'climateStatuses' => Skpg::CLIMATE_STATUS_LIST,
            'statistics' => $statistics,
            'availableYears' => $availableYears,
            'filters' => [
                'search' => $search,
                'year' => $selectedYear,
                'month' => $selectedMonth,
                'status' => $filterStatus,
                'indicator' => $filterIndicator,
            ],
        ]);
    }

    /**
     * Store a single SKPG record.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kecamatan' => ['required', 'string', 'in:'.implode(',', Skpg::KECAMATAN_LIST)],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'ik' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'ia' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'ip' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'ikb' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'potensi_kering' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'potensi_basah' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'kondisi_iklim' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['kode_kecamatan'] = Skpg::KECAMATAN_CODES[$validated['kecamatan']] ?? null;
        $validated['created_by'] = $request->user()?->id;

        Skpg::updateOrCreate(
            [
                'kecamatan' => $validated['kecamatan'],
                'year' => $validated['year'],
                'month' => $validated['month'],
            ],
            $validated
        );

        return back()->with('success', "Data SKPG Kecamatan {$validated['kecamatan']} ({$this->getMonthName((int) $validated['month'])} {$validated['year']}) berhasil disimpan.");
    }

    /**
     * Update an existing SKPG record.
     */
    public function update(Request $request, Skpg $skpg): RedirectResponse
    {
        $validated = $request->validate([
            'ik' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'ia' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'ip' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'ikb' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'potensi_kering' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'potensi_basah' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'kondisi_iklim' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $skpg->update($validated);

        return back()->with('success', "Data SKPG Kecamatan {$skpg->kecamatan} berhasil diperbarui.");
    }

    /**
     * Delete an existing SKPG record.
     */
    public function destroy(Skpg $skpg): RedirectResponse
    {
        $kecamatan = $skpg->kecamatan;
        $year = $skpg->year;
        $monthName = $this->getMonthName($skpg->month);

        $skpg->delete();

        return back()->with('success', "Data SKPG Kecamatan {$kecamatan} ({$monthName} {$year}) berhasil dihapus.");
    }

    /**
     * Bulk store/update SKPG records for all 31 subdistricts for a given month and year.
     */
    public function bulkStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.kecamatan' => ['required', 'string'],
            'items.*.ik' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'items.*.ia' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'items.*.ip' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'items.*.ikb' => ['required', 'string', 'in:'.implode(',', Skpg::STATUS_LIST)],
            'items.*.potensi_kering' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'items.*.potensi_basah' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'items.*.kondisi_iklim' => ['required', 'string', 'in:'.implode(',', Skpg::CLIMATE_STATUS_LIST)],
            'items.*.keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $userId = $request->user()?->id;

        DB::transaction(function () use ($validated, $year, $month, $userId) {
            foreach ($validated['items'] as $item) {
                $kecName = $item['kecamatan'];
                $code = Skpg::KECAMATAN_CODES[$kecName] ?? null;

                Skpg::updateOrCreate(
                    [
                        'kecamatan' => $kecName,
                        'year' => $year,
                        'month' => $month,
                    ],
                    [
                        'kode_kecamatan' => $code,
                        'ik' => $item['ik'],
                        'ia' => $item['ia'],
                        'ip' => $item['ip'],
                        'ikb' => $item['ikb'],
                        'potensi_kering' => $item['potensi_kering'],
                        'potensi_basah' => $item['potensi_basah'],
                        'kondisi_iklim' => $item['kondisi_iklim'],
                        'keterangan' => $item['keterangan'] ?? null,
                        'created_by' => $userId,
                    ]
                );
            }
        });

        $monthName = $this->getMonthName($month);

        return back()->with('success', "Berhasil menyimpan dan memperbarui data bulk SKPG 31 kecamatan periode {$monthName} {$year}.");
    }

    /**
     * Download Excel or CSV template for SKPG input.
     */
    public function downloadTemplate(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);
        $format = strtolower((string) $request->query('format', 'xlsx'));

        // Optionally fetch existing records for this period
        $existing = Skpg::where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy(fn (Skpg $item) => Skpg::normalizeName($item->kecamatan))
            ->toArray();

        $filenameBase = "template_skpg_indramayu_{$year}_{$month}";

        if ($format === 'csv') {
            $csv = $excelService->generateSkpgCsvTemplate($year, $month, $existing);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filenameBase}.csv\"",
            ]);
        }

        $xlsx = $excelService->generateSkpgXlsxTemplate($year, $month, $existing);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filenameBase}.xlsx\"",
        ]);
    }

    /**
     * Export current month SKPG data to Excel.
     */
    public function exportExcel(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        $records = Skpg::where('year', $year)
            ->where('month', $month)
            ->get()
            ->toArray();

        $xlsx = $excelService->exportSkpgXlsx($year, $month, $records);
        $filename = "data_skpg_indramayu_{$year}_{$month}.xlsx";

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Import SKPG data from uploaded Excel or CSV.
     */
    public function import(Request $request, SimpleExcelService $excelService): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $file = $request->file('file');
        if (! $file) {
            return back()->withErrors(['file' => 'Berkas tidak ditemukan.']);
        }

        $extension = $file->getClientOriginalExtension();
        $allowed = ['xlsx', 'csv', 'txt', 'xls', 'tsv'];
        if (! in_array(strtolower($extension), $allowed, true)) {
            return back()->withErrors(['file' => 'Format berkas tidak didukung. Harap unggah berkas .xlsx, .csv, atau .tsv.']);
        }

        try {
            $rawRows = $excelService->parseFile($file->getRealPath(), $extension);
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => 'Gagal membaca berkas: '.$e->getMessage()]);
        }

        $matchedResult = $excelService->matchSkpgRows($rawRows);
        $matchedRows = $matchedResult['matched'];

        if (empty($matchedRows)) {
            return back()->withErrors(['file' => 'Tidak ada baris data kecamatan yang cocok ditemukan dalam berkas Excel. Pastikan nama kecamatan atau urutan nomor sesuai template resmi SKPG.']);
        }

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $userId = $request->user()?->id;

        $savedCount = 0;

        DB::transaction(function () use ($matchedRows, $year, $month, $userId, &$savedCount) {
            foreach ($matchedRows as $row) {
                $kecName = $row['kecamatan'];
                $code = Skpg::KECAMATAN_CODES[$kecName] ?? null;

                Skpg::updateOrCreate(
                    [
                        'kecamatan' => $kecName,
                        'year' => $year,
                        'month' => $month,
                    ],
                    [
                        'kode_kecamatan' => $code,
                        'ik' => $row['ik'],
                        'ia' => $row['ia'],
                        'ip' => $row['ip'],
                        'ikb' => $row['ikb'],
                        'potensi_kering' => $row['potensi_kering'],
                        'potensi_basah' => $row['potensi_basah'],
                        'kondisi_iklim' => $row['kondisi_iklim'],
                        'keterangan' => $row['keterangan'] ?? null,
                        'created_by' => $userId,
                    ]
                );
                $savedCount++;
            }
        });

        $monthName = $this->getMonthName($month);

        return back()->with('success', "Berhasil mengimpor data {$savedCount} kecamatan untuk SKPG periode {$monthName} {$year}.");
    }

    /**
     * Download or serve the original Indramayu GeoJSON map file.
     */
    public function geojson(): BinaryFileResponse|JsonResponse
    {
        $filePath = base_path('storage/peta/indramayu_kecamatan.json');

        if (! file_exists($filePath)) {
            return response()->json(['error' => 'Peta kecamatan tidak ditemukan'], 404);
        }

        return response()->file($filePath, [
            'Content-Type' => 'application/geo+json',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Tentukan periode default (tahun dan bulan):
     * Default ke bulan & tahun saat ini jika datanya sudah tersedia.
     * Apabila data bulan saat ini belum ada, tampilkan data terakhir sebelum bulan saat ini.
     *
     * @return array{year: int, month: int}
     */
    private function resolveDefaultPeriod(?int $requestedYear = null, ?int $requestedMonth = null): array
    {
        $currentYear = (int) now()->year;
        $currentMonth = (int) now()->month;

        // Jika user secara spesifik memilih tahun DAN bulan dari filter UI
        if ($requestedYear !== null && $requestedMonth !== null) {
            return [
                'year' => $requestedYear,
                'month' => $requestedMonth,
            ];
        }

        // Jika user hanya memilih tahun
        if ($requestedYear !== null) {
            if ($requestedYear === $currentYear) {
                // Untuk tahun berjalan, cek apakah bulan saat ini ada data
                $hasCurrentMonthData = Skpg::where('year', $currentYear)->where('month', $currentMonth)->exists();
                if ($hasCurrentMonthData) {
                    return [
                        'year' => $currentYear,
                        'month' => $currentMonth,
                    ];
                }

                // Jika belum ada, cari bulan terakhir sebelum bulan saat ini pada tahun berjalan
                $latestBeforeInCurrentYear = Skpg::where('year', $currentYear)
                    ->where('month', '<', $currentMonth)
                    ->max('month');

                if ($latestBeforeInCurrentYear) {
                    return [
                        'year' => $currentYear,
                        'month' => (int) $latestBeforeInCurrentYear,
                    ];
                }
            }

            // Jika tahun yang dipilih bukan tahun berjalan atau tidak ada data sebelum bulan saat ini,
            // ambil bulan terakhir yang memiliki data pada tahun tersebut
            $maxMonthInYear = Skpg::where('year', $requestedYear)->max('month');

            return [
                'year' => $requestedYear,
                'month' => $maxMonthInYear ? (int) $maxMonthInYear : $currentMonth,
            ];
        }

        // Jika user hanya memilih bulan tanpa tahun
        if ($requestedMonth !== null) {
            $hasDataOnCurrentYear = Skpg::where('year', $currentYear)->where('month', $requestedMonth)->exists();
            if ($hasDataOnCurrentYear) {
                return ['year' => $currentYear, 'month' => $requestedMonth];
            }
            $latestYearForMonth = Skpg::where('month', $requestedMonth)->max('year');
            return [
                'year' => $latestYearForMonth ? (int) $latestYearForMonth : $currentYear,
                'month' => $requestedMonth,
            ];
        }

        // Default saat membuka menu SKPG (tanpa query params):
        // 1. Cek apakah ada data di bulan dan tahun saat ini
        $hasCurrentMonthData = Skpg::where('year', $currentYear)->where('month', $currentMonth)->exists();
        if ($hasCurrentMonthData) {
            return [
                'year' => $currentYear,
                'month' => $currentMonth,
            ];
        }

        // 2. Apabila data belum ada, cari data terakhir sebelum bulan saat ini
        $latestBefore = Skpg::where(function ($q) use ($currentYear, $currentMonth) {
                $q->where('year', '<', $currentYear)
                  ->orWhere(function ($q2) use ($currentYear, $currentMonth) {
                      $q2->where('year', $currentYear)
                         ->where('month', '<', $currentMonth);
                  });
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first(['year', 'month']);

        if ($latestBefore) {
            return [
                'year' => (int) $latestBefore->year,
                'month' => (int) $latestBefore->month,
            ];
        }

        // 3. Fallback jika tidak ada data sama sekali sebelum bulan saat ini
        $anyLatest = Skpg::orderByDesc('year')->orderByDesc('month')->first(['year', 'month']);
        if ($anyLatest) {
            return [
                'year' => (int) $anyLatest->year,
                'month' => (int) $anyLatest->month,
            ];
        }

        return [
            'year' => $currentYear,
            'month' => $currentMonth,
        ];
    }

    /**
     * Helper to get Indonesian month name.
     */
    private function getMonthName(int $month): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $months[$month] ?? "Bulan {$month}";
    }

    /**
     * Stream A4 Landscape PDF for the SKPG annual calendar without signature block.
     */
    public function calendarPdf(Request $request): HttpResponse
    {
        $maxYear = Skpg::max('year') ?? (int) now()->year;
        $selectedYear = $request->filled('year') ? (int) $request->query('year') : (int) $maxYear;

        $tabMap = [
            'ikb' => ['label' => 'Komposit', 'isClimate' => false],
            'ik' => ['label' => 'Ketersediaan', 'isClimate' => false],
            'ia' => ['label' => 'Keterjangkauan', 'isClimate' => false],
            'potensi_kering' => ['label' => 'Potensi Kering', 'isClimate' => true],
            'potensi_basah' => ['label' => 'Potensi Basah', 'isClimate' => true],
            'kondisi_iklim' => ['label' => 'Kondisi Iklim', 'isClimate' => true],
        ];

        $tab = (string) $request->query('tab', 'ikb');
        if (! array_key_exists($tab, $tabMap)) {
            $tab = 'ikb';
        }
        $tabMeta = $tabMap[$tab];

        $annualRecords = Skpg::where('year', $selectedYear)->get();
        $annualCalendar = [];

        foreach (Skpg::KECAMATAN_LIST as $kecName) {
            $normName = Skpg::normalizeName($kecName);
            $annualCalendar[$normName] = [
                'kecamatan' => $kecName,
                'kode_kecamatan' => Skpg::KECAMATAN_CODES[$kecName] ?? '',
                'months' => array_fill(1, 12, null),
            ];
        }

        foreach ($annualRecords as $rec) {
            $normRec = Skpg::normalizeName($rec->kecamatan);
            if (isset($annualCalendar[$normRec])) {
                $annualCalendar[$normRec]['months'][(int) $rec->month] = [
                    'ik' => $rec->ik,
                    'ia' => $rec->ia,
                    'ip' => $rec->ip,
                    'ikb' => $rec->ikb,
                    'potensi_kering' => $rec->potensi_kering,
                    'potensi_basah' => $rec->potensi_basah,
                    'kondisi_iklim' => $rec->kondisi_iklim,
                ];
            }
        }

        $logoDataUri = null;
        $logoPath = storage_path('app/public/indramayu_logo.png');
        if (is_file($logoPath)) {
            $logoDataUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath));
        }

        $pdf = Pdf::loadView('pdf.skpg-calendar', [
            'year' => $selectedYear,
            'tabKey' => $tab,
            'tabLabel' => $tabMeta['label'],
            'isClimate' => $tabMeta['isClimate'],
            'rows' => array_values($annualCalendar),
            'logoDataUri' => $logoDataUri,
            'printedAt' => now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB',
        ])->setPaper('a4', 'landscape');

        return $pdf->stream("kalender-skpg-indramayu-{$selectedYear}-{$tab}.pdf");
    }
}
