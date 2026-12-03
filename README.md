# SmartAulaUES

Sistema de asistencia académica con NFC y QR, terminal física, reportes y ayuda por rol dentro de la aplicación.

## Primera instalación con Docker

Necesitas Docker con Compose v2. Los contenedores incluyen PHP 8.4, Composer 2, Node.js 24 y PostgreSQL 17. Ejecuta los comandos desde la raíz del repositorio.

En una instalación nueva, copia `.env.example` a `.env` y reemplaza `DB_PASSWORD` por una contraseña propia. Si tienes PHP en el equipo, `php scripts/configure-local.php` puede crear el archivo y generar las claves. En una instalación existente conserva el archivo y su `APP_KEY`.

```sh
docker compose up -d --wait db
docker compose run --rm --no-deps app composer install --no-interaction --prefer-dist
docker compose run --rm --no-deps node npm ci
docker compose run --rm --no-deps node npm run build
```

Solo si `APP_KEY` está vacía, ejecuta `docker compose run --rm --no-deps app php artisan key:generate`. Después aplica las migraciones y crea la primera cuenta. El comando pedirá nombre, correo y contraseña (mínimo 12 caracteres).

```sh
docker compose run --rm --no-deps app php artisan migrate --no-interaction
docker compose run --rm --no-deps app php artisan app:create-coordinator
docker compose up -d --wait
docker compose ps
```

Inicia sesión en [http://127.0.0.1:8085/login](http://127.0.0.1:8085/login). Desde Coordinación puedes crear las demás cuentas y configurar ciclos, materias y grupos. Compose inicia la web, PostgreSQL, la cola de reportes y el scheduler. `docker compose stop` detiene los servicios conservando los datos.

## Alternativa sin Docker

Necesitas PHP 8.4 o superior con `bcmath`, `gd`, `intl`, `mbstring`, `pdo_pgsql` y `zip`, Composer 2, Node.js 24 con npm y PostgreSQL 17. Crea una base y un usuario de PostgreSQL con permisos sobre ella. Ejecuta `php scripts/configure.php` y configura en `.env` el host, puerto, base, usuario y contraseña de PostgreSQL.

```sh
composer setup
php artisan app:create-coordinator
```

`composer setup` instala desde los lockfiles, genera `APP_KEY` si está vacía, aplica migraciones y compila con Vite. Arranca estos tres procesos en terminales separadas.

```sh
php artisan serve --port=8080
php artisan queue:work database --queue=reports,default --sleep=2 --tries=3
php artisan schedule:work
```

Abre [http://localhost:8080/login](http://localhost:8080/login). Si tu `.env` es anterior, usa `QUEUE_CONNECTION=database` para que el worker procese los trabajos.

## Acceso móvil por HTTPS

Para usar Web NFC, cámara y geolocalización en un teléfono compatible, abre la app por HTTPS. En local puedes habilitar el túnel opcional de Cloudflare. El enlace es público mientras el túnel esté activo.

```sh
docker compose --profile mobile up -d tunnel
docker compose --profile mobile logs --tail 60 tunnel
```

Define `SMARTAULAUES_MOBILE_URL` en la terminal con la URL HTTPS que aparezca en los logs. En Bash usa `export SMARTAULAUES_MOBILE_URL="https://…"` y en PowerShell, `$env:SMARTAULAUES_MOBILE_URL = "https://…"`. Aplica el override, que configura la URL, las cookies seguras y la confianza en el proxy.

```sh
docker compose -f compose.yaml -f compose.mobile.yaml --profile mobile up -d --force-recreate app scheduler
```

Comprueba la URL del túnel en los logs y vuelve a aplicar el override si cambia. Al terminar, detén el túnel y recupera el acceso local.

```sh
docker compose --profile mobile stop tunnel
docker compose up -d --force-recreate app scheduler
```

Consulta el [contrato de la terminal física](TERMINAL_API.md) para provisionar e integrar un dispositivo.

## Producción

Usa `compose.production.yaml` en Linux con Docker Compose y un proxy TLS para el dominio definitivo. Prepara el archivo privado fuera del checkout, con permisos `0600`, a partir de `docker/production.env.example`. Indica URL, credenciales y la IP/CIDR real del proxy. Genera la clave de una instalación nueva con `openssl rand -base64 32` y antepone `base64:`. Conserva la misma `APP_KEY` al actualizar o restaurar.

Para desplegar con `operations/deploy.sh`, prepara Caddy con `docker/caddy/Caddyfile.example`, ajusta el dominio y da al operador permisos de escritura sobre `/var/lib/smartaulaues`. El proxy reenvía a `127.0.0.1:8086` y usa el archivo `maintenance` para la barrera de mantenimiento. El script requiere un checkout limpio del SHA a desplegar y realiza las migraciones y el alta inicial de Coordinación.

```sh
bash operations/deploy.sh initial RUTA_ENV SHA BASE_DE_DATOS https://tu-dominio
```

Tras la comprobación privada del despliegue, retira la barrera de mantenimiento y ejecuta `bash operations/check-production.sh RUTA_ENV https://tu-dominio public`. Para actualizaciones usa el modo `update` de `operations/deploy.sh`. Los scripts `operations/backup.sh` y `operations/restore.sh` gestionan respaldos cifrados y la restauración aislada.

Consulta la [guía del despliegue en OCI](docs/deploy-gratuito.md) para la configuración del host y la preparación de datos simulados.

## Licencias

Consulta [los avisos de terceros](THIRD_PARTY_NOTICES.txt) y los textos de licencia enlazados allí.
