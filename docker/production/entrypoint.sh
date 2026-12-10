#!/bin/sh
set -e

mkdir -p \
    /var/www/html/storage/app/public \
    /var/www/html/storage/app/private \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Remove caches de pacotes/serviços de dev antes de inicializar o Artisan
rm -f /var/www/html/bootstrap/cache/*.php

# Descobre apenas os pacotes de produção instalados no vendor/
php /var/www/html/artisan package:discover --ansi --no-interaction

# Gera cache de configuração em todos os containers PHP (app, queue e scheduler)
php /var/www/html/artisan config:cache --no-interaction

# No container principal (php-fpm), também aquece rotas e templates Blade compilados
if [ "$1" = "php-fpm" ]; then
    php /var/www/html/artisan route:cache --no-interaction || echo "[entrypoint] Aviso: route:cache ignorado."
    php /var/www/html/artisan view:cache --no-interaction
fi

exec "$@"