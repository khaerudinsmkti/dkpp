<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Perbandingan Harga Konsumen Ciayumajakuning - {{ $selectedDate }}</title>
    <style>
        @page {
            margin: 12mm 12mm 14mm 12mm;
        }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 9.5px;
            color: #1e293b;
            line-height: 1.35;
        }
        .header {
            border-bottom: 2px solid #065f46;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: middle;
        }
        .logo {
            width: 48px;
            height: auto;
        }
        .org-title {
            font-size: 11px;
            font-weight: bold;
            color: #065f46;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .doc-title {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .doc-meta {
            font-size: 9px;
            color: #475569;
            margin-top: 2px;
        }
        table.matrix {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        table.matrix th,
        table.matrix td {
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
        }
        table.matrix thead th {
            background-color: #065f46;
            color: #ffffff;
            font-size: 9px;
            font-weight: bold;
            text-align: center;
        }
        table.matrix thead th.left {
            text-align: left;
        }
        table.matrix thead th.ref-col {
            background-color: #047857;
        }
        table.matrix tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        table.matrix td.num {
            text-align: right;
            white-space: nowrap;
        }
        table.matrix td.center {
            text-align: center;
        }
        table.matrix td.ref-cell {
            background-color: #ecfdf5;
            font-weight: bold;
        }
        .diff-up {
            font-size: 8px;
            color: #be123c;
        }
        .diff-down {
            font-size: 8px;
            color: #047857;
        }
        .diff-same {
            font-size: 8px;
            color: #64748b;
        }
        .footer {
            margin-top: 10px;
            font-size: 8.5px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                @if ($logoDataUri)
                    <td style="width: 58px;">
                        <img src="{{ $logoDataUri }}" class="logo" alt="Logo Indramayu">
                    </td>
                @endif
                <td>
                    <div class="org-title">Dinas Ketahanan Pangan dan Pertanian Kabupaten Indramayu</div>
                    <div class="doc-title">Laporan Perbandingan Harga Konsumen Wilayah Ciayumajakuning</div>
                    <div class="doc-meta">
                        Tanggal Data: <strong>{{ $formattedDate }}</strong> ({{ $selectedDate }})
                        @if ($search !== '')
                            &nbsp;|&nbsp; Filter Komoditas: <strong>"{{ $search }}"</strong>
                        @endif
                        &nbsp;|&nbsp; Sumber: API Panel Harga Bapanas
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="matrix">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th class="left">Komoditas</th>
                <th style="width: 56px;">Satuan</th>
                @foreach ($activeCities as $city)
                    <th class="{{ $city->is_reference ? 'ref-col' : '' }}">
                        {{ $city->short_name }}
                        @if ($city->is_reference)
                            <div style="font-size: 7.5px; font-weight: normal;">(Acuan)</div>
                        @endif
                    </th>
                @endforeach
                <th>Rata-rata</th>
                <th>Termurah / Termahal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $idx => $row)
                <tr>
                    <td class="center">{{ $idx + 1 }}</td>
                    <td><strong>{{ $row['commodity_name'] }}</strong></td>
                    <td class="center">{{ $row['unit'] }}</td>
                    @foreach ($activeCities as $city)
                        @php
                            $cell = $row['prices'][(string) $city->city_id] ?? null;
                            $price = $cell['price'] ?? null;
                            $diff = $cell['diff_vs_ref'] ?? null;
                        @endphp
                        <td class="num {{ $city->is_reference ? 'ref-cell' : '' }}">
                            <div>
                                {{ $price !== null && $price > 0 ? 'Rp '.number_format((float) $price, 0, ',', '.') : '-' }}
                            </div>
                            @if (!$city->is_reference && $diff !== null)
                                @if ($diff > 0)
                                    <div class="diff-up">+{{ number_format((float) $diff, 0, ',', '.') }}</div>
                                @elseif ($diff < 0)
                                    <div class="diff-down">{{ number_format((float) $diff, 0, ',', '.') }}</div>
                                @else
                                    <div class="diff-same">Sama</div>
                                @endif
                            @endif
                        </td>
                    @endforeach
                    <td class="num">
                        <strong>
                            {{ $row['avg_price'] !== null && $row['avg_price'] > 0 ? 'Rp '.number_format((float) $row['avg_price'], 0, ',', '.') : '-' }}
                        </strong>
                    </td>
                    <td style="font-size: 8.5px;">
                        @if ($row['min_city'] && $row['max_city'])
                            <div class="diff-down">Min: {{ $row['min_city']['city'] }} (Rp {{ number_format((float) $row['min_city']['price'], 0, ',', '.') }})</div>
                            <div class="diff-up">Max: {{ $row['max_city']['city'] }} (Rp {{ number_format((float) $row['max_city']['price'], 0, ',', '.') }})</div>
                        @else
                            -
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 5 + $activeCities->count() }}" class="center" style="padding: 18px; color: #64748b;">
                        Belum ada data harga untuk tanggal {{ $selectedDate }}.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Dicetak pada {{ $printedAt }}
    </div>
</body>
</html>
