#!/usr/bin/env bash
# Manifold Bot: the Apache sites install.sh writes and the .htaccess rules, against a real
# Apache on spare ports. Port 80 answers the certificate check and a redirect, phpMyAdmin is
# on its loopback address only, and nothing in the web root that holds data is served.
# Needs apache2 and openssl, no root. Run with: bash tests/apache.sh
set -u
cd "$(dirname "$0")/.." || exit 1
APACHE2="${APACHE2:-$(command -v apache2 || ls /usr/sbin/apache2 2>/dev/null)}"
MODULES="${APACHE2_MODULES:-/usr/lib/apache2/modules}"
if [ -z "$APACHE2" ] || ! command -v openssl >/dev/null; then echo "skipped: no apache2"; exit 0; fi

HTTP=18090; HTTPS=18093; DOMAIN=bot.example.com
fail=0; count=0
check() {   # name actual expected
    count=$((count + 1))
    if [ "$2" != "$3" ]; then
        fail=$((fail + 1))
        printf 'FAIL %s\n  expected: %s\n  actual:   %s\n' "$1" "$3" "$2"
    fi
}
tmp=$(mktemp -d); chmod 755 "$tmp"
trap '[ -f "$tmp/pid" ] && kill "$(cat "$tmp/pid")" 2>/dev/null; sleep 1; rm -rf "$tmp"' EXIT

