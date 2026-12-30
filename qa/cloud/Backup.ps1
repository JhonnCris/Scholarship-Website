using namespace System.Security.Cryptography
using namespace System.Security.Cryptography.Pkcs
using namespace System.Security.Cryptography.X509Certificates
param([ValidateSet('prisma','monster')][string]$SourceName, [switch]$Synthetic)
$ErrorActionPreference='Stop'
. "$PSScriptRoot/Snapshot.ps1"
$SourceName=if ($SourceName -eq 'prisma') {'Prisma'} else {'Monster'}
$bin='/usr/lib/postgresql/18/bin'
if ($Synthetic) {
    $source='fixture'
    $pg=@('-h','127.0.0.1','-p','55432','-U','runner','-w')
    function New-FixtureCert {
        $request=[CertificateRequest]::new('CN=fixture',[RSA]::Create(2048),[HashAlgorithmName]::SHA256,[RSASignaturePadding]::Pkcs1)
        $request.CreateSelfSigned([datetimeoffset]::UtcNow.AddMinutes(-1),[datetimeoffset]::UtcNow.AddHours(1))
    }
    $recipient=New-FixtureCert
    $signer=New-FixtureCert
} else {
    $auth=$env:DRIVE_AUTH | ConvertFrom-Json
    if ($auth.folder -notmatch '^[a-zA-Z0-9_-]+$') { throw 'Drive folder missing' }
    $recipient=[X509CertificateLoader]::LoadCertificate([Convert]::FromBase64String($env:RECIPIENT))
    $signer=[X509CertificateLoader]::LoadPkcs12([Convert]::FromBase64String($env:SIGNER),'',[X509KeyStorageFlags]::EphemeralKeySet)
    if ($recipient.Thumbprint -eq $signer.Thumbprint) { throw 'Separate signing key required' }
    if ($SourceName -eq 'Monster') {
        $env:DB_HOST=$env:MONSTER_HOST
        $env:DB_DATABASE=$env:DB_USERNAME
        $env:PGSSLROOTCERT=Join-Path $env:RUNNER_TEMP 'issuer.crt'
        [IO.File]::WriteAllBytes($env:PGSSLROOTCERT,[Convert]::FromBase64String($env:TRUST_ROOT))
    }
    $source=$env:DB_DATABASE
    $pg=@('-h',$env:DB_HOST,'-p','5432','-U',$env:DB_USERNAME,'-w')
    $env:PGSSLMODE='verify-full'
    $env:PGPASSWORD=$env:DB_PASSWORD
}
$env:PGOPTIONS='-c default_transaction_read_only=on -c statement_timeout=90000'
'Opening snapshot'
$snapshotData=Get-IskoSnapshot
'Snapshot complete'
$env:PGPASSWORD=$env:PGOPTIONS=$null
$id=$SourceName+'-'+[guid]::NewGuid().ToString('N')
$data=@{id=$id;completed=[datetime]::UtcNow.ToString('o');digest=$snapshotData.digest
    dump=[Convert]::ToBase64String($snapshotData.dump);evidence=[Convert]::ToBase64String($snapshotData.evidence)} | ConvertTo-Json -Compress
$cms=[EnvelopedCms]::new([ContentInfo]::new([Text.Encoding]::UTF8.GetBytes($data)),[AlgorithmIdentifier]::new([Oid]::new('2.16.840.1.101.3.4.1.42')))
$cms.Encrypt([CmsRecipient]::new($recipient))
$signed=[SignedCms]::new([ContentInfo]::new($cms.Encode()))
$signed.ComputeSignature([CmsSigner]::new($signer))
$bytes=$signed.Encode()
$check=[SignedCms]::new()
$check.Decode($bytes)
$check.CheckSignature($true)
if ($check.SignerInfos[0].Certificate.Thumbprint -cne $signer.Thumbprint) { throw 'Wrong signer' }
if ($Synthetic) {
    $copy=[EnvelopedCms]::new()
    $copy.Decode($check.ContentInfo.Content)
    $copy.Decrypt([X509Certificate2Collection]::new($recipient))
    $doc=[Text.Encoding]::UTF8.GetString($copy.ContentInfo.Content) | ConvertFrom-Json
    $plain=[Convert]::FromBase64String($doc.dump)
    if ([Convert]::ToHexString([SHA256]::HashData($plain)) -cne $snapshotData.digest) { throw 'Digest mismatch' }
    $file=Join-Path $env:RUNNER_TEMP "$id.fixture"
    [IO.File]::WriteAllBytes($file,$plain)
    & "$bin/pg_restore" @pg --exit-on-error --no-owner --no-acl -d $SourceName $file
    if ($LASTEXITCODE) { throw 'Restore failed' }
    $value=& "$bin/psql" @pg -XAt -d $SourceName -c 'select label from migrations'
    if ($LASTEXITCODE -or $value -cne 'synthetic') { throw 'Fixture mismatch' }
    "$SourceName synthetic round trip passed"
    return
}
'Encrypted archive verified'
$oauth=Invoke-RestMethod 'https://oauth2.googleapis.com/token' -Method Post -MaximumRedirection 0 -Body @{
    client_id=$auth.client_id;client_secret=$auth.client_secret;refresh_token=$auth.refresh_token;grant_type='refresh_token'
}
'Drive authorization complete'
$params=@{Authentication='Bearer';Token=ConvertTo-SecureString $oauth.access_token -AsPlainText -Force;MaximumRedirection=0;TimeoutSec=60}
$drive='https://www.googleapis.com/drive/v3'
$quota=(Invoke-RestMethod @params "$drive/about?fields=storageQuota").storageQuota
if ([long]$quota.limit - [long]$quota.usage - $bytes.Length -lt 256MB) { throw 'Storage reserve' }
$folder=Invoke-RestMethod @params "$drive/files/$($auth.folder)?fields=shared,trashed,mimeType,ownedByMe"
if ($folder.shared -or $folder.trashed -or !$folder.ownedByMe -or $folder.mimeType -ne 'application/vnd.google-apps.folder') { throw 'Unsafe folder' }
'Private destination confirmed'
$meta=@{name="$id.p7m";parents=@($auth.folder)} | ConvertTo-Json -Compress
$body=[Net.Http.MultipartContent]::new('related')
$body.Add([Net.Http.StringContent]::new($meta,[Text.Encoding]::UTF8,'application/json'))
$part=[Net.Http.ByteArrayContent]::new($bytes)
$part.Headers.ContentType=[Net.Http.Headers.MediaTypeHeaderValue]::new('application/pkcs7-mime')
$body.Add($part)
$url='https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,sha256Checksum,parents'
$handler=[Net.Http.HttpClientHandler]::new()
$handler.AllowAutoRedirect=$false
$client=[Net.Http.HttpClient]::new($handler)
try {
    $client.DefaultRequestHeaders.Authorization=[Net.Http.Headers.AuthenticationHeaderValue]::new('Bearer',$oauth.access_token)
    $response=$client.PostAsync($url,$body).GetAwaiter().GetResult()
    if (!$response.IsSuccessStatusCode) { Write-Warning "Upload status $([int]$response.StatusCode)"; throw 'Upload failed' }
    $result=$response.Content.ReadAsStringAsync().GetAwaiter().GetResult() | ConvertFrom-Json
} finally { $body.Dispose(); $client.Dispose() }
if ($result.sha256Checksum -ne [Convert]::ToHexString([SHA256]::HashData($bytes)) -or $auth.folder -cnotin $result.parents) { throw 'Remote checksum mismatch' }
'Encrypted upload and Drive checksum verified.'
