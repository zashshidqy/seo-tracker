# SEO TRACKER V2 — Safe Non-Destructive Local Backup Verification (Windows PowerShell)
param(
    [string]$BackupDir = "storage\backups",
    [string]$MysqldumpPath = "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe"
)

$ErrorActionPreference = "Stop"
if (-not (Test-Path $BackupDir)) { New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null }

$envMap = @{}
if (Test-Path ".env") {
    Get-Content ".env" | ForEach-Object {
        $line = $_.Trim()
        if ($line -and -not $line.StartsWith('#') -and $line.Contains('=')) {
            $idx = $line.IndexOf('=')
            $envMap[$line.Substring(0, $idx).Trim()] = $line.Substring($idx + 1).Trim().Trim('"').Trim("'")
        }
    }
}

$dbHost = if ($envMap['DB_HOST']) { $envMap['DB_HOST'] } else { '127.0.0.1' }
$dbPort = if ($envMap['DB_PORT']) { $envMap['DB_PORT'] } else { '3306' }
$dbName = if ($envMap['DB_DATABASE']) { $envMap['DB_DATABASE'] } else { 'seo_tracker' }
$dbUser = if ($envMap['DB_USERNAME']) { $envMap['DB_USERNAME'] } else { 'root' }
$dbPass = $envMap['DB_PASSWORD']

$ts = Get-Date -Format "yyyyMMdd_HHmmss"
$outFile = Join-Path $BackupDir "${dbName}_${ts}.sql"

$env:MYSQL_PWD = $dbPass
& $MysqldumpPath --single-transaction --quick --host=$dbHost --port=$dbPort --user=$dbUser $dbName --result-file=$outFile
$env:MYSQL_PWD = ""

if ($LASTEXITCODE -ne 0 -or -not (Test-Path $outFile) -or (Get-Item $outFile).Length -eq 0) {
    throw "Backup failed or output file is empty."
}

$hash = (Get-FileHash -Path $outFile -Algorithm SHA256).Hash
Set-Content -Path "${outFile}.sha256" -Value "$hash  $(Split-Path $outFile -Leaf)"
Write-Output "Backup verified: $outFile ($([math]::Round((Get-Item $outFile).Length / 1KB, 1)) KB) SHA256=$hash"
