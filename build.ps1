# crea/build.ps1
# ============================================================
#  CREA - Empaquetador (PowerShell)
#
#  Genera el ZIP del plugin listo para instalar en WordPress:
#  builds\crea-<versión>.zip
#
#  Uso: doble clic en empaquetar.bat, o desde PowerShell:
#    powershell -ExecutionPolicy Bypass -File .\build.ps1
#
#  Autor   : Juan Carlos De La Cruz Eligio | @enfcarloseligio
#  Licencia: GPL-2.0-or-later
# ============================================================

$ErrorActionPreference = 'Stop'

# ------------------------------------------------------------
# CONFIGURACIÓN
# ------------------------------------------------------------
$Nombre            = 'crea'
$Raiz              = $PSScriptRoot
$Plugin            = Join-Path $Raiz 'crea'
$Principal         = Join-Path $Plugin 'crea.php'
$Builds            = Join-Path $Raiz 'builds'
$AvisoRepetidos    = 3
$PatronesExcluidos = '*.md', '*.log', '*.sh', '*.ps1', '*.bat', '*.zip', '*.tmp', '*.bak', '.DS_Store', 'Thumbs.db', 'desktop.ini'
$CarpetasExcluidas = '.git', 'node_modules', 'vendor', '.vscode', '.idea', 'uploads'

function Mostrar([string]$Texto, [string]$Color = 'Gray') { Write-Host $Texto -ForegroundColor $Color }
function Terminar([string]$Texto) { Mostrar "ERROR: $Texto" 'Red'; exit 1 }

Mostrar ''
Mostrar '============================================================' 'Cyan'
Mostrar '  CREA - Generador de paquete para WordPress' 'Cyan'
Mostrar '============================================================' 'Cyan'

# ------------------------------------------------------------
# 1. VERSIÓN
# Se repite en la cabecera y en la constante: deben coincidir.
# ------------------------------------------------------------
Mostrar '[1/5] Leyendo la versión...' 'Cyan'
if (-not (Test-Path $Principal)) { Terminar "No se encontró $Principal" }

$codigo    = [IO.File]::ReadAllText($Principal)
$Version   = [regex]::Match($codigo, "'CREA_VERSION',\s*'([0-9.]+)'").Groups[1].Value
$cabecera  = [regex]::Match($codigo, '(?m)^\s*\*\s*Version:\s*(\S+)').Groups[1].Value
if (-not $Version -or $Version -ne $cabecera) {
    Terminar "La cabecera Version ($cabecera) y CREA_VERSION ($Version) no coinciden. Corrígelas en crea\crea.php."
}
Mostrar "      Versión: $Version" 'Green'

$historial = Join-Path $Raiz 'CHANGELOG.md'
if ((Test-Path $historial) -and -not [IO.File]::ReadAllText($historial).Contains("## [$Version]")) {
    Mostrar "      AVISO: el CHANGELOG no tiene la entrada [$Version]." 'Yellow'
}

# ------------------------------------------------------------
# 2. GIT
# Solo informa; el ZIP se genera de todos modos.
# ------------------------------------------------------------
Mostrar '[2/5] Revisando Git...' 'Cyan'
if ((Get-Command git -ErrorAction SilentlyContinue) -and (Test-Path (Join-Path $Raiz '.git'))) {
    $cambios = @(git -C $Raiz status --porcelain -- crea).Count
    if ($cambios -gt 0) { Mostrar "      AVISO: hay $cambios archivo(s) del plugin sin confirmar." 'Yellow' }
    else { Mostrar '      Todo confirmado.' 'Green' }
} else {
    Mostrar '      Se omite: no hay Git o no es un repositorio.'
}

# ------------------------------------------------------------
# 3. NOMBRE DEL ZIP
# Si ya existe uno de esta versión, agrega (1), (2)... y no lo reemplaza.
# ------------------------------------------------------------
Mostrar '[3/5] Eligiendo el nombre...' 'Cyan'
New-Item -ItemType Directory -Force $Builds | Out-Null
$archivoZip = "$Nombre-$Version.zip"
$repetidos  = 0
while (Test-Path -LiteralPath (Join-Path $Builds $archivoZip)) {
    $repetidos++
    $archivoZip = "$Nombre-$Version($repetidos).zip"
}
Mostrar "      Archivo: $archivoZip" 'Green'
if ($repetidos -ge $AvisoRepetidos) {
    Mostrar "      AVISO: ya hay $repetidos paquetes de la $Version. ¿Falta subir el número de versión?" 'Yellow'
}

# ------------------------------------------------------------
# 4. COMPRESIÓN
# Las rutas internas llevan «/»: con «\» falla en servidores Linux.
# ------------------------------------------------------------
Mostrar '[4/5] Comprimiendo...' 'Cyan'
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$archivos = @(Get-ChildItem -LiteralPath $Plugin -Recurse -File -Force | Where-Object {
    $archivo  = $_
    $carpetas = $archivo.DirectoryName.Substring($Plugin.Length).Split('\')
    -not ($PatronesExcluidos | Where-Object { $archivo.Name -like $_ }) -and
    -not ($carpetas | Where-Object { $CarpetasExcluidas -contains $_ })
})
$rutaZip = Join-Path $Builds $archivoZip
$flujo   = [IO.File]::Open($rutaZip, [IO.FileMode]::CreateNew)
$paquete = New-Object IO.Compression.ZipArchive($flujo, [IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($archivo in $archivos) {
        $interna = "$Nombre/" + $archivo.FullName.Substring($Plugin.Length + 1).Replace('\', '/')
        [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($paquete, $archivo.FullName, $interna, [IO.Compression.CompressionLevel]::Optimal) | Out-Null
    }
} finally {
    $paquete.Dispose()
    $flujo.Dispose()
}

# ------------------------------------------------------------
# 5. COMPROBACIÓN
# ------------------------------------------------------------
Mostrar '[5/5] Comprobando el paquete...' 'Cyan'
$leido    = [IO.Compression.ZipFile]::OpenRead($rutaZip)
$entradas = @($leido.Entries | ForEach-Object { $_.FullName })
$leido.Dispose()
if ($entradas.Count -ne $archivos.Count -or $entradas -notcontains "$Nombre/crea.php" -or ($entradas -match '\\')) {
    Terminar 'El ZIP quedó incompleto o con rutas incorrectas. No lo instales.'
}

Mostrar ''
Mostrar "  Versión  : $Version" 'Green'
Mostrar "  Paquete  : $rutaZip" 'Green'
Mostrar ('  Tamaño   : {0:N1} KB' -f ((Get-Item -LiteralPath $rutaZip).Length / 1KB)) 'Green'
Mostrar "  Archivos : $($entradas.Count)" 'Green'
Mostrar ''
Mostrar '  Para instalarlo: Plugins > Añadir nuevo > Subir plugin.'
Mostrar ''
