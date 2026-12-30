param([ValidateSet('usage','sender','discovery','monster','prisma')][string]$Task)
$ErrorActionPreference='Stop'
$phase='configuration'
try {
    if ($Task -eq 'sender') { & "$PSScriptRoot/Sender.ps1"; return }
    if (!$env:DB_USERNAME -or !$env:DB_PASSWORD) { throw 'Missing access' }
    $env:DB_HOST='db.prisma.io'
    $env:DB_DATABASE='postgres'
    $env:DB_PORT='5432'
    $env:DB_SSLMODE='verify-full'
    $env:PGSSLROOTCERT='/etc/ssl/certs/ca-certificates.crt'
    $env:PGCONNECT_TIMEOUT='15'
    $env:PGGSSENCMODE='disable'
    if ($Task -in 'prisma','monster') {
        $phase='encrypted backup'
        & "$PSScriptRoot/Backup.ps1" -SourceName $Task
        return
    }
    $env:APP_KEY='base64:'+ [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
    $env:APP_NAME='IskoLink'
    $env:APP_ENV='production'
    $env:OFFICIAL_DIRECTORY_ONLY=$env:AUTOMATIC_PUBLICATION='false'
    $env:APP_DEBUG=$env:MONSTERASP_STAGING='false'
    $env:DB_CONNECTION='pgsql'
    $env:OFFICIAL_CATALOG=$env:ISKOLINK_RELEASE_ENABLED=$env:ISKOLINK_CATALOG_APPROVED='true'
    $env:MAIL_MAILER=$env:SESSION_DRIVER='array'
    $env:CACHE_STORE='database'
    $env:QUEUE_CONNECTION='sync'
    $env:LOG_CHANNEL='null'
    if ($Task -eq 'usage') {
        $phase='provider usage'
        & "$PSScriptRoot/Usage.ps1"
        'Five provider readings saved.'
    } elseif ($Task -eq 'discovery') {
        Set-Location "$PSScriptRoot/../../foundation"
        $env:COLLECTION_ENABLED='true'
        foreach ($phase in 'isko:announcements','isko:feeds','isko:scan-stored') {
            $lines=php artisan $phase --no-interaction 2>&1
            if ($phase -eq 'isko:feeds') {
                $failed=$LASTEXITCODE -or !($lines -match '^[a-z-]+ (skipped|new [0-9]+|failed [a-zA-Z]+)$')
                continue
            }
            if ($phase -eq 'isko:scan-stored' -and ($failed -or @($lines -match '^Due sources [0-9]+ outcomes [a-z0-9":,{}\[\]]+$').Count -ne 1)) { throw 'Discovery failure' }
            if ($LASTEXITCODE) { throw 'Command failed' }
            "$phase completed."
        }
    } else { throw 'Unknown task' }
} catch {
    Write-Warning "Operation failed during $phase."
    exit 1
}
