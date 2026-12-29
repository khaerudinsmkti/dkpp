<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kalender SKPG Indramayu {{ $year }} - {{ $tabLabel }}</title>
    <style>
        @page {
            size: a4 landscape;
            margin: 6mm 9mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            color: #0f172a;
            margin: 0;
            padding: 0;
            font-size: 8px;
        }
        .kop-table {
            width: 100%;
            border-bottom: 2px solid #006565;
            padding-bottom: 4px;
            margin-bottom: 5px;
            border-collapse: collapse;
        }
        .kop-logo {
            width: 48px;
            vertical-align: middle;
        }
        .kop-logo img {
            height: 36px;
            width: auto;
        }
        .kop-text {
            text-align: center;
            vertical-align: middle;
        }
        .kop-text h2 {
            margin: 0;
            font-size: 12px;
            text-transform: uppercase;
            color: #004e4e;
            letter-spacing: 0.4px;
        }
        .kop-text h3 {
            margin: 2px 0;
            font-size: 11px;
            color: #0f172a;
        }
        .kop-text p {
            margin: 0;
            font-size: 7.5px;
            color: #475569;
        }
        .meta-bar {
            width: 100%;
            border-collapse: collapse;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            margin-bottom: 6px;
        }
        .meta-bar td {
            padding: 5px 8px;
            vertical-align: middle;
            font-size: 8px;
        }
        .legend-right {
            text-align: right;
        }
        .badge {
            display: inline-block;
            padding: 1px 4px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 7px;
            text-align: center;
            min-width: 13px;
        }
        .badge-aman {
            background: #dcfce7;
            color: #166534;
            border: 0.7px solid #86efac;
        }
        .badge-waspada {
            background: #fef08a;
            color: #854d0e;
            border: 0.7px solid #facc15;
        }
        .badge-siaga {
            background: #ffedd5;
            color: #9a3412;
            border: 0.7px solid #fdba74;
        }
        .badge-awas,
        .badge-rentan {
            background: #ffe4e6;
            color: #9f1239;
            border: 0.7px solid #fda4af;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        .data-table th {
            background: #006565;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
            font-size: 7.5px;
            padding: 3px 3px;
            border: 0.7px solid #004e4e;
        }
        .data-table td {
            padding: 1.7px 3px;
            border: 0.7px solid #cbd5e1;
            font-size: 7.3px;
        }
        .data-table tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .cell-center {
            text-align: center;
        }
        .cell-kec {
            font-weight: bold;
            padding-left: 6px !important;
        }
        .cell-empty {
            text-align: center;
            color: #94a3b8;
        }
        .footer-note {
            margin-top: 5px;
            font-size: 7px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <table class="kop-table">
        <tr>
            <td class="kop-logo">
                @if($logoDataUri)
                    <img src="{{ $logoDataUri }}" alt="Logo Indramayu">
                @endif
            </td>
            <td class="kop-text">
                <h2>Pemerintah Kabupaten Indramayu</h2>
                <h3>Dinas Ketahanan Pangan dan Pertanian</h3>
                <p>Jl. Olahraga No. 1, Karanganyar, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213</p>
            </td>
            <td class="kop-logo"></td>
        </tr>
    </table>

    <table class="meta-bar">
        <tr>
            <td>
                <strong>Laporan:</strong> Kalender Potensi Kerawanan Pangan dan Gizi (SKPG) Tahun {{ $year }}
                &nbsp;&bull;&nbsp;
                <strong>Tabulasi Indikator:</strong> {{ $tabLabel }}
            </td>
            <td class="legend-right">
                <strong>Keterangan:</strong>&nbsp;
                <span class="badge badge-aman">A</span> Aman &nbsp;
                <span class="badge badge-waspada">W</span> Waspada &nbsp;
                @if($isClimate)
                    <span class="badge badge-siaga">S</span> Siaga &nbsp;
                    <span class="badge badge-awas">AW</span> Awas
                @else
                    <span class="badge badge-rentan">R</span> Rentan
                @endif
            </td>
        </tr>
    </table>

    @php
        $monthHeaders = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    @endphp

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 135px; text-align: left; padding-left: 6px;">Kecamatan</th>
                @foreach($monthHeaders as $mh)
                    <th>{{ $mh }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $idx => $row)
                <tr>
                    <td class="cell-center" style="font-weight: bold;">{{ $idx + 1 }}</td>
                    <td class="cell-kec">{{ $row['kecamatan'] }}</td>
                    @for($m = 1; $m <= 12; $m++)
                        @php
                            $mData = $row['months'][$m] ?? null;
                        @endphp
                        @if(!$mData)
                            <td class="cell-empty">-</td>
                        @else
                            @php
                                $status = $mData[$tabKey] ?? $mData['ikb'] ?? 'AMAN';
                                $cls = 'badge-aman';
                                $letter = 'A';
                                if ($status === 'AWAS') {
                                    $cls = 'badge-awas';
                                    $letter = 'AW';
                                } elseif ($status === 'SIAGA') {
                                    $cls = 'badge-siaga';
                                    $letter = 'S';
                                } elseif ($status === 'RENTAN') {
                                    $cls = 'badge-rentan';
                                    $letter = 'R';
                                } elseif ($status === 'WASPADA') {
                                    $cls = 'badge-waspada';
                                    $letter = 'W';
                                }
                            @endphp
                            <td class="cell-center"><span class="badge {{ $cls }}">{{ $letter }}</span></td>
                        @endif
                    @endfor
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer-note">
        Dicetak dari Sistem Informasi Ketahanan Pangan DKPP Kabupaten Indramayu &bull; {{ $printedAt }}
    </div>
</body>
</html>
