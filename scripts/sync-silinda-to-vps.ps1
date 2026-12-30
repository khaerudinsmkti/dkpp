param(
    [string]$VpsUrl = "https://bidangkdp.my.id",
    [Parameter(Mandatory=$true)]
    [string]$Token,
    [string]$BeginDate = "",
    [string]$EndDate = ""
)

$ErrorActionPreference = "Stop"
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$todayWib = [System.TimeZoneInfo]::ConvertTimeBySystemTimeZoneId(
    (Get-Date),
    "SE Asia Standard Time"
).ToString("yyyy-MM-dd")

if ([string]::IsNullOrWhiteSpace($BeginDate)) { $BeginDate = $todayWib }
if ([string]::IsNullOrWhiteSpace($EndDate))   { $EndDate = $BeginDate }

$VpsUrl = $VpsUrl.TrimEnd("/")
$locationId = "405"
$locationName = "Pasar Indramayu"

$defaultCommodities = @(
    @{ id = 24;  name = "Beras Premium";         unit = "Kg" },
    @{ id = 1;   name = "Beras Medium";          unit = "Kg" },
    @{ id = 2;   name = "Cabai Merah";           unit = "Kg" },
    @{ id = 17;  name = "Cabai Merah Keriting";  unit = "Kg" },
    @{ id = 18;  name = "Cabai Rawit Merah";     unit = "Kg" },
    @{ id = 3;   name = "Bawang Merah";          unit = "Kg" },
    @{ id = 15;  name = "Bawang Putih";          unit = "Kg" },
    @{ id = 4;   name = "Daging Ayam Broiler";   unit = "Kg" },
    @{ id = 5;   name = "Telur Ayam Ras";        unit = "Kg" },
    @{ id = 6;   name = "Daging Sapi";           unit = "Kg" },
    @{ id = 7;   name = "Minyak Goreng Kemasan"; unit = "Liter" },
    @{ id = 26;  name = "Minyak Goreng Curah";   unit = "Liter" },
    @{ id = 113; name = "Minyak Kita";           unit = "Liter" },
    @{ id = 8;   name = "Gula Pasir";            unit = "Kg" },
    @{ id = 11;  name = "Kacang Kedelai";        unit = "Kg" },
    @{ id = 12;  name = "Tepung Terigu Curah";   unit = "Kg" },
    @{ id = 88;  name = "Tepung Segitiga Biru";  unit = "Kg" },
    @{ id = 33;  name = "Garam";                 unit = "Kg" },
    @{ id = 45;  name = "Ikan Kembung";          unit = "Kg" },
    @{ id = 72;  name = "Ikan Bandeng";          unit = "Kg" }
)

Write-Host "[$todayWib] Mengambil daftar komoditas dari $VpsUrl..."
$commodities = $defaultCommodities
try {
    $commResp = Invoke-RestMethod -Uri "$VpsUrl/api/silinda-push/commodities" -Method Get -Headers @{
        "Accept" = "application/json"
        "X-Silinda-Token" = $Token
    } -TimeoutSec 15
    if ($commResp.ok -and $commResp.commodities.Count -gt 0) {
        $commodities = $commResp.commodities
        if ($commResp.location_id) { $locationId = [string]$commResp.location_id }
        if ($commResp.location_name) { $locationName = [string]$commResp.location_name }
    }
} catch {
    Write-Warning "Gagal mengambil daftar komoditas dari VPS, memakai daftar default: $($_.Exception.Message)"
}

