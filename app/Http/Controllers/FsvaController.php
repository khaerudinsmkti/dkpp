<?php

namespace App\Http\Controllers;

use App\Models\Fsva;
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

class FsvaController extends Controller
{
    /**
     * Display public FSVA dashboard with hero banner, filters, summary cards,
     * Leaflet interactive map, bar chart of 6 priorities, donut chart of vulnerability,
     * and 6 classification cards.
     */
    public function publicIndex(Request $request): Response
    {
        $maxYear = Fsva::max('tahun') ?? (int) now()->year;
        $selectedYear = (int) $request->query('year', $maxYear);

        $selectedIndicator = (string) $request->query('indicator', 'komposit');
        if (! array_key_exists($selectedIndicator, Fsva::INDICATORS)) {
            $selectedIndicator = 'komposit';
        }

        $selectedKecamatan = (string) $request->query('kecamatan', '');

        // Query all village records for the selected year
        $query = Fsva::where('tahun', $selectedYear);
        if ($selectedKecamatan !== '') {
            $query->where('kecamatan', $selectedKecamatan);
        }
        $records = $query->orderBy('rank')->get();

        // Total villages available
        $totalDesa = $records->count();

        // 6 Priority Buckets
        $priorityCounts = [
            1 => 0,
            2 => 0,
            3 => 0,
            4 => 0,
            5 => 0,
            6 => 0,
        ];
        $priorityVillages = [
            1 => [],
            2 => [],
            3 => [],
            4 => [],
            5 => [],
            6 => [],
        ];

        // Format items for map and table
        $items = [];
        $indicatorValues = [];

        foreach ($records as $r) {
            $komposit = max(1, min(6, (int) ($r->komposit ?? 1)));

            // Get value for current selected indicator
            $indicatorVal = match ($selectedIndicator) {
                'komposit' => $komposit,
                'ikp' => $r->ikp,
                'ncpr' => $r->ncpr,
                'energy' => $r->energy,
                'protein' => $r->protein,
                'food_reserves' => $r->food_reserves,
                'poverty' => $r->poverty,
                'price_cv' => $r->price_cv,
                'pou' => $r->pou,
                'female_school' => $r->female_school,
                'no_water' => $r->no_water,
                'pph' => $r->pph,
                'stunting' => $r->stunting,
                default => $komposit,
            };

            // Calculate active priority (1-6) for this village based on current indicator
            $activePriority = ($selectedIndicator === 'komposit' || $selectedIndicator === 'ikp')
                ? $komposit
                : ($indicatorVal !== null ? max(1, min(6, (int) round((float) $indicatorVal))) : $komposit);

            $priorityCounts[$activePriority]++;

            if ($indicatorVal !== null && is_numeric($indicatorVal)) {
                $indicatorValues[] = (float) $indicatorVal;
            }

            $item = [
                'id' => $r->id,
                'tahun' => $r->tahun,
                'kecamatan' => $r->kecamatan,
                'desa' => $r->desa,
                'ncpr' => $r->ncpr,
                'energy' => $r->energy,
                'protein' => $r->protein,
                'food_reserves' => $r->food_reserves,
                'poverty' => $r->poverty,
                'price_cv' => $r->price_cv,
                'pou' => $r->pou,
                'female_school' => $r->female_school,
                'no_water' => $r->no_water,
                'pph' => $r->pph,
                'stunting' => $r->stunting,
                'ikp' => $r->ikp,
                'rank' => $r->rank,
                'komposit' => $komposit,
                'keterangan' => $r->keterangan,
                'current_indicator_value' => $indicatorVal,
                'active_priority' => $activePriority,
                'priority_info' => Fsva::getPriorityInfo($activePriority),
            ];

            $priorityVillages[$activePriority][] = $item;
            $items[] = $item;
        }

        // Indicator Summary Statistics
        $indInfo = Fsva::INDICATORS[$selectedIndicator] ?? Fsva::INDICATORS['komposit'];
        $avgValue = ! empty($indicatorValues) ? round(array_sum($indicatorValues) / count($indicatorValues), 2) : 0;
        $minValue = ! empty($indicatorValues) ? min($indicatorValues) : 0;
        $maxValue = ! empty($indicatorValues) ? max($indicatorValues) : 0;

        // Find desa with min and max
        $minDesa = null;
        $maxDesa = null;
        if (! empty($items) && $selectedIndicator !== 'komposit') {
            foreach ($items as $it) {
                if ($it['current_indicator_value'] !== null) {
                    if ($minDesa === null || $it['current_indicator_value'] < $minDesa['current_indicator_value']) {
                        $minDesa = $it;
                    }
                    if ($maxDesa === null || $it['current_indicator_value'] > $maxDesa['current_indicator_value']) {
                        $maxDesa = $it;
                    }
                }
            }
        }

        $isStunting = $selectedIndicator === 'stunting';
        $priorityRange = $isStunting ? range(1, 4) : range(1, 6);

        // Donut / Pie Summary: Rentan (1-3) vs Aman (4-6 atau 4 untuk stunting)
        $countRentan = $priorityCounts[1] + $priorityCounts[2] + $priorityCounts[3];
        $countAman = $isStunting
            ? $priorityCounts[4]
            : ($priorityCounts[4] + $priorityCounts[5] + $priorityCounts[6]);
        $pctRentan = $totalDesa > 0 ? round(($countRentan / $totalDesa) * 100, 1) : 0;
        $pctAman = $totalDesa > 0 ? round(($countAman / $totalDesa) * 100, 1) : 0;

        $donutSummary = [
            'total_desa' => $totalDesa,
            'count_rentan' => $countRentan,
            'percentage_rentan' => $pctRentan,
            'count_aman' => $countAman,
            'percentage_aman' => $pctAman,
            'chart_data' => [
                [
                    'name' => 'Desa Rentan (Prioritas 1-3)',
                    'value' => $countRentan,
                    'percentage' => $pctRentan,
                    'color' => '#ef4444',
                ],
                [
                    'name' => $isStunting ? 'Desa Aman / Tahan (Prioritas 4)' : 'Desa Aman / Tahan (Prioritas 4-6)',
                    'value' => $countAman,
                    'percentage' => $pctAman,
                    'color' => '#10b981',
                ],
            ],
        ];

        // Priority Distribution Bar Chart Data (1-4 untuk stunting, 1-6 untuk indikator lain)
        $priorityChartData = [];
        foreach ($priorityRange as $p) {
            $pInfo = Fsva::PRIORITIES[$p];
            $count = $priorityCounts[$p];
            $pct = $totalDesa > 0 ? round(($count / $totalDesa) * 100, 1) : 0;

            $priorityChartData[] = [
                'priority' => $p,
                'name' => "P{$p}",
                'full_name' => $pInfo['label'],
                'short_name' => $pInfo['short'],
                'count' => $count,
                'percentage' => $pct,
                'color' => $pInfo['color'],
                'category' => $pInfo['category'],
            ];
        }

        // Classification Cards (1-4 untuk stunting, 1-6 untuk indikator lain)
        $classificationCards = [];
        foreach ($priorityRange as $p) {
            $pInfo = Fsva::PRIORITIES[$p];
            $vList = $priorityVillages[$p];
            $count = count($vList);
            $pct = $totalDesa > 0 ? round(($count / $totalDesa) * 100, 1) : 0;

            $ikpSum = array_sum(array_column($vList, 'ikp'));
            $avgIkp = $count > 0 ? round($ikpSum / $count, 2) : 0;

            $indSum = array_sum(array_column($vList, 'current_indicator_value'));
            $avgInd = $count > 0 ? round($indSum / $count, 2) : 0;

            $classificationCards[] = [
                'priority' => $p,
                'title' => "Prioritas {$p}",
                'status' => $pInfo['short'],
                'full_title' => $pInfo['label'],
                'count' => $count,
                'percentage' => $pct,
                'avg_ikp' => $avgIkp,
                'avg_indicator' => $avgInd,
                'color' => $pInfo['color'],
                'bg_class' => $pInfo['bg_class'],
                'category' => $pInfo['category'],
                'description' => $pInfo['desc'],
                'villages' => array_map(fn ($v) => [
                    'id' => $v['id'],
                    'desa' => $v['desa'],
                    'kecamatan' => $v['kecamatan'],
                    'ikp' => $v['ikp'],
                    'rank' => $v['rank'],
                    'current_indicator_value' => $v['current_indicator_value'],
                ], $vList),
            ];
        }

        // Available years
        $availableYears = Fsva::distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->toArray();

        if (empty($availableYears)) {
            $availableYears = [(int) now()->year];
        }

        return Inertia::render('fsva', [
            'items' => $items,
            'summary' => [
                'year' => $selectedYear,
                'total_desa' => $totalDesa,
                'indicator' => $selectedIndicator,
                'indicator_info' => $indInfo,
                'avg_value' => $avgValue,
                'min_value' => $minValue,
                'max_value' => $maxValue,
                'min_desa' => $minDesa,
                'max_desa' => $maxDesa,
                'count_rentan' => $countRentan,
                'count_aman' => $countAman,
                'pct_rentan' => $pctRentan,
                'pct_aman' => $pctAman,
            ],
            'priorityChartData' => $priorityChartData,
            'donutSummary' => $donutSummary,
            'classificationCards' => $classificationCards,
            'indicators' => Fsva::INDICATORS,
            'availableYears' => $availableYears,
            'kecamatanList' => Fsva::getKecamatanList(),
            'filters' => [
                'year' => $selectedYear,
                'indicator' => $selectedIndicator,
                'kecamatan' => $selectedKecamatan,
            ],
        ]);
    }

