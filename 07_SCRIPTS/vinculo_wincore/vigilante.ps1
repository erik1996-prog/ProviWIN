# vigilante.ps1 - Vigilante del Vinculo Sistema (version limpia, agente de cobertura).
# Corre oculto. Arranca vinculo_wincore.php (puertos) con el usuario y la contrasena guardados CIFRADOS en esta laptop
# y, aparte, vinculo_cobertura_agente.php (cobertura, appcrm) con la misma clave. Si alguno se cae, lo vuelve a arrancar.
# Wincore - codigos de salida:
#   0 = lo detuvo el usuario  -> termina
#   2 = clave anulada/sin permiso -> termina
#   3 = Wincore no acepto usuario/contrasena -> termina
#   4 = sesion de Wincore cerrada/vencio -> reentra en 15 s
#   5 = sin VPN/internet/SGS -> reintenta cada minuto
# El agente de cobertura se mantiene solo (no reporta codigos aqui): si sale, se vuelve a lanzar.
# Detener: acceso directo "Detener Vinculo Sistema" (crea <registro>.detener).
$ErrorActionPreference = 'Stop'
$local = Join-Path $env:LOCALAPPDATA 'SGS'
$registro = Join-Path $local 'vinculo_wincore.log'
$detener = $registro + '.detener'
$pidArchivo = Join-Path $local 'vinculo_wincore.pid'
$estadoArchivo = Join-Path $local 'vinculo_wincore.estado'
$config = Join-Path $env:APPDATA 'SGS\vinculo_wincore.json'
$acceso = Join-Path $env:APPDATA 'SGS\vinculo_wincore_acceso.json'
$programa = Join-Path $PSScriptRoot 'vinculo_wincore.php'
$php = Join-Path $PSScriptRoot 'php\php.exe'
$propio = Test-Path $php
if (-not $propio) { $php = 'C:\xampp\php\php.exe' }
$extensiones = if ($propio) { "-n -d extension_dir=`"$(Join-Path $PSScriptRoot 'php\ext')`" -d extension=curl -d extension=openssl -d extension=mbstring " } else { '' }

# --- Agente de Cobertura (appcrm) ---
$coberturaPrograma = Join-Path $PSScriptRoot 'vinculo_cobertura_agente.php'
$coberturaCfg = Join-Path $PSScriptRoot 'vinculo_cobertura.json'
$coberturaLog = Join-Path $local 'vinculo_cobertura.log'
$coberturaDetener = $coberturaLog + '.detener'
$script:cobertura = $null
function RevisarCobertura {
    if (-not (Test-Path $coberturaPrograma)) { return }
    if (Test-Path ($coberturaLog + '.apagado')) { return }   # se apagó a propósito o la clave no sirve: no se relanza hasta abrir "Vinculo Sistema"
    if ($script:cobertura -and -not $script:cobertura.HasExited) { return }
    try {
        Remove-Item $coberturaDetener -ErrorAction SilentlyContinue
        $psi = New-Object Diagnostics.ProcessStartInfo $php
        $psi.Arguments = "$extensiones`"$coberturaPrograma`" `"$coberturaCfg`" `"$coberturaLog`""
        $psi.WorkingDirectory = $PSScriptRoot
        $psi.UseShellExecute = $false
        $psi.CreateNoWindow = $true
        $script:cobertura = [Diagnostics.Process]::Start($psi)
        Anotar 'Agente de Cobertura iniciado (SGS/appcrm).'
    } catch { Anotar "No se pudo iniciar el agente de Cobertura: $($_.Exception.Message)" }
}
function DetenerCobertura {
    # Aviso suave para que el agente haga 'desactivar' en el SGS antes de cerrarse.
    try { Set-Content -Path $coberturaDetener -Value '1' -Encoding ASCII } catch { }
    if ($script:cobertura -and -not $script:cobertura.HasExited) {
        if (-not $script:cobertura.WaitForExit(4000)) { try { Stop-Process -Id $script:cobertura.Id -Force -ErrorAction SilentlyContinue } catch { } }
    }
    Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -like '*vinculo_cobertura_agente.php*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
    Remove-Item $coberturaDetener -ErrorAction SilentlyContinue
    $script:cobertura = $null
}

function Anotar($texto) {
    $linea = "[$(Get-Date -Format 'dd/MM HH:mm:ss')] $texto"
    if ((Test-Path $registro) -and (Get-Item $registro).Length -gt 1MB) { Set-Content -Path $registro -Value '' -Encoding UTF8 }
    Add-Content -Path $registro -Value $linea -Encoding UTF8
}
function Estado($texto) { Set-Content -Path $estadoArchivo -Value $texto -Encoding UTF8 }

[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

function GuardarCadenaWincore {
    try {
        $datosCfg = Get-Content $config -Raw -Encoding UTF8 | ConvertFrom-Json
        $servidor = ([Uri]($(if ($datosCfg.wincore) { "$($datosCfg.wincore)" } else { 'https://wincore.win.pe' }))).Host
        $tcp = New-Object Net.Sockets.TcpClient
        if ($tcp.ConnectAsync($servidor, 443).Wait(8000)) {
            $resultado = @{ pem = $null }
            $validar = [Net.Security.RemoteCertificateValidationCallback]{
                param($remitente, $certificado, $cadena, $errores)
                if ($errores -eq [Net.Security.SslPolicyErrors]::None) {
                    $resultado.pem = ($cadena.ChainElements | ForEach-Object {
                        "-----BEGIN CERTIFICATE-----`n" + [Convert]::ToBase64String($_.Certificate.RawData, 'InsertLineBreaks') + "`n-----END CERTIFICATE-----"
                    }) -join "`n"
                }
                return ($errores -eq [Net.Security.SslPolicyErrors]::None)
            }
            $ssl = New-Object Net.Security.SslStream($tcp.GetStream(), $false, $validar)
            try { $ssl.AuthenticateAsClient($servidor) } catch { }
            if ($resultado.pem) { [IO.File]::WriteAllText((Join-Path $local 'wincore_ca.pem'), $resultado.pem + "`n", [Text.Encoding]::ASCII) }
            $ssl.Dispose()
        }
        $tcp.Dispose()
    } catch { }
}

