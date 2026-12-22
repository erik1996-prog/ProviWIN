# 07_SCRIPTS/vinculo_wincore/Vinculo Wincore.ps1 - Abre el programa "Vínculo Wincore" (2026-11-19; 2026-11-20 siempre conectado).
# Lo llama "Vinculo Wincore.cmd" (con "auto" desde el inicio de Windows: sin preguntas).
# La primera vez pide la dirección del SGS, la clave del programa (Consultar puertos → Programa «Vínculo Wincore» → Crear clave del programa) y el
# usuario y la contraseña de Wincore. La contraseña se guarda CIFRADA solo en esta laptop (cifrado de Windows: solo este usuario
# de Windows puede leerla) para que el programa vuelva a entrar solo si Wincore cierra la sesión. Nunca sale de la laptop.
# Arranca el vigilante (vigilante.ps1) oculto, espera a que diga "Vinculado" (o el motivo si no pudo) y se cierra sola.
# Lo que pasa queda en %LOCALAPPDATA%\SGS\vinculo_wincore.log. Para detenerlo: "Detener Vinculo Wincore.cmd".
param([string]$modo = '')
$auto = $modo -eq 'auto'
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.UTF8Encoding]::new($false)
$Host.UI.RawUI.WindowTitle = 'Vínculo Sistema · SGS'
$config = Join-Path $env:APPDATA 'SGS\vinculo_wincore.json'
$acceso = Join-Path $env:APPDATA 'SGS\vinculo_wincore_acceso.json'
$local = Join-Path $env:LOCALAPPDATA 'SGS'
$registro = Join-Path $local 'vinculo_wincore.log'
$pidArchivo = Join-Path $local 'vinculo_wincore.pid'
$estadoArchivo = Join-Path $local 'vinculo_wincore.estado'
$vigilante = Join-Path $PSScriptRoot 'vigilante.ps1'
New-Item -ItemType Directory -Force -Path (Split-Path $config), $local | Out-Null
function Salir($codigo) { if (-not $auto) { Write-Host ''; Read-Host '  Pulsa Enter para cerrar' }; exit $codigo }

# ¿Ya está funcionando? (el vigilante deja su número de proceso)
if (Test-Path $pidArchivo) {
    $anterior = Get-Process -Id ([int](Get-Content $pidArchivo -Raw)) -ErrorAction SilentlyContinue
    if ($anterior -and $anterior.ProcessName -like 'powershell*') {
        if (-not $auto) {
            Write-Host ''
            Write-Host '  El Vínculo Sistema ya está funcionando en segundo plano.' -ForegroundColor Green
            Write-Host '  Para detenerlo usa el acceso directo «Detener Vínculo Sistema» o Desactivar en el SGS.'
            Start-Sleep -Seconds 4
        }
        exit 0
    }
}

$estado = if (Test-Path $estadoArchivo) { (Get-Content $estadoArchivo -Raw -Encoding UTF8).Trim() } else { '' }
$datos = $null
if (Test-Path $config) { try { $datos = Get-Content $config -Raw -Encoding UTF8 | ConvertFrom-Json } catch { $datos = $null } }
$faltaConfig = -not $datos -or -not $datos.sgs -or -not $datos.clave -or $estado -eq 'clave'
$faltaAcceso = -not (Test-Path $acceso) -or $estado -eq 'contrasena'
if ($auto -and ($faltaConfig -or $faltaAcceso)) { exit 0 }      # al encender, sin datos completos no se pregunta nada

if (-not $auto) {
    Write-Host ''
    Write-Host '  VÍNCULO SISTEMA · SGS' -ForegroundColor DarkYellow
    Write-Host '  Atiende puertos (Wincore) y abre el puente de Cobertura, en segundo plano.'
    Write-Host ''
}
if ($faltaConfig) {
    if ($estado -eq 'clave') { Write-Host '  La clave del programa fue anulada o cambió: pega la nueva.' -ForegroundColor Yellow }
    else { Write-Host '  Primera vez: configura el programa.' -ForegroundColor Cyan }
    $sgs = if ($datos -and $datos.sgs -and $estado -eq 'clave') { "$($datos.sgs)" } else { ([string](Read-Host '  Dirección del SGS (la del navegador, sin index.php)')).Trim().TrimEnd('/') }
    $clave = ([string](Read-Host '  Clave del programa (Consultar puertos → Programa «Vínculo Wincore» → Crear clave del programa)')).Trim()
    if (-not $sgs -or -not $clave) { Write-Host '  Faltan datos.' -ForegroundColor Red; Salir 1 }
    [IO.File]::WriteAllText($config, (@{ sgs = $sgs; clave = $clave } | ConvertTo-Json), [Text.UTF8Encoding]::new($false))
    Write-Host '  Configuración guardada.'
    Write-Host ''
}
if ($faltaAcceso) {
    if ($estado -eq 'contrasena') { Write-Host '  Wincore no aceptó la contraseña guardada: escríbela de nuevo.' -ForegroundColor Yellow }
    # 2026-11-26: vacío = este equipo es solo para el puente de Cobertura (sin Wincore ni VPN).
    $usuario = ([string](Read-Host '  Usuario de Wincore (déjalo vacío si este equipo es solo para Cobertura)')).Trim()
    if (-not $usuario) {
        [IO.File]::WriteAllText($acceso, (@{ sin_wincore = $true } | ConvertTo-Json), [Text.UTF8Encoding]::new($false))
        Write-Host '  Este equipo queda solo para el puente de Cobertura (sin Wincore).' -ForegroundColor DarkGray
    } else {
    $segura = Read-Host '  Contraseña de Wincore' -AsSecureString
    if (-not $segura -or $segura.Length -eq 0) { Write-Host '  Falta la contraseña.' -ForegroundColor Red; Salir 1 }
    # Cifrado de Windows (DPAPI) del usuario actual: el texto guardado no sirve en otra laptop ni con otro usuario de Windows.
    [IO.File]::WriteAllText($acceso, (@{ usuario = $usuario; contrasena = (ConvertFrom-SecureString $segura) } | ConvertTo-Json), [Text.UTF8Encoding]::new($false))
    $segura.Dispose()
    Write-Host '  Contraseña guardada cifrada en esta laptop: el programa volverá a entrar solo si Wincore cierra la sesión.' -ForegroundColor DarkGray
    }
}

