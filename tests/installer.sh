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
        awk -v n="$f" '$0 ~ "^(function )?" n "\\(\\) \\{" { on = 1 } on { print } on && /^}/ { exit }' install.sh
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

# --- the repository's name still belongs to the project (SC-03) --------------------------
eval "$(extract repo_is_ours check_repo fetch_zip fetch_own_script _link_mirza self_update_script)"
eval "$(grep -E '^(GIT_REPO|GIT_REPO_ID|GIT_BRANCH|CLI_NAME)=' install.sh)"
check 'repository id' "$GIT_REPO_ID" 1461960930
gh_token() { printf '%s' "$TOKEN"; }
gh_curl() { curl -fsSL "$@"; }
ensure_dns() { :; }
sleep() { :; }
# curl as the tests want it: notes every address, answers the repository question with
# API_CODE and API_NAME, and gives FILE_FROM for a download (none = the download fails).
curl() {
    local out="" url="" auth="" a prev=""
    for a in "$@"; do
        [ "$prev" = -o ] && out="$a"
        case "$a" in https://*) url="$a" ;; Authorization:*) auth="$a" ;; esac
        prev="$a"
    done
    echo "$url${auth:+ with token}" >> "$tmp/curl.log"
    case "$url" in
        */repositories/*)
            [ -n "$API_CODE" ] || return 6
            local code="$API_CODE"
            [ "$code" = 401 ] && [ -z "$auth" ] && code=200
            printf '{\n  "id": 1461960930,\n  "full_name": "%s",\n  "parent": { "full_name": "x/y" }\n}\n%s' "$API_NAME" "$code" ;;
        *)
            stat -c %a "$(dirname "$out")" > "$tmp/dir_mode"
            [ -n "$FILE_FROM" ] || return 22
            cat "$FILE_FROM" > "$out" ;;
    esac
}
ours() { : > "$tmp/curl.log"; API_CODE="$1"; API_NAME="$2"; TOKEN="${3:-}"; repo_is_ours; echo $?; }
check 'our repository' "$(ours 200 FarzadSec/Manifold-Bot)" 0
check 'letter case of the name' "$(ours 200 farzadsec/manifold-bot)" 0
check 'renamed' "$(ours 200 NewOwner/Manifold-Bot)" 1
check 'deleted or private' "$(ours 404 '')" 1
check 'rate limit is no answer' "$(ours 403 '')" 2
check 'offline is no answer' "$(ours '' '')" 2
check 'an expired token is left out' "$(ours 401 FarzadSec/Manifold-Bot tok)" 0
FILE_FROM="$tmp/archive"; echo zip > "$tmp/archive"
zipped() { : > "$tmp/curl.log"; API_CODE="$1"; API_NAME="$2"; TOKEN=""; rm -f "$tmp/bot.zip"; fetch_zip "https://api.github.com/repos/${GIT_REPO}/zipball/main" "$tmp/bot.zip" 2>"$tmp/err"; echo "$? $(cat "$tmp/bot.zip" 2>/dev/null)"; }
check 'archive of our repository' "$(zipped 200 FarzadSec/Manifold-Bot)" '0 zip'
check 'nothing is fetched from another one' "$(zipped 200 Stranger/Manifold-Bot) $(grep -vc /repositories/ "$tmp/curl.log")" '1  0'
check 'offline api: go on' "$(zipped '' '') $(grep -c Warning "$tmp/err")" '0 zip 1'

# --- the script's own update (SC-04) ------------------------------------------------------
MASTER_PATH="$tmp/master.sh"; BIN_LINK="$tmp/link"
mkdir "$tmp/t"; export TMPDIR="$tmp/t"
master() { printf '#!/bin/bash\nGIT_REPO=x\nprocess_arguments() { echo "ran %s $*"; }\nprocess_arguments "$@"\n' "$1"; }
update() { API_CODE=200; API_NAME="$GIT_REPO"; TOKEN=""; FILE_FROM="$1"; ( self_update_script menu ) 2>&1 | tail -1; }
master old > "$MASTER_PATH"; master planted > /tmp/manifold-bot_update.sh; master new > "$tmp/new.sh"
check 'failed download: a planted file is not run' "$(update '' | sed 's/\x1b\[[0-9;]*m//g') $(grep -c planted "$MASTER_PATH")" 'Warning: could not fetch a valid update. Using current version. 0'
rm -f /tmp/manifold-bot_update.sh
echo '<html>rate limited</html>' > "$tmp/page"
update "$tmp/page" > /dev/null
check 'an error page is not installed' "$(cat "$MASTER_PATH")" "$(master old)"
head -c 60 "$tmp/new.sh" > "$tmp/half"
update "$tmp/half" > /dev/null
check 'half a script is not installed' "$(cat "$MASTER_PATH")" "$(master old)"
check 'a good one is, and runs' "$(update "$tmp/new.sh")" 'ran new menu'
check 'it came through a private folder' "$(cat "$tmp/dir_mode")" 700
check 'nothing left behind' "$(ls -A "$TMPDIR" | wc -l)" 0
master old > "$MASTER_PATH"
check 'not from a stranger' "$(API_CODE=200; API_NAME=Stranger/Manifold-Bot; FILE_FROM="$tmp/new.sh"; ( self_update_script ) >/dev/null 2>&1; cat "$MASTER_PATH")" "$(master old)"
unset -f curl sleep; unset TMPDIR

# --- who may read the bot's files (BW-3) and what goes into the web root (BW-7) -------------
eval "$(extract secure_bot_files purge_dev_files new_vpnbot_backup backup_vpnbots restore_vpnbots vpnbot_instance_count random_secret)"
chown() { :; }
bot="$tmp/bot"
mkdir -p "$bot"/{storage/cache,cronbot,api,tests/integration,.github,lang} "$bot"/vpnbot/{Default,update,5reseller/data}
for f in config.php index.php error_log storage/log.txt cronbot/file.tar.gz cronbot/run.php api/hash.txt backup.sql \
    vpnbot/Default/config.php vpnbot/update/index.php vpnbot/5reseller/config.php vpnbot/5reseller/data/1.json tests/run.php; do
    echo x > "$bot/$f"
done
echo x > "$tmp/outside"; chmod 640 "$tmp/outside"; ln -s "$tmp/outside" "$bot/link"; ln -s "$tmp/outside" "$bot/storage/link"
chmod -R 755 "$bot"
purge_dev_files "$bot"
check 'no tests in the web root' "$(ls -d "$bot"/tests "$bot"/.github 2>/dev/null | wc -l)" 0
secure_bot_files "$bot"
modes() { local f; for f in "$@"; do stat -c %a "$bot/$f"; done | cut -c2- | sort -u | tr '\n' ' '; }
check 'secrets are the web server account'"'"'s only' "$(modes config.php error_log storage storage/cache storage/log.txt cronbot/file.tar.gz api/hash.txt backup.sql vpnbot/5reseller vpnbot/5reseller/config.php vpnbot/5reseller/data vpnbot/5reseller/data/1.json)" '00 '
check 'its owner can use them' "$(stat -c %a "$bot/storage" "$bot/config.php" "$bot/vpnbot/5reseller/config.php" | tr '\n' ' ')" '700 600 600 '
check 'the code stays readable' "$(modes index.php cronbot/run.php vpnbot/Default/config.php vpnbot/update/index.php) $(modes cronbot vpnbot vpnbot/Default)" '44  55 '
check 'links are not followed' "$(stat -c %a "$tmp/outside")" 640
check 'no chmod -R over the bot left' "$(grep -c 'chmod -R 755' install.sh)" 0

VPNBOT_BACKUP_BASE="$tmp/vpnbots"
mkdir -p /tmp/manifold-bot_vpnbot_backup/9planted && echo '<?php' > /tmp/manifold-bot_vpnbot_backup/9planted/index.php
new_vpnbot_backup
check 'reseller backup is private' "$(stat -c %a "$VPNBOT_BACKUP")" 700
backup_vpnbots "$bot" >/dev/null
rm -rf "$bot/vpnbot/5reseller"
restore_vpnbots "$bot" >/dev/null
check 'reseller bots come back, and only they' "$(ls "$bot/vpnbot" | tr '\n' ' ')" '5reseller Default update '
rm -rf /tmp/manifold-bot_vpnbot_backup
kept="$VPNBOT_BACKUP"; new_vpnbot_backup
check 'a stopped update'"'"'s backup is taken up again' "$VPNBOT_BACKUP" "$kept"
unset -f chown

# --- generated passwords (BW-5) -----------------------------------------------------------
pass=$(random_secret)
check 'password length and letters' "${#pass} $(printf '%s' "$pass" | tr -d 'A-Za-z0-9' | wc -c)" '32 0'
check 'passwords differ' "$([ "$pass" != "$(random_secret)" ] && echo yes)" yes
check 'every generated password uses it' "$(grep -cE '^ *(randomdbpasstxt|randomdbpass|pma_pass)=\$\(random_secret\)' install.sh)" 3

# --- workflows: only the publishing job may write, every action by its commit (SC-07) --------
check 'actions are pinned' "$(grep -hE '^[ -]*uses:' .github/workflows/*.yml | grep -vcE '@[0-9a-f]{40} # ')" 0
check 'one job may write' "$(cat .github/workflows/*.yml | grep -c 'contents: write') $(sed -n '/^  publish:/,$p' .github/workflows/release.yml | grep -c 'contents: write')" '1 1'
check 'the publishing job builds nothing' "$(sed -n '/^  publish:/,$p' .github/workflows/release.yml | grep -cE 'composer|checkout|setup-php')" 0

echo "$count checks, $fail failed"
[ "$fail" -eq 0 ]