New-Item -ItemType Directory -Force -Path $local | Out-Null
Remove-Item $detener -ErrorAction SilentlyContinue
Set-Content -Path $pidArchivo -Value $PID
$reinicios = New-Object System.Collections.Generic.List[datetime]
Anotar 'Vigilante iniciado.'
RevisarCobertura          # el agente de Cobertura arranca aunque todavia no este configurado Wincore
try {
    while (-not (Test-Path $detener)) {
        if (-not (Test-Path $config) -or -not (Test-Path $acceso)) { Anotar 'Falta la configuracion o la contrasena guardada: abre "Vinculo Sistema".'; Estado 'sin_configurar'; break }
        $datos = Get-Content $acceso -Raw -Encoding UTF8 | ConvertFrom-Json
        # Equipo solo para Cobertura (sin Wincore ni VPN): solo el agente de Cobertura.
        if ($datos.sin_wincore -or $datos.solo_phoenix) {
            Anotar 'Modo sin Wincore: solo el agente de Cobertura.'
            Estado 'funcionando'
            while (-not (Test-Path $detener)) { RevisarCobertura; Start-Sleep -Seconds 5 }
            break
        }
        try { $segura = ConvertTo-SecureString $datos.contrasena } catch { Anotar 'No se pudo leer la contrasena guardada (otro usuario de Windows?): abre "Vinculo Sistema" y escribela de nuevo.'; Estado 'contrasena'; break }

        GuardarCadenaWincore
        $psi = New-Object Diagnostics.ProcessStartInfo $php
        $psi.Arguments = "$extensiones`"$programa`" `"$config`" `"$registro`""
        $psi.WorkingDirectory = $PSScriptRoot
        $psi.UseShellExecute = $false
        $psi.CreateNoWindow = $true
        $psi.RedirectStandardInput = $true
        $proceso = [Diagnostics.Process]::Start($psi)
        $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
        try {
            $bytes = [Text.UTF8Encoding]::new($false).GetBytes([string]$datos.usuario + "`n" + [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) + "`n")
            $proceso.StandardInput.BaseStream.Write($bytes, 0, $bytes.Length)
            $proceso.StandardInput.Close()
            [Array]::Clear($bytes, 0, $bytes.Length)
        } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
        Estado 'funcionando'
        while (-not $proceso.WaitForExit(5000)) { RevisarCobertura }   # mientras atiende Wincore, revisa el agente de Cobertura
        $codigo = $proceso.ExitCode
        if (Test-Path $detener) { break }

        $seguir = $false
        switch ($codigo) {
            0 { Estado 'detenido' }
            2 { Anotar 'La clave del programa no es valida o fue anulada: genera otra en Consultar puertos y abre "Vinculo Sistema".'; Estado 'clave' }
            3 { Anotar 'Wincore no acepto el usuario o la contrasena guardados: abre "Vinculo Sistema" y escribelos de nuevo.'; Estado 'contrasena' }
            default {
                $espera = if ($codigo -eq 5) { 60 } else { 15 }
                $ahora = Get-Date
                $reinicios.Add($ahora)
                $reinicios.RemoveAll({ param($x) ($ahora - $x).TotalMinutes -gt 10 }) | Out-Null
                if ($reinicios.Count -gt 10) { $espera = 300 }
                Anotar "Se vuelve a conectar solo en $espera s."
                Estado 'reconectando'
                for ($i = 0; $i -lt $espera -and -not (Test-Path $detener); $i++) { Start-Sleep -Seconds 1; RevisarCobertura }
                $seguir = $true
            }
        }
        if (-not $seguir) { break }
    }
} finally {
    DetenerCobertura
    Remove-Item $pidArchivo, $detener -ErrorAction SilentlyContinue
    Anotar 'Vigilante detenido.'
}
