#Requires -Version 7.4
$ErrorActionPreference = 'Stop'
$root = $env:RUNNER_TEMP
$now = [datetime]::UtcNow
$month = $now.Date.AddDays(1-$now.Day)
$service = $env:RENDER_SERVICE
$database = $env:PRISMA_DATABASE
$readings = @{}
function Get-UsageReport([ValidateSet('Render','Prisma')]$vendor,[string]$path) {
    $base = @{Render='https://api.render.com/v1';Prisma='https://api.prisma.io/v1'}[$vendor]
    $key = ConvertTo-SecureString ([Environment]::GetEnvironmentVariable($vendor.ToUpperInvariant()+"_READ")) -AsPlainText -Force
    try {
        Invoke-RestMethod -Uri ($base+$path) -Authentication Bearer -Token $key -TimeoutSec 15 -MaximumRedirection 0
    } finally { $key.Dispose() }
}
function Format-UsageTime([datetime]$date) { $date.ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ') }
Push-Location "$PSScriptRoot/../../foundation"
try {


    try {
        $db = (Get-UsageReport Prisma '/databases').data
        if ($db.Count -ne 1 -or $db[0].id -cne $database -or $env:DB_HOST -notin $db[0].connections.endpoints.direct.host) { throw 'Database identity changed' }
        $usage = Get-UsageReport Prisma "/databases/$database/usage"
        if ($usage.period.start -ne $month -or $usage.metrics.operations.unit -ne 'ops' -or $null -eq $usage.metrics.operations.used) { throw 'Invalid period' }
        $readings.operations = [long]$usage.metrics.operations.used
        if ($usage.metrics.storage.unit -eq 'GiB' -and $usage.metrics.storage.used -gt 0) { $readings.storage = [double]$usage.metrics.storage.used }
    } catch { Write-Warning 'Prisma usage unavailable. Check token and database selection.' }
    try {
        $start = $month
        $created = (Get-UsageReport Render "/services/$service").createdAt
        if ($created -gt $start) { $start=$created.Date }
        $minutes = 0
        $mb = 0
        for ($day=$start; $day -lt $now; $day=$day.AddDays(1)) {
            $file = Join-Path $root ("day-"+$day.ToString('yyyyMMdd')+".json")
            if (Test-Path -LiteralPath $file) {
                $summary = Get-Content -LiteralPath $file -Raw | ConvertFrom-Json
            } else {
                $end = if ($day.AddDays(1) -lt $now) { $day.AddDays(1) } else { $now }
                $query = "resource=$service&startTime=$(Format-UsageTime $day)&endTime=$(Format-UsageTime $end)"
                $cpu = Get-UsageReport Render "/metrics/cpu-limit?$query"
                $net = Get-UsageReport Render "/metrics/bandwidth?$query"
                if ($net | Where-Object unit -ne 'mb') { throw 'Unexpected bandwidth unit' }
                $samples = @($cpu.values | Where-Object { $_.timestamp -ge $day -and $_.timestamp -lt $end -and $_.value -gt 0 } | Select-Object -ExpandProperty timestamp -Unique)
                $traffic = ($net.values | Where-Object { $_.timestamp -ge $day -and $_.timestamp -lt $end } | Measure-Object value -Sum).Sum
                $summary = @{minutes=$samples.Count;mb=[double]$traffic}
                if ($day.AddDays(1).AddHours(2) -lt $now) { $summary | ConvertTo-Json -Compress | Set-Content -LiteralPath $file }
            }
            $minutes += $summary.minutes
            $mb += $summary.mb
        }
        $readings.hours=$minutes/60
        $readings.bandwidth=$mb/1000
    } catch { Write-Warning 'Render metrics unavailable. Check monitoring access.' }
    try {
        $path="/services/$service/deploys?limit=100"
        $seconds=0
        do {
            $page=Get-UsageReport Render $path
            foreach ($entry in $page) {
                $deploy=$entry.deploy
                if ($deploy.startedAt -ge $month -and $deploy.finishedAt -gt $deploy.startedAt) {
                    $seconds+=($deploy.finishedAt-$deploy.startedAt).TotalSeconds
                }
            }
            $path="/services/$service/deploys?limit=100&cursor="+[uri]::EscapeDataString([string]$page[-1].cursor)
        } while ($page.Count -eq 100 -and $page[-1].deploy.createdAt -ge $month)
        $readings.build=$seconds/60
    } catch { Write-Warning 'Render deployment history unavailable.' }
    if ($readings.Count -ne 5) { throw 'No provider readings available.' }
    $env:ISKO_USAGE_DATA = $readings | ConvertTo-Json -Compress
    $env:ISKO_USAGE_MONTH = $month.ToString('yyyy-MM')
    @'
<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (getenv('ISKO_USAGE_MONTH')!==gmdate('Y-m') || !app()->environment('production')) exit(2);
$key='usage:providers:'.gmdate('Y-m');
$saved=Cache::store('database')->get($key,[]);
foreach(json_decode(getenv('ISKO_USAGE_DATA'),true,8,JSON_THROW_ON_ERROR) as $id=>$value){
    if(!in_array($id,['operations','storage','hours','build','bandwidth'],true)||!is_numeric($value)||$value<0)exit(3);
    $saved[$id]=['value'=>$value,'at'=>time()];
}
Cache::store('database')->put($key,$saved,now('UTC')->addMonthNoOverflow()->startOfMonth());
echo 'Usage snapshot saved';
'@ | php 2>&1 | Out-Null
    if ($LASTEXITCODE) { throw 'Usage snapshot failed.' }
} finally {
    Remove-Item Env:ISKO_USAGE_DATA,Env:ISKO_USAGE_MONTH -ErrorAction SilentlyContinue
    Pop-Location
}
