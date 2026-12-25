#!/bin/bash
# Idempotent server prep for one deploy. A failure here must not leave the
# site in maintenance: the workflow trap still runs `php artisan up`, and this
# script returns 0 when an optional install does not apply.
set -u
cd /var/www/carmaxing

log() { echo "prepare-server: $*"; }

php_mm() { php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'; }

set_env() {
    local key="$1"
    local value="$2"
    if grep -q "^${key}=" .env; then
        sed -i "s|^${key}=.*|${key}=${value}|" .env
    else
        printf '\n%s=%s\n' "$key" "$value" >> .env
    fi
}

install_packages() {
    export DEBIAN_FRONTEND=noninteractive
    apt-get update
    apt-get install -y redis-server "php$(php_mm)-redis" "php$(php_mm)-opcache" curl ca-certificates \
        || apt-get install -y redis-server php-redis php-opcache curl ca-certificates
    phpenmod redis || true
    phpenmod opcache || true
}

if ! php -m | grep -qi '^redis$'; then
    log "installing redis and the PHP extension"
    install_packages || { log "package install failed; cache stays as it is"; }
fi

if ! command -v redis-server >/dev/null 2>&1; then
    log "installing redis-server"
    install_packages || { log "redis-server install failed"; }
fi

if command -v systemctl >/dev/null 2>&1 && systemctl list-unit-files | grep -q '^redis-server.service'; then
    systemctl enable redis-server >/dev/null 2>&1 || true
    systemctl start redis-server || true
fi

MM="$(php_mm)"
OPCACHE_INI="opcache.enable=1
opcache.enable_cli=1
opcache.memory_consumption=128
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1
opcache.revalidate_freq=0
opcache.jit=1255
opcache.jit_buffer_size=64M
"
for dir in \
    "/etc/php/${MM}/cli/conf.d" \
    "/etc/php/${MM}/apache2/conf.d" \
    "/etc/php/${MM}/fpm/conf.d"
do
    if [ -d "$dir" ]; then
        printf '%s\n' "$OPCACHE_INI" > "${dir}/99-carmaxing-opcache.ini"
        log "wrote ${dir}/99-carmaxing-opcache.ini"
    fi
done

if command -v redis-cli >/dev/null 2>&1 && redis-cli ping 2>/dev/null | grep -q PONG && php -r 'exit(extension_loaded("redis") ? 0 : 1);'; then
    apache_dir="/etc/php/${MM}/apache2/conf.d"
    fpm_dir="/etc/php/${MM}/fpm/conf.d"
    sapi_ok=1
    if [ -d "$apache_dir" ] && ! ls "$apache_dir"/*redis* >/dev/null 2>&1; then
        sapi_ok=0
        log "Apache PHP has no redis ini. Cache stays on the database."
    fi
    if [ -d "$fpm_dir" ] && ! ls "$fpm_dir"/*redis* >/dev/null 2>&1; then
        sapi_ok=0
        log "PHP-FPM has no redis ini. Cache stays on the database."
    fi
    if [ "$sapi_ok" = 1 ]; then
        set_env CACHE_STORE redis
        set_env REDIS_CLIENT phpredis
        set_env REDIS_HOST 127.0.0.1
        set_env REDIS_PORT 6379
        log "CACHE_STORE=redis. Sessions stay on the database."
    fi
else
    log "Redis ping or the PHP extension is missing. CACHE_STORE was not changed."
fi

set_env OCTANE_SERVER frankenphp

mkdir -p storage/framework/frankenphp storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ ! -x frankenphp ]; then
    log "downloading FrankenPHP"
    arch="$(uname -m)"
    gnu=""
    if getconf GNU_LIBC_VERSION >/dev/null 2>&1; then
        gnu="-gnu"
    fi
    asset="frankenphp-linux-${arch}${gnu}"
    url="$(curl -fsSL -H "User-Agent: carmaxing-deploy" -H "Accept: application/vnd.github+json" \
        https://api.github.com/repos/php/frankenphp/releases/latest \
        | ASSET="$asset" php -r '
        $asset = getenv("ASSET");
        $data = json_decode(stream_get_contents(STDIN), true);
        foreach (($data["assets"] ?? []) as $item) {
            if (($item["name"] ?? "") === $asset) {
                echo $item["browser_download_url"] ?? "";
                exit(0);
            }
        }
        exit(1);
    ')" || url=""
    if [ -n "$url" ] && curl -fsSL "$url" -o frankenphp; then
        chmod 755 frankenphp
        chown www-data:www-data frankenphp
        log "FrankenPHP binary installed"
    else
        rm -f frankenphp
        log "FrankenPHP download failed. Apache keeps serving PHP."
        exit 0
    fi
fi

if [ ! -f public/frankenphp-worker.php ]; then
    cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/frankenphp-worker.php
    chown www-data:www-data public/frankenphp-worker.php
fi

php_bin="$(command -v php)"
sed "s#/usr/bin/php#${php_bin}#" deploy/carmaxing-octane.service > /etc/systemd/system/carmaxing-octane.service
systemctl daemon-reload
systemctl enable carmaxing-octane >/dev/null 2>&1 || true

if ! systemctl is-active --quiet carmaxing-octane; then
    systemctl start carmaxing-octane || true
fi

exit 0
