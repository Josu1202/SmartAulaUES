# Bitácora del primer despliegue de SmartAulaUES en Oracle Cloud

El 23 de noviembre de 2026 preparamos una VM de producción para ejecutar SmartAulaUES con Docker Compose y servirlo por HTTPS mediante Caddy. Esta bitácora explica qué configuramos, cómo resolvimos los bloqueos y qué se debe conservar al instalar otra versión. Los comandos completos están en la [guía de despliegue](deploy-gratuito.md).

## Entorno instalado

| Elemento | Configuración |
| --- | --- |
| Instancia | `smartaulaues-prod`, OCI Mexico Central (Querétaro) |
| Sistema | Canonical Ubuntu 24.04, Ampere A1 ARM64 |
| Recursos | 2 OCPU, 8 GB de RAM, disco de arranque predeterminado de 46.6 GB y cifrado en tránsito |
| Código | Versión 0.3.2, rama `feature/deploy-gratuito`, commit `f8889dafcd2f3fb3d4fc7aa6a0beaa61fabc6da9` |
| Checkout | `/srv/smartaulaues` |
| Entorno privado | `/srv/smartaulaues-production.env`, modo 0600 |
| Entrada web | `https://smartaulaues.duckdns.org/login` |
| Base y servicios | PostgreSQL 17, Apache/Laravel, worker de reportes y scheduler en `smartaulaues-production` |

La consola marcó la forma A1 como **Always Free-eligible**. Esa etiqueta acredita la elegibilidad de la forma en el formulario. La facturación efectiva se consulta en la cuenta de OCI.

## Qué hicimos y por qué

1. **Creamos la VM y su red pública.** Configuramos la VCN `smartaulaues-vcn` y la subred `smartaulaues-public` con CIDR `10.0.0.0/24`. El resumen de creación indicaba que la VM quedaría sin IPv4 pública. Una vez en ejecución, asignamos una IPv4 pública efímera a su interfaz principal.
2. **Entramos a Ubuntu por SSH.** Comprobamos el puerto 22 desde Windows y cotejamos la huella ED25519 que mostró SSH con la del registro de arranque en OCI. OpenSSH rechazó inicialmente la llave privada porque otro grupo tenía acceso al archivo en Windows. Restringimos sus permisos y entramos como `ubuntu`.
3. **Instalamos Docker y descargamos el código.** Instalamos Docker Engine y el plugin Compose, verificamos `hello-world` y clonamos la rama de despliegue. El SHA del checkout se comprobó antes de instalar.
4. **Vinculamos DNS, firewall y TLS.** DuckDNS resolvió el nombre a la IPv4 de la VM. Caddy mantuvo una respuesta de mantenimiento mientras preparamos Laravel. Abrimos TCP 80 y 443 en la lista de seguridad de OCI. En Ubuntu, una regla general de rechazo bloqueaba esos puertos, así que añadimos la regla de aceptación antes del rechazo y la persistimos en `/etc/iptables/rules.v4`. Let’s Encrypt emitió el certificado y una prueba desde Windows recibió el `503` esperado con `X-SmartAulaUES-Maintenance: 1`.
5. **Inicializamos producción.** Generamos una contraseña de PostgreSQL y una `APP_KEY` propias del destino. Configuramos Laravel para confiar en `172.18.0.1`, la puerta de enlace observada de la red Docker. El script inicial construyó la imagen en la VM, ejecutó las migraciones incrementales y realizó el alta de una cuenta activa de Coordinación. La comprobación privada informó que el scheduler estaba al día y que la cola tenía cero trabajos pendientes o fallidos.
6. **Guardamos el primer respaldo externo.** Con Caddy y Laravel en mantenimiento y el worker y scheduler detenidos, ciframos la base, los archivos privados y el entorno con `age`. Descargamos la carpeta completa por SCP y verificamos los tres hashes SHA-256 en Windows. La identidad privada de recuperación se generó en el PC y se mantiene fuera de la VM.
7. **Reactivamos los servicios.** Tras `artisan up`, Compose todavía veía la web como `unhealthy` por la última sonda de mantenimiento. La sonda manual pasó y, una vez actualizado el estado a `healthy`, arrancamos el worker y el scheduler. La comprobación privada volvió a aprobarse.

## Cómo queda funcionando

