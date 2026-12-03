<?php

namespace App\Http\Controllers;

use App\Models\RealisasiAnggaranLock;
use App\Models\RealisasiSubKegiatan;
use App\Models\SppdCetakMamin;
use App\Models\SppdDpa;
use App\Models\SppdPejabat;
use App\Models\SppdSubKegiatan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CetakMaminController extends Controller
{
    private static function formatIndoDate(string|\DateTimeInterface $date): string
    {
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $c = Carbon::parse($date);

        return $c->day.' '.($bulan[$c->month] ?? $c->format('F')).' '.$c->year;
    }

    /**
     * Normalisasi kode rekening per segmen titik (menghapus nol di depan)
     * agar "5.1.02.01.001.00026" cocok dengan "5.1.02.01.01.0026".
     */
    private static function normalizeKodeRekening(string $kode): string
    {
        $clean = preg_replace('/[^0-9.]/', '', trim($kode)) ?? '';
        if ($clean === '') {
            return '';
        }

        $parts = array_map(
            fn (string $seg): string => (string) ((int) $seg),
            array_filter(explode('.', $clean), fn (string $s) => $s !== '')
        );

        return implode('.', $parts);
    }

    /**
     * Ambil daftar RealisasiSubKegiatan dari Anggaran Murni / Perubahan yang sedang dibuka (tidak dikunci).
     * Jika pada tahun yang sama Murni dan Perubahan sama-sama tidak dikunci, prioritaskan Perubahan.
     *
     * @return array<string, RealisasiSubKegiatan> keyed by "{kode_sub_kegiatan}|{tahun_anggaran}"
     */
    private static function getUnlockedRealisasiSubKegiatans(): array
    {
        $locks = RealisasiAnggaranLock::all()->keyBy('tahun_anggaran');
        $rkaSubs = RealisasiSubKegiatan::with(['rekenings.bulanans'])
            ->orderByDesc('tahun_anggaran')
            ->orderBy('kode_sub_kegiatan')
            ->get();

        $chosen = [];
        foreach ($rkaSubs as $rka) {
            $kodeSub = trim((string) $rka->kode_sub_kegiatan);
            $tahun = (int) $rka->tahun_anggaran;
            if ($kodeSub === '') {
                continue;
            }

            $jenisAnggaran = strtolower((string) ($rka->jenis_anggaran ?? 'murni'));
            $lock = $locks->get($tahun);
            $isMurniLocked = (bool) ($lock?->is_murni_locked ?? false);
            $isPerubahanLocked = (bool) ($lock?->is_perubahan_locked ?? false);

            if ($jenisAnggaran === 'perubahan' && $isPerubahanLocked) {
                continue;
            }
            if ($jenisAnggaran !== 'perubahan' && $isMurniLocked) {
                continue;
            }

            $pairKey = "{$kodeSub}|{$tahun}";
            if (! isset($chosen[$pairKey]) || $jenisAnggaran === 'perubahan') {
                $chosen[$pairKey] = $rka;
            }
        }

        return $chosen;
    }

    /**
     * Hitung peta pagu & sisa anggaran per (sub_kegiatan_id, tahun_anggaran, jenis)
     * dari Anggaran Murni / Perubahan yang sedang dibuka (tidak dikunci).
     *
     * @return array<string, array{pagu: float, realisasi_rka: float, terpakai_sptjb: float, total_terpakai: float, sisa_anggaran: float, kode_rekening_rka: string, jenis_anggaran: string, tahun_anggaran: int}>
     */
    private static function buildBudgetMap(?int $excludeCetakMaminId = null): array
    {
        $jenisMap = SppdCetakMamin::jenisOptions();
        $normalizedTargetByJenis = [];
        foreach ($jenisMap as $jenisKey => $meta) {
            $normalizedTargetByJenis[$jenisKey] = self::normalizeKodeRekening($meta['kode_rekening']);
        }

        $sppdSubKegiatans = SppdSubKegiatan::all();
        $sppdSubByKode = [];
        foreach ($sppdSubKegiatans as $sk) {
            $kodeClean = trim((string) $sk->kode_sub_kegiatan);
            if ($kodeClean !== '') {
                $sppdSubByKode[$kodeClean][] = $sk->id;
            }
        }

        // Akumulasi SPTJB Cetak & Mamin yang sudah tersimpan per (sub_kegiatan_id, tahun_anggaran, jenis)
        $existingQuery = SppdCetakMamin::with('dpa');
        if ($excludeCetakMaminId !== null) {
            $existingQuery->where('id', '!=', $excludeCetakMaminId);
        }
        $existingByKey = [];
        foreach ($existingQuery->get() as $rec) {
            $tahun = (int) ($rec->dpa?->tahun_anggaran ?: ($rec->created_at?->year ?? date('Y')));
            $key = "{$rec->sub_kegiatan_id}|{$tahun}|{$rec->jenis}";
            $existingByKey[$key] = ($existingByKey[$key] ?? 0.0) + (float) $rec->jumlah;
        }

        $chosenRka = self::getUnlockedRealisasiSubKegiatans();

        $budgetMap = [];
        foreach ($chosenRka as $rka) {
            $kodeSub = trim((string) $rka->kode_sub_kegiatan);
            $tahun = (int) $rka->tahun_anggaran;
            if (! isset($sppdSubByKode[$kodeSub])) {
                continue;
            }
            $jenisAnggaran = strtolower((string) ($rka->jenis_anggaran ?? 'murni'));

            foreach ($normalizedTargetByJenis as $jenisKey => $targetNorm) {
                $matchedRek = $rka->rekenings->first(
                    fn ($rek) => self::normalizeKodeRekening((string) $rek->kode_rekening) === $targetNorm
                );
                if (! $matchedRek) {
                    continue;
                }

                $pagu = (float) $matchedRek->pagu_anggaran;
                $realisasiRka = (float) $matchedRek->bulanans->sum('realisasi');

                foreach ($sppdSubByKode[$kodeSub] as $sppdSubId) {
                    $key = "{$sppdSubId}|{$tahun}|{$jenisKey}";
                    $terpakaiSptjb = (float) ($existingByKey[$key] ?? 0.0);
                    $totalTerpakai = $realisasiRka + $terpakaiSptjb;
                    $sisa = $pagu - $totalTerpakai;

                    $info = [
                        'pagu' => $pagu,
                        'realisasi_rka' => $realisasiRka,
                        'terpakai_sptjb' => $terpakaiSptjb,
                        'total_terpakai' => $totalTerpakai,
                        'sisa_anggaran' => $sisa,
                        'kode_rekening_rka' => (string) $matchedRek->kode_rekening,
                        'jenis_anggaran' => $jenisAnggaran,
                        'tahun_anggaran' => $tahun,
                    ];

                    $budgetMap[$key] = $info;

                    $latestKey = "{$sppdSubId}|LATEST|{$jenisKey}";
                    if (! isset($budgetMap[$latestKey]) || $tahun > $budgetMap[$latestKey]['tahun_anggaran']) {
                        $budgetMap[$latestKey] = $info;
                    }
                }
            }
        }

        return $budgetMap;
    }

    /**
     * Cek informasi anggaran untuk 1 kombinasi (sub_kegiatan_id, dpa_id, jenis).
     *
     * @return array{pagu: float, realisasi_rka: float, terpakai_sptjb: float, total_terpakai: float, sisa_anggaran: float, kode_rekening_rka: string, jenis_anggaran: string, tahun_anggaran: int}|null
     */
    private static function findBudgetInfo(int $subKegiatanId, int $dpaId, string $jenis, ?int $excludeId = null): ?array
    {
        $dpa = SppdDpa::find($dpaId);
        $tahun = (int) ($dpa?->tahun_anggaran ?: date('Y'));
        $map = self::buildBudgetMap($excludeId);

        return $map["{$subKegiatanId}|{$tahun}|{$jenis}"]
            ?? $map["{$subKegiatanId}|LATEST|{$jenis}"]
            ?? null;
    }

    public function index(): Response
    {
        $jenisMap = SppdCetakMamin::jenisOptions();

        $records = SppdCetakMamin::with(['subKegiatan', 'dpa', 'kepalaDinas'])
            ->latest('id')
            ->get()
            ->map(function (SppdCetakMamin $item) use ($jenisMap): array {
                $meta = $jenisMap[$item->jenis] ?? null;

                return [
                    'id' => $item->id,
                    'sub_kegiatan_id' => $item->sub_kegiatan_id,
                    'sub_kegiatan' => $item->subKegiatan ? [
                        'id' => $item->subKegiatan->id,
                        'kode_sub_kegiatan' => $item->subKegiatan->kode_sub_kegiatan,
                        'nama_kegiatan' => $item->subKegiatan->nama_kegiatan,
                        'sub_kegiatan' => $item->subKegiatan->sub_kegiatan,
                    ] : null,
                    'dpa_id' => $item->dpa_id,
                    'dpa' => $item->dpa ? [
                        'id' => $item->dpa->id,
                        'nomor_dpa' => $item->dpa->nomor_dpa,
                        'tahun_anggaran' => (int) $item->dpa->tahun_anggaran,
                        'tanggal_dpa' => $item->dpa->tanggal_dpa ? Carbon::parse($item->dpa->tanggal_dpa)->format('Y-m-d') : null,
                    ] : null,
                    'kepala_dinas_id' => $item->kepala_dinas_id,
                    'kepala_dinas_nama' => $item->kepalaDinas?->nama,
                    'jenis' => $item->jenis,
                    'jenis_label' => $meta['label'] ?? $item->jenis,
                    'kode_rekening' => $item->kode_rekening,
                    'uraian' => $item->uraian,
                    'jumlah' => (float) $item->jumlah,
                    'terbilang' => SppdDalamKotaController::formatTerbilangRupiah((float) $item->jumlah),
                    'created_at_formatted' => $item->created_at
                        ? self::formatIndoDate($item->created_at)
                        : '-',
                ];
            })
            ->values();

        // Hitung total SPTJB Cetak & Mamin tersimpan per (sub_kegiatan_id, tahun_anggaran)
        $sptjbTotalBySubYear = [];
        foreach (SppdCetakMamin::with('dpa')->get() as $rec) {
            $tahunRec = (int) ($rec->dpa?->tahun_anggaran ?: ($rec->created_at?->year ?? date('Y')));
            $subYearKey = "{$rec->sub_kegiatan_id}|{$tahunRec}";
            $sptjbTotalBySubYear[$subYearKey] = ($sptjbTotalBySubYear[$subYearKey] ?? 0.0) + (float) $rec->jumlah;
        }

        // Ambil Sub Kegiatan dari Anggaran Murni / Perubahan yang sedang dibuka (tidak dikunci)
        $unlockedRkas = self::getUnlockedRealisasiSubKegiatans();
        $subKegiatans = collect();
        $seenSubIds = [];

        foreach ($unlockedRkas as $rka) {
            $kode = trim((string) $rka->kode_sub_kegiatan);
            if ($kode === '') {
                continue;
            }

            $cleanKeg = trim((string) preg_replace('/^[\d.]+\s+/', '', trim((string) ($rka->kegiatan ?: $rka->nama_sub_kegiatan))));
            $cleanSub = trim((string) $rka->nama_sub_kegiatan);
            $firstRek = $rka->rekenings->first();

            $sppdSub = SppdSubKegiatan::firstOrCreate(
                ['kode_sub_kegiatan' => $kode],
                [
                    'no_rekening' => $firstRek ? trim((string) $firstRek->kode_rekening) : '5.1.02.01.001.00026',
                    'nama_kegiatan' => $cleanKeg ?: $cleanSub,
                    'sub_kegiatan' => $cleanSub,
                    'is_active' => true,
                ]
            );

            $tahun = (int) $rka->tahun_anggaran;
            $totalAnggaran = $rka->rekenings->isNotEmpty()
                ? (float) $rka->rekenings->sum('pagu_anggaran')
                : (float) $rka->total_anggaran;
            $realisasiRka = (float) $rka->rekenings->sum(
                fn ($rek) => (float) $rek->bulanans->sum('realisasi')
            );
            $terpakaiSptjb = (float) ($sptjbTotalBySubYear["{$sppdSub->id}|{$tahun}"] ?? 0.0);
            $totalTerpakai = $realisasiRka + $terpakaiSptjb;
            $sisaAnggaranSub = $totalAnggaran - $totalTerpakai;

            $subKegiatans->push([
                'id' => $sppdSub->id,
                'no_rekening' => $sppdSub->no_rekening,
                'nama_kegiatan' => $cleanKeg ?: $sppdSub->nama_kegiatan,
                'sub_kegiatan' => $cleanSub ?: $sppdSub->sub_kegiatan,
                'kode_sub_kegiatan' => $kode,
                'tahun_anggaran' => $tahun,
                'jenis_anggaran' => strtolower((string) ($rka->jenis_anggaran ?? 'murni')),
                'total_anggaran' => $totalAnggaran,
                'total_terpakai' => $totalTerpakai,
                'sisa_anggaran' => $sisaAnggaranSub,
                'is_active' => true,
            ]);
            $seenSubIds[$sppdSub->id] = true;
        }

        // Jika belum ada data RKA yang terbuka sama sekali, fallback ke master SppdSubKegiatan aktif
        if ($subKegiatans->isEmpty()) {
            $subKegiatans = SppdSubKegiatan::where('is_active', true)
                ->orderBy('kode_sub_kegiatan')
                ->get()
                ->map(fn (SppdSubKegiatan $sk): array => [
                    'id' => $sk->id,
                    'no_rekening' => $sk->no_rekening,
                    'nama_kegiatan' => $sk->nama_kegiatan,
                    'sub_kegiatan' => $sk->sub_kegiatan,
                    'kode_sub_kegiatan' => $sk->kode_sub_kegiatan,
                    'tahun_anggaran' => (int) date('Y'),
                    'jenis_anggaran' => null,
                    'total_anggaran' => null,
                    'total_terpakai' => null,
                    'sisa_anggaran' => null,
                    'is_active' => (bool) $sk->is_active,
                ])
                ->values();
        }

        $allSubKegiatans = SppdSubKegiatan::orderBy('kode_sub_kegiatan')
            ->get()
            ->map(fn (SppdSubKegiatan $sk): array => [
                'id' => $sk->id,
                'no_rekening' => $sk->no_rekening,
                'nama_kegiatan' => $sk->nama_kegiatan,
                'sub_kegiatan' => $sk->sub_kegiatan,
                'kode_sub_kegiatan' => $sk->kode_sub_kegiatan,
                'is_active' => (bool) $sk->is_active,
            ])
            ->values();

        $dpas = SppdDpa::orderByDesc('is_active')
            ->orderByDesc('tahun_anggaran')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SppdDpa $d): array => [
                'id' => $d->id,
                'nomor_dpa' => $d->nomor_dpa,
                'tahun_anggaran' => (int) $d->tahun_anggaran,
                'keterangan' => $d->keterangan,
                'is_active' => (bool) $d->is_active,
            ])
            ->values();

        $kepalaDinasList = SppdPejabat::where('tipe', SppdPejabat::TIPE_KEPALA_DINAS)
            ->orderByDesc('is_active')
            ->orderBy('nama')
            ->get()
            ->map(fn (SppdPejabat $pj): array => [
                'id' => $pj->id,
                'nama' => $pj->nama,
                'nip' => $pj->nip,
                'jabatan' => $pj->jabatan,
                'is_active' => (bool) $pj->is_active,
            ])
            ->values();

        $jenisOptionsList = collect($jenisMap)->map(fn (array $v, string $k): array => [
            'value' => $k,
            'label' => $v['label'],
            'kode_rekening' => $v['kode_rekening'],
            'uraian' => $v['uraian'],
        ])->values();

        return Inertia::render('cetak-mamin/index', [
            'records' => $records,
            'subKegiatans' => $subKegiatans->values(),
            'allSubKegiatans' => $allSubKegiatans,
            'dpas' => $dpas,
            'kepalaDinasList' => $kepalaDinasList,
            'jenisOptions' => $jenisOptionsList,
            'budgetMap' => self::buildBudgetMap(),
            'statistics' => [
                'total_records' => $records->count(),
                'total_jumlah' => (float) $records->sum('jumlah'),
                'total_cetak' => (float) $records->where('jenis', SppdCetakMamin::JENIS_CETAK)->sum('jumlah'),
                'total_mamin' => (float) $records->whereIn('jenis', [
                    SppdCetakMamin::JENIS_MAMIN_BIASA,
                    SppdCetakMamin::JENIS_MAMIN_LAPANGAN,
                ])->sum('jumlah'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $jenisMap = SppdCetakMamin::jenisOptions();

        $validated = $request->validate([
            'sub_kegiatan_id' => ['required', 'exists:sppd_sub_kegiatans,id'],
            'dpa_id' => ['required', 'exists:sppd_dpas,id'],
            'kepala_dinas_id' => ['nullable', 'exists:sppd_pejabats,id'],
            'jenis' => ['required', Rule::in(array_keys($jenisMap))],
            'jumlah' => ['required', 'numeric', 'min:1'],
        ], [
            'sub_kegiatan_id.required' => 'Sub Kegiatan wajib dipilih.',
            'dpa_id.required' => 'Nomor DPA wajib dipilih.',
            'jenis.required' => 'Opsi Cetak / Mamin wajib dipilih.',
            'jumlah.required' => 'Jumlah (Rp) wajib diisi.',
            'jumlah.min' => 'Jumlah harus lebih besar dari 0.',
        ]);

        $meta = $jenisMap[$validated['jenis']];
        $jumlah = (float) $validated['jumlah'];

        $budgetInfo = self::findBudgetInfo(
            (int) $validated['sub_kegiatan_id'],
            (int) $validated['dpa_id'],
            $validated['jenis']
        );
        if ($budgetInfo !== null && $jumlah > $budgetInfo['sisa_anggaran']) {
            $sisaFmt = number_format(max(0, $budgetInfo['sisa_anggaran']), 0, ',', '.');

            return back()
                ->withErrors([
                    'jumlah' => "Jumlah yang diinput melebihi batas sisa anggaran pada kode rekening {$budgetInfo['kode_rekening_rka']} (Sisa Anggaran: Rp {$sisaFmt}). Data tidak dapat disimpan.",
                ])
                ->withInput();
        }

        $defaultKadinId = SppdPejabat::where('tipe', SppdPejabat::TIPE_KEPALA_DINAS)
            ->where('is_active', true)
            ->value('id');

        SppdCetakMamin::create([
            'sub_kegiatan_id' => (int) $validated['sub_kegiatan_id'],
            'dpa_id' => (int) $validated['dpa_id'],
            'kepala_dinas_id' => ! empty($validated['kepala_dinas_id'])
                ? (int) $validated['kepala_dinas_id']
                : $defaultKadinId,
            'jenis' => $validated['jenis'],
            'kode_rekening' => $meta['kode_rekening'],
            'uraian' => $meta['uraian'],
            'jumlah' => (float) $validated['jumlah'],
            'created_by' => $request->user()?->id,
        ]);

        return back()->with('success', "Data SPTJB {$meta['label']} berhasil disimpan.");
    }

    public function update(Request $request, SppdCetakMamin $cetakMamin): RedirectResponse
    {
        $jenisMap = SppdCetakMamin::jenisOptions();

        $validated = $request->validate([
            'sub_kegiatan_id' => ['required', 'exists:sppd_sub_kegiatans,id'],
            'dpa_id' => ['required', 'exists:sppd_dpas,id'],
            'kepala_dinas_id' => ['nullable', 'exists:sppd_pejabats,id'],
            'jenis' => ['required', Rule::in(array_keys($jenisMap))],
            'jumlah' => ['required', 'numeric', 'min:1'],
        ]);

        $meta = $jenisMap[$validated['jenis']];
        $jumlah = (float) $validated['jumlah'];

        $budgetInfo = self::findBudgetInfo(
            (int) $validated['sub_kegiatan_id'],
            (int) $validated['dpa_id'],
            $validated['jenis'],
            $cetakMamin->id
        );
        if ($budgetInfo !== null && $jumlah > $budgetInfo['sisa_anggaran']) {
            $sisaFmt = number_format(max(0, $budgetInfo['sisa_anggaran']), 0, ',', '.');

            return back()
                ->withErrors([
                    'jumlah' => "Jumlah yang diinput melebihi batas sisa anggaran pada kode rekening {$budgetInfo['kode_rekening_rka']} (Sisa Anggaran: Rp {$sisaFmt}). Data tidak dapat disimpan.",
                ])
                ->withInput();
        }

        $cetakMamin->update([
            'sub_kegiatan_id' => (int) $validated['sub_kegiatan_id'],
            'dpa_id' => (int) $validated['dpa_id'],
            'kepala_dinas_id' => ! empty($validated['kepala_dinas_id'])
                ? (int) $validated['kepala_dinas_id']
                : $cetakMamin->kepala_dinas_id,
            'jenis' => $validated['jenis'],
            'kode_rekening' => $meta['kode_rekening'],
            'uraian' => $meta['uraian'],
            'jumlah' => (float) $validated['jumlah'],
        ]);

        return back()->with('success', "Data SPTJB {$meta['label']} berhasil diperbarui.");
    }

    public function destroy(SppdCetakMamin $cetakMamin): RedirectResponse
    {
        $cetakMamin->delete();

        return back()->with('success', 'Data Cetak dan Mamin berhasil dihapus.');
    }

    /**
     * Download / Preview PDF (atau Word ?format=word) SPTJB Cetak dan Mamin.
     */
    public function downloadSptjbPdf(Request $request, SppdCetakMamin $cetakMamin): SymfonyResponse
    {
        $cetakMamin->load(['subKegiatan', 'dpa', 'kepalaDinas']);

        $defaultKadin = SppdPejabat::where('tipe', SppdPejabat::TIPE_KEPALA_DINAS)
            ->where('is_active', true)
            ->first() ?? SppdPejabat::where('tipe', SppdPejabat::TIPE_KEPALA_DINAS)->first();
        $defaultSub = SppdSubKegiatan::where('is_active', true)->first();
        $defaultDpa = SppdDpa::where('is_active', true)->orderByDesc('id')->first();

        $kadin = $cetakMamin->kepalaDinas ?? $defaultKadin;
        $sk = $cetakMamin->subKegiatan ?? $defaultSub;
        $dpa = $cetakMamin->dpa ?? $defaultDpa;

        $logoPath = public_path('indramayu_logo.png');
        $logoBase64 = '';
        if (file_exists($logoPath)) {
            $mime = mime_content_type($logoPath) ?: 'image/png';
            $logoBase64 = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($logoPath));
        }

        $jumlah = (float) $cetakMamin->jumlah;
        $totalFormatted = number_format($jumlah, 0, ',', '.');
        $terbilangText = SppdDalamKotaController::formatTerbilangRupiah($jumlah);

        $tglDpaStr = $dpa?->tanggal_dpa
            ? self::formatIndoDate($dpa->tanggal_dpa)
            : self::formatIndoDate($cetakMamin->created_at ?? now());
        $nomorDpaStr = $dpa?->nomor_dpa ?: 'DPA/A.1/2.09.3.27.0.00.10.0000/001/2026';
        $tanggalDanNomorDpa = "{$tglDpaStr}/{$nomorDpaStr}";

        $namaKegiatan = $sk?->nama_kegiatan
            ?: 'Penyediaan dan Penyaluran Pangan Pokok atau Pangan Lainnya sesuai dengan Kebutuhan Daerah Kabupaten/Kota dalam rangka Stabilisasi Pasokan dan Harga Pangan';
        $namaSubKegiatan = $sk?->sub_kegiatan
            ?: 'Koordinasi dan Sinkronisasi Pemantauan Stok, Pasokan dan Harga Pangan Pokok Strategis';
        $kodeSubKegiatan = $sk?->kode_sub_kegiatan ?: '2.09.03.2.01.0014';

        $jenisMap = SppdCetakMamin::jenisOptions();
        $meta = $jenisMap[$cetakMamin->jenis] ?? null;
        $noRekening = $cetakMamin->kode_rekening ?: ($meta['kode_rekening'] ?? '5.1.02.01.001.00026');
        $uraian = $cetakMamin->uraian ?: ($meta['uraian'] ?? 'Belanja Alat/Bahan untuk Kegiatan Kantor- Bahan Cetak');
        $tahunAnggaran = $dpa?->tahun_anggaran ?: (int) date('Y');

        $kadinNama = mb_strtoupper((string) ($kadin?->nama ?? 'RORY FIRMANSYAH.S.STP.M.Si'), 'UTF-8');
        $kadinNip = preg_replace('/\D/', '', (string) ($kadin?->nip ?? '')) ?: ($kadin?->nip ?? '197801011997031003');

        $jenisSlug = strtoupper($cetakMamin->jenis);
        $baseFilename = "SPTJB_{$jenisSlug}_{$cetakMamin->id}";

        $data = [
            'batchCode' => "CM-{$cetakMamin->id}",
            'logoBase64' => $logoBase64,
            'tanggalDanNomorDpa' => $tanggalDanNomorDpa,
            'namaKegiatan' => $namaKegiatan,
            'namaSubKegiatan' => $namaSubKegiatan,
            'kodeSubKegiatan' => $kodeSubKegiatan,
            'noRekening' => $noRekening,
            'uraian' => $uraian,
            'totalFormatted' => $totalFormatted,
            'terbilangText' => $terbilangText,
            'tahunAnggaran' => $tahunAnggaran,
            'kadinNama' => $kadinNama,
            'kadinNip' => $kadinNip,
        ];

        if (strtolower((string) $request->query('format', 'pdf')) === 'word') {
            $html = view('pdf.sptjb-batch', $data)->render();
            $wordHeader = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">';
            $html = preg_replace('/<html[^>]*>/i', $wordHeader, $html, 1) ?? $html;

            return response($html, 200, [
                'Content-Type' => 'application/msword; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$baseFilename}.doc\"",
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        $pdf = Pdf::loadView('pdf.sptjb-batch', $data)->setPaper('a4', 'portrait');

        return $request->boolean('download')
            ? $pdf->download("{$baseFilename}.pdf")
            : $pdf->stream("{$baseFilename}.pdf");
    }
}