# 2026-12-05: Phoenix ya no va por la laptop (lo lee n8n). Si quedó guardado su usuario y contraseña de antes, se borran.
if (Test-Path $acceso) {
    $acc = Get-Content $acceso -Raw -Encoding UTF8 | ConvertFrom-Json
    if ($acc.PSObject.Properties.Name -match '^phoenix_') {
        $nuevo = @{}
        $acc.PSObject.Properties | Where-Object { $_.Name -notmatch '^phoenix_' } | ForEach-Object { $nuevo[$_.Name] = $_.Value }
        [IO.File]::WriteAllText($acceso, ($nuevo | ConvertTo-Json), [Text.UTF8Encoding]::new($false))
    }
    Remove-Item (Join-Path $local 'vinculo_phoenix.estado') -ErrorAction SilentlyContinue
}

# El bot de Telegram ya no va por la laptop (2026-12-08: lo maneja n8n). Se borra el token que haya quedado guardado.
if (Test-Path $acceso) {
    $acc = Get-Content $acceso -Raw -Encoding UTF8 | ConvertFrom-Json
    if ($acc.PSObject.Properties.Name -contains 'telegram_token' -or $acc.PSObject.Properties.Name -contains 'telegram_no') {
        $nuevo = @{}
        $acc.PSObject.Properties | Where-Object { $_.Name -notin @('telegram_token', 'telegram_no') } | ForEach-Object { $nuevo[$_.Name] = $_.Value }
        [IO.File]::WriteAllText($acceso, ($nuevo | ConvertTo-Json), [Text.UTF8Encoding]::new($false))
    }
}
Remove-Item (Join-Path $local 'vinculo_telegram.estado') -ErrorAction SilentlyContinue
# Cobertura (2026-12-12): abrir el programa (o encender la laptop) vuelve a permitir que el agente de cobertura arranque.
Remove-Item (Join-Path $local 'vinculo_cobertura.log.apagado') -ErrorAction SilentlyContinue

Set-Content -Path $estadoArchivo -Value '' -Encoding UTF8
$desde = if (Test-Path $registro) { (Get-Item $registro).Length } else { 0 }
Start-Process -FilePath (Join-Path $env:WINDIR 'System32\WindowsPowerShell\v1.0\powershell.exe') -WindowStyle Hidden `
    -ArgumentList '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$vigilante`""
if ($auto) { exit 0 }

Write-Host ''
Write-Host '  Iniciando sesión en Wincore…'
$fin = (Get-Date).AddSeconds(75)
while ((Get-Date) -lt $fin) {
    Start-Sleep -Milliseconds 700
    $nuevo = ''
    if (Test-Path $registro) {
        $fs = [IO.File]::Open($registro, 'Open', 'Read', 'ReadWrite')
        try { if ($fs.Length -gt $desde) { $fs.Seek($desde, 'Begin') | Out-Null; $nuevo = (New-Object IO.StreamReader($fs, [Text.Encoding]::UTF8)).ReadToEnd() } } finally { $fs.Dispose() }
    }
    $estado = if (Test-Path $estadoArchivo) { (Get-Content $estadoArchivo -Raw -Encoding UTF8).Trim() } else { '' }
    if ($nuevo -match 'Vinculado con el SGS hasta las ([0-9:]+)') {
        Write-Host ''
        Write-Host "  Listo: Vínculo Sistema activo hasta las $($Matches[1])." -ForegroundColor Green
        Write-Host '  Funciona en segundo plano y vuelve a entrar solo si Wincore cierra la sesión. Esta ventana se cierra sola.'
        Start-Sleep -Seconds 5; exit 0
    }
    if ($estado -in 'contrasena', 'clave', 'sin_configurar') {
        Write-Host ''
        Write-Host '  No se pudo activar:' -ForegroundColor Red
        ($nuevo -split "`r?`n" | Where-Object { $_ } | Select-Object -Last 2) | ForEach-Object { Write-Host "  $_" }
        Write-Host '  Vuelve a abrir «Vínculo Sistema»: te pedirá de nuevo lo que falta.' -ForegroundColor DarkGray
        Salir 1
    }
    if ($nuevo -match 'Se vuelve a conectar solo en 60') {
        Write-Host ''
        Write-Host '  Todavía no llega a Wincore o al SGS (¿VPN conectada?). Seguirá intentando solo cada minuto, en segundo plano.' -ForegroundColor Yellow
        Start-Sleep -Seconds 6; exit 0
    }
}
Write-Host '  Wincore está tardando. Seguirá intentando solo en segundo plano; el detalle queda en' $registro -ForegroundColor Yellow
Salir 0
