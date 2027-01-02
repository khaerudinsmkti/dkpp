<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tabel Historis Harga Rata-rata Bulanan - {{ $marketName }} ({{ $year }})</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 6mm 7mm 6mm 7mm;
        }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 6.5pt;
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
            width: 42px;
            padding-right: 8px;
        }
        .logo-img {
            width: 34px;
            height: auto;
        }
        .title-main {
            font-size: 10pt;
            font-weight: bold;
            color: #006565;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }
        .title-sub {
            font-size: 7.8pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 1px;
        }
        .title-meta {
            font-size: 6.8pt;
            color: #475569;
            margin-top: 1px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 6.3pt;
            table-layout: fixed;
            line-height: 1.15;
        }
        table.data-table th {
            background-color: #006565;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
            padding: 4px 2.5px;
            border: 1px solid #004c4c;
            font-size: 6.2pt;
            text-transform: uppercase;
            letter-spacing: 0.15px;
        }
        table.data-table th.th-left {
            text-align: left;
            padding-left: 4px;
        }
        table.data-table th.th-month {
            background-color: #0f766e;
            border-color: #0d5e57;
        }
        table.data-table th.th-stat {
            background-color: #004f4f;
            border-color: #003b3b;
        }
        table.data-table td {
            padding: 2.3px 2.5px;
            border: 1px solid #cbd5e1;
            vertical-align: middle;
        }
        table.data-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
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
        table.data-table tfoot td {
            background-color: #e6f4f2;
            border: 1px solid #99d6cd;
            font-weight: bold;
            color: #0f172a;
            padding: 3.5px 2.5px;
        }
        table.data-table tfoot tr.sub-row td {
            background-color: #f8fafc;
            border-color: #cbd5e1;
        }
        table.calendar-table {
            font-size: 5pt;
            line-height: 1.12;
        }
        table.calendar-table th {
            padding: 3px 1.5px;
            font-size: 4.7pt;
            text-transform: none;
            word-wrap: break-word;
        }
        table.calendar-table td {
            padding: 2.2px 1.5px;
        }
        table.calendar-table tfoot td {
            padding: 2.5px 1.5px;
        }
        .legend-bar {
            margin-top: 5px;
            font-size: 6.3pt;
            color: #475569;
        }
        .legend-swatch {
            display: inline-block;
            width: 11px;
            height: 8px;
            border: 1px solid #f87171;
            background-color: #fee2e2;
            vertical-align: middle;
            margin-right: 4px;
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
                <div class="title-main">Tabel Historis Harga Rata-rata Bulanan Semua Komoditi (Tahun {{ $year }})</div>
                <div class="title-sub">Bidang Ketersediaan dan Distribusi Pangan &mdash; Dinas Ketahanan Pangan dan Pertanian Kabupaten Indramayu</div>
                <div class="title-meta">
                    Pasar: <strong>{{ $marketName }}</strong> &bull;
                    Periode: <strong>Januari &ndash; Desember {{ $year }}</strong> &bull;
                    Dicetak pada: {{ $printedAt }}
                </div>
            </td>
        </tr>
    </table>

    @if(($viewMode ?? 'by_commodity') === 'by_month')
        @php
            $commCount = max(1, count($rows));
            $commColWidth = number_format((100 - 2.2 - 6.8) / $commCount, 2, '.', '');
        @endphp
        <table class="data-table calendar-table">
            <thead>
                <tr>
                    <th style="width: 2.2%;">No</th>
                    <th class="th-left" style="width: 6.8%;">Bulan ({{ $year }})</th>
                    @foreach($rows as $c)
                        <th class="th-month" style="width: {{ $commColWidth }}%;">
                            {{ $c['name'] }}<br>
                            <span style="font-weight: normal; font-size: 4.2pt;">({{ $c['unit'] }})</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($months as $idx => $m)
                    @php
                        $mNum = $m['num'];
                    @endphp
                    <tr>
                        <td class="text-center font-bold">{{ $idx + 1 }}</td>
                        <td class="text-left font-bold">{{ $m['name'] }}</td>
                        @foreach($rows as $c)
                            @php
                                $price = $c['monthly_prices'][$mNum] ?? null;
                                $isAbove = !empty($c['is_above_het'][$mNum]);
                            @endphp
                            <td class="text-right {{ $isAbove ? 'above-het' : '' }}">
                                {{ $price ? number_format((float) $price, 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            @if(count($rows) > 0)
                <tfoot>
                    <tr>
                        <td colspan="2" class="text-left">Rata-rata Tahunan</td>
                        @foreach($rows as $c)
                            <td class="text-right">
                                {{ !empty($c['yearly_average']) ? number_format((float) $c['yearly_average'], 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">Rata-rata Tahun {{ $year - 1 }}</td>
                        @foreach($rows as $c)
                            <td class="text-right">
                                {{ !empty($c['prev_year_average']) ? number_format((float) $c['prev_year_average'], 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">% Naik/Turun vs {{ $year - 1 }}</td>
                        @foreach($rows as $c)
                            @php
                                $yoy = $c['yoy_change_pct'] ?? null;
                                $yoyStyle = '';
                                if ($yoy !== null) {
                                    if ($yoy > 0) {
                                        $yoyStyle = 'background-color:#fee2e2;color:#991b1b;';
                                    } elseif ($yoy < 0) {
                                        $yoyStyle = 'background-color:#dcfce7;color:#15803d;';
                                    }
                                }
                            @endphp
                            <td class="text-right" style="{{ $yoyStyle }}">
                                @if($yoy !== null)
                                    {{ ($yoy > 0 ? '+' : '').number_format((float) $yoy, 2, ',', '.').'%' }}
                                @else
                                    -
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">Harga HET/HAP</td>
                        @foreach($rows as $c)
                            <td class="text-right">
                                {{ !empty($c['current_het']) ? number_format((float) $c['current_het'], 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">% Naik/Turun vs HET/HAP</td>
                        @foreach($rows as $c)
                            @php
                                $hetPct = $c['het_diff_pct'] ?? null;
                                $hetPctStyle = '';
                                if ($hetPct !== null) {
                                    if ($hetPct > 10) {
                                        $hetPctStyle = 'background-color:#fee2e2;color:#991b1b;';
                                    } elseif ($hetPct > 0) {
                                        $hetPctStyle = 'background-color:#fef3c7;color:#92400e;';
                                    } else {
                                        $hetPctStyle = 'background-color:#dcfce7;color:#15803d;';
                                    }
                                }
                            @endphp
                            <td class="text-right" style="{{ $hetPctStyle }}">
                                @if($hetPct !== null)
                                    {{ ($hetPct > 0 ? '+' : '').number_format((float) $hetPct, 2, ',', '.').'%' }}
                                @else
                                    -
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">Nilai Min</td>
                        @foreach($rows as $c)
                            <td class="text-right">
                                {{ $c['min_price'] !== null ? number_format((float) $c['min_price'], 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">Nilai Max</td>
                        @foreach($rows as $c)
                            <td class="text-right">
                                {{ $c['max_price'] !== null ? number_format((float) $c['max_price'], 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">STDEV</td>
                        @foreach($rows as $c)
                            <td class="text-right">
                                {{ $c['stdev'] !== null ? number_format((float) $c['stdev'], 0, ',', '.') : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left" style="color: #006565;">CV (%)</td>
                        @foreach($rows as $c)
                            <td class="text-right col-cv">
                                {{ $c['cv'] !== null ? number_format((float) $c['cv'], 2, ',', '.').'%' : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2" class="text-left">Target CV (Bapanas)</td>
                        @foreach($rows as $c)
                            <td class="text-center col-stat">
                                {{ $c['target_cv'] !== null ? $c['target_cv'].'%' : '' }}
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    @else
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 2.5%;">No</th>
                <th class="th-left" style="width: 13.5%;">Komoditas</th>
                <th style="width: 3.5%;">Sat</th>
                <th style="width: 5.5%;">HET/HAP</th>
                @foreach($monthShorts as $mShort)
                    <th class="th-month" style="width: 5%;">{{ $mShort }}</th>
                @endforeach
                <th class="th-stat" style="width: 5.5%;">Rata-rata</th>
                <th class="th-stat" style="width: 5.5%;">Target CV (Bapanas)</th>
                <th class="th-stat" style="width: 4.5%;">CV (%)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $row)
                <tr>
                    <td class="text-center font-bold">{{ $idx + 1 }}</td>
                    <td class="text-left font-bold">{{ $row['name'] }}</td>
                    <td class="text-center">{{ $row['unit'] }}</td>
                    <td class="text-right">
                        {{ $row['current_het'] ? number_format($row['current_het'], 0, ',', '.') : '-' }}
                    </td>
                    @for($m = 1; $m <= 12; $m++)
                        @php
                            $price = $row['monthly_prices'][$m] ?? null;
                            $isAbove = !empty($row['is_above_het'][$m]);
                        @endphp
                        <td class="text-right {{ $isAbove ? 'above-het' : '' }}">
                            {{ $price ? number_format($price, 0, ',', '.') : '-' }}
                        </td>
                    @endfor
                    <td class="text-right col-avg">
                        {{ $row['yearly_average'] ? number_format($row['yearly_average'], 0, ',', '.') : '-' }}
                    </td>
                    <td class="text-center col-stat">
                        {{ $row['target_cv'] !== null ? $row['target_cv'].'%' : '' }}
                    </td>
                    <td class="text-right col-cv">
                        {{ $row['cv'] !== null ? number_format($row['cv'], 2, ',', '.').'%' : '-' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="19" class="text-center" style="padding: 16px; color: #64748b;">
                        Belum ada data historis harga rata-rata bulanan untuk tahun {{ $year }}.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if(count($rows) > 0)
            <tfoot>
                <tr>
                    <td colspan="4" class="text-center">Rata-rata Semua Komoditas (Rp)</td>
                    @for($m = 1; $m <= 12; $m++)
                        @php $avg = $monthSummary[$m]['average'] ?? null; @endphp
                        <td class="text-right">
                            {{ $avg ? number_format($avg, 0, ',', '.') : '-' }}
                        </td>
                    @endfor
                    <td class="text-center">-</td>
                    <td class="text-center">-</td>
                    <td class="text-center">-</td>
                </tr>
            </tfoot>
        @endif
    </table>
    @endif

    <div class="legend-bar">
        <span class="legend-swatch"></span><strong>Warna Merah Muda:</strong> Rata-rata harga bulanan melebihi HET/HAP yang berlaku. &nbsp;|&nbsp;
        <strong>Satuan Harga:</strong> Rupiah (Rp). &nbsp;|&nbsp;
        <strong>Target CV (Bapanas):</strong> Batas target Koefisien Variasi Badan Pangan Nasional. &nbsp;|&nbsp;
        <strong>CV (%):</strong> Koefisien Variasi (Volatilitas Harga).
    </div>
</body>
</html>
