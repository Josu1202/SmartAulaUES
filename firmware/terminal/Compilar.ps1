[CmdletBinding()]
param(
    [string]$Port = 'COM6',
    [switch]$Upload,
    [switch]$PlacaEstandar,
    [string]$Bootloader = (Join-Path $env:USERPROFILE 'Documents/SmartAulaUES/terminal-fisica/recuperacion-xmc-207018/SmartAulaOLED/bootloader.bin')
)

$ErrorActionPreference = 'Stop'
$cli = Join-Path $env:ProgramFiles 'Arduino IDE/resources/app/lib/backend/resources/arduino-cli.exe'
$cliConfig = Join-Path $env:USERPROFILE '.arduinoIDE/arduino-cli.yaml'
$loaderHash = 'E3E5AE4C8A3CAAC445FCF804A3A5712BEB27A572C56BF78AD59CE59CA947E9F2'

if (!(Test-Path -LiteralPath $cli -PathType Leaf)) { throw 'Se requiere Arduino IDE con arduino-cli.' }
if (!$PlacaEstandar -and (!(Test-Path -LiteralPath $Bootloader -PathType Leaf) -or (Get-FileHash -LiteralPath $Bootloader).Hash -ne $loaderHash)) {
    throw 'Se requiere el bootloader original del respaldo XMC 20:7018.'
}

$local = Join-Path $env:LOCALAPPDATA 'SmartAulaUES/terminal-firmware'
$workspace = if ($PlacaEstandar) { Join-Path $local 'placa-estandar' } else { $local }
$libraries = Join-Path $local 'bibliotecas'
$staging = Join-Path $workspace 'SmartAulaTerminal'
$out = Join-Path $workspace 'compilado'
$paths = @($libraries, $staging, $out)
foreach ($path in $paths) { New-Item -ItemType Directory -Path $path -Force | Out-Null }

$packages = @(
    @{ Org='adafruit'; Name='Adafruit_PN532-1.3.4'; Sha='8d2e541a3cbb1f72dc848ea14b186dbbda9c39371a506eb2519912bbedf5fa6c' },
    @{ Org='adafruit'; Name='Adafruit_BusIO-1.17.4'; Sha='c7bab1b6c6eee64b50964c8e149b795719a01f1d9dfcdcef170b35daa696349b' },
    @{ Org='bblanchon'; Name='ArduinoJson-7.4.3'; Sha='cd8d2f7e4f06eb7e215beecb0de5326a82d047a994e84246572ad73ddc52746f' },
    @{ Org='ricmoo'; Name='QRCode-0.0.1'; Sha='6b7a8b420065eb6659d8a89655c4073b28255720e8c493580f483fb936469284' },
    @{ Org='olikraus'; Name='U8g2-2.36.19'; Sha='c9de6e5a5aa2e2884d3296c6a86be4bc2770e27b11d4302ab5134273ccb6a670' }
)
$libraryArgs = foreach ($package in $packages) {
    $zip = Join-Path $libraries ($package.Name + '.zip')
    if (!(Test-Path -LiteralPath $zip)) {
        Invoke-WebRequest -Uri "https://downloads.arduino.cc/libraries/github.com/$($package.Org)/$($package.Name).zip" -OutFile $zip
    }
    if ((Get-FileHash -LiteralPath $zip).Hash -ne $package.Sha) { throw "Huella inesperada: $($package.Name)" }
    $library = Join-Path $libraries $package.Name
    if (!(Test-Path -LiteralPath (Join-Path $library 'library.properties'))) {
        Expand-Archive -LiteralPath $zip -DestinationPath $libraries -Force
    }
    if ($package.Name -ne 'QRCode-0.0.1') {
        '--library'
        $library
    }
}

$source = Join-Path $PSScriptRoot 'SmartAulaTerminal'
foreach ($file in 'SmartAulaTerminal.ino', 'TerminalFirmware.cpp', 'TerminalNdef.h', 'TerminalCA.h') {
    Copy-Item -LiteralPath (Join-Path $source $file) -Destination (Join-Path $staging $file) -Force
}
# ESP-IDF distribuye otro qrcode.h. La ruta explícita selecciona este generador.
$qr = Join-Path $staging 'src/ricmoo'
New-Item -ItemType Directory -Path $qr -Force | Out-Null
foreach ($file in 'qrcode.c', 'qrcode.h') {
    Copy-Item -LiteralPath (Join-Path $libraries "QRCode-0.0.1/src/$file") -Destination (Join-Path $qr $file) -Force
}
$qrHeader = Join-Path $qr 'qrcode.h'
$compatibility = 'typedef unsigned char bool;\r?\nstatic const bool false = 0;\r?\nstatic const bool true = 1;'
$header = [IO.File]::ReadAllText($qrHeader)
if ([regex]::Matches($header, $compatibility).Count -ne 1) { throw 'Cabecera QRCode distinta de la esperada.' }
# GCC del core ESP32 4.0 compila en C23, donde bool, false y true son palabras reservadas.
[IO.File]::WriteAllText($qrHeader, [regex]::Replace($header, $compatibility, '#include <stdbool.h>'), [Text.UTF8Encoding]::new($false))
Copy-Item -LiteralPath (Join-Path $libraries 'QRCode-0.0.1/LICENSE.txt') -Destination (Join-Path $qr 'LICENSE.txt') -Force
if (!$PlacaEstandar) {
    Copy-Item -LiteralPath $Bootloader -Destination (Join-Path $staging 'bootloader.bin') -Force
}

$fqbn = 'esp32:esp32:esp32s3:FlashMode=dio,FlashSize=16M,PSRAM=disabled,CDCOnBoot=default,UploadSpeed=115200'
& $cli --config-file $cliConfig compile --fqbn $fqbn @libraryArgs --warnings default --build-path "$workspace/build" --output-dir $out $staging
if ($LASTEXITCODE) { throw 'Falló la compilación.' }
$compiledLoader = Join-Path $out 'SmartAulaTerminal.ino.bootloader.bin'
if (!$PlacaEstandar -and (Get-FileHash -LiteralPath $compiledLoader).Hash -ne $loaderHash) { throw 'La imagen contiene otro cargador.' }
Write-Host "Compilado verificado en $out"

if ($Upload) {
    if ([System.IO.Ports.SerialPort]::GetPortNames() -notcontains $Port) { throw "El puerto $Port no está disponible." }
    $espTool = Join-Path $env:LOCALAPPDATA 'Arduino15/packages/esp32/tools/esptool_py/5.3.1/esptool.exe'
    $flash = (& $espTool --chip esp32s3 --port $Port flash-id | Out-String)
    if ($LASTEXITCODE -or $flash -notmatch 'Detected flash size:\s+16MB') { throw 'Se requiere una ESP32-S3 con flash de 16 MB.' }
    $xmc = $flash -match 'Manufacturer:\s+20\b' -and $flash -match 'Device:\s+7018\b'
    if ($PlacaEstandar -and $xmc) { throw 'Esta placa XMC 20:7018 requiere su bootloader de recuperación.' }
    if (!$PlacaEstandar -and !$xmc) { throw 'La placa no coincide con el respaldo XMC 20:7018.' }
    & $cli --config-file $cliConfig upload --fqbn $fqbn --port $Port --verify --input-dir $out $staging
    if ($LASTEXITCODE) { throw 'Falló la carga.' }
}
