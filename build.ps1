# Ruta: /build.ps1
#
# Genera el ZIP instalable del plugin en builds/crea-X.Y.Z.zip.
# Uso, desde cualquier carpeta:
#   powershell -ExecutionPolicy Bypass -File .\build.ps1

$ErrorActionPreference = 'Stop'

$raiz      = $PSScriptRoot
$plugin    = Join-Path $raiz 'crea'
$principal = Join-Path $plugin 'crea.php'

# La versión se repite en la cabecera y en la constante: deben coincidir
$codigo    = [IO.File]::ReadAllText($principal)
$cabecera  = [regex]::Match($codigo, 'Version:\s+([0-9.]+)').Groups[1].Value
$constante = [regex]::Match($codigo, "'CREA_VERSION',\s*'([0-9.]+)'").Groups[1].Value
if (-not $cabecera -or $cabecera -ne $constante) {
    throw "La versión de la cabecera ($cabecera) y la de CREA_VERSION ($constante) no coinciden."
}

$destino = Join-Path $raiz 'builds'
New-Item -ItemType Directory -Force $destino | Out-Null
$zip = Join-Path $destino "crea-$cabecera.zip"

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

# Las rutas internas llevan «/»: con «\» el paquete no se descomprime bien en servidores Linux
$archivos = Get-ChildItem $plugin -Recurse -File | Where-Object { $_.FullName -notmatch '\\uploads\\' }
$flujo    = [IO.File]::Open($zip, [IO.FileMode]::Create)
$paquete  = New-Object IO.Compression.ZipArchive($flujo, [IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($archivo in $archivos) {
        $ruta = 'crea/' + $archivo.FullName.Substring($plugin.Length + 1).Replace('\', '/')
        [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($paquete, $archivo.FullName, $ruta) | Out-Null
    }
} finally {
    $paquete.Dispose()
    $flujo.Dispose()
}

Write-Host "Paquete: $zip"
Write-Host "Archivos: $($archivos.Count) | Versión: $cabecera"
