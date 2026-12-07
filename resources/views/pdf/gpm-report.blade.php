<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pelaksanaan Gerakan Pangan Murah (GPM)</title>
    <style>
        @page {
            margin: 14mm 10mm 14mm 10mm;
            size: A4 portrait;
        }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 8.5pt;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #006565;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-table td {
            vertical-align: middle;
        }
        .logo-cell {
            width: 58px;
            padding-right: 10px;
        }
        .logo-img {
            width: 50px;
            height: auto;
        }
        .title-main {
            font-size: 13pt;
            font-weight: bold;
            color: #006565;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }
        .title-sub {
            font-size: 10pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .title-meta {
            font-size: 8.5pt;
            color: #475569;
            margin-top: 2px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .summary-table td {
            width: 33.33%;
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            padding: 6px 10px;
        }
        .summary-label {
            font-size: 7.5pt;
            color: #0f766e;
            text-transform: uppercase;
            font-weight: bold;
        }
        .summary-value {
            font-size: 12pt;
            font-weight: bold;
            color: #006565;
            margin-top: 2px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.2pt;
        }
        table.data-table th {
            background-color: #006565;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            padding: 6px 6px;
            border: 1px solid #004d4d;
            font-size: 8pt;
            text-transform: uppercase;
        }
        table.data-table td {
            padding: 5px 6px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
        }
        table.data-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .text-center {
            text-align: center;
        }
        .coords {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 7.5pt;
            color: #475569;
        }
        .badge {
            display: inline-block;
            background: #ccfbf1;
            color: #006565;
            border: 1px solid #99f6e4;
            border-radius: 3px;
            padding: 1px 5px;
            font-size: 7.5pt;
            font-weight: bold;
        }
        .photo-strip img {
            width: 44px;
            height: 34px;
            object-fit: cover;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            margin-right: 3px;
            margin-bottom: 2px;
        }
        .footer {
            margin-top: 14px;
            font-size: 8pt;
            color: #475569;
            text-align: right;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            @if(!empty($logoDataUri))
                <td class="logo-cell">
                    <img src="{{ $logoDataUri }}" alt="Logo" class="logo-img">
                </td>
            @endif
            <td>
                <div class="title-main">Laporan Pelaksanaan Gerakan Pangan Murah (GPM)</div>
                <div class="title-sub">Dinas Ketahanan Pangan dan Pertanian Kabupaten Indramayu</div>
                <div class="title-meta">
                    Filter: {{ $filterSummary }} &bull; Dicetak pada {{ $printedAt }}
                </div>
            </td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td>
                <div class="summary-label">Total Pelaksanaan</div>
                <div class="summary-value">{{ $summary['total_kegiatan'] }} Kegiatan</div>
            </td>
            <td>
                <div class="summary-label">Kecamatan Terjangkau</div>
                <div class="summary-value">{{ $summary['total_kecamatan'] }} Kecamatan</div>
            </td>
            <td>
                <div class="summary-label">Desa / Kel. Terjangkau</div>
                <div class="summary-value">{{ $summary['total_desa'] }} Lokasi</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 5%;">No</th>
                <th style="width: 14%;">Tanggal</th>
                <th style="width: 31%;">Nama Kegiatan</th>
                <th style="width: 21%;">Desa / Kecamatan</th>
                <th style="width: 14%;">Koordinat</th>
                <th style="width: 15%;">Sumber Dana</th>
            </tr>
        </thead>
        <tbody>
            @forelse($activities as $idx => $act)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $act['tanggal_formatted'] }}</td>
                    <td><strong>{{ $act['nama_kegiatan'] }}</strong></td>
                    <td>
                        <div><strong>Desa {{ $act['desa'] }}</strong></div>
                        <div style="color:#475569;font-size:7.6pt;">Kec. {{ $act['kecamatan'] }}</div>
                    </td>
                    <td class="coords">
                        @if($act['latitude'] !== null && $act['longitude'] !== null)
                            {{ number_format((float) $act['latitude'], 5) }},<br>
                            {{ number_format((float) $act['longitude'], 5) }}
                        @else
                            -
                        @endif
                    </td>
                    <td>
                        <span class="badge">{{ $act['sumber_dana'] }}</span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center" style="padding:18px;color:#64748b;">
                        Tidak ada data pelaksanaan Gerakan Pangan Murah (GPM) untuk filter yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

</body>
</html>