$itemsToPush = @()
foreach ($c in $commodities) {
    $cid = [int]$c.id
    $cname = [string]$c.name
    $cunit = [string]$c.unit
    $url = "https://svc-silinda.jabarprov.go.id/rewrite/v1/public/graphic_data?commodity_id=$cid&location_id=$locationId&span=day&type=price&begin=$BeginDate&end=$EndDate&limit=0&location_type=market&source=-&level=all"

    try {
        # Gunakan curl.exe bawaan Windows agar TLS fingerprint diterima server Silinda/Cloudflare
        $rawJson = & curl.exe -sS --max-time 15 `
            -H "Accept: application/json, text/plain, */*" `
            -H "Origin: https://silinda.jabarprov.go.id" `
            -H "Referer: https://silinda.jabarprov.go.id/" `
            -A "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36" `
            $url

        if ([string]::IsNullOrWhiteSpace($rawJson)) {
            Write-Warning "Gagal tarik $cname (ID $cid): Respon kosong."
            continue
        }

        $res = $rawJson | ConvertFrom-Json
        if ($res.status -eq "ok" -and $res.data.Count -gt 0) {
            $series = $res.data[0]
            $apiCommName = ([string]$series.commodity_name).TrimEnd("*", " ")
            $finalName = if ($apiCommName) { $apiCommName } else { $cname }
            $apiLegend = ([string]$series.legend) -replace "^Harga\s+", ""
            $finalLocName = if ($apiLegend) { $apiLegend } else { $locationName }

            $entryCount = 0
            foreach ($entry in $series.result) {
                $dStr = [string]$entry.date
                if ($dStr -notmatch "^\d{4}-\d{2}-\d{2}$") { continue }
                $priceVal = [double]$entry.value

                # Khusus Garam (ID 33): harga 1/4 kg dikalikan 4 menjadi harga per Kg
                if ($cid -eq 33 -and $priceVal -gt 0) {
                    $priceVal = $priceVal * 4
                }

                $itemsToPush += @{
                    location_id    = $locationId
                    location_name  = $finalLocName
                    commodity_id   = $cid
                    commodity_name = $finalName
                    unit           = $cunit
                    date           = $dStr
                    price          = $priceVal
                }
                $entryCount++
            }
            Write-Host "OK: $finalName (ID $cid) - $entryCount data" -ForegroundColor DarkGray
        } else {
            Write-Warning "Gagal tarik $cname (ID $cid): Status $($res.status) $($res.message)"
        }
    } catch {
        Write-Warning "Gagal tarik $cname (ID $cid): $($_.Exception.Message)"
    }
    Start-Sleep -Milliseconds 120
}

if ($itemsToPush.Count -eq 0) {
    Write-Host "INFO: Belum ada data harga di Silinda untuk rentang $BeginDate s.d. $EndDate (kemungkinan data hari ini belum diinput di server Silinda)." -ForegroundColor Yellow
    exit 0
}

Write-Host "Mengirim $($itemsToPush.Count) baris data ke $VpsUrl/api/silinda-push..."
$batchSize = 200
$totalSynced = 0

for ($i = 0; $i -lt $itemsToPush.Count; $i += $batchSize) {
    $endIdx = [Math]::Min($i + $batchSize - 1, $itemsToPush.Count - 1)
    $chunk = @($itemsToPush[$i..$endIdx])
    $payloadJson = @{
        token = $Token
        items = $chunk
    } | ConvertTo-Json -Depth 5 -Compress

    $pushResp = Invoke-RestMethod -Uri "$VpsUrl/api/silinda-push" -Method Post -Headers @{
        "Accept"          = "application/json"
        "Content-Type"    = "application/json"
        "X-Silinda-Token" = $Token
    } -Body ([System.Text.Encoding]::UTF8.GetBytes($payloadJson)) -TimeoutSec 30

    if ($pushResp.ok) {
        $totalSynced += [int]$pushResp.synced_rows
        Write-Host "Batch terkirim: $totalSynced / $($itemsToPush.Count) baris" -ForegroundColor DarkGray
    } else {
        Write-Error "GAGAL: $($pushResp.message)"
        exit 1
    }
}

Write-Host "SUKSES: Total $totalSynced baris data ($BeginDate s.d. $EndDate) berhasil disimpan ke VPS." -ForegroundColor Green
