# SmartAulaUES

SmartAulaUES registra asistencia y da seguimiento a las clases de la Universidad de El Salvador. El repositorio contiene la aplicación web en Laravel y el firmware de la terminal física con ESP32-S3 y PN532.

[Demostración en línea](https://smartaulaues.duckdns.org/login) · [Firmware y montaje](firmware/terminal/README.md) · [API de terminales](TERMINAL_API.md)

## Qué puede hacer cada perfil

| Perfil | Funciones |
| --- | --- |
| **Coordinación** | Administra cuentas, catálogo de materias, formatos, ciclos, grupos e inscripciones. Importa estudiantes por CSV, emite credenciales NFC, administra terminales y consulta la bitácora, los cierres y los reportes. |
| **Docente** | Programa e inicia sesiones de sus grupos, abre el registro por QR, enlace, NFC o manual, revisa permisos y consulta los resultados de asistencia por cómputo. |
| **Estudiante** | Consulta sus materias, calendario e historial, registra asistencia desde su cuenta, solicita permisos y revisa sus avisos. |

La agenda usa la hora de El Salvador. El calendario de cada sesión se vincula a un cómputo. Los reportes de un cómputo cerrado conservan el resultado de ese cierre. Si Coordinación reabre el cómputo, queda disponible para revisión según su estado.

## Instalación local con Docker

Necesitas Git y Docker con Compose v2. La aplicación usa PHP 8.4, PostgreSQL 17, Node 24 y Blade. El acceso local queda en `http://127.0.0.1:8085/login` y PostgreSQL se publica en `127.0.0.1:55433`.

1. Clona el repositorio y entra en la carpeta.

   ```sh
   git clone https://github.com/Josu1202/SmartAulaUES.git
   cd SmartAulaUES
   ```

2. Coloca el **`.env` adjunto a la entrega** en la raíz del clon. Contiene valores para ejecutar esta copia en local, incluidos `LOCAL_COORDINATOR_EMAIL` y `LOCAL_COORDINATOR_PASSWORD`. Consérvalo fuera de Git. Si necesitas generar tu propio entorno, ejecuta este comando desde la raíz.

   ```sh
   docker run --rm --volume "${PWD}:/app" --workdir /app php:8.4-cli php scripts/configure-local.php
   ```

3. Prepara los servicios y ejecuta la instalación inicial.

   ```sh
   docker compose build app
   docker compose up -d --wait db
   docker compose run --rm --no-deps app composer install --no-interaction --prefer-dist
   docker compose run --rm --no-deps node npm ci
   docker compose run --rm --no-deps node npm run build
   docker compose run --rm --no-deps app php artisan migrate --no-interaction
   docker compose run --rm --no-deps app php artisan app:create-coordinator --local-defaults --no-interaction
   docker compose up -d --no-build --wait db app worker scheduler
   ```

4. Entra con el correo y la contraseña provisional del `.env`. La aplicación te pedirá elegir una contraseña nueva en el primer ingreso.

En una instalación nueva, PostgreSQL comienza con una base vacía. La migración crea las tablas y el paso siguiente agrega **una cuenta de Coordinación**. Puedes crear ciclos, materias, docentes y estudiantes desde esa cuenta. Volver a ejecutar la preparación conserva las cuentas y los datos existentes. Los contenedores pueden reiniciarse con `docker compose restart`. Para detenerlos y conservar los volúmenes, usa `docker compose stop`.

Si tu `.env` local existente carece de credenciales iniciales, puedes crear la primera cuenta interactivamente con `docker compose run --rm --no-deps app php artisan app:create-coordinator`. El comando te pide el nombre, el correo y la contraseña en la terminal.

### Instalación con PHP y PostgreSQL del equipo

Crea previamente una base PostgreSQL y su usuario. Necesitas PHP 8.4 con `bcmath`, `gd`, `intl`, `mbstring`, `pdo_pgsql` y `zip`, además de Composer y Node.js 24. Genera la configuración con `php scripts/configure.php` y ajusta los datos PostgreSQL en el `.env`. Después ejecuta `composer setup`. Inicia estos procesos en consolas separadas.

```sh
php artisan serve --port=8080
php artisan queue:work database --queue=reports,default --sleep=2 --tries=3
php artisan schedule:work
```

La versión local sin Docker responde en `http://127.0.0.1:8080/login`. Para probar cámara, Web NFC o geolocalización desde un teléfono, usa HTTPS. La modalidad con túnel temporal se configura con [`compose.mobile.yaml`](compose.mobile.yaml) y el perfil `mobile`. Define `SMARTAULAUES_MOBILE_URL` con la URL que entrega el túnel y recrea la app con ambos archivos Compose.

## Uso académico

1. **Configurar el ciclo.** En Coordinación, crea un ciclo y su calendario, registra materias y docentes, abre los grupos e inscribe estudiantes.
2. **Programar sesiones.** El docente abre su grupo y elige el cómputo, el horario y la modalidad. En **Sesiones y asistencia** puede filtrar la agenda por fecha. Si ya hay otra sesión en el mismo horario, el aviso identifica el grupo y el intervalo.
3. **Abrir el registro.** Durante la clase, elige los métodos y la duración. El docente asignado puede activar o desactivar **Validar ubicación** al abrir una ventana presencial. La elección rige durante esa ventana para el QR proyectado, el QR de la terminal, el enlace y la etiqueta compartida. Al cambiarla se abre una ventana nueva y se vincula de nuevo la terminal.
4. **Cerrar y consultar.** Finaliza la sesión y revisa los permisos pendientes. Consulta el resultado por cómputo desde el grupo y usa **Reportes de cómputos** para las versiones y exportaciones disponibles.

## Terminal física ESP32-S3

La terminal usa una pantalla OLED para el QR, un PN532 en SPI para NFC, un LED y un buzzer. La [guía del firmware](firmware/terminal/README.md) contiene el pinout, la compilación y la protección del cargador para la placa XMC. Los binarios de recuperación quedan con el equipo físico.

### Alta y conexión

1. Como **Coordinación**, abre **Terminales físicas**. Registra el dispositivo con **QR corto**, **Lectura NFC** y **Escritura NFC**, según el equipo. Para un equipo ya configurado, usa **Habilitar lectura y escritura NFC**.
2. Conecta por USB al puerto **COM** del ESP32. Desde PowerShell ejecuta `.\firmware\terminal\Configurar.ps1 -Port COM6` y cambia el puerto si Windows le asignó otro.
3. Introduce la red de 2,4 GHz, la contraseña Wi-Fi y el **Secreto** del dispositivo en la ventana privada. Verifica que la terminal aparezca **En línea** antes de vincularla.

### Emitir credenciales NFC

1. En **Credenciales NFC → Escribir con terminal física**, elige estudiante y terminal. Usa una etiqueta NDEF tipo 2 vacía y regrabable, por ejemplo NTAG213, NTAG215 o NTAG216.
2. Prepara la etiqueta. Cuando el equipo lo indique, acércala al PN532, retírala y acerca de nuevo esa misma etiqueta. La credencial se activa tras la relectura y la respuesta del servidor.
3. Con **Emisión secuencial por lote**, selecciona hasta 25 estudiantes de una página, de forma individual o con **Seleccionar todos**. Prepara el turno actual, verifica la etiqueta y sepárala antes de preparar el siguiente. La página muestra las confirmaciones y permite reintentar u omitir un turno.

### Registrar asistencia

- **Con credencial NFC.** Abre una ventana con **Credencial NFC** y selecciona NFC también al vincular la terminal a la sesión. El estudiante presenta su credencial activa ante el PN532. El LED y el buzzer avisan cuando llega la confirmación.
- **Con QR de la OLED.** Habilita QR tanto en la ventana como en la asignación de la terminal. El estudiante entra a **Escanear QR de terminal**, lee el código y confirma. La app muestra el resultado y aplica la opción de ubicación de la ventana vigente.
- **Con etiqueta compartida.** El docente escribe un enlace en una etiqueta para que los estudiantes lo abran desde sus propios teléfonos. Cada alumno confirma desde su cuenta.

La demostración verificó el QR de la OLED y los avisos de LED y buzzer por USB. La emisión y asistencia NFC se probaron con una terminal emulada. La comprobación física de escritura y relectura queda pendiente mientras el PN532 del prototipo no responda por SPI.

## Actualizar el host

La [guía operativa de OCI](docs/deploy-gratuito.md) describe la instalación inicial, la red, la copia cifrada y la restauración. Producción usa `compose.production.yaml`, Apache, PostgreSQL, un worker de reportes, un scheduler y Caddy para HTTPS. El `.env` de producción permanece fuera del checkout con permisos `0600`. Conserva `APP_KEY`, la base de datos y el volumen de archivos privados al actualizar.

1. Elige el commit integrado que vas a desplegar. En un checkout limpio del host, actualiza las referencias de Git y selecciona ese SHA. Evita construir desde una rama de trabajo con cambios locales.
2. Comprueba el nombre efectivo del proyecto Compose y la base antes de tocar los servicios. La instalación estándar usa `smartaulaues-production`. La demostración existente en OCI usa `smartaulaues-simulados` y conserva sus volúmenes. Trabaja con la configuración privada del proyecto que está sirviendo el dominio.
3. Si el cambio requiere migraciones, crea y verifica un respaldo cifrado fuera del servidor y deja drenar el tráfico bajo mantenimiento. Aplica las migraciones de forma incremental durante esa ventana. Para una instalación estándar, usa la actualización asistida.

   ```sh
   bash operations/deploy.sh update ENV_PRODUCCION SHA_COMPLETO BASE_PRODUCCION https://DOMINIO \
     CARPETA_RESPALDOS RECEPTOR_AGE OPERADOR_SSH CARPETA_REMOTA
   ```

   El script valida el SHA, crea la imagen, replica el respaldo y conserva la página de mantenimiento hasta que revises el despliegue. Los argumentos deben corresponder a una instalación estándar previamente preparada.

4. Para actualizar la **web de la demostración** cuando el cambio carece de migraciones, usa el mismo nombre de proyecto y puerto de loopback. Desde el checkout nuevo, construye primero la imagen y actualiza únicamente la web.

   ```sh
   export SMARTAULAUES_IMAGE_TAG="$(git rev-parse HEAD)"
   docker compose --env-file /srv/smartaulaues-production.env -p smartaulaues-simulados \
     -f compose.production.yaml build app
   docker compose --env-file /srv/smartaulaues-production.env -p smartaulaues-simulados \
     -f compose.production.yaml up -d --no-build --no-deps app
   ```

   Si el commit cambia tareas de cola, cierres o scheduler, coordina una actualización del worker y del scheduler con la misma imagen durante mantenimiento. Después de verificar la revisión, registra la etiqueta efectiva en la configuración privada del host.

5. Comprueba el inicio de sesión, `/health/ready`, las migraciones, los reportes y el estado del scheduler. Un dispositivo provisionado debe seguir figurando **En línea**. En instalaciones estándar, usa `operations/check-production.sh ENV_PRODUCCION https://DOMINIO private` antes de retirar el marcador de mantenimiento y `public` después. Conserva la imagen previa y el respaldo para recuperar el servicio si falla la actualización.

## Licencias

Consulta [los avisos de terceros](THIRD_PARTY_NOTICES.txt) y los textos de licencia incluidos en el repositorio.
