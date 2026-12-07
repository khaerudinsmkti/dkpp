<?php

namespace App\Http\Controllers;

use App\Models\GpmActivity;
use App\Services\IndramayuTerritoryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class GpmController extends Controller
{
    /**
     * Public GPM page: interactive map, monthly chart, KPI summary, and searchable list with photo gallery.
     */
    public function publicIndex(Request $request): Response
    {
        $availableYears = GpmActivity::pluck('tanggal_pelaksanaan')
            ->map(fn ($d) => (int) Carbon::parse($d)->year)
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $currentYear = (int) now('Asia/Jakarta')->year;
        if (! in_array($currentYear, $availableYears, true)) {
            $availableYears[] = $currentYear;
            rsort($availableYears);
        }

        $requestedYear = $request->filled('year') ? (int) $request->query('year') : null;
        if ($requestedYear && ! in_array($requestedYear, $availableYears, true)) {
            $availableYears[] = $requestedYear;
            rsort($availableYears);
        }

        $selectedYear = $requestedYear ?? $availableYears[0];

        $allCentroids = IndramayuTerritoryService::getCentroids();

        $activitiesQuery = GpmActivity::whereYear('tanggal_pelaksanaan', $selectedYear)
            ->orderByDesc('tanggal_pelaksanaan')
            ->orderByDesc('id')
            ->get();

        $activities = $activitiesQuery->map(function (GpmActivity $item) use ($allCentroids): array {
            $kecUpper = strtoupper(trim($item->kecamatan));
            $desUpper = strtoupper(trim($item->desa));
            $fallback = $allCentroids[$kecUpper][$desUpper] ?? null;

            $lat = $item->latitude !== null ? (float) $item->latitude : ($fallback['lat'] ?? null);
            $lon = $item->longitude !== null ? (float) $item->longitude : ($fallback['lon'] ?? null);

            return [
                'id' => $item->id,
                'nama_kegiatan' => $item->nama_kegiatan,
                'tanggal_pelaksanaan' => $item->tanggal_pelaksanaan->format('Y-m-d'),
                'tanggal_formatted' => $item->tanggal_pelaksanaan->translatedFormat('d F Y'),
                'bulan' => (int) $item->tanggal_pelaksanaan->format('n'),
                'kecamatan' => $item->kecamatan,
                'desa' => $item->desa,
                'latitude' => $lat,
                'longitude' => $lon,
                'has_exact_coords' => $item->latitude !== null && $item->longitude !== null,
                'sumber_dana' => $item->sumber_dana ?: '-',
                'keterangan' => $item->keterangan,
                'dokumentasi' => $item->getDokumentasiList(),
            ];
        })->values();

        // Monthly chart data across available years (Jan - Dec)
        $monthNames = [
            1 => ['Januari', 'Jan'],
            2 => ['Februari', 'Feb'],
            3 => ['Maret', 'Mar'],
            4 => ['April', 'Apr'],
            5 => ['Mei', 'Mei'],
            6 => ['Juni', 'Jun'],
            7 => ['Juli', 'Jul'],
            8 => ['Agustus', 'Agu'],
            9 => ['September', 'Sep'],
            10 => ['Oktober', 'Okt'],
            11 => ['November', 'Nov'],
            12 => ['Desember', 'Des'],
        ];

        $monthlyByYear = [];
        $allActivitiesForChart = GpmActivity::whereIn(\DB::raw('YEAR(tanggal_pelaksanaan)'), $availableYears)
            ->get(['tanggal_pelaksanaan', 'kecamatan', 'desa']);

        foreach ($availableYears as $yr) {
            $byMonth = [];
            for ($m = 1; $m <= 12; $m++) {
                $byMonth[$m] = [
                    'month' => $m,
                    'month_name' => $monthNames[$m][0],
                    'month_short' => $monthNames[$m][1],
                    'total_kegiatan' => 0,
                    'desa_set' => [],
                    'kecamatan_set' => [],
                ];
            }

            foreach ($allActivitiesForChart as $row) {
                if ((int) $row->tanggal_pelaksanaan->year !== (int) $yr) {
                    continue;
                }
                $m = (int) $row->tanggal_pelaksanaan->format('n');
                $byMonth[$m]['total_kegiatan']++;
                $byMonth[$m]['desa_set'][strtoupper(trim($row->kecamatan)).'_'.strtoupper(trim($row->desa))] = true;
                $byMonth[$m]['kecamatan_set'][strtoupper(trim($row->kecamatan))] = true;
            }

            $monthlyByYear[$yr] = array_values(array_map(fn ($item) => [
                'month' => $item['month'],
                'month_name' => $item['month_name'],
                'month_short' => $item['month_short'],
                'total_kegiatan' => $item['total_kegiatan'],
                'desa_count' => count($item['desa_set']),
                'kecamatan_count' => count($item['kecamatan_set']),
            ], $byMonth));
        }

        // Summary KPIs
        $kecamatanSet = [];
        $desaSet = [];
        $sumberDanaCounts = [];
        $totalPhotos = 0;

        foreach ($activities as $act) {
            $kecamatanSet[strtoupper($act['kecamatan'])] = true;
            $desaSet[strtoupper($act['kecamatan']).'_'.strtoupper($act['desa'])] = true;
            $sd = $act['sumber_dana'] ?: 'Lainnya';
            $sumberDanaCounts[$sd] = ($sumberDanaCounts[$sd] ?? 0) + 1;
            $totalPhotos += count($act['dokumentasi']);
        }
        arsort($sumberDanaCounts);

        return Inertia::render('gpm', [
            'selectedYear' => $selectedYear,
            'availableYears' => $availableYears,
            'summary' => [
                'total_kegiatan' => $activities->count(),
                'total_kecamatan' => count($kecamatanSet),
                'total_desa' => count($desaSet),
                'total_foto' => $totalPhotos,
                'sumber_dana_breakdown' => collect($sumberDanaCounts)
                    ->map(fn ($count, $name) => ['name' => $name, 'count' => $count])
                    ->values()
                    ->all(),
            ],
            'activities' => $activities,
            'monthlyByYear' => $monthlyByYear,
            'territory' => [
                'kecamatanList' => IndramayuTerritoryService::getKecamatanList(),
                'desaByKecamatan' => IndramayuTerritoryService::getDesaByKecamatan(),
            ],
        ]);
    }

    /**
     * Admin GPM management page.
     */
    public function adminIndex(): Response
    {
        $activities = GpmActivity::with('creator')
            ->orderByDesc('tanggal_pelaksanaan')
            ->orderByDesc('id')
            ->get()
            ->map(fn (GpmActivity $item) => [
                'id' => $item->id,
                'nama_kegiatan' => $item->nama_kegiatan,
                'tanggal_pelaksanaan' => $item->tanggal_pelaksanaan->format('Y-m-d'),
                'tanggal_formatted' => $item->tanggal_pelaksanaan->translatedFormat('d M Y'),
                'kecamatan' => $item->kecamatan,
                'desa' => $item->desa,
                'latitude' => $item->latitude,
                'longitude' => $item->longitude,
                'sumber_dana' => $item->sumber_dana ?? '',
                'keterangan' => $item->keterangan ?? '',
                'dokumentasi' => $item->getDokumentasiList(),
                'creator_name' => $item->creator?->name ?? '-',
            ])
            ->values();

        $currentYear = (int) now('Asia/Jakarta')->year;
        $thisYearCount = GpmActivity::whereYear('tanggal_pelaksanaan', $currentYear)->count();
        $totalKecamatan = GpmActivity::distinct('kecamatan')->count('kecamatan');
        $totalDesa = GpmActivity::selectRaw('COUNT(DISTINCT CONCAT(kecamatan, "|", desa)) as cnt')->value('cnt') ?? 0;

        return Inertia::render('gpm-admin/index', [
            'activities' => $activities,
            'sumberDanaOptions' => GpmActivity::SUMBER_DANA_OPTIONS,
            'territory' => [
                'kecamatanList' => IndramayuTerritoryService::getKecamatanList(),
                'desaByKecamatan' => IndramayuTerritoryService::getDesaByKecamatan(),
                'centroids' => IndramayuTerritoryService::getCentroids(),
            ],
            'statistics' => [
                'total_kegiatan' => $activities->count(),
                'tahun_ini' => $thisYearCount,
                'tahun_berjalan' => $currentYear,
                'total_kecamatan' => (int) $totalKecamatan,
                'total_desa' => (int) $totalDesa,
            ],
        ]);
    }

    /**
     * Store a new GPM activity with multiple documentation photos.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nama_kegiatan' => ['required', 'string', 'max:255'],
            'tanggal_pelaksanaan' => ['required', 'date'],
            'kecamatan' => ['required', 'string', 'max:120'],
            'desa' => ['required', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'sumber_dana' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:5000'],
            'dokumentasi' => ['nullable', 'array', 'max:15'],
            'dokumentasi.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $storedPaths = [];
        if ($request->hasFile('dokumentasi')) {
            foreach ($request->file('dokumentasi') as $file) {
                if ($file && $file->isValid()) {
                    $storedPaths[] = $file->store('gpm', 'public');
                }
            }
        }

        GpmActivity::create([
            'nama_kegiatan' => trim($validated['nama_kegiatan']),
            'tanggal_pelaksanaan' => $validated['tanggal_pelaksanaan'],
            'kecamatan' => trim($validated['kecamatan']),
            'desa' => trim($validated['desa']),
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'sumber_dana' => trim((string) ($validated['sumber_dana'] ?? '')) ?: null,
            'keterangan' => trim((string) ($validated['keterangan'] ?? '')) ?: null,
            'dokumentasi' => $storedPaths,
            'created_by' => $request->user()?->id,
        ]);

        return back()->with('success', 'Data kegiatan Gerakan Pangan Murah (GPM) berhasil ditambahkan.');
    }

    /**
     * Update an existing GPM activity and manage its documentation photos.
     */
    public function update(Request $request, GpmActivity $gpm): RedirectResponse
    {
        $validated = $request->validate([
            'nama_kegiatan' => ['required', 'string', 'max:255'],
            'tanggal_pelaksanaan' => ['required', 'date'],
            'kecamatan' => ['required', 'string', 'max:120'],
            'desa' => ['required', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'sumber_dana' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:5000'],
            'removed_photos' => ['nullable', 'array'],
            'removed_photos.*' => ['string'],
            'dokumentasi' => ['nullable', 'array', 'max:15'],
            'dokumentasi.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $currentPaths = is_array($gpm->dokumentasi) ? $gpm->dokumentasi : [];
        $removedPhotos = is_array($validated['removed_photos'] ?? null) ? $validated['removed_photos'] : [];

        $remainingPaths = [];
        foreach ($currentPaths as $path) {
            if (in_array($path, $removedPhotos, true)) {
                Storage::disk('public')->delete($path);
            } else {
                $remainingPaths[] = $path;
            }
        }

        if ($request->hasFile('dokumentasi')) {
            foreach ($request->file('dokumentasi') as $file) {
                if ($file && $file->isValid()) {
                    $remainingPaths[] = $file->store('gpm', 'public');
                }
            }
        }

        $gpm->update([
            'nama_kegiatan' => trim($validated['nama_kegiatan']),
            'tanggal_pelaksanaan' => $validated['tanggal_pelaksanaan'],
            'kecamatan' => trim($validated['kecamatan']),
            'desa' => trim($validated['desa']),
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'sumber_dana' => trim((string) ($validated['sumber_dana'] ?? '')) ?: null,
            'keterangan' => trim((string) ($validated['keterangan'] ?? '')) ?: null,
            'dokumentasi' => array_values($remainingPaths),
        ]);

        return back()->with('success', 'Data kegiatan Gerakan Pangan Murah (GPM) berhasil diperbarui.');
    }

    /**
     * Delete a GPM activity and its stored documentation files.
     */
    public function destroy(GpmActivity $gpm): RedirectResponse
    {
        $paths = is_array($gpm->dokumentasi) ? $gpm->dokumentasi : [];
        foreach ($paths as $path) {
            if (is_string($path) && trim($path) !== '') {
                Storage::disk('public')->delete($path);
            }
        }

        $gpm->delete();

        return back()->with('success', 'Data kegiatan Gerakan Pangan Murah (GPM) berhasil dihapus.');
    }

    /**
     * Download PDF report of GPM activities (supports active filters).
     */
    public function downloadPdf(Request $request): SymfonyResponse
    {
        $year = $request->query('year');
        $kecamatan = trim((string) $request->query('kecamatan', ''));
        $month = trim((string) $request->query('month', ''));
        $sumberDana = trim((string) $request->query('sumber_dana', ''));
        $search = trim((string) $request->query('search', ''));

        $query = GpmActivity::query()
            ->orderByDesc('tanggal_pelaksanaan')
            ->orderByDesc('id');

        $filterParts = [];

        if ($year && $year !== 'ALL' && is_numeric($year)) {
            $query->whereYear('tanggal_pelaksanaan', (int) $year);
            $filterParts[] = 'Tahun '.(int) $year;
        } else {
            $filterParts[] = 'Semua Tahun';
        }

        if ($kecamatan !== '' && $kecamatan !== 'ALL') {
            $query->whereRaw('UPPER(kecamatan) = ?', [strtoupper($kecamatan)]);
            $filterParts[] = 'Kec. '.$kecamatan;
        }

        if ($month !== '' && $month !== 'ALL' && is_numeric($month)) {
            $query->whereMonth('tanggal_pelaksanaan', (int) $month);
            $monthLabel = Carbon::createFromDate(2026, (int) $month, 1)->translatedFormat('F');
            $filterParts[] = 'Bulan '.$monthLabel;
        }

        if ($sumberDana !== '' && $sumberDana !== 'ALL') {
            $query->where('sumber_dana', $sumberDana);
            $filterParts[] = 'Sumber Dana: '.$sumberDana;
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('nama_kegiatan', 'like', $like)
                    ->orWhere('desa', 'like', $like)
                    ->orWhere('kecamatan', 'like', $like)
                    ->orWhere('sumber_dana', 'like', $like)
                    ->orWhere('keterangan', 'like', $like);
            });
            $filterParts[] = 'Cari: "'.$search.'"';
        }

        $rows = $query->get();

        $kecamatanSet = [];
        $desaSet = [];

        $activities = $rows->map(function (GpmActivity $item) use (&$kecamatanSet, &$desaSet): array {
            $kecamatanSet[strtoupper($item->kecamatan)] = true;
            $desaSet[strtoupper($item->kecamatan).'_'.strtoupper($item->desa)] = true;

            return [
                'nama_kegiatan' => $item->nama_kegiatan,
                'tanggal_formatted' => $item->tanggal_pelaksanaan->translatedFormat('d M Y'),
                'kecamatan' => $item->kecamatan,
                'desa' => $item->desa,
                'latitude' => $item->latitude,
                'longitude' => $item->longitude,
                'sumber_dana' => $item->sumber_dana ?: '-',
                'keterangan' => $item->keterangan,
            ];
        })->all();

        $logoDataUri = null;
        $logoPath = storage_path('app/public/indramayu_logo.png');
        if (is_file($logoPath)) {
            $logoDataUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath));
        }

        $pdf = Pdf::loadView('pdf.gpm-report', [
            'logoDataUri' => $logoDataUri,
            'filterSummary' => implode(' • ', $filterParts),
            'printedAt' => now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB',
            'summary' => [
                'total_kegiatan' => count($activities),
                'total_kecamatan' => count($kecamatanSet),
                'total_desa' => count($desaSet),
            ],
            'activities' => $activities,
        ])->setPaper('a4', 'portrait');

        $suffix = ($year && $year !== 'ALL') ? (string) $year : 'Semua_Tahun';

        return $pdf->stream("Laporan_GPM_Indramayu_{$suffix}.pdf");
    }

    /**
     * Serve Indramayu kecamatan GeoJSON boundaries for the GPM map.
     */
    public function kecamatanGeoJson(): SymfonyResponse
    {
        $path = storage_path('peta/indramayu_kecamatan.json');

        if (! is_file($path)) {
            abort(404, 'File batas wilayah kecamatan tidak ditemukan.');
        }

        return response()->file($path, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