for f in write_bot_sites write_phpmyadmin_site; do
    eval "$(awk -v n="$f" '$0 ~ "^" n "\\(\\) \\{" { on = 1 } on { print } on && /^}/ { exit }' install.sh)"
done
eval "$(grep -E '^(PMA_ADDRESS|PMA_SITE)=' install.sh)"
APACHE_DIR="$tmp/apache"; PMA_CONF="$tmp/phpmyadmin/apache.conf"
bot="$tmp/www/bot"
mkdir -p "$APACHE_DIR"/{sites-available,sites-enabled,conf-available,conf-enabled} "$tmp/phpmyadmin/www" "$tmp/live/$DOMAIN" "$bot"
git ls-files -z 2>/dev/null | xargs -0 cp --parents -t "$bot" 2>/dev/null
cp -r .htaccess tests db storage cronbot manifold "$bot/" 2>/dev/null
rm -rf "$bot/install"
echo pma > "$tmp/phpmyadmin/www/index.html"
printf 'Alias /phpmyadmin %s\n<Directory %s>\n    Require all granted\n</Directory>\n' "$tmp/phpmyadmin/www" "$tmp/phpmyadmin/www" > "$PMA_CONF"

# A server as an earlier version left it: phpMyAdmin in both sites and enabled for every site.
ln -s "$PMA_CONF" "$APACHE_DIR/conf-available/phpmyadmin.conf"
ln -s ../conf-available/phpmyadmin.conf "$APACHE_DIR/conf-enabled/phpmyadmin.conf"
printf '<VirtualHost *:443>\n    ServerName old.%s\n    DocumentRoot %s\n    Include %s\n</VirtualHost>\n' "$DOMAIN" "$bot" "$APACHE_DIR/conf-available/phpmyadmin.conf" > "$APACHE_DIR/sites-available/$DOMAIN-le-ssl.conf"
printf '<VirtualHost *:443>\n    ServerName other.example.net\n    DocumentRoot /srv/other\n    Include /etc/phpmyadmin/apache.conf\n</VirtualHost>\n' > "$APACHE_DIR/sites-available/other.conf"

write_bot_sites "$DOMAIN" "$bot"
write_phpmyadmin_site "$bot"
check 'phpMyAdmin is in no site of the bot' "$(grep -il 'include.*phpmyadmin' "$APACHE_DIR"/sites-available/"$DOMAIN"*.conf | wc -l) $(ls "$APACHE_DIR/conf-enabled" | wc -l)" '0 0'
check 'other sites are left alone' "$(grep -c Include "$APACHE_DIR/sites-available/other.conf")" 1

openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=$DOMAIN" -keyout "$tmp/live/$DOMAIN/privkey.pem" -out "$tmp/live/$DOMAIN/fullchain.pem" 2>/dev/null
for site in "$DOMAIN" "$DOMAIN-ssl" "$PMA_SITE"; do
    sed -e "s#\*:80>#*:$HTTP>#; s#$PMA_ADDRESS:80>#$PMA_ADDRESS:$HTTP>#; s#\*:443>#*:$HTTPS>#" \
        -e "s#/etc/letsencrypt/live#$tmp/live#; s#/usr/share/phpmyadmin#$tmp/phpmyadmin/www#" \
        "$APACHE_DIR/sites-available/$site.conf" > "$APACHE_DIR/sites-enabled/$site.conf"
done
# The same site while certbot renews through its Apache plugin, which adds these lines to it.
write_bot_sites "renew.$DOMAIN" "$bot"
mkdir -p "$tmp/http_challenges"; echo renewed > "$tmp/http_challenges/token2"
sed -e "s#\*:80>#*:$HTTP>\nRewriteEngine on\nRewriteRule ^/\\\\.well-known/acme-challenge/([A-Za-z0-9-_=]+)\$ $tmp/http_challenges/\$1 [END]#" \
    -e "s#^</VirtualHost>#<Directory $tmp/http_challenges>\nRequire all granted\n</Directory>\n<Location /.well-known/acme-challenge>\nRequire all granted\n</Location>\n</VirtualHost>#" \
    "$APACHE_DIR/sites-available/renew.$DOMAIN.conf" > "$APACHE_DIR/sites-enabled/renew.$DOMAIN.conf"
{
    echo "ServerRoot $tmp"; echo "PidFile $tmp/pid"; echo "ServerName localhost"; echo "ErrorLog $tmp/error.log"
    echo "Define APACHE_LOG_DIR $tmp"
    echo "Listen $HTTP"; echo "Listen $HTTPS"
    for m in mpm_prefork authn_core authz_core authz_host authz_user access_compat alias dir env headers mime rewrite setenvif socache_shmcb ssl; do
        grep -q "mod_$m\|${m}_module" <<< "$("$APACHE2" -l 2>/dev/null)" || [ ! -f "$MODULES/mod_$m.so" ] || echo "LoadModule ${m}_module $MODULES/mod_$m.so"
    done
    echo "<Directory />"; echo "    Require all denied"; echo "    AllowOverride None"; echo "</Directory>"
    echo "TypesConfig /dev/null"
    [ "$(id -u)" = 0 ] && printf 'User nobody\nGroup nogroup\n'
    echo "IncludeOptional $APACHE_DIR/conf-enabled/*.conf"; echo "IncludeOptional $APACHE_DIR/sites-enabled/*.conf"
} > "$tmp/apache2.conf"
mkdir -p "$bot/.well-known/acme-challenge" "$bot/cronbot" "$bot/storage/cache/manifold-bot-x" "$bot/tests/integration"
echo proof > "$bot/.well-known/acme-challenge/token1"
echo secret | tee "$bot/cronbot/file.tar.gz" "$bot/cronbot/file.tar" "$bot/cronbot/file.zip" "$bot/cronbot/info.json" "$bot/cronbot/gift.json" "$bot/cronbot/users.json" "$bot/backup_1.sql" "$bot/config.php.bak" \
    "$bot/storage/cache/manifold-bot-x/file.tar.gz" "$bot/storage/plain" "$bot/tests/integration/x.html" "$bot/db/x.html" > /dev/null
chmod -R a+rX "$tmp"
"$APACHE2" -f "$tmp/apache2.conf" -k start || { cat "$tmp/error.log"; exit 1; }
for _ in $(seq 50); do [ -f "$tmp/pid" ] && break; sleep 0.1; done

get() { curl -sk --noproxy '*' --resolve "$DOMAIN:$HTTP:127.0.0.1" --resolve "$DOMAIN:$HTTPS:127.0.0.1" --max-time 10 "$@"; }
code() { get -o /dev/null -w '%{http_code}' "$1"; }
web="http://$DOMAIN:$HTTP"; tls="https://$DOMAIN:$HTTPS"
check 'port 80 answers the certificate check' "$(get "$web/.well-known/acme-challenge/token1")" proof
check 'and certbot'"'"'s own renewals' "$(curl -s --noproxy '*' -H "Host: renew.$DOMAIN" "http://127.0.0.1:$HTTP/.well-known/acme-challenge/token2")" renewed
check 'and sends the rest to https' "$(get -o /dev/null -w '%{http_code} %{redirect_url}' "$web/panel/login.php?a=1&b=%20x")" "301 https://$DOMAIN/panel/login.php?a=1&b=%20x"
check 'by any name' "$(curl -s --noproxy '*' -o /dev/null -w '%{http_code} %{redirect_url}' "http://127.0.0.1:$HTTP/")" "301 https://$DOMAIN/"
check 'a path out of the check folder is no way in' "$(get --path-as-is -o /dev/null -w '%{http_code}' "$web/.well-known/acme-challenge/../../README.md")" 301
check 'https serves the bot' "$(code "$tls/README.md")" 200
check 'phpMyAdmin is not on port 80' "$(code "$web/phpmyadmin/")" 301
check 'nor on https' "$(code "$tls/phpmyadmin/")" 404
check 'nor by the server address' "$(curl -sk --noproxy '*' -o /dev/null -w '%{http_code}' "https://127.0.0.1:$HTTPS/phpmyadmin/")" 404
check 'it is on its loopback address' "$(curl -s --noproxy '*' -H 'Host: localhost:8080' "http://$PMA_ADDRESS:$HTTP/phpmyadmin/")" pma
check 'which has nothing of the bot' "$(curl -s --noproxy '*' -o /dev/null -w '%{http_code}' "http://$PMA_ADDRESS:$HTTP/README.md")" 404
for f in cronbot/file.tar.gz cronbot/file.tar cronbot/file.zip cronbot/info.json cronbot/gift.json cronbot/users.json backup_1.sql config.php.bak storage/cache/manifold-bot-x/file.tar.gz storage/plain db/x.html db/bootstrap.php composer.lock; do
    check "not served: $f" "$(code "$tls/$f")" 403
done
check 'not served: tests' "$(code "$tls/tests/integration/x.html") $(code "$tls/tests/run.php")" '403 403'

echo "$count checks, $fail failed"
[ "$fail" -eq 0 ]
