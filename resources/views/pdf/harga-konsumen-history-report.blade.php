<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Perkembangan Harga Pangan {{ $viewMode === 'weekly' ? 'Mingguan' : 'Harian' }} - {{ $marketName }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 6mm 5mm 6mm 5mm;
        }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 6pt;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #006565;
            margin-bottom: 6px;
            padding-bottom: 4px;
        }
        .header-table td {
            vertical-align: middle;
        }
        .logo-cell {
            width: 40px;
            padding-right: 8px;
        }
        .logo-img {
            width: 32px;
            height: auto;
        }
        .title-main {
            font-size: 9.8pt;
            font-weight: bold;
            color: #006565;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }
        .title-sub {
            font-size: 7.5pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 1px;
        }
        .title-meta {
            font-size: 6.6pt;
            color: #475569;
            margin-top: 1px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            line-height: 1.12;
        }
        thead {
            display: table-header-group;
        }
        table.data-table th {
            background-color: #006565;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
            border: 1px solid #004c4c;
            vertical-align: middle;
            word-wrap: break-word;
        }
        table.data-table th.th-left {
            text-align: left;
            padding-left: 4px;
        }
        table.data-table th.th-accent {
            background-color: #0f766e;
            border-color: #0d5e57;
        }
        table.data-table th.th-stat {
            background-color: #004f4f;
            border-color: #003b3b;
        }
        table.data-table td {
            border: 1px solid #cbd5e1;
            vertical-align: middle;
        }
        table.data-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        /* Daily compact sizing (27 cols) */
        table.daily-table {
            font-size: 5pt;
        }
        table.daily-table th {
            padding: 3px 1.5px;
            font-size: 4.8pt;
        }
        table.daily-table td {
            padding: 2px 1.5px;
        }
        /* Weekly sizing (9-12 cols) */
        table.weekly-table {
            font-size: 6.5pt;
        }
        table.weekly-table th {
            padding: 4.5px 3px;
            font-size: 6.3pt;
            text-transform: uppercase;
        }
        table.weekly-table td {
            padding: 2.5px 3px;
        }
        .text-center {
            text-align: center;
        }
        .text-left {
            text-align: left;
            padding-left: 4px !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .text-right {
            text-align: right;
            white-space: nowrap;
        }
        .font-bold {
            font-weight: bold;
        }
        .above-het {
            background-color: #fee2e2 !important;
            color: #991b1b !important;
            font-weight: bold;
        }
        .warn-het {
            background-color: #fef08a !important;
            color: #854d0e !important;
            font-weight: bold;
        }
        .col-avg {
            background-color: #f0fdfa !important;
            color: #005252;
            font-weight: bold;
        }
        .col-stat {
            background-color: #f1f5f9 !important;
            font-weight: bold;
        }
        .col-cv {
            background-color: #f1f5f9 !important;
            color: #006565;
            font-weight: bold;
        }
        .arrow-up {
            color: #e11d48;
            font-weight: bold;
        }
        .arrow-down {
            color: #059669;
            font-weight: bold;
        }
        table.data-table tfoot td {
            background-color: #e6f4f2;
            border: 1px solid #99d6cd;
            font-weight: bold;
            color: #0f172a;
        }
        table.data-table tfoot tr.sub-row td {
            background-color: #f8fafc;
            border-color: #cbd5e1;
        }
        .legend-bar {
            margin-top: 5px;
            font-size: 6pt;
            color: #475569;
        }
        .legend-swatch {
            display: inline-block;
            width: 10px;
            height: 7px;
            border-radius: 1.5px;
            vertical-align: middle;
            margin-right: 3px;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            @if(!empty($logoDataUri))
                <td class="logo-cell">
                    <img src="{{ $logoDataUri }}" alt="Logo Indramayu" class="logo-img">
                </td>
            @endif
            <td>
                <div class="title-main">
                    Laporan Perkembangan Harga Pangan Tingkat Konsumen
                    ({{ $viewMode === 'weekly' ? 'Rekap Mingguan' : 'Harian' }})
                </div>
                <div class="title-sub">Bidang Ketersediaan dan Distribusi Pangan &mdash; Dinas Ketahanan Pangan dan Pertanian Kabupaten Indramayu</div>
                <div class="title-meta">
                    Pasar: <strong>{{ $marketName }}</strong> &bull;
                    Periode: <strong>{{ $periodText }}</strong> &bull;
                    Dicetak pada: {{ $printedAt }}
                </div>
            </td>
        </tr>
    </table>

    @if($viewMode === 'weekly')
        {{-- TABEL REKAP MINGGUAN --}}
        <table class="data-table weekly-table">
            <thead>
                <tr>
                    <th style="width: 3%;">No</th>
                    <th class="th-left" style="width: 22%;">Komoditas</th>
                    <th style="width: 5.5%;">Sat</th>
                    <th style="width: 8%;">HET / HAP</th>
                    @foreach($weeklyWeeks as $w)
                        <th class="th-accent">
                            {{ $w['label'] }}<br>
                            <span style="font-weight: normal; font-size: 5.5pt;">({{ $w['range_label'] }})</span>
                        </th>
                    @endforeach
                    <th class="th-stat" style="width: 8.5%;">Rata-rata</th>
                    <th class="th-stat" style="width: 7.5%;">STDEV</th>
                    <th class="th-stat" style="width: 6.5%;">CV (%)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($weeklyRows as $idx => $r)
                    <tr>
                        <td class="text-center font-bold">{{ $idx + 1 }}</td>
                        <td class="text-left font-bold">{{ $r['name'] }}</td>
                        <td class="text-center">{{ $r['unit'] }}</td>
                        <td class="text-right">{{ !empty($r['het']) ? number_format((float) $r['het'], 0, ',', '.') : '-' }}</td>
                        @foreach($weeklyWeeks as $w)
                            @php
                                $wInfo = $r['weeks'][$w['num']] ?? null;
                                $avg = $wInfo['average'] ?? null;
                                $status = $wInfo['status'] ?? 'normal';
                                $cls = $status === 'danger' ? 'above-het' : ($status === 'warning' ? 'warn-het' : '');
                            @endphp
                            <td class="text-right {{ $cls }}">
                                @if($avg !== null && (float) $avg > 0)
                                    {{ number_format((float) $avg, 0, ',', '.') }}
                                @else
                                    -
                                @endif
                            </td>
                        @endforeach
                        @php
                            $mAvg = $r['month_average'] ?? null;
                            $mStatus = $r['month_status'] ?? 'normal';
                            $mCls = $mStatus === 'danger' ? 'above-het' : ($mStatus === 'warning' ? 'warn-het' : 'col-avg');
                        @endphp
                        <td class="text-right {{ $mCls }}">
                            {{ $mAvg !== null && (float) $mAvg > 0 ? number_format((float) $mAvg, 0, ',', '.') : '-' }}
                        </td>
                        <td class="text-right col-stat">
                            {{ $r['stdev'] !== null ? number_format((float) $r['stdev'], 0, ',', '.') : '-' }}
                        </td>
                        <td class="text-right col-cv">
                            {{ $r['cv'] !== null ? number_format((float) $r['cv'], 2, ',', '.').'%' : '-' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 7 + count($weeklyWeeks) }}" class="text-center" style="padding: 16px; color: #64748b;">
                            Belum ada data harga mingguan pada periode ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if(count($weeklyRows) > 0)
                <tfoot>
                    <tr>
                        <td colspan="4" class="text-center">Rata-rata Semua Komoditas (Rp)</td>
                        @foreach($weeklyWeeks as $w)
                            @php $wAvg = $weeklySummaryAvgs[$w['num']] ?? null; @endphp
                            <td class="text-right">
                                {{ $wAvg !== null ? number_format((float) $wAvg, 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                        <td class="text-right">
                            {{ $weeklyOverallAvg !== null ? number_format((float) $weeklyOverallAvg, 0, ',', '.') : '-' }}
                        </td>
                        <td class="text-center">-</td>
                        <td class="text-center">-</td>
                    </tr>
                </tfoot>
            @endif
        </table>

        <div class="legend-bar">
            <span class="legend-swatch" style="background:#fef08a;border:1px solid #ca8a04;"></span><strong>Kuning:</strong> Melebihi HET 1% &ndash; 10% &nbsp;|&nbsp;
            <span class="legend-swatch" style="background:#fee2e2;border:1px solid #dc2626;"></span><strong>Merah Muda:</strong> Melebihi HET &gt; 10% &nbsp;|&nbsp;
            <strong>Satuan Harga:</strong> Rupiah (Rp).
        </div>
    @else
        {{-- TABEL HARIAN (TANGGAL x KOMODITAS) --}}
        @php
            $commCount = max(1, count($commodities));
            $commColWidth = number_format((100 - 2.2 - 6.3) / $commCount, 2, '.', '');
        @endphp
        <table class="data-table daily-table">
            <thead>
                <tr>
                    <th style="width: 2.2%;">No</th>
                    <th style="width: 6.3%;">Tanggal</th>
                    @foreach($commodities as $c)
                        <th class="th-accent" style="width: {{ $commColWidth }}%;">
                            {{ $c['name'] }}<br>
                            <span style="font-weight: normal; font-size: 4.3pt;">({{ $c['unit'] }})</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($dailyRows as $idx => $r)
                    <tr>
                        <td class="text-center font-bold">{{ $idx + 1 }}</td>
                        <td class="text-center font-bold" style="white-space: nowrap;">{{ $r['formatted_date'] ?? $r['date'] }}</td>
                        @foreach($commodities as $c)
                            @php
                                $cid = $c['id'];
                                $price = $r['prices'][$cid] ?? null;
                                $isAbove = !empty($r['is_above_het'][$cid]);
                                $diff = $r['diffs'][$cid] ?? null;
                            @endphp
                            <td class="text-right {{ $isAbove ? 'above-het' : '' }}">
                                @if($price !== null && (float) $price > 0)
                                    @if($diff === 'up')
                                        <span class="arrow-up">&#9650;</span>
                                    @elseif($diff === 'down')
                                        <span class="arrow-down">&#9660;</span>
                                    @endif
                                    {{ number_format((float) $price, 0, ',', '.') }}
                                @else
                                    -
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 2 + count($commodities) }}" class="text-center" style="padding: 16px; color: #64748b;">
                            Belum ada data perkembangan harga harian untuk periode ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if(count($dailyRows) > 0)
                <tfoot>
                    <tr>
                        <td colspan="2" class="text-center">Rata-rata</td>
                        @foreach($commodities as $c)
                            @php $avg = $dailyPeriodAvgs[$c['id']] ?? null; @endphp
                            <td class="text-right">{{ $avg !== null ? number_format((float) $avg, 0, ',', '.') : '-' }}</td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-center">Harga HET/HAP</td>
                        @foreach($commodities as $c)
                            @php $het = $commodityHets[$c['id']] ?? null; @endphp
                            <td class="text-right">{{ $het !== null && (float) $het > 0 ? number_format((float) $het, 0, ',', '.') : '-' }}</td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-center">% thd HET/HAP</td>
                        @foreach($commodities as $c)
                            @php $cell = $pctHetCells[$c['id']] ?? ['text' => '-', 'style' => '']; @endphp
                            <td class="text-right" style="{{ $cell['style'] }}">{{ $cell['text'] }}</td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-center">Rata-rata Bln Lalu</td>
                        @foreach($commodities as $c)
                            @php $prev = $prevMonthAvgs[$c['id']] ?? null; @endphp
                            <td class="text-right">{{ $prev !== null && (float) $prev > 0 ? number_format((float) $prev, 0, ',', '.') : '-' }}</td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-center">% vs Bln Lalu</td>
                        @foreach($commodities as $c)
                            @php $cell = $pctPrevMonthCells[$c['id']] ?? ['text' => '-', 'style' => '']; @endphp
                            <td class="text-right" style="{{ $cell['style'] }}">{{ $cell['text'] }}</td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-center">STDEV</td>
                        @foreach($commodities as $c)
                            @php $st = $dailyStdevCv[$c['id']]['stdev'] ?? null; @endphp
                            <td class="text-right">{{ $st !== null ? number_format((float) $st, 0, ',', '.') : '-' }}</td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-center">CV (%)</td>
                        @foreach($commodities as $c)
                            @php $cv = $dailyStdevCv[$c['id']]['cv'] ?? null; @endphp
                            <td class="text-right col-cv">{{ $cv !== null ? number_format((float) $cv, 2, ',', '.').'%' : '-' }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>

        <div class="legend-bar">
            <span class="legend-swatch" style="background:#fee2e2;border:1px solid #fca5a5;"></span><strong>Merah Muda:</strong> Di Atas HET / Kenaikan &gt;10% &nbsp;|&nbsp;
            <span class="legend-swatch" style="background:#fef9c3;border:1px solid #fde047;"></span><strong>Kuning:</strong> Kenaikan 1&ndash;10% &nbsp;|&nbsp;
            <span class="legend-swatch" style="background:#dcfce7;border:1px solid #86efac;"></span><strong>Hijau:</strong> Penurunan &nbsp;|&nbsp;
            <span class="arrow-up">&#9650;</span> Naik &nbsp; <span class="arrow-down">&#9660;</span> Turun vs Kemarin &nbsp;|&nbsp;
            <strong>Satuan:</strong> Rupiah (Rp).
        </div>
    @endif
</body>
</html>
