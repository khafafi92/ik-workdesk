param(
    [switch] $InstallAtLogon,
    [string] $PhpPath = 'php'
)

$ErrorActionPreference = 'Stop'
$project = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$artisan = Join-Path $project 'artisan'
$php = (Get-Command $PhpPath -CommandType Application -ErrorAction Stop).Source
if ($InstallAtLogon) {
    $startup = [Environment]::GetFolderPath('Startup')
    $linkPath = Join-Path $startup 'IK WorkDesk - Tanya Aku OCR.lnk'
    $shell = New-Object -ComObject WScript.Shell
    $link = $shell.CreateShortcut($linkPath)
    if ((Test-Path -LiteralPath $linkPath) -and !$link.Arguments.Contains('"' + $PSCommandPath + '"')) {
        throw "Pintasan sudah digunakan oleh instalasi lain: $linkPath"
    }
    $link.TargetPath = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $link.Arguments = "-NoProfile -NonInteractive -WindowStyle Hidden -File `"$PSCommandPath`" -PhpPath `"$php`""
    $link.WorkingDirectory = $project
    $link.Description = 'Jalankan worker OCR Tanya Aku saat pengguna masuk ke Windows.'
    $link.Save()
    Write-Output "Pintasan masuk Windows terpasang: $linkPath"
}
$worker = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" | Where-Object {
    $_.CommandLine -like "*$artisan*" -and $_.CommandLine -match 'queue:work.+--queue=tanya-aku-ocr(?:\s|$)'
} | Select-Object -First 1
if ($worker) {
    Write-Output "Worker Tanya Aku OCR aktif (PID $($worker.ProcessId))."
    return
}
$worker = Start-Process $php -ArgumentList @(
        "`"$artisan`"", 'queue:work', 'database', '--queue=tanya-aku-ocr', '--sleep=3', '--tries=1', '--timeout=155'
    ) -WorkingDirectory $project -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $project 'storage/logs/tanya-aku-ocr.log') `
        -RedirectStandardError (Join-Path $project 'storage/logs/tanya-aku-ocr-error.log')
Start-Sleep -Seconds 2
if ($worker.HasExited) { throw 'Worker OCR berhenti. Periksa storage/logs/tanya-aku-ocr-error.log.' }
Write-Output "Worker Tanya Aku OCR aktif (PID $($worker.Id))."
