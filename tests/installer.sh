#!/usr/bin/env bash
# Manifold Bot: checks of install.sh helpers that decide what may share the server with the
# bot and keep other certificates renewing. Needs no root: the helpers are taken out of
# install.sh and run against files in a temporary folder. Run with: bash tests/installer.sh
set -u
cd "$(dirname "$0")/.." || exit 1

fail=0; count=0
check() {   # name actual expected
    count=$((count + 1))
    if [ "$2" != "$3" ]; then
        fail=$((fail + 1))
        printf 'FAIL %s\n  expected: %s\n  actual:   %s\n' "$1" "$3" "$2"
    fi
}

extract() {   # function names -> their definitions from install.sh
    local f
    for f in "$@"; do
        awk -v n="$f" '$0 ~ "^" n "\\(\\) \\{" { on = 1 } on { print } on && /^}/ { exit }' install.sh
    done
}
eval "$(extract _join _nginx_web_listen _acme_conf_value _walk_port80_certs _port80_cert_list)"
eval "$(grep -E '^(APACHE_STOP_HOOK|APACHE_START_HOOK)=' install.sh)"

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# --- nginx: which settings would take port 80/443 from Apache -------------------------
nginx() { cat "$tmp/nginx.conf"; }
listens() { printf '%s\n' "$1" > "$tmp/nginx.conf"; _nginx_web_listen && echo yes || echo no; }
check 'nginx plain 80' "$(listens $'server {\n    listen 80;\n    server_name wg.example.com;\n}\nserver {\n    listen 30001 ssl;\n}')" yes
check 'nginx moved off 80' "$(listens $'server {\n    listen 127.0.0.1:8081;\n}\nserver {\n    listen 30001 ssl;\n}')" no
check 'nginx ipv6 443' "$(listens '    listen [::]:443 ssl http2;')" yes
check 'nginx address 80' "$(listens '    listen 1.2.3.4:80 default_server;')" yes
check 'nginx commented' "$(listens $'    # listen 443 ssl default_server;\n    listen 8080;')" no
check 'nginx 8443' "$(listens '    listen 8443 ssl;')" no
check 'nginx 80 default_server' "$(listens '    listen 80 default_server;')" yes

# --- acme.sh certificates (3x-ui and other panels) -------------------------------------
ACME_HOMES="$tmp/acme"
LE_RENEWAL_DIR="$tmp/le"
mkdir -p "$ACME_HOMES"/a.example.com_ecc "$ACME_HOMES"/dns.example.com "$ACME_HOMES"/own.example.com_ecc \
    "$ACME_HOMES"/port.example.com_ecc "$ACME_HOMES"/done.example.com_ecc "$LE_RENEWAL_DIR"
printf "Le_Domain='a.example.com'\nLe_Webroot='no'\nLe_PreHook=''\nLe_PostHook=''\nLe_ReloadCmd='x'\n" \
    > "$ACME_HOMES/a.example.com_ecc/a.example.com.conf"
printf "Le_Domain='dns.example.com'\nLe_Webroot='dns_cf'\n" > "$ACME_HOMES/dns.example.com/dns.example.com.conf"
printf "Le_Domain='own.example.com'\nLe_Webroot='no'\nLe_PreHook='__ACME_BASE64__START_%s__ACME_BASE64__END_'\n" \
    "$(printf 'systemctl stop nginx' | base64)" > "$ACME_HOMES/own.example.com_ecc/own.example.com.conf"
printf "Le_Domain='port.example.com'\nLe_Webroot='no'\nLe_HTTPPort='8080'\n" > "$ACME_HOMES/port.example.com_ecc/port.example.com.conf"
printf "Le_Domain='done.example.com'\nLe_Webroot='no'\nLe_PreHook='%s'\nLe_PostHook='%s'\n" "$APACHE_STOP_HOOK" "$APACHE_START_HOOK" \
    > "$ACME_HOMES/done.example.com_ecc/done.example.com.conf"
printf 'csr config, not a domain file\n' > "$ACME_HOMES/a.example.com_ecc/a.example.com.csr.conf"

