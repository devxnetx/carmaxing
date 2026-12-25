#!/bin/bash
# Point the HTTPS vhost at FrankenPHP after /up answers. Any failure restores
# the previous vhost and leaves Apache serving PHP.
set -u
cd /var/www/carmaxing

log() { echo "octane-proxy: $*"; }

if ! curl -fsS --max-time 3 -H 'Host: carmax.george-devs.space' http://127.0.0.1:8000/up >/dev/null; then
    log "Octane /up is not answering. Apache keeps serving PHP."
    exit 0
fi

if ! command -v python3 >/dev/null 2>&1; then
    log "python3 is missing. Apache keeps serving PHP."
    exit 0
fi

a2enmod proxy proxy_http headers >/dev/null 2>&1 || {
    log "Could not enable proxy modules. Apache keeps serving PHP."
    exit 0
}

sites=()
while IFS= read -r site; do
    [ -n "$site" ] && sites+=("$site")
done < <(grep -Rsl -E 'carmax\.george-devs\.space|/var/www/carmaxing/public' /etc/apache2/sites-enabled /etc/apache2/sites-available 2>/dev/null || true)
if [ "${#sites[@]}" -eq 0 ]; then
    log "No Apache site file matched carmaxing. Apache keeps serving PHP."
    exit 0
fi

python3 - "${sites[@]}" <<'PY'
import pathlib, re, sys

block = """
    # carmaxing-octane-proxy
    ProxyPreserveHost On
    RequestHeader unset X-Forwarded-For
    RequestHeader set X-Forwarded-Proto "https"
    RequestHeader set X-Forwarded-Port "443"
    ProxyPass / http://127.0.0.1:8000/
    ProxyPassReverse / http://127.0.0.1:8000/
    Header set X-Carmaxing-Octane "1"
"""
pattern = re.compile(r"<VirtualHost\b.*?</VirtualHost>", re.I | re.S)
updated = False
for raw in sys.argv[1:]:
    path = pathlib.Path(raw)
    if not path.is_file():
        continue
    text = path.read_text()
    if "carmaxing-octane-proxy" in text:
        print(f"octane-proxy: already enabled in {path}")
        updated = True
        continue
    matches = list(pattern.finditer(text))
    if not matches:
        print(f"octane-proxy: no VirtualHost in {path}")
        continue
    out = []
    last = 0
    changed = False
    for match in matches:
        body = match.group(0)
        out.append(text[last:match.start()])
        last = match.end()
        interesting = "/var/www/carmaxing/public" in body or "carmax.george-devs.space" in body
        ssl = re.search(r":443|SSLEngine\s+on", body, re.I)
        busy = re.search(r"ProxyPass|proxy:fcgi|SetHandler|php-fpm|RewriteRule", body, re.I)
        if interesting and ssl and not busy:
            body = body.replace("</VirtualHost>", block + "</VirtualHost>", 1)
            changed = True
        elif interesting and not ssl:
            print(f"octane-proxy: skipped a non-SSL vhost in {path}")
        elif interesting and busy:
            print(f"octane-proxy: skipped a vhost that already handles PHP in {path}")
        out.append(body)
    out.append(text[last:])
    if not changed:
        continue
    backup = path.with_name(path.name + ".bak-before-octane")
    if not backup.exists():
        backup.write_text(text)
    path.write_text("".join(out))
    print(f"octane-proxy: updated {path}")
    updated = True
sys.exit(0 if updated else 3)
PY
status=$?
if [ "$status" != 0 ]; then
    log "No SSL vhost was switched. Apache keeps serving PHP."
    exit 0
fi

if ! apache2ctl configtest; then
    log "Apache config test failed. Restoring the site files."
    for site in "${sites[@]}"; do
        backup="${site}.bak-before-octane"
        if [ -f "$backup" ]; then
            cp "$backup" "$site"
        fi
    done
    exit 0
fi

systemctl reload apache2 || true

public_headers="$(curl -fsSI --max-time 10 --resolve carmax.george-devs.space:443:127.0.0.1 https://carmax.george-devs.space/up || true)"
if ! printf '%s' "$public_headers" | grep -qi 'X-Carmaxing-Octane: 1'; then
    log "Public /up did not come back through Octane. Restoring PHP."
    for site in "${sites[@]}"; do
        backup="${site}.bak-before-octane"
        if [ -f "$backup" ]; then
            cp "$backup" "$site"
        fi
    done
    apache2ctl configtest || true
    systemctl reload apache2 || true
    exit 0
fi

log "Apache is proxying HTTPS to Octane."
exit 0
