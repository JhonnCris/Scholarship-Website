function Get-IskoSnapshot {
    function Get-SnapshotEvidence($database, [string]$snapshot='') {
        $sql=@'
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SELECT count(*) FROM pg_tables WHERE schemaname='public';
SELECT count(*) FROM pg_constraint WHERE connamespace='public'::regnamespace AND NOT convalidated;
SELECT count(*) FROM pg_constraint WHERE connamespace='public'::regnamespace AND contype='f';
SELECT format('SELECT %L,count(*), encode(sha256(convert_to(json_agg(t order by row_to_json(t)::text COLLATE "C")::text,''UTF8'')),''hex'') FROM public.%I t',tablename,tablename) FROM pg_tables WHERE schemaname='public' ORDER BY tablename COLLATE "C"
\gexec
SELECT format('SELECT %L,last_value,is_called FROM public.%I',sequencename,sequencename) FROM pg_sequences WHERE schemaname='public' ORDER BY sequencename COLLATE "C"
\gexec
SELECT 'constraints',count(*) FROM pg_constraint WHERE connamespace='public'::regnamespace;
SELECT 'columns',count(*) FROM information_schema.columns WHERE table_schema='public';
SELECT 'migrations',count(*) FROM public.migrations;
SELECT 'sequences',count(*) FROM pg_sequences WHERE schemaname='public';
COMMIT;
'@
        if ($SourceName -eq 'Prisma') {
            # PG18 adds NOT NULL entries to pg_constraint. Compare required columns on both versions.
            $sql=$sql.Replace("SELECT 'constraints',count(*) FROM pg_constraint WHERE connamespace='public'::regnamespace;",
                "SELECT 'constraints', (SELECT count(*) FROM pg_constraint WHERE connamespace='public'::regnamespace AND contype <> 'n'), (SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND is_nullable='NO');")
        }
        if ($snapshot) {
            $sql=$sql.Replace('READ ONLY;', "READ ONLY; SET TRANSACTION SNAPSHOT '$snapshot';")
        }
        $result=$sql | & "$bin/psql" @pg -X -qAt -d $database -v ON_ERROR_STOP=1 2>$null
        if ($LASTEXITCODE -or !$result -or $result[-1] -notmatch '^sequences\|(\d+)$' -or ($result.Count -ne ([int]$result[0]+7+[int]$Matches[1])) -or [int]$result[1] -ne 0) { throw 'Snapshot evidence incomplete' }
        return $result
    }
    $env:PGTZ='UTC'
    & {
        # Keep the same MVCC snapshot open for both the evidence and pg_dump.
        $keeper=[Diagnostics.ProcessStartInfo]::new("$bin/psql")
        $keeper.UseShellExecute=$false
        $keeper.RedirectStandardInput=$keeper.RedirectStandardOutput=$keeper.RedirectStandardError=$true
        foreach ($arg in ($pg + @('-X','-qAt','-v','ON_ERROR_STOP=1','-d',$source))) { $keeper.ArgumentList.Add($arg) }
        $session=[Diagnostics.Process]::Start($keeper)
        try {
            $session.StandardInput.WriteLine('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY; SELECT pg_export_snapshot();')
            $session.StandardInput.Flush()
            $line=$session.StandardOutput.ReadLineAsync()
            if (!$line.Wait(25000) -or $line.Result -notmatch '^[0-9a-f]{8}-[0-9a-f]{8}-[0-9]+$') { throw 'No consistent snapshot' }
            $snapshot=$line.Result
            'Snapshot opened' | Write-Host
            $before=Get-SnapshotEvidence $source $snapshot
            'Evidence collected' | Write-Host
            $start = [Diagnostics.ProcessStartInfo]::new("$bin/pg_dump")
            if ($SourceName -eq 'Prisma') { $start.ArgumentList.Add('--exclude-extension=prisma_postgres') }
            $start.UseShellExecute = $false
            $start.RedirectStandardError = $start.RedirectStandardOutput = $true
            foreach ($arg in ($pg + @('-Fc',"--snapshot=$snapshot",'--lock-wait-timeout=3000','-d',$source))) { $start.ArgumentList.Add($arg) }
            $process = [Diagnostics.Process]::Start($start)
            $errors = $process.StandardError.ReadToEndAsync()
            $stream = [IO.MemoryStream]::new()
            $process.StandardOutput.BaseStream.CopyTo($stream)
            $process.WaitForExit()
            if ($process.ExitCode -or !$stream.Length) { throw 'Dump failed' }
            $bytes = $stream.ToArray()
            $hash = [Security.Cryptography.SHA256]::HashData($bytes)
            $manifest=[Text.Encoding]::UTF8.GetBytes(($before -join "`n"))
            return @{dump=$bytes; evidence=$manifest; digest=[Convert]::ToHexString($hash)}
        } finally {
            $session.StandardInput.Close()
            if (!$session.WaitForExit(5000)) { $session.Kill() }
            $session.Dispose()
        }
    }
}
