<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ str_replace("\n", ' ', $mapTitle) }} - Kabupaten Indramayu Tahun {{ $year }}</title>
    <style>
        @page {
            size: a4 landscape;
            margin: 8mm 11mm 6mm 5mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            color: #0f172a;
            margin: 0;
            padding: 0;
            font-size: 9px;
        }
        .header-outer {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }
        .header-spacer {
            width: 6.9mm;
            padding: 0;
        }
        .header-box {
            width: 100%;
            border: 1px solid #334155;
            border-collapse: collapse;
        }
        .header-box td {
            vertical-align: middle;
            padding: 5px 10px;
        }
        .logo-left {
            width: 22%;
            text-align: left;
            padding-left: 24px !important;
        }
        .logo-left img {
            height: 68px;
            width: auto;
        }
        .title-center {
            width: 56%;
            text-align: center;
        }
        .title-main {
            font-size: 13.5px;
            font-weight: bold;
            line-height: 1.25;
            letter-spacing: 0.2px;
            color: #0f172a;
        }
        .title-sub {
            font-size: 13px;
            font-weight: bold;
            margin-top: 2px;
            color: #0f172a;
        }
        .title-year {
            font-size: 12px;
            font-weight: bold;
            margin-top: 2px;
            color: #0f172a;
        }
        .logo-right {
            width: 22%;
            text-align: right;
            padding-right: 24px !important;
        }
        .logo-right img {
            height: 70px;
            width: auto;
        }
        .content-layout {
            width: 100%;
            border-collapse: collapse;
        }
        .map-col {
            width: 78%;
            vertical-align: top;
            padding-right: 8px;
        }
        .map-wrapper {
            width: 100%;
        }
        .map-wrapper img {
            width: 100%;
            height: auto;
            display: block;
        }
        .sidebar-col {
            width: 22%;
            vertical-align: top;
            padding-top: 5.55mm;
        }
        .sidebar-stack {
            width: 100%;
            height: 155mm;
            border-collapse: collapse;
        }
        .sidebar-cell {
            border: 1px solid #334155;
            background: #ffffff;
            vertical-align: top;
            padding: 0;
        }
        .sidebar-gap {
            height: 3.5mm;
            padding: 0;
            border: none;
        }
        .inset-wrap {
            padding: 4px;
            text-align: center;
        }
        .inset-wrap img {
            width: 100%;
            height: auto;
            display: block;
            border: 1px solid #94a3b8;
        }
        .legend-wrap {
            padding: 7px 10px;
        }
        .legend-title {
            font-size: 11.5px;
            font-weight: bold;
            margin-bottom: 5px;
            color: #0f172a;
        }
        .legend-sub {
            font-size: 9.5px;
            font-weight: bold;
            margin: 5px 0 4px 0;
            color: #0f172a;
        }
        .legend-table {
            width: 100%;
            border-collapse: collapse;
        }
        .legend-table td {
            padding: 2.5px 0;
            vertical-align: middle;
        }
        .swatch-cell {
            width: 23px;
        }
        .swatch-box {
            width: 16px;
            height: 10.5px;
            border: 0.8px solid #334155;
            display: inline-block;
        }
        .swatch-outline {
            width: 16px;
            height: 10.5px;
            border: 1.2px solid #0f172a;
            background: #ffffff;
            display: inline-block;
        }
        .legend-label {
            font-size: 10px;
            color: #0f172a;
        }
        .source-wrap {
            padding: 7px 10px;
        }
        .source-title {
            font-size: 10.5px;
            font-weight: bold;
            margin-bottom: 4px;
            color: #0f172a;
        }
        .source-list {
            margin: 0;
            padding-left: 15px;
            font-size: 9.5px;
            line-height: 1.48;
            color: #1e293b;
        }
    </style>
</head>
<body>
    <table class="header-outer">
        <tr>
            <td class="header-spacer"></td>
            <td style="padding: 0;">
                <table class="header-box">
                    <tr>
                        <td class="logo-left">
                            @if($bapanasLogoUri)
                                <img src="{{ $bapanasLogoUri }}" alt="Badan Pangan Nasional">
                            @endif
                        </td>
                        <td class="title-center">
                            <div class="title-main">{!! nl2br(e($mapTitle)) !!}</div>
                            <div class="title-sub">KABUPATEN INDRAMAYU</div>
                            <div class="title-year">TAHUN {{ $year }}</div>
                        </td>
                        <td class="logo-right">
                            @if($indramayuLogoUri)
                                <img src="{{ $indramayuLogoUri }}" alt="Kabupaten Indramayu">
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="content-layout">
        <tr>
            <td class="map-col">
                <div class="map-wrapper">
                    @if($mainMapSvgUri)
                        <img src="{{ $mainMapSvgUri }}" alt="Peta FSVA Kabupaten Indramayu">
                    @else
                        <div style="border:1px solid #334155; padding:40px; text-align:center;">
                            Data peta desa tidak tersedia.
                        </div>
                    @endif
                </div>
            </td>
            <td class="sidebar-col">
                <table class="sidebar-stack">
                    <tr>
                        <td class="sidebar-cell" style="height: 45mm;">
                            <div class="inset-wrap">
                                @if($insetMapSvgUri)
                                    <img src="{{ $insetMapSvgUri }}" alt="Inset Peta Jawa Barat">
                                @endif
                            </div>
                        </td>
                    </tr>
                    <tr><td class="sidebar-gap"></td></tr>
                    <tr>
                        <td class="sidebar-cell" style="height: 56mm;">
                            <div class="legend-wrap">
                                <div class="legend-title">LEGENDA</div>
                                <table class="legend-table">
                                    <tr>
                                        <td class="swatch-cell"><span class="swatch-outline"></span></td>
                                        <td class="legend-label">BATAS KECAMATAN</td>
                                    </tr>
                                </table>
                                <div class="legend-sub">INDRAMAYU {{ $indicatorShort }}</div>
                                <table class="legend-table">
                                    @foreach($legendPriorities as $item)
                                        <tr>
                                            <td class="swatch-cell">
                                                <span class="swatch-box" style="background-color: {{ $item['color'] }};"></span>
                                            </td>
                                            <td class="legend-label">{{ $item['label'] }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </div>
                        </td>
                    </tr>
                    <tr><td class="sidebar-gap"></td></tr>
                    <tr>
                        <td class="sidebar-cell" style="height: 47mm;">
                            <div class="source-wrap">
                                <div class="source-title">SUMBER DATA:</div>
                                <ol class="source-list">
                                    <li>Dinas Ketahanan Pangan dan Pertanian</li>
                                    <li>Disdukcapil</li>
                                    <li>Dinas Sosial</li>
                                    <li>Badan Pusat Statistik</li>
                                    <li>Dinas Kesehatan</li>
                                </ol>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