# --- certbot certificates ---------------------------------------------------------------
printf 'version = 1.21.0\narchive_dir = /x\n\n[renewalparams]\nauthenticator = standalone\nserver = https://acme\n' > "$LE_RENEWAL_DIR/bot.example.com.conf"
printf '[renewalparams]\nauthenticator = webroot\n' > "$LE_RENEWAL_DIR/web.example.com.conf"
printf '[renewalparams]\nauthenticator = standalone\npre_hook = systemctl stop nginx\n' > "$LE_RENEWAL_DIR/hooked.example.com.conf"
printf '[renewalparams]\nauthenticator = standalone\nhttp01_port = 8888\n' > "$LE_RENEWAL_DIR/port.example.com.conf"

check 'list port-80 certs' "$(_port80_cert_list)" 'a.example.com, done.example.com, own.example.com, bot.example.com, hooked.example.com'
check 'list changes nothing' "$(grep -c '^Le_PreHook=' "$ACME_HOMES/a.example.com_ecc/a.example.com.conf")" 1
check 'list keeps empty hook' "$(_acme_conf_value "$ACME_HOMES/a.example.com_ecc/a.example.com.conf" Le_PreHook)" ''

_walk_port80_certs apply
check 'protected' "$(_join "${CERT_PROTECTED[@]}")" 'a.example.com, bot.example.com'
check 'manual' "$(_join "${CERT_MANUAL[@]}")" 'own.example.com (acme.sh), hooked.example.com (certbot)'

# acme.sh reads a hook with eval of the conf line (its _read_conf): it must give the command back
a_conf="$ACME_HOMES/a.example.com_ecc/a.example.com.conf"
check 'acme pre hook as acme.sh reads it' "$(eval "$(grep '^Le_PreHook *=' "$a_conf")"; printf '%s' "$Le_PreHook")" "$APACHE_STOP_HOOK"
check 'acme post hook as acme.sh reads it' "$(eval "$(grep '^Le_PostHook *=' "$a_conf")"; printf '%s' "$Le_PostHook")" "$APACHE_START_HOOK"
check 'acme hooks written once' "$(grep -c '^Le_P' "$a_conf")" 2
check 'acme other lines kept' "$(grep -c "^Le_ReloadCmd='x'" "$a_conf")" 1
check 'acme user hook kept' "$(_acme_conf_value "$ACME_HOMES/own.example.com_ecc/own.example.com.conf" Le_PreHook)" 'systemctl stop nginx'
check 'acme custom port untouched' "$(grep -c '^Le_PreHook' "$ACME_HOMES/port.example.com_ecc/port.example.com.conf")" 0
check 'csr conf untouched' "$(cat "$ACME_HOMES/a.example.com_ecc/a.example.com.csr.conf")" 'csr config, not a domain file'

bot_conf="$LE_RENEWAL_DIR/bot.example.com.conf"
check 'certbot hooks under renewalparams' "$(sed -n '/^\[renewalparams\]/{n;p;n;p}' "$bot_conf")" "pre_hook = $APACHE_STOP_HOOK
post_hook = $APACHE_START_HOOK"
check 'certbot rest kept' "$(grep -c '^authenticator = standalone' "$bot_conf")" 1
check 'certbot webroot untouched' "$(grep -c hook "$LE_RENEWAL_DIR/web.example.com.conf")" 0
check 'certbot custom port untouched' "$(grep -c hook "$LE_RENEWAL_DIR/port.example.com.conf")" 0
check 'certbot user hook untouched' "$(grep -c hook "$LE_RENEWAL_DIR/hooked.example.com.conf")" 1

_walk_port80_certs apply
check 'second run changes nothing' "${#CERT_PROTECTED[@]}" 0
check 'second run acme lines' "$(grep -c '^Le_P' "$a_conf")" 2
check 'second run certbot lines' "$(grep -c '_hook' "$bot_conf")" 2

echo "$count checks, $fail failed"
[ "$fail" -eq 0 ]