Caddy escucha en los puertos públicos 80 y 443 y reenvía a Apache en `127.0.0.1:8086`. PostgreSQL permanece en la red interna, con un volumen persistente para datos. La web, el worker y el scheduler comparten el volumen de archivos privados. Docker ejecuta los servicios en segundo plano en la VM. Cerrar SSH, VS Code o apagar el PC no detiene esos servicios.

La evidencia de esta sesión confirma HTTPS desde Windows con la barrera activa, los servicios saludables después del respaldo y la copia externa íntegra. La apertura se hace retirando el marcador de Caddy después de la comprobación privada. Para cerrar la aceptación, registra el resultado de `check-production.sh … public` y de entrar y salir con Coordinación. La recuperación completa de un respaldo, la generación de reportes en aceptación y el ensayo NFC, QR y GPS con hardware quedan cubiertos por el [protocolo de aceptación B07](https://github.com/Josu1202/SmartAulaUES/blob/2e2a8ed13bb087bdcfeffebed0e9fa1b02333605/docs/B07_aceptacion_final.md).

## Qué hacer al publicar otra versión

1. Prueba los cambios y anota el SHA completo que vas a instalar, con los scripts de operación incluidos.
2. Descarga ese commit en la VM y construye su imagen antes de interrumpir el sitio.
3. Activa la barrera de Caddy, pon Laravel en mantenimiento, deja terminar las solicitudes en curso y detén el worker y el scheduler. Haz una copia cifrada fuera de la VM y comprueba sus hashes.
4. Aplica las migraciones una sola vez y recrea la web, el worker y el scheduler con la misma base, los mismos volúmenes y la misma `APP_KEY`. Conserva la cuenta de Coordinación.
5. Comprueba primero en modo `private`. Al abrir el acceso, ejecuta la comprobación `public` y prueba la función modificada. Si falla, vuelve a activar la barrera mientras diagnosticas.

`operations/deploy.sh update` automatiza la actualización cuando la VM tiene un destino externo de respaldo accesible por SSH. El procedimiento utilizado en esta sesión copia el respaldo a Windows por SCP. El [manual de operación B07](https://github.com/Josu1202/SmartAulaUES/blob/2e2a8ed13bb087bdcfeffebed0e9fa1b02333605/docs/B07_operacion_entrega.md) explica cómo ensayar la restauración en un entorno aislado.

## Despliegue con datos simulados del 28 de noviembre de 2026

La imagen ARM64 conserva la versión 0.3.2 y corresponde a la revisión `e65af84ffa3db4ce740de4150fe0104e1201bd3e`, publicada en `feature/deploy-gratuito`. Se construyó en OCI desde el archivo Git de esa revisión. Los archivos instalados quedaron en `/srv/smartaulaues-e65af84ffa3db4ce740de4150fe0104e1201bd3e`. El proyecto Compose `smartaulaues-simulados` usa la base `smartaulaues_simulated_20261128` y el entorno privado `/srv/smartaulaues-production.env`.

| Ciclo | Inicio | Fin | Estado | Materias | Grupos |
| --- | --- | --- | --- | --- | --- |
| 2025-II | 2025-10-04 | 2026-03-12 | Cerrado | 12 | 16 |
| 2026-I | 2026-03-13 | 2026-08-19 | Cerrado | 15 | 20 |
| 2026-II | 2026-08-30 | 2027-02-26 | Activo | 15 | 20 |

La carga contiene 81 cuentas ficticias, 56 grupos, 484 sesiones, 4,662 registros de asistencia, 148 solicitudes de permiso y 128 versiones de reportes de cómputo. Cada cuenta tiene una contraseña inicial distinta. El archivo de accesos queda bajo custodia local fuera del repositorio.

El primer intento de cambio detectó que Apache no podía leer el árbol de la imagen por los permisos del archivo fuente extraído. Se restauró el servicio anterior y se reconstruyó desde un archivo Git con permisos de lectura para `www-data`. La instalación ampliada pasó la verificación privada en el puerto de loopback 8087 antes de tomar el puerto público de Apache.

El respaldo final `smartaulaues-20261128T210751Z` se cifró en mantenimiento y se descargó a Windows. Se cotejaron sus tres hashes SHA-256. Se contrastaron las 81 credenciales con la base en OCI y se verificaron inicio y cierre de sesión de Coordinación, Docente y Estudiante por HTTPS. El worker generó un PDF y un CSV de un cómputo del ciclo 2026-I. La comprobación pública informó cero trabajos pendientes y fallidos y scheduler reciente. Después de la verificación se eliminaron los volúmenes de base de datos y archivos privados de la instalación anterior.