    /**
     * Display FSVA admin management with CRUD table, search, filters, import, and copy-paste.
     */
    public function index(Request $request): Response
    {
        $maxYear = Fsva::max('tahun') ?? (int) now()->year;
        $selectedYear = (int) $request->query('year', $maxYear);
        $search = (string) $request->query('search', '');
        $filterKecamatan = (string) $request->query('kecamatan', '');
        $filterKomposit = $request->query('komposit');

        $query = Fsva::with('creator:id,name')->where('tahun', $selectedYear);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('desa', 'like', "%{$search}%")
                    ->orWhere('kecamatan', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%");
            });
        }

        if ($filterKecamatan !== '') {
            $query->where('kecamatan', $filterKecamatan);
        }

        if ($filterKomposit !== null && $filterKomposit !== '') {
            $query->where('komposit', (int) $filterKomposit);
        }

        $perPage = (int) $request->query('per_page', 15);
        if ($perPage <= 0) {
            $perPage = 15;
        }

        // Paginate records for admin table (default 15)
        $records = $query->orderBy('kecamatan')
            ->orderBy('desa')
            ->paginate($perPage)
            ->withQueryString();

        // Overview statistics
        $allCurrentYear = Fsva::where('tahun', $selectedYear)->get();
        $totalRecorded = $allCurrentYear->count();

        $countRentan = $allCurrentYear->whereIn('komposit', [1, 2, 3])->count();
        $countAman = $allCurrentYear->whereIn('komposit', [4, 5, 6])->count();
        $avgIkp = $totalRecorded > 0 ? round($allCurrentYear->avg('ikp') ?? 0, 2) : 0;

        $priorityBreakdown = [];
        foreach (range(1, 6) as $p) {
            $priorityBreakdown[$p] = $allCurrentYear->where('komposit', $p)->count();
        }

        $statistics = [
            'total_desa' => $totalRecorded,
            'target_total' => 317,
            'count_rentan' => $countRentan,
            'count_aman' => $countAman,
            'avg_ikp' => $avgIkp,
            'priority_breakdown' => $priorityBreakdown,
        ];

        $availableYears = Fsva::distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->toArray();

        if (empty($availableYears)) {
            $availableYears = [(int) now()->year];
        }

        return Inertia::render('fsva/index', [
            'records' => $records,
            'statistics' => $statistics,
            'availableYears' => $availableYears,
            'kecamatanList' => Fsva::getKecamatanList(),
            'villageData' => Fsva::VILLAGE_DATA,
            'indicators' => Fsva::INDICATORS,
            'priorities' => Fsva::PRIORITIES,
            'filters' => [
                'year' => $selectedYear,
                'search' => $search,
                'kecamatan' => $filterKecamatan,
                'komposit' => $filterKomposit !== null && $filterKomposit !== '' ? (int) $filterKomposit : null,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Store a single FSVA record.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'desa' => ['required', 'string', 'max:100'],
            'ncpr' => ['nullable', 'numeric'],
            'energy' => ['nullable', 'numeric'],
            'protein' => ['nullable', 'numeric'],
            'food_reserves' => ['nullable', 'numeric'],
            'poverty' => ['nullable', 'numeric'],
            'price_cv' => ['nullable', 'numeric'],
            'pou' => ['nullable', 'numeric'],
            'female_school' => ['nullable', 'numeric'],
            'no_water' => ['nullable', 'numeric'],
            'pph' => ['nullable', 'numeric'],
            'stunting' => ['nullable', 'numeric'],
            'ikp' => ['nullable', 'numeric'],
            'rank' => ['nullable', 'integer', 'min:1'],
            'komposit' => ['required', 'integer', 'min:1', 'max:6'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['created_by'] = $request->user()?->id;

        Fsva::updateOrCreate(
            [
                'tahun' => $validated['tahun'],
                'kecamatan' => strtoupper(trim($validated['kecamatan'])),
                'desa' => strtoupper(trim($validated['desa'])),
            ],
            $validated
        );

        return back()->with('success', "Data FSVA Desa {$validated['desa']} Kecamatan {$validated['kecamatan']} tahun {$validated['tahun']} berhasil disimpan.");
    }

    /**
     * Update an existing FSVA record.
     */
    public function update(Request $request, Fsva $fsva): RedirectResponse
    {
        $validated = $request->validate([
            'ncpr' => ['nullable', 'numeric'],
            'energy' => ['nullable', 'numeric'],
            'protein' => ['nullable', 'numeric'],
            'food_reserves' => ['nullable', 'numeric'],
            'poverty' => ['nullable', 'numeric'],
            'price_cv' => ['nullable', 'numeric'],
            'pou' => ['nullable', 'numeric'],
            'female_school' => ['nullable', 'numeric'],
            'no_water' => ['nullable', 'numeric'],
            'pph' => ['nullable', 'numeric'],
            'stunting' => ['nullable', 'numeric'],
            'ikp' => ['nullable', 'numeric'],
            'rank' => ['nullable', 'integer', 'min:1'],
            'komposit' => ['required', 'integer', 'min:1', 'max:6'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $fsva->update($validated);

        return back()->with('success', "Data FSVA Desa {$fsva->desa} Kecamatan {$fsva->kecamatan} berhasil diperbarui.");
    }

    /**
     * Delete an existing FSVA record.
     */
    public function destroy(Fsva $fsva): RedirectResponse
    {
        $desa = $fsva->desa;
        $kec = $fsva->kecamatan;
        $tahun = $fsva->tahun;

        $fsva->delete();

        return back()->with('success', "Data FSVA Desa {$desa} ({$kec}) tahun {$tahun} berhasil dihapus.");
    }

    /**
     * Bulk store/update FSVA records (used by copy-paste feature and batch updates).
     */
    public function bulkStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.kecamatan' => ['required', 'string'],
            'items.*.desa' => ['required', 'string'],
            'items.*.ncpr' => ['nullable', 'numeric'],
            'items.*.energy' => ['nullable', 'numeric'],
            'items.*.protein' => ['nullable', 'numeric'],
            'items.*.food_reserves' => ['nullable', 'numeric'],
            'items.*.poverty' => ['nullable', 'numeric'],
            'items.*.price_cv' => ['nullable', 'numeric'],
            'items.*.pou' => ['nullable', 'numeric'],
            'items.*.female_school' => ['nullable', 'numeric'],
            'items.*.no_water' => ['nullable', 'numeric'],
            'items.*.pph' => ['nullable', 'numeric'],
            'items.*.stunting' => ['nullable', 'numeric'],
            'items.*.ikp' => ['nullable', 'numeric'],
            'items.*.rank' => ['nullable', 'integer'],
            'items.*.komposit' => ['required', 'integer', 'min:1', 'max:6'],
            'items.*.keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $year = (int) $validated['year'];
        $userId = $request->user()?->id;
        $savedCount = 0;

        DB::transaction(function () use ($validated, $year, $userId, &$savedCount) {
            foreach ($validated['items'] as $item) {
                $kec = strtoupper(trim($item['kecamatan']));
                $desa = strtoupper(trim($item['desa']));

                Fsva::updateOrCreate(
                    [
                        'tahun' => $year,
                        'kecamatan' => $kec,
                        'desa' => $desa,
                    ],
                    [
                        'ncpr' => $item['ncpr'] ?? null,
                        'energy' => $item['energy'] ?? null,
                        'protein' => $item['protein'] ?? null,
                        'food_reserves' => $item['food_reserves'] ?? null,
                        'poverty' => $item['poverty'] ?? null,
                        'price_cv' => $item['price_cv'] ?? null,
                        'pou' => $item['pou'] ?? null,
                        'female_school' => $item['female_school'] ?? null,
                        'no_water' => $item['no_water'] ?? null,
                        'pph' => $item['pph'] ?? null,
                        'stunting' => $item['stunting'] ?? null,
                        'ikp' => $item['ikp'] ?? null,
                        'rank' => ! empty($item['rank']) ? (int) $item['rank'] : null,
                        'komposit' => max(1, min(6, (int) ($item['komposit'] ?? 1))),
                        'keterangan' => $item['keterangan'] ?? null,
                        'created_by' => $userId,
                    ]
                );
                $savedCount++;
            }
        });

        return back()->with('success', "Berhasil menyimpan dan memperbarui data bulk FSVA {$savedCount} desa untuk tahun {$year}.");
    }

    /**
     * Download Excel or CSV template for FSVA input.
     */
    public function downloadTemplate(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $year = (int) $request->query('year', now()->year);
        $format = strtolower((string) $request->query('format', 'xlsx'));

        // Preload existing records if available
        $existing = Fsva::where('tahun', $year)
            ->get()
            ->keyBy(fn ($item) => Fsva::normalizeName($item->kecamatan).'_'.Fsva::normalizeName($item->desa))
            ->toArray();

        $filenameBase = "template_fsva_indramayu_{$year}";

        if ($format === 'csv') {
            $csv = $excelService->generateFsvaCsvTemplate($year, $existing);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filenameBase}.csv\"",
            ]);
        }

        $xlsx = $excelService->generateFsvaXlsxTemplate($year, $existing);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filenameBase}.xlsx\"",
        ]);
    }

    /**
     * Export FSVA data for selected year to Excel.
     */
    public function exportExcel(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $year = (int) $request->query('year', now()->year);

        $records = Fsva::where('tahun', $year)
            ->orderBy('rank')
            ->orderBy('kecamatan')
            ->orderBy('desa')
            ->get()
            ->toArray();

        $xlsx = $excelService->exportFsvaXlsx($year, $records);
        $filename = "data_fsva_indramayu_{$year}.xlsx";

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Import FSVA data from uploaded Excel/CSV file.
     */
    public function import(Request $request, SimpleExcelService $excelService): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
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

        $year = (int) $validated['year'];
        $matchedResult = $excelService->matchFsvaRows($rawRows, $year);
        $matchedRows = $matchedResult['matched'];

        if (empty($matchedRows)) {
            return back()->withErrors(['file' => 'Tidak ada baris data desa/kecamatan yang cocok ditemukan dalam berkas Excel. Pastikan nama kecamatan dan desa sesuai template resmi FSVA.']);
        }

        $userId = $request->user()?->id;
        $savedCount = 0;

        DB::transaction(function () use ($matchedRows, $year, $userId, &$savedCount) {
            foreach ($matchedRows as $row) {
                $kec = strtoupper(trim($row['kecamatan']));
                $desa = strtoupper(trim($row['desa']));

                Fsva::updateOrCreate(
                    [
                        'tahun' => $year,
                        'kecamatan' => $kec,
                        'desa' => $desa,
                    ],
                    [
                        'ncpr' => $row['ncpr'] ?? null,
                        'energy' => $row['energy'] ?? null,
                        'protein' => $row['protein'] ?? null,
                        'food_reserves' => $row['food_reserves'] ?? null,
                        'poverty' => $row['poverty'] ?? null,
                        'price_cv' => $row['price_cv'] ?? null,
                        'pou' => $row['pou'] ?? null,
                        'female_school' => $row['female_school'] ?? null,
                        'no_water' => $row['no_water'] ?? null,
                        'pph' => $row['pph'] ?? null,
                        'stunting' => $row['stunting'] ?? null,
                        'ikp' => $row['ikp'] ?? null,
                        'rank' => ! empty($row['rank']) ? (int) $row['rank'] : null,
                        'komposit' => max(1, min(6, (int) ($row['komposit'] ?? 1))),
                        'keterangan' => $row['keterangan'] ?? null,
                        'created_by' => $userId,
                    ]
                );
                $savedCount++;
            }
        });

        return back()->with('success', "Berhasil mengimpor data {$savedCount} desa untuk FSVA tahun {$year}.");
    }

    /**
     * Download or serve original Indramayu Desa GeoJSON map file.
     */
    public function geojson(): BinaryFileResponse|JsonResponse
    {
        $filePath = base_path('storage/peta/indramayu_desa.json');

        if (! file_exists($filePath)) {
            return response()->json(['error' => 'Peta desa tidak ditemukan'], 404);
        }

        return response()->file($filePath, [
            'Content-Type' => 'application/geo+json',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Generate and stream A4 Landscape GIS cartographic PDF map based on active indicator & year.
     */
    public function previewMapPdf(Request $request): HttpResponse
    {
        $maxYear = Fsva::max('tahun') ?? (int) now()->year;
        $selectedYear = (int) $request->query('year', $maxYear);

        $selectedIndicator = (string) $request->query('indicator', 'komposit');
        if (! array_key_exists($selectedIndicator, Fsva::INDICATORS)) {
            $selectedIndicator = 'komposit';
        }

        $isStunting = $selectedIndicator === 'stunting';
        $maxPriority = $isStunting ? 4 : 6;
        $indInfo = Fsva::INDICATORS[$selectedIndicator] ?? Fsva::INDICATORS['komposit'];

        $records = Fsva::where('tahun', $selectedYear)->get();
        $villagePriorities = [];

        foreach ($records as $r) {
            $komposit = max(1, min($maxPriority, (int) ($r->komposit ?? 1)));

            $indicatorVal = match ($selectedIndicator) {
                'komposit' => $komposit,
                'ikp' => $r->ikp,
                'ncpr' => $r->ncpr,
                'energy' => $r->energy,
                'protein' => $r->protein,
                'food_reserves' => $r->food_reserves,
                'poverty' => $r->poverty,
                'price_cv' => $r->price_cv,
                'pou' => $r->pou,
                'female_school' => $r->female_school,
                'no_water' => $r->no_water,
                'pph' => $r->pph,
                'stunting' => $r->stunting,
                default => $komposit,
            };

            $activePriority = ($selectedIndicator === 'komposit' || $selectedIndicator === 'ikp')
                ? $komposit
                : ($indicatorVal !== null ? max(1, min($maxPriority, (int) round((float) $indicatorVal))) : $komposit);

            $key = $this->normalizeGeoKey($r->kecamatan).'_'.$this->normalizeGeoKey($r->desa);
            $villagePriorities[$key] = $activePriority;
        }

        $mainMapSvgUri = $this->buildIndramayuFsvaMapSvg($villagePriorities);
        $insetMapSvgUri = $this->buildWestJavaInsetSvg();

        $bapanasLogoUri = $this->extractBapanasLogoDataUri();
        $indramayuLogoUri = null;
        $indramayuLogoPath = storage_path('app/public/indramayu_logo.png');
        if (is_file($indramayuLogoPath)) {
            $indramayuLogoUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($indramayuLogoPath));
        }

        $legendPriorities = [];
        foreach (range(1, $maxPriority) as $p) {
            $legendPriorities[] = [
                'priority' => $p,
                'label' => "Desa Prioritas {$p}",
                'color' => Fsva::PRIORITIES[$p]['color'] ?? '#94a3b8',
            ];
        }

        $mapTitle = match ($selectedIndicator) {
            'komposit' => 'PETA KOMPOSIT KETAHANAN DAN KERENTANAN PANGAN (FSVA)',
            'ncpr' => "PETA RASIO KONSUMSI NORMATIF\nTERHADAP KETERSEDIAAN PANGAN",
            'energy' => "PETA RASIO KETERSEDIAAN ENERGI PER KAPITA PER HARI\nTERHADAP STANDAR KEBUTUHAN",
            'protein' => "PETA RASIO KETERSEDIAAN PROTEIN HEWANI PER KAPITA PER HARI\nTERHADAP STANDAR KEBUTUHAN",
            'food_reserves' => 'PETA RASIO CADANGAN PANGAN PER KAPITA',
            'poverty' => "PETA PERSENTASE PENDUDUK\nDENGAN TINGKAT KESEJAHTERAAN RENDAH",
            'price_cv' => 'PETA KOEFISIEN VARIASI HARGA',
            'pou' => 'PETA PREVALENCE OF UNDERNOURISHMENT (PoU)',
            'female_school' => "PETA RASIO RATA-RATA LAMA SEKOLAH\nPEREMPUAN UMUR >15 TAHUN",
            'no_water' => "PETA PERSENTASE RUMAH TANGGA\nTANPA AKSES KE AIR BERSIH",
            'pph' => 'PETA SKOR POLA PANGAN HARAPAN (PPH) KONSUMSI',
            'stunting' => "PETA % BALITA DENGAN TINGGI BADAN\nDI BAWAH STANDAR (STUNTING)",
            default => mb_strtoupper($indInfo['label'], 'UTF-8'),
        };

        $pdf = Pdf::loadView('pdf.fsva-map-report', [
            'mapTitle' => $mapTitle,
            'year' => $selectedYear,
            'indicatorShort' => mb_strtoupper($indInfo['short'] ?? $selectedIndicator, 'UTF-8'),
            'bapanasLogoUri' => $bapanasLogoUri,
            'indramayuLogoUri' => $indramayuLogoUri,
            'mainMapSvgUri' => $mainMapSvgUri,
            'insetMapSvgUri' => $insetMapSvgUri,
            'legendPriorities' => $legendPriorities,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream("peta-fsva-indramayu-{$selectedIndicator}-{$selectedYear}.pdf");
    }

    private function normalizeGeoKey(?string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $value)) ?? '';
    }

    private function extractBapanasLogoDataUri(): ?string
    {
        $tsPath = resource_path('js/lib/bapanas-logo-data.ts');
        if (! is_file($tsPath)) {
            return null;
        }

        $content = (string) file_get_contents($tsPath);
        if (preg_match("/'((?:data:image\\/png;base64,)[^']+)'/", $content, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Build Indramayu 317-village thematic SVG with coordinate ticks, North arrow, scale bar, and kecamatan labels.
     */
    private function buildIndramayuFsvaMapSvg(array $villagePriorities): ?string
    {
        $geoPath = base_path('storage/peta/indramayu_desa.json');
        if (! is_file($geoPath)) {
            return null;
        }

        $geo = json_decode((string) file_get_contents($geoPath), true);
        $features = $geo['features'] ?? [];
        if (empty($features)) {
            return null;
        }

        $minLon = INF;
        $maxLon = -INF;
        $minLat = INF;
        $maxLat = -INF;

        foreach ($features as $f) {
            $geom = $f['geometry'] ?? null;
            if (! $geom) {
                continue;
            }
            $this->scanGeometryBounds($geom, $minLon, $maxLon, $minLat, $maxLat);
        }

        if (! is_finite($minLon) || ! is_finite($maxLon)) {
            return null;
        }

        $svgW = 860.0;
        $svgH = 658.0;
        $frameLeft = 28.0;
        $frameTop = 22.0;
        $frameRight = 836.0;
        $frameBottom = 636.0;
        $frameW = $frameRight - $frameLeft;
        $frameH = $frameBottom - $frameTop;

        $padX = 34.0;
        $padY = 30.0;
        $drawW = $frameW - ($padX * 2);
        $drawH = $frameH - ($padY * 2);

        $centerLat = ($minLat + $maxLat) / 2.0;
        $cosLat = cos(deg2rad($centerLat));
        $geoW = max(0.0001, ($maxLon - $minLon) * $cosLat);
        $geoH = max(0.0001, $maxLat - $minLat);

        $scale = min($drawW / $geoW, $drawH / $geoH);
        $renderedW = $geoW * $scale;
        $renderedH = $geoH * $scale;
        $offsetX = $frameLeft + $padX + (($drawW - $renderedW) / 2.0);
        $offsetY = $frameTop + $padY + (($drawH - $renderedH) / 2.0);

        $project = static function (float $lon, float $lat) use ($minLon, $maxLat, $cosLat, $scale, $offsetX, $offsetY): array {
            $x = $offsetX + (($lon - $minLon) * $cosLat * $scale);
            $y = $offsetY + (($maxLat - $lat) * $scale);

            return [$x, $y];
        };

        $pathsXml = '';
        $kecCentroids = [];

        foreach ($features as $f) {
            $props = $f['properties'] ?? [];
            $kec = (string) ($props['KECAMATAN'] ?? '');
            $desa = (string) ($props['DESA'] ?? '');
            $key = $this->normalizeGeoKey($kec).'_'.$this->normalizeGeoKey($desa);
            $priority = $villagePriorities[$key] ?? null;
            $fill = $priority !== null
                ? (Fsva::PRIORITIES[$priority]['color'] ?? '#94a3b8')
                : '#cbd5e1';

            $geom = $f['geometry'] ?? null;
            if (! $geom) {
                continue;
            }

            $d = $this->geometryToSvgPath($geom, $project, $ringCenters);
            if ($d !== '') {
                $pathsXml .= '<path d="'.$d.'" fill="'.$fill.'" stroke="#ffffff" stroke-width="0.4" stroke-linejoin="round"/>';
            }

            if ($kec !== '' && ! empty($ringCenters)) {
                $kecKey = mb_strtoupper(trim($kec), 'UTF-8');
                if (! isset($kecCentroids[$kecKey])) {
                    $kecCentroids[$kecKey] = ['sumX' => 0.0, 'sumY' => 0.0, 'count' => 0];
                }
                foreach ($ringCenters as [$cx, $cy]) {
                    $kecCentroids[$kecKey]['sumX'] += $cx;
                    $kecCentroids[$kecKey]['sumY'] += $cy;
                    $kecCentroids[$kecKey]['count']++;
                }
            }
        }

        // Kecamatan Boundaries from storage/peta/indramayu_kecamatan.json
        $kecBoundaryXml = '';
        $kecGeoPath = base_path('storage/peta/indramayu_kecamatan.json');
        if (is_file($kecGeoPath)) {
            $kecGeo = json_decode((string) file_get_contents($kecGeoPath), true);
            foreach (($kecGeo['features'] ?? []) as $kf) {
                if (empty($kf['geometry'])) {
                    continue;
                }
                $kd = $this->geometryToSvgPath($kf['geometry'], $project, $unusedKecCenters);
                if ($kd !== '') {
                    $kecBoundaryXml .= '<path d="'.$kd.'" fill="none" stroke="#0f172a" stroke-width="1.25" stroke-linejoin="round"/>';
                }
            }
        }

        // Kecamatan Labels with white background box and black text
        $labelsXml = '';
        foreach ($kecCentroids as $kecName => $acc) {
            if ($acc['count'] === 0) {
                continue;
            }
            $lx = round($acc['sumX'] / $acc['count'], 1);
            $ly = round($acc['sumY'] / $acc['count'], 1);
            $safeName = htmlspecialchars($kecName, ENT_XML1, 'UTF-8');
            $boxW = round((mb_strlen($kecName, 'UTF-8') * 4.4) + 7.0, 1);
            $boxH = 10.0;
            $bx = round($lx - ($boxW / 2.0), 1);
            $by = round($ly - ($boxH / 2.0), 1);
            $ty = round($ly + 2.4, 1);

            $labelsXml .= '<rect x="'.$bx.'" y="'.$by.'" width="'.$boxW.'" height="'.$boxH.'" rx="2" ry="2" fill="#ffffff" stroke="#64748b" stroke-width="0.4"/>';
            $labelsXml .= '<text x="'.$lx.'" y="'.$ty.'" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="6.8" font-weight="bold" fill="#0f172a">'.$safeName.'</text>';
        }

        // Grid frame & coordinate ticks (0.0, 5.0, 10.0, 15.0, 20.0)
        $frameXml = '<rect x="'.$frameLeft.'" y="'.$frameTop.'" width="'.$frameW.'" height="'.$frameH.'" fill="#ffffff" stroke="#1e293b" stroke-width="1.1"/>';
        $ticksXml = '';
        $xTicks = ['0.0', '5.0', '10.0', '15.0', '20.0'];
        foreach ($xTicks as $i => $label) {
            $tx = round($frameLeft + ($frameW * ($i / 4.0)), 1);
            $ticksXml .= '<line x1="'.$tx.'" y1="'.($frameTop - 4).'" x2="'.$tx.'" y2="'.($frameTop + 4).'" stroke="#1e293b" stroke-width="0.9"/>';
            $ticksXml .= '<text x="'.$tx.'" y="'.($frameTop - 9).'" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="7.5" fill="#334155">'.$label.'</text>';
            $ticksXml .= '<line x1="'.$tx.'" y1="'.($frameBottom - 4).'" x2="'.$tx.'" y2="'.($frameBottom + 4).'" stroke="#1e293b" stroke-width="0.9"/>';
            $ticksXml .= '<text x="'.$tx.'" y="'.($frameBottom + 14).'" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="7.5" fill="#334155">'.$label.'</text>';
        }

        $yTicks = [
            ['label' => '10.0', 'ratio' => 0.35],
            ['label' => '5.0', 'ratio' => 0.78],
        ];
        foreach ($yTicks as $yt) {
            $ty = round($frameTop + ($frameH * $yt['ratio']), 1);
            $ticksXml .= '<line x1="'.($frameLeft - 4).'" y1="'.$ty.'" x2="'.($frameLeft + 4).'" y2="'.$ty.'" stroke="#1e293b" stroke-width="0.9"/>';
            $ticksXml .= '<text x="'.($frameLeft - 7).'" y="'.($ty + 3).'" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" fill="#334155">'.$yt['label'].'</text>';
            $ticksXml .= '<line x1="'.($frameRight - 4).'" y1="'.$ty.'" x2="'.($frameRight + 4).'" y2="'.$ty.'" stroke="#1e293b" stroke-width="0.9"/>';
            $ticksXml .= '<text x="'.($frameRight + 7).'" y="'.($ty + 3).'" text-anchor="start" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" fill="#334155">'.$yt['label'].'</text>';
        }

        // North Arrow (Top-Right inside frame)
        $nx = $frameRight - 48;
        $ny = $frameTop + 46;
        $northXml = '<g transform="translate('.$nx.','.$ny.')">'
            .'<text x="0" y="-12" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="14" font-weight="bold" fill="#0f172a">N</text>'
            .'<polygon points="0,-4 -15,36 0,25" fill="#0f172a" stroke="#0f172a" stroke-width="1"/>'
            .'<polygon points="0,-4 15,36 0,25" fill="#ffffff" stroke="#0f172a" stroke-width="1"/>'
            .'</g>';

        // Scale Bar (Bottom-Left inside frame: 7.5  0  7.5  15 km)
        $sx = $frameLeft + 34;
        $sy = $frameBottom - 26;
        $segW = 78;
        $scaleXml = '<g transform="translate('.$sx.','.$sy.')">'
            .'<text x="0" y="-8" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" fill="#0f172a">7.5</text>'
            .'<text x="'.$segW.'" y="-8" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" fill="#0f172a">0</text>'
            .'<text x="'.($segW * 2).'" y="-8" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" fill="#0f172a">7.5</text>'
            .'<text x="'.($segW * 3 + 4).'" y="-8" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" fill="#0f172a">15 km</text>'
            .'<rect x="0" y="0" width="'.$segW.'" height="7" fill="#0f172a" stroke="#0f172a" stroke-width="0.8"/>'
            .'<rect x="'.$segW.'" y="0" width="'.$segW.'" height="7" fill="#ffffff" stroke="#0f172a" stroke-width="0.8"/>'
            .'<rect x="'.($segW * 2).'" y="0" width="'.$segW.'" height="7" fill="#0f172a" stroke="#0f172a" stroke-width="0.8"/>'
            .'</g>';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$svgW.' '.$svgH.'" width="'.$svgW.'" height="'.$svgH.'">'
            .$frameXml
            .$ticksXml
            .$pathsXml
            .$kecBoundaryXml
            .$labelsXml
            .$northXml
            .$scaleXml
            .'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * Build West Java Inset Map SVG from public/geojson/indonesia-kabupaten.geojson with Indramayu highlighted.
     */
    private function buildWestJavaInsetSvg(): ?string
    {
        $geoPath = public_path('geojson/indonesia-kabupaten.geojson');
        if (! is_file($geoPath)) {
            return null;
        }

        $geo = json_decode((string) file_get_contents($geoPath), true);
        $features = $geo['features'] ?? [];
        if (empty($features)) {
            return null;
        }

        $jabarFeatures = [];
        $minLon = INF;
        $maxLon = -INF;
        $minLat = INF;
        $maxLat = -INF;

        foreach ($features as $f) {
            $props = $f['properties'] ?? [];
            $kdppum = (string) ($props['KDPPUM'] ?? '');
            $wadmpr = strtoupper((string) ($props['WADMPR'] ?? ''));

            if ($kdppum !== '32' && ! str_contains($wadmpr, 'JAWA BARAT')) {
                continue;
            }

            $jabarFeatures[] = $f;
            if (! empty($f['geometry'])) {
                $this->scanGeometryBounds($f['geometry'], $minLon, $maxLon, $minLat, $maxLat);
            }
        }

        if (empty($jabarFeatures) || ! is_finite($minLon)) {
            return null;
        }

        $svgW = 240.0;
        $svgH = 175.0;
        $pad = 10.0;
        $drawW = $svgW - ($pad * 2);
        $drawH = $svgH - ($pad * 2);

        $centerLat = ($minLat + $maxLat) / 2.0;
        $cosLat = cos(deg2rad($centerLat));
        $geoW = max(0.0001, ($maxLon - $minLon) * $cosLat);
        $geoH = max(0.0001, $maxLat - $minLat);

        $scale = min($drawW / $geoW, $drawH / $geoH);
        $renderedW = $geoW * $scale;
        $renderedH = $geoH * $scale;
        $offsetX = $pad + (($drawW - $renderedW) / 2.0);
        $offsetY = $pad + (($drawH - $renderedH) / 2.0);

        $project = static function (float $lon, float $lat) use ($minLon, $maxLat, $cosLat, $scale, $offsetX, $offsetY): array {
            $x = $offsetX + (($lon - $minLon) * $cosLat * $scale);
            $y = $offsetY + (($maxLat - $lat) * $scale);

            return [$x, $y];
        };

        $pathsXml = '';
        foreach ($jabarFeatures as $f) {
            $props = $f['properties'] ?? [];
            $kdpkab = (string) ($props['KDPKAB'] ?? '');
            $wadmkk = strtoupper((string) ($props['WADMKK'] ?? ''));
            $isIndramayu = ($kdpkab === '32.12') || str_contains($wadmkk, 'INDRAMAYU');

            $fill = $isIndramayu ? '#ec4899' : '#fef3c7';
            $stroke = $isIndramayu ? '#9d174d' : '#475569';
            $strokeWidth = $isIndramayu ? '0.9' : '0.6';

            $d = $this->geometryToSvgPath($f['geometry'], $project, $unusedCenters);
            if ($d !== '') {
                $pathsXml .= '<path d="'.$d.'" fill="'.$fill.'" stroke="'.$stroke.'" stroke-width="'.$strokeWidth.'" stroke-linejoin="round"/>';
            }
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$svgW.' '.$svgH.'" width="'.$svgW.'" height="'.$svgH.'">'
            .'<rect x="0" y="0" width="'.$svgW.'" height="'.$svgH.'" fill="#e2e8f0"/>'
            .$pathsXml
            .'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private function scanGeometryBounds(array $geometry, float &$minLon, float &$maxLon, float &$minLat, float &$maxLat): void
    {
        $type = $geometry['type'] ?? '';
        $coords = $geometry['coordinates'] ?? [];

        $scanRing = static function (array $ring) use (&$minLon, &$maxLon, &$minLat, &$maxLat): void {
            foreach ($ring as $pt) {
                if (! is_array($pt) || count($pt) < 2) {
                    continue;
                }
                $lon = (float) $pt[0];
                $lat = (float) $pt[1];
                if ($lon < $minLon) {
                    $minLon = $lon;
                }
                if ($lon > $maxLon) {
                    $maxLon = $lon;
                }
                if ($lat < $minLat) {
                    $minLat = $lat;
                }
                if ($lat > $maxLat) {
                    $maxLat = $lat;
                }
            }
        };

        if ($type === 'Polygon') {
            foreach ($coords as $ring) {
                $scanRing($ring);
            }
        } elseif ($type === 'MultiPolygon') {
            foreach ($coords as $polygon) {
                foreach ($polygon as $ring) {
                    $scanRing($ring);
                }
            }
        }
    }

    private function geometryToSvgPath(array $geometry, callable $project, ?array &$ringCenters = null): string
    {
        $type = $geometry['type'] ?? '';
        $coords = $geometry['coordinates'] ?? [];
        $ringCenters = [];
        $dParts = [];

        $buildRing = static function (array $ring, bool $recordCenter) use ($project, &$ringCenters): string {
            if (empty($ring)) {
                return '';
            }
            $cmds = [];
            $sumX = 0.0;
            $sumY = 0.0;
            $n = 0;

            foreach ($ring as $idx => $pt) {
                if (! is_array($pt) || count($pt) < 2) {
                    continue;
                }
                [$px, $py] = $project((float) $pt[0], (float) $pt[1]);
                $rx = round($px, 1);
                $ry = round($py, 1);
                $cmds[] = ($idx === 0 ? 'M' : 'L').$rx.','.$ry;
                if ($recordCenter) {
                    $sumX += $px;
                    $sumY += $py;
                    $n++;
                }
            }

            if ($recordCenter && $n > 0) {
                $ringCenters[] = [$sumX / $n, $sumY / $n];
            }

            return ! empty($cmds) ? implode(' ', $cmds).' Z' : '';
        };

        if ($type === 'Polygon') {
            foreach ($coords as $i => $ring) {
                $part = $buildRing($ring, $i === 0);
                if ($part !== '') {
                    $dParts[] = $part;
                }
            }
        } elseif ($type === 'MultiPolygon') {
            foreach ($coords as $polygon) {
                foreach ($polygon as $i => $ring) {
                    $part = $buildRing($ring, $i === 0);
                    if ($part !== '') {
                        $dParts[] = $part;
                    }
                }
            }
        }

        return implode(' ', $dParts);
    }
}

