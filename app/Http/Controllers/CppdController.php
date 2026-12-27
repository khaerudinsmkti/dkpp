<?php

namespace App\Http\Controllers;

use App\Models\Cppd;
use App\Models\CppdInitialStock;
use App\Services\IndramayuTerritoryService;
use App\Services\SimpleExcelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CppdController extends Controller
{
    /**
     * Display public CPPD monitoring page with interactive map, summary cards, and recipient list.
     */
    public function publicIndex(Request $request): Response
    {
        $yearsFromTransactions = Cppd::pluck('tanggal')
            ->map(fn ($d) => (int) Carbon::parse($d)->year)
            ->unique();
        $yearsFromInitialStock = CppdInitialStock::pluck('year');
        $availableYears = $yearsFromTransactions
            ->merge($yearsFromInitialStock)
            ->filter()
            ->map(fn ($y) => (int) $y)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        if (empty($availableYears)) {
            $availableYears = [(int) now()->year];
        }

        $requestedYear = $request->filled('year') ? (int) $request->query('year') : null;
        if ($requestedYear && ! in_array($requestedYear, $availableYears, true)) {
            $availableYears[] = $requestedYear;
            rsort($availableYears);
        }

        $defaultYear = $availableYears[0];
        $selectedYear = $requestedYear ?? $defaultYear;

        if (count($availableYears) === 1) {
            $availableYears[] = $selectedYear - 1;
            rsort($availableYears);
        }

        // Summary calculations
        $initialStockRecord = CppdInitialStock::where('year', $selectedYear)->first();
        $stokAwal = (float) ($initialStockRecord?->amount ?? 0);

        $totalPengadaan = (float) Cppd::whereYear('tanggal', $selectedYear)
            ->where('status', Cppd::STATUS_PENGADAAN)
            ->sum('jumlah');

        $totalPenyaluran = (float) Cppd::whereYear('tanggal', $selectedYear)
            ->where('status', Cppd::STATUS_PENYALURAN)
            ->sum('jumlah');

        $totalAddendum = (float) Cppd::whereYear('tanggal', $selectedYear)
            ->where('status', Cppd::STATUS_ADDENDUM)
            ->sum('jumlah');

        $stokAkhir = $stokAwal + $totalPengadaan + $totalAddendum - $totalPenyaluran;

        // Group penyaluran by kecamatan & desa for map markers and recipient list
        $penyaluranQuery = Cppd::whereYear('tanggal', $selectedYear)
            ->where('status', Cppd::STATUS_PENYALURAN)
            ->orderBy('tanggal', 'desc')
            ->get();

        $allCentroids = IndramayuTerritoryService::getCentroids();

        $recipientGroups = [];
        foreach ($penyaluranQuery as $row) {
            $kec = strtoupper(trim($row->kecamatan));
            $des = strtoupper(trim($row->desa));
            $key = $kec.'___'.$des;

            if (! isset($recipientGroups[$key])) {
                $coords = $allCentroids[$kec][$des] ?? null;

                $recipientGroups[$key] = [
                    'key' => $key,
                    'kecamatan' => $kec,
                    'desa' => $des,
                    'total_penyaluran' => 0.0,
                    'monthly_penyaluran' => array_fill(1, 12, 0.0),
                    'transaksi_count' => 0,
                    'latest_tanggal' => $row->tanggal->format('Y-m-d'),
                    'keterangan_list' => [],
                    'coordinates' => $coords,
                ];
            }

            $monthNum = (int) $row->tanggal->format('n');
            $recipientGroups[$key]['total_penyaluran'] = round($recipientGroups[$key]['total_penyaluran'] + (float) $row->jumlah, 2);
            $recipientGroups[$key]['monthly_penyaluran'][$monthNum] = round(
                $recipientGroups[$key]['monthly_penyaluran'][$monthNum] + (float) $row->jumlah,
                2
            );
            $recipientGroups[$key]['transaksi_count']++;
            if ($row->keterangan) {
                $recipientGroups[$key]['keterangan_list'][] = [
                    'tanggal' => $row->tanggal->format('Y-m-d'),
                    'jumlah' => (float) $row->jumlah,
                    'keterangan' => $row->keterangan,
                ];
            }
        }

        // Sort recipient villages descending by total penyaluran
        $recipientVillages = array_values($recipientGroups);
        usort($recipientVillages, fn ($a, $b) => $b['total_penyaluran'] <=> $a['total_penyaluran']);

        // Recent transactions log (all statuses)
        $recentTransactions = Cppd::whereYear('tanggal', $selectedYear)
            ->orderBy('tanggal', 'desc')
            ->limit(100)
            ->get()
            ->map(fn (Cppd $item) => [
                'id' => $item->id,
                'tanggal' => $item->tanggal->format('Y-m-d'),
                'status' => $item->status,
                'status_label' => Cppd::STATUSES[$item->status] ?? ucfirst($item->status),
                'kecamatan' => in_array($item->status, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true) ? '' : $item->kecamatan,
                'desa' => in_array($item->status, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true) ? '' : $item->desa,
                'jumlah' => (float) $item->jumlah,
                'keterangan' => $item->keterangan,
            ]);

        // Monthly penyaluran (January - December) grouped by year for multi-year chart comparison
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $monthlyPenyaluranByYear = [];
        foreach ($availableYears as $yr) {
            $monthlyPenyaluranByYear[$yr] = [];
            for ($m = 1; $m <= 12; $m++) {
                $monthlyPenyaluranByYear[$yr][$m] = [
                    'month' => $m,
                    'month_name' => $monthNames[$m],
                    'month_short' => mb_substr($monthNames[$m], 0, 3),
                    'total_penyaluran' => 0.0,
                    'transaksi_count' => 0,
                    'desa_keys' => [],
                ];
            }
        }

        $allPenyaluran = Cppd::where('status', Cppd::STATUS_PENYALURAN)->get();
        foreach ($allPenyaluran as $row) {
            $yr = (int) $row->tanggal->format('Y');
            $mo = (int) $row->tanggal->format('n');
            if (! isset($monthlyPenyaluranByYear[$yr][$mo])) {
                continue;
            }
            $kec = strtoupper(trim($row->kecamatan));
            $des = strtoupper(trim($row->desa));
            $monthlyPenyaluranByYear[$yr][$mo]['total_penyaluran'] = round(
                $monthlyPenyaluranByYear[$yr][$mo]['total_penyaluran'] + (float) $row->jumlah,
                2
            );
            $monthlyPenyaluranByYear[$yr][$mo]['transaksi_count']++;
            $monthlyPenyaluranByYear[$yr][$mo]['desa_keys'][$kec.'___'.$des] = true;
        }

        foreach ($monthlyPenyaluranByYear as $yr => $months) {
            $formattedMonths = [];
            foreach ($months as $mData) {
                $formattedMonths[] = [
                    'month' => $mData['month'],
                    'month_name' => $mData['month_name'],
                    'month_short' => $mData['month_short'],
                    'total_penyaluran' => $mData['total_penyaluran'],
                    'transaksi_count' => $mData['transaksi_count'],
                    'desa_count' => count($mData['desa_keys']),
                ];
            }
            $monthlyPenyaluranByYear[$yr] = $formattedMonths;
        }

        return Inertia::render('cppd', [
            'selectedYear' => $selectedYear,
            'availableYears' => $availableYears,
            'summary' => [
                'stok_awal' => $stokAwal,
                'total_pengadaan' => $totalPengadaan,
                'total_penyaluran' => $totalPenyaluran,
                'total_addendum' => $totalAddendum,
                'stok_akhir' => $stokAkhir,
                'initial_stock_note' => $initialStockRecord?->keterangan,
            ],
            'recipientVillages' => $recipientVillages,
            'recentTransactions' => $recentTransactions,
            'monthlyPenyaluranByYear' => $monthlyPenyaluranByYear,
            'territory' => [
                'kecamatanList' => IndramayuTerritoryService::getKecamatanList(),
                'desaByKecamatan' => IndramayuTerritoryService::getDesaByKecamatan(),
            ],
        ]);
    }

    /**
     * Display admin CPPD CRUD management panel.
     */
    public function index(Request $request): Response
    {
        $yearsFromTransactions = Cppd::pluck('tanggal')
            ->map(fn ($d) => (int) Carbon::parse($d)->year)
            ->unique();
        $yearsFromInitialStock = CppdInitialStock::pluck('year');
        $availableYears = $yearsFromTransactions
            ->merge($yearsFromInitialStock)
            ->filter()
            ->map(fn ($y) => (int) $y)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        if (empty($availableYears)) {
            $availableYears = [(int) now()->year];
        }

        $requestedYear = $request->filled('year') ? (int) $request->query('year') : null;
        if ($requestedYear && ! in_array($requestedYear, $availableYears, true)) {
            $availableYears[] = $requestedYear;
            rsort($availableYears);
        }

        $defaultYear = $availableYears[0];
        $selectedYear = $requestedYear ?? $defaultYear;

        if (count($availableYears) === 1) {
            $availableYears[] = $selectedYear - 1;
            rsort($availableYears);
        }

        $selectedStatus = $request->query('status');
        $selectedKecamatan = $request->query('kecamatan');
        $search = trim((string) $request->query('search', ''));

        // Query transactions
        $query = Cppd::with('createdBy:id,name');

        if ($selectedYear) {
            $query->whereYear('tanggal', $selectedYear);
        }

        if ($selectedStatus && in_array($selectedStatus, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_PENYALURAN, Cppd::STATUS_ADDENDUM], true)) {
            $query->where('status', $selectedStatus);
        }

        if ($selectedKecamatan) {
            $query->where('kecamatan', strtoupper($selectedKecamatan));
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('desa', 'like', "%{$search}%")
                    ->orWhere('kecamatan', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%")
                    ->orWhere('jumlah', 'like', "%{$search}%");
            });
        }

        $records = $query->orderBy('tanggal', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Cppd $item) => [
                'id' => $item->id,
                'tanggal' => $item->tanggal->format('Y-m-d'),
                'status' => $item->status,
                'status_label' => Cppd::STATUSES[$item->status] ?? ucfirst($item->status),
                'kecamatan' => in_array($item->status, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true) ? '' : $item->kecamatan,
                'desa' => in_array($item->status, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true) ? '' : $item->desa,
                'jumlah' => (float) $item->jumlah,
                'keterangan' => $item->keterangan,
                'created_by_name' => $item->createdBy?->name,
                'created_at' => $item->created_at?->format('d/m/Y H:i'),
            ]);

        // Initial stock for selected year
        $initialStockRecord = CppdInitialStock::where('year', $selectedYear)->first();
        $stokAwal = (float) ($initialStockRecord?->amount ?? 0);

        // Summaries for selected year
        $totalPengadaan = (float) Cppd::whereYear('tanggal', $selectedYear)
            ->where('status', Cppd::STATUS_PENGADAAN)
            ->sum('jumlah');

        $totalPenyaluran = (float) Cppd::whereYear('tanggal', $selectedYear)
            ->where('status', Cppd::STATUS_PENYALURAN)
            ->sum('jumlah');

        $totalAddendum = (float) Cppd::whereYear('tanggal', $selectedYear)
            ->where('status', Cppd::STATUS_ADDENDUM)
            ->sum('jumlah');

        $stokAkhir = $stokAwal + $totalPengadaan + $totalAddendum - $totalPenyaluran;

        return Inertia::render('cppd/index', [
            'records' => $records,
            'selectedYear' => $selectedYear,
            'availableYears' => $availableYears,
            'filters' => [
                'status' => $selectedStatus,
                'kecamatan' => $selectedKecamatan,
                'search' => $search,
            ],
            'summary' => [
                'stok_awal' => $stokAwal,
                'total_pengadaan' => $totalPengadaan,
                'total_penyaluran' => $totalPenyaluran,
                'total_addendum' => $totalAddendum,
                'stok_akhir' => $stokAkhir,
            ],
            'initialStock' => $initialStockRecord ? [
                'id' => $initialStockRecord->id,
                'year' => $initialStockRecord->year,
                'amount' => (float) $initialStockRecord->amount,
                'keterangan' => $initialStockRecord->keterangan,
            ] : null,
            'territory' => [
                'kecamatanList' => IndramayuTerritoryService::getKecamatanList(),
                'desaByKecamatan' => IndramayuTerritoryService::getDesaByKecamatan(),
            ],
            'statuses' => Cppd::STATUSES,
        ]);
    }

    /**
     * Store a newly created CPPD record.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'status' => ['required', 'string', 'in:pengadaan,penyaluran,addendum'],
            'kecamatan' => ['required_if:status,penyaluran', 'nullable', 'string', 'max:100'],
            'desa' => ['required_if:status,penyaluran', 'nullable', 'string', 'max:100'],
            'jumlah' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $normalizedStatus = Cppd::normalizeStatus($validated['status']);
        $isKabupatenLevel = in_array($normalizedStatus, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true);
        $validated['status'] = $normalizedStatus;
        $validated['kecamatan'] = $isKabupatenLevel
            ? ''
            : strtoupper(trim((string) ($validated['kecamatan'] ?? '')));
        $validated['desa'] = $isKabupatenLevel
            ? ''
            : strtoupper(trim((string) ($validated['desa'] ?? '')));
        $validated['created_by'] = Auth::id();

        Cppd::create($validated);

        return redirect()->back()->with('success', 'Data CPPD berhasil ditambahkan.');
    }

    /**
     * Update an existing CPPD record.
     */
    public function update(Request $request, Cppd $cppd): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'status' => ['required', 'string', 'in:pengadaan,penyaluran,addendum'],
            'kecamatan' => ['required_if:status,penyaluran', 'nullable', 'string', 'max:100'],
            'desa' => ['required_if:status,penyaluran', 'nullable', 'string', 'max:100'],
            'jumlah' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $normalizedStatus = Cppd::normalizeStatus($validated['status']);
        $isKabupatenLevel = in_array($normalizedStatus, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true);
        $validated['status'] = $normalizedStatus;
        $validated['kecamatan'] = $isKabupatenLevel
            ? ''
            : strtoupper(trim((string) ($validated['kecamatan'] ?? '')));
        $validated['desa'] = $isKabupatenLevel
            ? ''
            : strtoupper(trim((string) ($validated['desa'] ?? '')));

        $cppd->update($validated);

        return redirect()->back()->with('success', 'Data CPPD berhasil diperbarui.');
    }

    /**
     * Delete an existing CPPD record.
     */
    public function destroy(Cppd $cppd): RedirectResponse
    {
        $cppd->delete();

        return redirect()->back()->with('success', 'Data CPPD berhasil dihapus.');
    }

    /**
     * Set or update initial stock for a specific year.
     */
    public function setInitialStock(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2099'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        CppdInitialStock::updateOrCreate(
            ['year' => (int) $validated['year']],
            [
                'amount' => $validated['amount'],
                'keterangan' => $validated['keterangan'] ?? null,
                'created_by' => Auth::id(),
            ]
        );

        return redirect()->back()->with('success', 'Stok awal tahun '.$validated['year'].' berhasil disimpan.');
    }

    /**
     * Export CPPD transactions history or monthly village matrix to Excel (.xlsx) for a given year.
     */
    public function exportExcel(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $year = (int) $request->query('year', now()->year);
        $tab = (string) $request->query('tab', 'history');
        $periodMode = (string) $request->query('period', 'default');
        if (! in_array($periodMode, ['default', 'triwulan', 'semester'], true)) {
            $periodMode = 'default';
        }

        $initialStockRecord = CppdInitialStock::where('year', $year)->first();
        $stokAwal = (float) ($initialStockRecord?->amount ?? 0);

        $totalPengadaan = (float) Cppd::whereYear('tanggal', $year)
            ->where('status', Cppd::STATUS_PENGADAAN)
            ->sum('jumlah');

        $totalPenyaluran = (float) Cppd::whereYear('tanggal', $year)
            ->where('status', Cppd::STATUS_PENYALURAN)
            ->sum('jumlah');

        $totalAddendum = (float) Cppd::whereYear('tanggal', $year)
            ->where('status', Cppd::STATUS_ADDENDUM)
            ->sum('jumlah');

        $stokAkhir = $stokAwal + $totalPengadaan + $totalAddendum - $totalPenyaluran;

        $summary = [
            'stok_awal' => $stokAwal,
            'total_pengadaan' => $totalPengadaan,
            'total_penyaluran' => $totalPenyaluran,
            'total_addendum' => $totalAddendum,
            'stok_akhir' => $stokAkhir,
        ];

        if ($tab === 'monthly') {
            $penyaluranRows = Cppd::whereYear('tanggal', $year)
                ->where('status', Cppd::STATUS_PENYALURAN)
                ->orderBy('tanggal', 'desc')
                ->get();

            $groups = [];
            foreach ($penyaluranRows as $row) {
                $kec = strtoupper(trim($row->kecamatan));
                $des = strtoupper(trim($row->desa));
                $key = $kec.'___'.$des;

                if (! isset($groups[$key])) {
                    $groups[$key] = [
                        'kecamatan' => $kec,
                        'desa' => $des,
                        'total_penyaluran' => 0.0,
                        'monthly_penyaluran' => array_fill(1, 12, 0.0),
                    ];
                }

                $m = (int) $row->tanggal->format('n');
                $groups[$key]['total_penyaluran'] = round($groups[$key]['total_penyaluran'] + (float) $row->jumlah, 2);
                $groups[$key]['monthly_penyaluran'][$m] = round($groups[$key]['monthly_penyaluran'][$m] + (float) $row->jumlah, 2);
            }

            $villages = array_values($groups);
            usort($villages, fn ($a, $b) => $b['total_penyaluran'] <=> $a['total_penyaluran']);

            $xlsx = $excelService->exportCppdMonthlyXlsx($villages, $year, $summary, $periodMode);
            $periodSuffix = $periodMode !== 'default' ? '_'.ucfirst($periodMode) : '';
            $filename = "Penyaluran_CPPD_Bulanan{$periodSuffix}_Indramayu_{$year}.xlsx";

            return response($xlsx, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        $transactions = Cppd::whereYear('tanggal', $year)
            ->orderBy('tanggal', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn (Cppd $item) => [
                'id' => $item->id,
                'tanggal' => $item->tanggal->format('Y-m-d'),
                'status' => $item->status,
                'status_label' => Cppd::STATUSES[$item->status] ?? ucfirst($item->status),
                'kecamatan' => in_array($item->status, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true) ? '' : $item->kecamatan,
                'desa' => in_array($item->status, [Cppd::STATUS_PENGADAAN, Cppd::STATUS_ADDENDUM], true) ? '' : $item->desa,
                'jumlah' => (float) $item->jumlah,
                'keterangan' => $item->keterangan,
            ])
            ->all();

        $xlsx = $excelService->exportCppdXlsx($transactions, $year, $summary);
        $filename = "Riwayat_Transaksi_CPPD_Indramayu_{$year}.xlsx";

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
