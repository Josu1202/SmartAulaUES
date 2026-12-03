# Terminal SmartAulaUES en ESP32-S3

El firmware se conecta a `https://smartaulaues.duckdns.org` por HTTPS con verificación de certificados. La OLED muestra el QR corto del portal. El PN532 lee y escribe credenciales NDEF de SmartAulaUES en etiquetas NFC Forum Type 2, como NTAG213, NTAG215 y NTAG216. El LED verde y el buzzer activo confirman la respuesta de SmartAulaUES después de un registro NFC o de una activación.

## Montaje y carga

Usa el conector `COM` del ESP32-S3 N16R8 por USB y comparte `GND` en la breadboard. El sketch usa el perfil SSD1306 128 × 64 de la prueba previa.

| Componente | Conexiones |
| --- | --- |
| OLED | `VCC` a `3V3`, `GND`, SDA en GPIO 8, SCL en GPIO 9 |
| PN532 V3 en SPI | `VCC` a `3V3`, `GND`, SS en GPIO 10, MOSI en 11, SCK en 12, MISO en 13. Selector 1 OFF y 2 ON. |
| LED verde | GPIO 4, resistencia de 330 Ω, ánodo del LED y cátodo a `GND` |
| Buzzer activo de 3,3 V | GPIO 5 a la base del 2N3904 mediante 470 Ω, emisor a `GND`, colector al negativo del buzzer y positivo a `3V3`. Mantén el circuito de protección del montaje. |

En PowerShell, desde la raíz del repositorio, usa Arduino IDE con el core ESP32 4.0.0 instalado.

```powershell
.\firmware\terminal\Compilar.ps1 -Upload -Port COM6
```

El script verifica la placa XMC `20:7018` antes de programarla y comprueba la huella del cargador de recuperación. El binario se conserva con el equipo. Usa `-Bootloader` si lo tienes en otra carpeta. Consulta el [contrato de la API](../../TERMINAL_API.md#recuperación-de-la-esp32-s3-n16r8) para verificar su huella.

Para compilar con el cargador del core de Arduino, ejecuta `.\firmware\terminal\Compilar.ps1 -PlacaEstandar`. Este perfil es para ESP32-S3 con flash de 16 MB. Al agregar `-Upload`, el script comprueba el chip y rechaza el perfil estándar si detecta la XMC 20:7018.

## Configurar el equipo

1. En [el inicio de sesión](https://smartaulaues.duckdns.org/login), entra como Coordinación y abre [Terminales físicas](https://smartaulaues.duckdns.org/admin/physical-terminals). Registra un nombre y marca las capacidades que usarás. Marca QR, NFC y escritura si planeas probar las tres. Puedes vincular solo QR al primer portal y reservar NFC para cuando tengas una etiqueta Type 2.
2. Guarda la clave privada que aparece tras registrar el dispositivo. En tu PC, con el monitor serie cerrado, ejecuta el comando siguiente e introduce el nombre y contraseña del Wi‑Fi de 2,4 GHz y la clave de la terminal. Los campos privados se ocultan al escribir. El configurador comprueba la clave con SmartAulaUES por HTTPS antes de transmitirla por USB al dispositivo.

   ```powershell
   .\firmware\terminal\Configurar.ps1 -Port COM6
   ```

3. Recarga **Terminales físicas** y comprueba que la terminal figure **En línea**. Para consultar su estado local, usa `Configurar.ps1 -Port COM6 -Accion Estado`. Si la pantalla indica **Revisando PN532**, verifica la alimentación de 3,3 V, GND común y los cuatro cables SPI del cuadro anterior.

Si ves **Etiqueta incompatible**, deja la terminal sin trabajos ni asignaciones NFC activas. Ejecuta `Configurar.ps1 -Port COM6 -Accion DiagnosticoNfc` y acerca una tarjeta dentro de 15 segundos. La prueba indica si la etiqueta se puede escribir, si ya contiene datos o si está fuera del perfil NDEF tipo 2 del firmware. Solo muestra la longitud del identificador y el diagnóstico, sin escribir la etiqueta.

El firmware y el configurador USB apuntan al host de la demostración. Para otra instalación, actualiza `Host` en `TerminalFirmware.cpp` y la URL de comprobación en `Configurar.ps1`. Usa HTTPS y comprueba que `TerminalCA.h` incluya una raíz que valide el certificado del nuevo host.

## Probar desde la aplicación

- **QR.** Como Docente o Coordinación, abre el portal de una sesión de prueba y entra en **Vincular o liberar terminal física**. Selecciona el equipo y el método QR. Como estudiante de prueba, abre **Escanear QR de terminal** y apunta a la OLED. En presencial, el docente asignado decide si la ventana solicita ubicación. Al activarla, usa como referencia la posición del docente al abrir el registro.
- **Emitir una etiqueta.** En Coordinación, abre **Credenciales NFC → Escribir con terminal física**, selecciona una cuenta y una etiqueta Type 2 de prueba. Acércala cuando la pantalla lo indique, retírala y vuelve a presentar la misma cuando la terminal diga **Verificando**. La activación se confirma tras la relectura. Las tarjetas MIFARE Classic del kit requieren otro formato y quedan fuera de este escritor.
- **Asistencia NFC.** Abre NFC en el portal de prueba y habilítalo también al vincular la terminal. Pasa la etiqueta activa. Un pitido largo con el LED encendido indica que el servidor confirmó o que ya existía el registro. Retira la etiqueta antes de otra lectura.

Al terminar la escritura física, un pitido corto y un destello indican que debes retirar y volver a presentar la etiqueta. Dos pitidos con el LED indican que el servidor activó la credencial. Tres pitidos y destellos indican un rechazo o error de etiqueta. Si la respuesta de red se pierde, la pantalla indica **Sin confirmar** mientras se reintenta.

Para comprobar los cuatro avisos por USB sin escribir ni registrar asistencia, ejecuta:

```powershell
.\firmware\terminal\Configurar.ps1 -Port COM6 -Accion PruebaNfc
```

Usa una sesión y cuentas de prueba para la primera validación. Rota la clave desde Coordinación si necesitas cambiarla y vuelve a ejecutar la configuración USB.
