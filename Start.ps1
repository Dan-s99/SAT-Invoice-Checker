param([switch]$NoBrowser, [switch]$Test, [int]$Port = 8765)
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot

# Carga las extensiones solo durante esta ejecución. No cambia el php.ini global.
$phpExe = (Get-Command php.exe -ErrorAction Stop).Source
$env:COTEJO_PDF = (Get-Command pdftotext.exe -ErrorAction Stop).Source
$ext = Join-Path (Split-Path -Parent $phpExe) 'ext'
$phpArgs = @('-n', '-d', "extension_dir=$ext", '-d', 'extension=curl',
    '-d', 'extension=mbstring', '-d', 'extension=openssl', '-d', 'extension=zip',
    '-d', 'date.timezone=America/Mexico_City', '-d', 'display_errors=0',
    '-d', 'zend.exception_ignore_args=1', '-d', 'memory_limit=192M',
    '-d', 'upload_max_filesize=12M', '-d', 'post_max_size=24M', '-d', 'max_execution_time=75')
if ($Test) {
    & $phpExe @phpArgs 'tests/run.php'
    exit $LASTEXITCODE
}

# Sirve únicamente la carpeta public en la interfaz local.
if ($Port -lt 1024 -or $Port -gt 65535) { throw 'Puerto fuera de rango.' }
$address = "127.0.0.1:$Port"
$inUse = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners()
if ($inUse.Port -contains $Port) {
    try {
        $reply = Invoke-RestMethod -Uri "http://$address/status.php" -TimeoutSec 2
        if ($reply.app -eq 'cotejo-cfdi') {
            if (!$NoBrowser) { Start-Process "http://$address/" }
            exit 0
        }
    } catch { }
    throw "El puerto $Port esta ocupado. Usa Start.cmd -Port 8766"
}
Write-Host "Cotejo  |  http://$address/  |  Ctrl+C para cerrar"
if (!$NoBrowser) {
    # La ventana se abre solo al recibir la respuesta de Cotejo.
    $open = @"
for (`$i = 0; `$i -lt 25; `$i++) {
    try {
        `$check = Invoke-RestMethod -Uri 'http://$address/status.php' -TimeoutSec 1
        if (`$check.app -eq 'cotejo-cfdi') { Start-Process 'http://$address/'; break }
    } catch { }
    Start-Sleep -Milliseconds 250
}
"@
    Start-Process -FilePath 'powershell.exe' -ArgumentList @('-NoProfile','-Command',$open) -WindowStyle Hidden
}
# Solo el proceso servidor necesita los cuatro datos del ejemplo personal.
$env:COTEJO_SAMPLE = $null
$sample = Join-Path $PSScriptRoot 'private\sample.dpapi'
if (Test-Path -LiteralPath $sample) {
    try {
        Add-Type -AssemblyName System.Security
        $cipher = [IO.File]::ReadAllBytes($sample)
        $plain = [Security.Cryptography.ProtectedData]::Unprotect($cipher, $null, 'CurrentUser')
        $env:COTEJO_SAMPLE = [Text.Encoding]::UTF8.GetString($plain)
        [Array]::Clear($plain, 0, $plain.Length)
    } catch {
        Write-Host 'Ejemplo privado no disponible en este perfil.'
    }
}
& $phpExe @phpArgs '-S' $address '-t' 'public'
exit $LASTEXITCODE
