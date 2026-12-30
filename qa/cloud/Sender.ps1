#Requires -Version 7.4
# Read-only. Keep provider records, credentials and exception bodies out of logs.
$ErrorActionPreference = 'Stop'
$domain = 'iskolink.abrdns.com'

$phase = 'credential access'
try {
    $key = ConvertTo-SecureString $env:MAIL_PUBLIC -AsPlainText -Force
    $secret = ConvertTo-SecureString $env:MAIL_SECRET -AsPlainText -Force
    $credential = [pscredential]::new([Net.NetworkCredential]::new('', $key).Password, $secret)
    $phase = 'Mailjet'
    $api = @{ Authentication='Basic'; Credential=$credential; MaximumRedirection=0; TimeoutSec=20 }
    $dns = (Invoke-RestMethod @api -Uri "https://api.mailjet.com/v3/REST/dns/$domain").Data
    $sender = (Invoke-RestMethod @api -Uri "https://api.mailjet.com/v3/REST/sender?Domain=$domain").Data
    if ($dns.Count -ne 1 -or $dns[0].Domain -ne $domain -or $dns[0].DKIMStatus -ne 'OK' -or
        $dns[0].SPFStatus -ne 'OK' -or !($sender | Where-Object { $_.Email -in "*@$domain","accounts@$domain" -and $_.Status -eq 'Active' })) {
        throw 'Sender status'
    }
    $phase = 'delegation'
    $servers = @(Resolve-DnsName $domain -Type NS -DnsOnly | Where-Object Type -eq NS | Select-Object -ExpandProperty NameHost -Unique)
    if ($servers.Count -ne 4 -or ($servers | Where-Object { $_ -notmatch '^ns7[1-4]\.cloudns\.(net|com|uk)$' })) { throw 'Delegation' }
    foreach ($server in $servers) {
        $phase = 'authoritative TXT'
        function Get-SenderRecord([string]$Name) {
            Resolve-DnsName $Name -Type TXT -Server $server -DnsOnly | Where-Object Type -eq TXT | ForEach-Object { $_.Strings -join '' }
        }
        $spf = @(Get-SenderRecord $domain | Where-Object { $_ -match '^v=spf1 ' })
        if ($spf.Count -ne 1 -or $spf[0] -notmatch 'include:spf\.mailjet\.com( |$)') { throw 'SPF' }
        $dkim = @(Get-SenderRecord "mailjet._domainkey.$domain")
        if ($dkim.Count -ne 1 -or ($dkim[0] -creplace '\s','') -cne ($dns[0].DKIMRecordValue -creplace '\s','')) { throw 'DKIM' }
        $dmarc = @(Get-SenderRecord "_dmarc.$domain" | Where-Object { $_ -match '^v=DMARC1;' })
        if ($dmarc.Count -ne 1 -or $dmarc[0] -notmatch ';\s*p=(none|quarantine|reject)(;|$)') { throw 'DMARC' }
    }
    'Sender and four authoritative servers verified.'
} catch {
    Write-Warning "Sender health failed at $phase. Review privately."
    exit 1
}
