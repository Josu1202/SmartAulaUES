<?php

/** Prepare local settings without overwriting an existing environment. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$argv[] = '--native';
require __DIR__.'/configure-local.php';
fwrite(STDOUT, "Si usas PostgreSQL local, adapta DB_HOST, DB_PORT, DB_USERNAME y DB_PASSWORD antes de instalar.\n");
