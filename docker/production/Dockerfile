# ==============================================================================
# STAGE 1: Build dos assets de frontend (Vite + Tailwind v4 + Inter + Phosphor)
# ==============================================================================
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

# Copia apenas o necessário para o Vite e para o scanner @source do Tailwind v4
COPY vite.config.* ./
COPY resources ./resources
COPY app/Modules ./app/Modules
COPY public ./public

RUN npm run build

# ==============================================================================
# STAGE 2: Dependências PHP de produção (Autoloader otimizado e autoritativo)
# ==============================================================================
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY routes ./routes

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --ignore-platform-reqs \
    && composer dump-autoload \
        --no-dev \
        --optimize \
        --classmap-authoritative \
        --no-scripts

# ==============================================================================
# STAGE 3: Runtime PHP 8.3-FPM Alpine (Aplicação e Worker de Fila)
# ==============================================================================
FROM php:8.3-fpm-alpine AS app

# Bibliotecas de sistema para timezone, locale pt_BR e healthcheck do PHP-FPM
RUN apk add --no-cache \
    tzdata \
    icu-data-full \
    fcgi \
    && cp /usr/share/zoneinfo/America/Sao_Paulo /etc/localtime \
    && echo "America/Sao_Paulo" > /etc/timezone

# Instalador oficial de extensões PHP (compila e remove dependências de build automaticamente)
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    redis \
    gd \
    exif \
    zip \
    intl \
    bcmath \
    opcache \
    pcntl

WORKDIR /var/www/html

# Configurações de PHP, OPcache e pool PHP-FPM (criadas na Subfase 3.2)
COPY docker/production/php.ini /usr/local/etc/php/conf.d/99-percorre.ini
COPY docker/production/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/production/www.conf /usr/local/etc/php-fpm.d/zz-percorre.conf

# Código da aplicação + vendor de produção + assets compilados
COPY --chown=www-data:www-data . /var/www/html
COPY --from=vendor --chown=www-data:www-data /app/vendor /var/www/html/vendor
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

# Garante estrutura de pastas graváveis e symlink de storage/app/public
RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && rm -f public/hot \
    && rm -rf public/storage \
    && ln -s ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

# Script de inicialização (criado na Subfase 3.3)
COPY docker/production/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

USER www-data

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

# ==============================================================================
# STAGE 4: Servidor Web Nginx interno (Assets estáticos + Proxy FastCGI :9000)
# ==============================================================================
FROM nginx:1.27-alpine AS web

WORKDIR /var/www/html

COPY docker/production/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public

# Mantém o mesmo symlink de storage para o Nginx servir uploads diretamente sem acionar o PHP
RUN mkdir -p /var/www/html/storage/app/public \
    && rm -rf /var/www/html/public/storage \
    && ln -s ../storage/app/public /var/www/html/public/storage

EXPOSE 80