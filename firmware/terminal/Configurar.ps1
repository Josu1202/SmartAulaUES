[CmdletBinding()]
param([string]$Port = 'COM6', [ValidateSet('Configurar','Estado','Prueba','PruebaNfc','DiagnosticoNfc')][string]$Accion = 'Configurar')

$ErrorActionPreference = 'Stop'
$command = switch ($Accion) {
    'Estado' { 'STATUS' }
    'Prueba' { 'TEST' }
    'PruebaNfc' { 'TEST-NFC' }
    'DiagnosticoNfc' { 'DIAG-NFC' }
    'Configurar' {
        $ssid = Read-Host 'Nombre de la red Wi-Fi de 2,4 GHz'
        $wifi = Read-Host 'Contraseña del Wi-Fi' -AsSecureString
        $key = Read-Host 'Clave privada de Terminales físicas' -AsSecureString
        $wifiText = [Net.NetworkCredential]::new('', $wifi).Password
        $keyText = [Net.NetworkCredential]::new('', $key).Password
        if ($keyText -cnotmatch '\A[0-9a-f]{64}\z') { throw 'La clave debe tener 64 caracteres hexadecimales en minúscula.' }
        $headers = @{ Accept = 'application/json'; Authorization = 'Bearer ' + $keyText }
        try {
            $probe = Invoke-WebRequest -Uri 'https://smartaulaues.duckdns.org/api/v1/terminal/state' `
                -Headers $headers -SkipHttpErrorCheck -MaximumRedirection 0 -TimeoutSec 12
        } catch {
            throw 'No se pudo comprobar la clave con el host HTTPS. Comprueba la conexión del PC.'
        } finally {
            Remove-Variable headers -ErrorAction SilentlyContinue
        }
        if ($probe.StatusCode -eq 401) { throw 'SmartAulaUES rechazó la clave. Copia la clave vigente de Terminales físicas o rótala en Coordinación.' }
        if ($probe.StatusCode -ne 200) { throw "El host devolvió HTTP $($probe.StatusCode) al validar la clave." }
        Write-Host 'Clave aceptada por SmartAulaUES. Enviando configuración por USB.'
        'PROVISION ' + (@{ssid=$ssid; password=$wifiText; secret=$keyText} | ConvertTo-Json -Compress)
    }
}

$serial = [IO.Ports.SerialPort]::new($Port, 115200)
$serial.DtrEnable = $false
$serial.RtsEnable = $false
$serial.Encoding = [Text.UTF8Encoding]::new($false)
try {
    $serial.Open()
    Start-Sleep -Milliseconds 1500
    $serial.DiscardInBuffer()
    $serial.WriteLine($command)
    $capture = [Text.StringBuilder]::new()
    $watch = [Diagnostics.Stopwatch]::StartNew()
    $response = 'Configuracion (guardada|privada invalida)|No se pudo guardar|Estado \||Prueba local de OLED|Prueba de avisos NFC terminada|Avisos NFC no disponibles|Termina el registro NFC'
    $timeout = if ($Accion -eq 'DiagnosticoNfc') { 18000 } else { 8000 }
    if ($Accion -eq 'DiagnosticoNfc') {
        Write-Host 'Acerca una tarjeta al PN532 para identificar su formato sin escribir.'
        $response = 'Diagnostico NFC \|'
    }
    while ($watch.ElapsedMilliseconds -lt $timeout) {
        [void]$capture.Append($serial.ReadExisting())
        if ($capture.ToString() -match "(?m)^($response).*\n") { break }
        Start-Sleep -Milliseconds 100
    }
    $result = $capture.ToString() -split '\r?\n' |
        Where-Object { $_ -match "^($response)" } |
        Select-Object -First 1
    if (!$result) { throw 'La terminal no respondió por USB. Cierra el monitor serie y revisa el puerto.' }
    if ($result -match '^(Configuracion privada invalida|No se pudo guardar)') { throw 'La terminal rechazó la configuración.' }
    if ($result -match '^(Avisos NFC no disponibles|Termina el registro NFC)') { throw $result }
    $result
} finally {
    $serial.Dispose()
    Remove-Variable command,wifiText,keyText -ErrorAction SilentlyContinue
    if ($wifi) { $wifi.Dispose() }
    if ($key) { $key.Dispose() }
}
