<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Info Harga Pangan - {{ $marketName }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 4mm 4mm 4mm 4mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
            color: #1e293b;
            font-size: 6.5pt;
        }
        table {
            border-collapse: collapse;
        }

        /* Executive Government Hero Banner */
        .header-wrap {
            display: block;
            background-color: #004d4d;
            border-top: 3px solid #eab308;
            border-bottom: 2px solid #006565;
            border-left: 1px solid #003d3d;
            border-right: 1px solid #003d3d;
            border-radius: 8px;
            padding: 7px 11px 6.5px 11px;
            margin-bottom: 5px;
        }
        .header-table {
            width: 100%;
            table-layout: fixed;
        }
        .header-left {
            width: 62%;
            vertical-align: middle;
            padding-right: 8px;
        }
        .header-right {
            width: 38%;
            vertical-align: middle;
            text-align: center;
        }
        .gov-eyebrow {
            font-size: 5.7pt;
            font-weight: bold;
            letter-spacing: 0.9px;
            color: #fde68a;
            text-transform: uppercase;
            margin-bottom: 2px;
        }
        .main-title {
            font-size: 19pt;
            font-weight: bold;
            letter-spacing: 0.6px;
            line-height: 1.04;
            margin: 0 0 3.5px 0;
        }
        .title-white {
            color: #ffffff;
        }
        .title-gold {
            color: #facc15;
        }
        .title-accent-line {
            width: 44px;
            height: 2px;
            background-color: #eab308;
            margin-bottom: 4px;
        }
        .meta-strip-table {
            width: auto;
        }
        .ribbon-market {
            display: inline-block;
            background-color: #006565;
            border: 1px solid #2dd4bf;
            color: #ffffff;
            font-size: 7pt;
            font-weight: bold;
            padding: 2px 8px;
            border-radius: 4px;
            margin-right: 5px;
        }
        .period-bar {
            display: inline-block;
            background-color: #eab308;
            color: #003838;
            border-radius: 4px;
            padding: 2px 8px;
            font-size: 7pt;
            font-weight: bold;
        }
        .logo-card {
            background-color: #ffffff;
            border-radius: 7px;
            border-left: 3.5px solid #eab308;
            padding: 5px 6px;
            margin-bottom: 3.5px;
        }
        .logo-table {
            width: 100%;
            table-layout: fixed;
        }
        .logo-img {
            height: 25px;
            width: auto;
        }
        .org-title {
            font-size: 7.6pt;
            font-weight: bold;
            color: #004d4d;
            letter-spacing: 0.4px;
            line-height: 1.12;
        }
        .org-sub {
            font-size: 5.1pt;
            color: #475569;
            line-height: 1.18;
        }
        .tagline-box {
            font-size: 6pt;
            font-weight: bold;
            letter-spacing: 0.25px;
            color: #ccfbf1;
            line-height: 1.2;
        }

        /* 5x5 Commodity Grid — Modern Executive Cards */
        .grid-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 3.5px 4px;
        }
        .grid-cell {
            width: 20%;
            vertical-align: top;
            padding: 0;
        }
        .comm-card {
            background-color: #ffffff;
            border: 0.9px solid #cbd5e1;
            border-top: 2.5px solid #059669;
            border-radius: 6px;
            padding: 0;
            height: 119px;
            overflow: hidden;
        }
        .card-status-normal {
            border-top-color: #059669;
        }
        .card-status-warning {
            border-top-color: #d97706;
        }
        .card-status-danger {
            border-top-color: #dc2626;
        }
        .card-status-no_het {
            border-top-color: #94a3b8;
        }
        .comm-card-empty {
            background-color: #f8fafc;
            border: 0.9px dashed #cbd5e1;
            border-radius: 6px;
            height: 119px;
        }
        .card-head-band {
            background-color: #f8fafc;
            border-bottom: 0.6px solid #e2e8f0;
            padding: 3px 4px 2.5px 4px;
            height: 25px;
            overflow: hidden;
        }
        .card-top-table {
            width: 100%;
            table-layout: fixed;
            height: 24px;
        }
        .card-name-td {
            width: 66%;
            vertical-align: middle;
            padding-right: 2px;
        }
        .card-name {
            font-size: 6.3pt;
            font-weight: bold;
            color: #004d4d;
            line-height: 1.08;
        }
        .card-img-td {
            width: 34%;
            vertical-align: middle;
            text-align: right;
        }
        .card-img-frame {
            display: inline-block;
            background-color: #ffffff;
            border: 0.6px solid #e2e8f0;
            border-radius: 4px;
            padding: 1px;
        }
        .card-img {
            max-width: 28px;
            max-height: 20px;
            width: auto;
            height: auto;
            display: block;
        }
        .card-body-inner {
            padding: 2.5px 4px 3px 4px;
        }
        .sparkline-wrap {
            margin: 0 0 2px 0;
            text-align: center;
            height: 28px;
        }
        .sparkline-img {
            width: 100%;
            height: 27px;
            display: block;
        }

        /* Price Pill */
        .price-pill {
            border-radius: 5px;
            padding: 2.5px 3px 3px 3px;
            text-align: center;
            margin-top: 1px;
        }
        .pill-normal {
            background-color: #15803d;
            color: #ffffff;
        }
        .pill-warning {
            background-color: #f59e0b;
            color: #1e293b;
        }
        .pill-danger {
            background-color: #dc2626;
            color: #ffffff;
        }
        .pill-no_het {
            background-color: #64748b;
            color: #ffffff;
        }
        .price-sub {
            font-size: 4.9pt;
            font-weight: bold;
            letter-spacing: 0.2px;
            line-height: 1.08;
            margin-bottom: 0.5px;
        }
        .price-val {
            font-size: 7.9pt;
            font-weight: bold;
            line-height: 1.12;
            white-space: nowrap;
        }
        .arrow-up {
            display: inline-block;
            font-size: 5.8pt;
            color: #fecaca;
            margin-left: 1px;
        }
        .pill-warning .arrow-up {
            color: #991b1b;
        }
        .pill-danger .arrow-up {
            color: #fef08a;
        }
        .arrow-down {
            display: inline-block;
            font-size: 5.8pt;
            color: #bbf7d0;
            margin-left: 1px;
        }
        .pill-warning .arrow-down {
            color: #14532d;
        }

        /* HET / HAP footer inside card */
        .het-row {
            margin-top: 2.5px;
            text-align: center;
            font-size: 5.3pt;
            font-weight: bold;
            color: #334155;
            line-height: 1.08;
            white-space: nowrap;
        }
        .het-diff-row {
            margin-top: 1.5px;
            text-align: center;
            line-height: 1.08;
            white-space: nowrap;
        }
        .het-diff-badge {
            display: inline-block;
            font-size: 4.9pt;
            font-weight: bold;
            padding: 0.8px 4.5px;
            border-radius: 3px;
        }
        .het-diff-normal {
            background-color: #ecfdf5;
            color: #15803d;
            border: 0.5px solid #a7f3d0;
        }
        .het-diff-warning {
            background-color: #fffbeb;
            color: #b45309;
            border: 0.5px solid #fde68a;
        }
        .het-diff-danger {
            background-color: #fef2f2;
            color: #dc2626;
            border: 0.5px solid #fecaca;
        }
        .het-row-muted {
            margin-top: 3px;
            text-align: center;
            font-size: 5pt;
            color: #94a3b8;
            line-height: 1.1;
        }

        /* Summary Lists Section (Bottom) */
        .summary-wrap {
            display: block;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            padding: 5px 7px;
            margin-top: 5px;
        }
        .summary-header {
            font-size: 6.3pt;
            font-weight: bold;
            color: #006565;
            margin-bottom: 3.5px;
            border-bottom: 0.8px solid #cbd5e1;
            padding-bottom: 2px;
        }
        .summary-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 3.5px 3px;
        }
        .summary-td {
            width: 50%;
            vertical-align: top;
            background-color: #ffffff;
            border: 0.8px solid #e2e8f0;
            border-radius: 5px;
            padding: 4px 6px;
        }
        .sum-title {
            font-size: 5.7pt;
            font-weight: bold;
            margin-bottom: 2px;
        }
        .sum-title-red {
            color: #b91c1c;
        }
        .sum-title-green {
            color: #15803d;
        }
        .sum-title-amber {
            color: #b45309;
        }
        .sum-title-slate {
            color: #334155;
        }
        .sum-body {
            font-size: 5.3pt;
            color: #334155;
            line-height: 1.28;
        }
        .sum-empty {
            color: #94a3b8;
            font-style: italic;
        }
        .sum-down-bar {
            margin-top: 2px;
            padding: 2px 5px;
            background-color: #ecfdf5;
            border: 0.7px solid #a7f3d0;
            border-radius: 4px;
            font-size: 5pt;
            color: #065f46;
            line-height: 1.22;
        }

        /* Footer Bar — pinned cleanly to bottom of A4 page, matching executive teal-gold theme */
        .footer-wrap {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            display: block;
            background-color: #004d4d;
            border-top: 2.5px solid #eab308;
            border-left: 1px solid #003d3d;
            border-right: 1px solid #003d3d;
            border-bottom: 1px solid #003d3d;
            border-radius: 8px;
            padding: 6px 9px;
            color: #ffffff;
        }
        .footer-table {
            width: 100%;
            table-layout: fixed;
        }
        .footer-left {
            width: 34%;
            vertical-align: middle;
            padding-right: 5px;
        }
        .footer-motto {
            font-size: 6pt;
            font-weight: bold;
            line-height: 1.2;
            color: #ffffff;
        }
        .footer-printed {
            font-size: 4.9pt;
            color: #bbf7d0;
            margin-top: 1.5px;
        }
        .footer-center {
            width: 24%;
            vertical-align: middle;
            text-align: center;
            padding: 0 3px;
        }
        .footer-badge {
            display: inline-block;
            background-color: #fde047;
            color: #14532d;
            font-size: 7.4pt;
            font-weight: bold;
            font-style: italic;
            padding: 3px 8px;
            border-radius: 8px;
            line-height: 1.12;
        }
        .footer-right {
            width: 42%;
            vertical-align: middle;
        }
        .legend-box {
            background-color: #ffffff;
            color: #1e293b;
            border-radius: 6px;
            padding: 3px 5px;
            font-size: 5.1pt;
            line-height: 1.24;
        }
        .swatch {
            display: inline-block;
            width: 5.5px;
            height: 5.5px;
            border-radius: 1.5px;
            vertical-align: middle;
            margin-right: 2px;
        }
    </style>
