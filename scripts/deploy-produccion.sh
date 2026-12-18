#!/usr/bin/env bash
# Portal N.E.P. 30 - paso final del deploy en el VPS de la escuela.
# El código ya llegó por rsync, compilado en CI (vendor y assets incluidos).
# Acá solo se prepara y se activa. Lo ejecuta GitHub Actions por SSH como el usuario deploy.
set -euo pipefail

APP=/home/nepyfp30.com/portal
PHP=/opt/remi/php84/root/usr/bin/php

cd "$APP"
umask 002   # lo que crea deploy queda escribible por el grupo del dominio

[ -f .env ] || { echo "Falta $APP/.env"; exit 1; }

# Carpetas que Laravel necesita (storage no viaja por rsync)
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache

$PHP artisan down --render="errors::503" --retry=15 || true

# Las migraciones (tablas, triggers y vistas) se corren con el usuario de MySQL que puede
# crear estructuras. Laravel en el día a día usa nep30_app, que no puede.
# Sin caché de configuración: si no, Laravel ignora el usuario de migraciones.
$PHP artisan config:clear
set -a; source "$HOME/.nep30_migraciones.env"; set +a
$PHP artisan migrate --force
unset DB_USERNAME DB_PASSWORD

$PHP artisan storage:link 2>/dev/null || true
$PHP artisan optimize

# El PHP del dominio (usuario nepyfp30.com) escribe en storage y bootstrap/cache.
# Solo se tocan los archivos de deploy; los que crea PHP ya son suyos.
find storage bootstrap/cache -user "$(id -un)" -exec chmod g+rwX {} + 2>/dev/null || true

# El worker de colas (systemd) se reinicia solo al ver esta señal, sin necesitar sudo
$PHP artisan queue:restart

$PHP artisan up
echo "Deploy OK en producción"