</head>
<body>
    {{-- EXECUTIVE GOVERNMENT HERO BANNER --}}
    <div class="header-wrap">
        <table class="header-table">
            <tr>
                <td class="header-left">
                    <div class="gov-eyebrow">
                        PEMERINTAH KABUPATEN INDRAMAYU &bull; DINAS KETAHANAN PANGAN DAN PERTANIAN
                    </div>
                    <div class="main-title">
                        <span class="title-white">INFO</span> <span class="title-gold">HARGA PANGAN</span>
                    </div>
                    <div class="title-accent-line"></div>
                    <div>
                        <span class="ribbon-market">{{ $periodRibbon }}</span>
                        <span class="period-bar">{{ $periodLeft }} {{ $periodRight }}</span>
                    </div>
                </td>
                <td class="header-right">
                    <div class="logo-card">
                        <table class="logo-table">
                            <tr>
                                <td style="width: 22%; text-align: left; vertical-align: middle;">
                                    @if ($indramayuLogoUri)
                                        <img src="{{ $indramayuLogoUri }}" class="logo-img" alt="Indramayu">
                                    @endif
                                </td>
                                <td style="width: 56%; text-align: center; vertical-align: middle; padding: 0 2px;">
                                    <div class="org-title">BIDANG KDP</div>
                                    <div class="org-sub">Ketersediaan &amp; Distribusi Pangan<br>DKPP Kab. Indramayu</div>
                                </td>
                                <td style="width: 22%; text-align: right; vertical-align: middle;">
                                    @if ($bapanasLogoUri)
                                        <img src="{{ $bapanasLogoUri }}" class="logo-img" alt="Bapanas">
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </div>
                    <div class="tagline-box">
                        Pangan Tersedia &bull; Harga Stabil &bull; Masyarakat Sejahtera
                    </div>
                </td>
            </tr>
        </table>
    </div>

    {{-- 5x5 COMMODITY CARDS GRID --}}
    <table class="grid-table">
        @foreach ($cardRows as $rowCards)
            <tr>
                @foreach ($rowCards as $card)
                    <td class="grid-cell">
                        @if ($card)
                            <div class="comm-card card-status-{{ $card['status'] }}">
                                {{-- Top Header Band: Name + Framed Thumbnail --}}
                                <div class="card-head-band">
                                    <table class="card-top-table">
                                        <tr>
                                            <td class="card-name-td">
                                                <div class="card-name">{{ \Illuminate\Support\Str::limit($card['name'], 28) }}</div>
                                            </td>
                                            <td class="card-img-td">
                                                @if ($card['image_uri'])
                                                    <span class="card-img-frame">
                                                        <img src="{{ $card['image_uri'] }}" class="card-img" alt="{{ $card['name'] }}">
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                    </table>
                                </div>

                                <div class="card-body-inner">
                                    {{-- Middle: Mini Sparkline Chart --}}
                                    <div class="sparkline-wrap">
                                        <img src="{{ $card['sparkline_uri'] }}" class="sparkline-img" alt="Tren">
                                    </div>

                                    {{-- Price Pill --}}
                                    <div class="price-pill pill-{{ $card['status'] }}">
                                        <div class="price-sub">{{ $priceLabel }}</div>
                                        <div class="price-val">
                                            @if ($card['price'] !== null && $card['price'] > 0)
                                                Rp. {{ number_format($card['price'], 0, ',', '.') }},-
                                                @if ($card['trend_dir'] === 'up')
                                                    <span class="arrow-up">&#9650;</span>
                                                @elseif ($card['trend_dir'] === 'down')
                                                    <span class="arrow-down">&#9660;</span>
                                                @endif
                                            @else
                                                Rp. -
                                            @endif
                                        </div>
                                    </div>

                                    {{-- HET / HAP Footer + Nominal & Percentage Diff Micro-Badge --}}
                                    @if ($card['het'] !== null && $card['het'] > 0)
                                        <div class="het-row">
                                            {{ $card['het_label_type'] }}: Rp. {{ number_format($card['het'], 0, ',', '.') }},-
                                        </div>
                                        @if ($card['het_diff_nominal'] !== null && $card['het_diff_pct'] !== null)
                                            @php
                                                $diffNom = (float) $card['het_diff_nominal'];
                                                $diffPct = (float) $card['het_diff_pct'];
                                                $diffSign = $diffNom > 0 ? '+' : ($diffNom < 0 ? '-' : '');
                                                $pctSign = $diffPct > 0 ? '+' : ($diffPct < 0 ? '-' : '');
                                                $absNomFmt = number_format(abs($diffNom), 0, ',', '.');
                                                $absPctFmt = number_format(abs($diffPct), 1, ',', '.');
                                                $diffClass = $card['status'] === 'danger'
                                                    ? 'het-diff-danger'
                                                    : ($card['status'] === 'warning' ? 'het-diff-warning' : 'het-diff-normal');
                                            @endphp
                                            <div class="het-diff-row">
                                                <span class="het-diff-badge {{ $diffClass }}">
                                                    @if ($diffNom == 0)
                                                        Sesuai {{ $card['het_label_type'] }} (0,0%)
                                                    @else
                                                        {{ $diffSign }}Rp {{ $absNomFmt }} ({{ $pctSign }}{{ $absPctFmt }}%)
                                                    @endif
                                                </span>
                                            </div>
                                        @endif
                                    @else
                                        <div class="het-row-muted">Tanpa HET / HAP</div>
                                    @endif
                                </div>
                            </div>
                        @else
                            <div class="comm-card-empty"></div>
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>

    {{-- RINGKASAN STATUS HET & PERUBAHAN HARGA --}}
    <div class="summary-wrap">
        <div class="summary-header">
            RINGKASAN EVALUASI HARGA KOMODITAS &bull; Perbandingan {{ $comparisonLabel }}
        </div>
        <table class="summary-table">
            <tr>
                <td class="summary-td">
                    <div class="sum-title sum-title-red">
                        &#9650; Komoditi di Atas HET / HAP ({{ count($aboveHetList) }})
                    </div>
                    <div class="sum-body">
                        @if (count($aboveHetList) > 0)
                            {{ implode(', ', $aboveHetList) }}
                        @else
                            <span class="sum-empty">Tidak ada komoditi di atas HET/HAP.</span>
                        @endif
                    </div>
                </td>
                <td class="summary-td">
                    <div class="sum-title sum-title-green">
                        &#10003; Komoditi di Bawah / Sesuai HET / HAP ({{ count($belowHetList) }})
                    </div>
                    <div class="sum-body">
                        @if (count($belowHetList) > 0)
                            {{ implode(', ', $belowHetList) }}
                        @else
                            <span class="sum-empty">Tidak ada data.</span>
                        @endif
                    </div>
                </td>
            </tr>
            <tr>
                <td class="summary-td">
                    <div class="sum-title sum-title-amber">
                        &#9650; Komoditi Mengalami Kenaikan ({{ count($priceUpList) }}) &mdash; {{ $comparisonLabel }}
                    </div>
                    <div class="sum-body">
                        @if (count($priceUpList) > 0)
                            {{ implode(', ', $priceUpList) }}
                        @else
                            <span class="sum-empty">Tidak ada komoditi yang mengalami kenaikan.</span>
                        @endif
                    </div>
                </td>
                <td class="summary-td">
                    <div class="sum-title sum-title-slate">
                        &bull; Komoditi Harga Tetap ({{ count($priceFlatList) }}) &mdash; {{ $comparisonLabel }}
                    </div>
                    <div class="sum-body">
                        @if (count($priceFlatList) > 0)
                            {{ implode(', ', $priceFlatList) }}
                        @else
                            <span class="sum-empty">Tidak ada komoditi dengan harga tetap.</span>
                        @endif
                    </div>
                </td>
            </tr>
        </table>
        @if (count($priceDownList) > 0)
            <div class="sum-down-bar">
                <strong>&#9660; Komoditi Mengalami Penurunan ({{ count($priceDownList) }}) &mdash; {{ $comparisonLabel }}:</strong>
                {{ implode(', ', $priceDownList) }}
            </div>
        @endif
    </div>

    {{-- FOOTER BAR --}}
    <div class="footer-wrap">
        <table class="footer-table">
            <tr>
                <td class="footer-left">
                    <div class="footer-motto">
                        Pantau terus harga pangan untuk ketahanan pangan keluarga dan daerah!
                    </div>
                    <div class="footer-printed">
                        Sumber: Panel Harga DKPP Indramayu &bull; Dicetak: {{ $printedAt }}
                    </div>
                </td>
                <td class="footer-center">
                    <span class="footer-badge">Pangan Aman,<br>Harga Wajar</span>
                </td>
                <td class="footer-right">
                    <div class="legend-box">
                        <div><strong>HET:</strong> Harga Eceran Tertinggi &bull; <strong>HAP:</strong> Harga Acuan Penjualan</div>
                        <div style="margin-top: 1px;">
                            <span class="swatch" style="background-color: #2e7d32;"></span>&le; HET/HAP &nbsp;
                            <span class="swatch" style="background-color: #facc15; border: 0.5px solid #ca8a04;"></span>+1&ndash;10% &nbsp;
                            <span class="swatch" style="background-color: #ef4444;"></span>&gt;10% &nbsp;
                            <span class="swatch" style="background-color: #7b848e;"></span>Tanpa HET
                        </div>
                        <div style="margin-top: 1px; color: #475569; font-style: italic;">
                            *Harga dalam Rp/Kg kecuali minyak dalam liter*
                        </div>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
