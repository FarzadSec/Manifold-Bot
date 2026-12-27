<?php
// The certificate check of panel connections: a public certificate needs nothing, any other one
// is kept by its key (an existing panel's on first sight, a new one's when the admin confirms
// it), and a different one is refused before the panel's token is sent.
require __DIR__ . '/harness.php';

const TLS_BOT = MB_PORT_BASE + 4;
const TLS_OLD = MB_PORT_BASE + 5;
const TLS_NEW = MB_PORT_BASE + 6;
const TLS_IP = MB_PORT_BASE + 7;

// --- certificates ---------------------------------------------------------------------------
$dir = mb_run() . '/.test/tls';
@mkdir($dir, 0777, true);
file_put_contents("$dir/openssl.cnf", "[req]\ndistinguished_name=dn\n[dn]\n[ca]\nbasicConstraints=critical,CA:TRUE\nkeyUsage=critical,keyCertSign\n");
function tls_key()
{
    return openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
}
function tls_cert(string $file, string $name, $ca, $caKey): string
{
    global $dir;
    file_put_contents("$dir/leaf.cnf", "[req]\ndistinguished_name=dn\n[dn]\n[leaf]\nbasicConstraints=CA:FALSE\nsubjectAltName=DNS:$name\n");
    $key = tls_key();
    $o = ['digest_alg' => 'sha256', 'config' => "$dir/leaf.cnf", 'x509_extensions' => 'leaf'];
    $csr = openssl_csr_new(['commonName' => $name], $key, $o);
    $x = openssl_csr_sign($csr, $ca, $caKey ?? $key, 90, $o, random_int(1, 1 << 30));
    openssl_x509_export($x, $pem);
    openssl_pkey_export($key, $keyPem, null, $o);
    file_put_contents("$dir/$file", $pem . $keyPem);
    return implode(':', str_split(strtoupper(openssl_x509_fingerprint($pem, 'sha256')), 2));
}
$caKey = tls_key();
$o = ['digest_alg' => 'sha256', 'config' => "$dir/openssl.cnf", 'x509_extensions' => 'ca'];
$ca = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test CA'], $caKey, $o), null, $caKey, 365, $o);
openssl_x509_export_to_file($ca, "$dir/ca.pem");
$fp = [
    'self1' => tls_cert('self1.pem', 'localhost', null, null),
    'self2' => tls_cert('self2.pem', 'localhost', null, null),
    'self3' => tls_cert('self3.pem', 'localhost', null, null),
];
tls_cert('public1.pem', 'localhost', $ca, $caKey);
tls_cert('public2.pem', 'localhost', $ca, $caKey);
tls_cert('named1.pem', 'panel.example.com', $ca, $caKey);
tls_cert('named2.pem', 'panel.example.com', $ca, $caKey);
tls_cert('other.pem', 'other.example.com', $ca, $caKey);

// The bot (its server, table.php and one-off scripts) trusts the test authority like a public one.
@mkdir("$dir/ini");
file_put_contents("$dir/ini/ca.ini", "curl.cainfo=$dir/ca.pem\n");
putenv("PHP_INI_SCAN_DIR=:$dir/ini");
foreach (['https_proxy', 'HTTPS_PROXY', 'http_proxy', 'all_proxy', 'ALL_PROXY'] as $env) {
    putenv($env);
}
mb_setup();
mb_serve(TLS_BOT, mb_run(), null, []);
$GLOBALS['mb']['bot_port'] = TLS_BOT;
function tls_use(int $port, string $pem): void
{
    global $dir;
    copy("$dir/$pem", "$dir/$port.new");
    rename("$dir/$port.new", "$dir/$port.pem");
}
foreach ([TLS_OLD => 'self1.pem', TLS_NEW => 'self3.pem', TLS_IP => 'named1.pem'] as $port => $pem) {
    tls_use($port, $pem);
    exec('nohup php ' . escapeshellarg(__DIR__ . '/tls_front.php') . " $port " . MB_PORT_MF . ' ' . escapeshellarg("$dir/$port.pem") . ' > ' . escapeshellarg("$dir/$port.log") . ' 2>&1 &');
    for ($i = 0; $i < 50 && !mb_port_open($port); $i++) {
        usleep(100000);
    }
}
/** Runs PHP in the bot's folder and returns what it echoes. */
function tls_php(string $code): string
{
    return mb_sh('cd ' . escapeshellarg(mb_run()) . ' && php -r ' . escapeshellarg("require 'config.php'; require 'botapi.php'; require 'function.php'; require 'panels.php'; " . $code));
}
function tls_row(string $key): array
{
    return json_decode((string) mb_one("SELECT value FROM config WHERE scope = 'tls' AND name = ?", [$key]), true) ?: [];
}
/** Calls the fake panel has received; a refused connection adds none. */
function tls_calls(): int
{
    return count((json_decode((string) @file_get_contents(mb_mf_state()), true) ?: [])['calls'] ?? []);
}
$a = MB_ADMIN;
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_text($a, '/start');

// --- a panel that was there before the update -------------------------------------------------
$old = 'localhost:' . TLS_OLD;
mb_add_manifold_panel('Old', ['url_panel' => 'https://' . $old, 'linksubx' => 'https://' . $old]);
mb_add_manifold_panel('ByIp', ['url_panel' => 'https://127.0.0.1:' . TLS_IP, 'linksubx' => 'https://127.0.0.1:' . TLS_IP, 'status' => 'disable']);
$plan = mb_add_product('Old');
mb_q("DELETE FROM config WHERE scope = 'tls'");
mb_sh('cd ' . escapeshellarg(mb_run()) . ' && php table.php');

$at = mb_log_size();
$inv = mb_buy(9201, $plan);
$told = mb_texts(mb_calls_since($at), $a);
mb_check('an existing panel keeps selling', ($inv['Status'] ?? '') === 'active', json_encode($inv));
mb_check('its certificate is saved and the admin told', isset(tls_row($old)['pin']) && mb_contains($told, $fp['self1']) && count(array_filter($told, fn($t) => str_contains($t, $fp['self1']))) === 1, json_encode($told, JSON_UNESCAPED_UNICODE));
$at = mb_log_size();
$inv = mb_buy(9202, $plan);
mb_check('once', ($inv['Status'] ?? '') === 'active' && !mb_contains(mb_texts(mb_calls_since($at), $a), $fp['self1']));

// --- a different certificate is refused ---------------------------------------------------------
tls_use(TLS_OLD, 'self2.pem');
$calls = tls_calls();
$at = mb_log_size();
mb_buy(9203, $plan);
$c = mb_calls_since($at);
$told = mb_texts($c, $a);
mb_check('another certificate: nothing is sold', (int) mb_one("SELECT COUNT(*) FROM invoice WHERE id_user = '9203' AND Status = 'active'") === 0);
mb_check('and nothing is sent to it, the token least', tls_calls() === $calls, tls_calls() . " vs $calls");
mb_check('the admin sees both fingerprints and a button', mb_contains($told, $fp['self2']) && mb_contains($told, $fp['self1']) && mb_has_button($c, 'mftls:', $a), json_encode($told, JSON_UNESCAPED_UNICODE));
$at = mb_log_size();
mb_buy(9203, $plan);
mb_check('told once a day', !mb_contains(mb_texts(mb_calls_since($at), $a), $fp['self2']));
$r = json_decode(tls_php('$p = select("marzban_panel", "*", "name_panel", "Old", "select"); echo json_encode([(new ManifoldApi($p))->status(), ManifoldOutage::reachable($p)]);'), true);
mb_check('the panel page says why', !$r[0]['ok'] && str_contains($r[0]['msg'], $old), json_encode($r, JSON_UNESCAPED_UNICODE));
mb_check('it is no outage to compensate', $r[1] === true);

$button = '';
foreach (mb_buttons($c, $a) as $b) {
    if (str_starts_with((string) $b['data'], 'mftls:')) {
        $button = $b['data'];
    }
}
mb_text(9204, '/start');
mb_cb(9204, $button);
mb_check('the button is the admin\'s', isset(tls_row($old)['new']));
mb_cb($a, $button);
$inv = mb_buy(9205, $plan);
mb_check('confirmed, it sells again', ($inv['Status'] ?? '') === 'active' && (tls_row($old)['by'] ?? '') === 'admin', json_encode(tls_row($old)));

// --- a public certificate needs nobody ------------------------------------------------------------
$at = mb_log_size();
tls_use(TLS_OLD, 'public1.pem');
$inv = mb_buy(9206, $plan);
mb_check('a public certificate is taken', ($inv['Status'] ?? '') === 'active' && isset(tls_row($old)['ok']) && !isset(tls_row($old)['pin']), json_encode(tls_row($old)));
tls_use(TLS_OLD, 'public2.pem');
$inv = mb_buy(9207, $plan);
mb_check('renewed with another key too', ($inv['Status'] ?? '') === 'active');
mb_check('without a word to the admin', !mb_contains(mb_texts(mb_calls_since($at), $a), 'SHA-256'));
tls_use(TLS_OLD, 'self1.pem');
$calls = tls_calls();
mb_buy(9208, $plan);
mb_check('a panel once public is not taken on sight', tls_calls() === $calls && (int) mb_one("SELECT COUNT(*) FROM invoice WHERE id_user = '9208' AND Status = 'active'") === 0);

// --- a panel by its IP, with a public certificate for its name ---------------------------------------
$byIp = '$p = select("marzban_panel", "*", "name_panel", "ByIp", "select"); echo json_encode((new ManifoldApi($p))->inbounds()["ok"]);';
$at = mb_log_size();
mb_check('a panel by its IP is held to the certificate\'s name', tls_php($byIp) === 'true' && (tls_row('127.0.0.1:' . TLS_IP)['name'] ?? '') === 'panel.example.com', json_encode(tls_row('127.0.0.1:' . TLS_IP)));
tls_use(TLS_IP, 'named2.pem');
mb_check('so a renewal needs nobody', tls_php($byIp) === 'true' && count(mb_texts(mb_calls_since($at), $a)) === 1 && mb_contains(mb_texts(mb_calls_since($at), $a), 'panel.example.com'));
tls_use(TLS_IP, 'other.pem');
mb_check('a public certificate for another name does not do', tls_php($byIp) === 'false' && isset(tls_row('127.0.0.1:' . TLS_IP)['new']));

// --- a new panel: the admin confirms before anything is sent -------------------------------------------
$new = 'localhost:' . TLS_NEW;
$calls = tls_calls();
mb_cb($a, 'typepanel#manifold');
mb_text($a, 'New');
$c = mb_text($a, "https://$new/");
mb_check('the fingerprint is shown', mb_contains(mb_texts($c, $a), $fp['self3']) && mb_has_button($c, 'mftls:', $a), json_encode(mb_texts($c, $a), JSON_UNESCAPED_UNICODE));
mb_check('and the step waits', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'add_link_panel' && tls_calls() === $calls);
foreach (mb_buttons($c, $a) as $b) {
    if (str_starts_with((string) $b['data'], 'mftls:')) {
        $c = mb_cb($a, $b['data']);
        break;
    }
}
mb_check('confirmed, it asks for the token', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'add_password_panel' && mb_contains(mb_texts($c, $a), 'API'), json_encode(mb_texts($c, $a), JSON_UNESCAPED_UNICODE));
mb_text($a, 'test-token');
mb_check('and the panel is added', mb_one("SELECT url_panel FROM marzban_panel WHERE name_panel = 'New'") === "https://$new" && tls_calls() > $calls);
mb_q("UPDATE user SET step = 'GeturlNew', Processing_value = 'New' WHERE id = ?", [$a]);
mb_q("DELETE FROM config WHERE scope = 'tls' AND name = ?", [$new]);
$c = mb_text($a, "https://$new/x");
mb_check('an edited address asks too', mb_has_button($c, 'mftls:', $a) && mb_one("SELECT url_panel FROM marzban_panel WHERE name_panel = 'New'") === "https://$new");

$from = microtime(true);
$c = mb_text($a, 'https://127.0.0.1:18099/x');
mb_check('an address that does not answer is saved as before', mb_one("SELECT url_panel FROM marzban_panel WHERE name_panel = 'New'") === 'https://127.0.0.1:18099/x' && microtime(true) - $from < 5);

// --- the other panel types' client, and subscription addresses --------------------------------------------
$get = '$r = (new CurlRequest("https://' . $new . '/panel/api/inbounds/options")); $r->setBearerToken("test-token"); echo json_encode($r->get());';
$calls = tls_calls();
$r = json_decode(tls_php($get), true);
mb_check('other panels: refused until confirmed', !empty($r['error']) && stripos($r['error'], 'ssl') !== false && tls_calls() === $calls, json_encode($r));
mb_q("DELETE FROM config WHERE scope = 'tls' AND name = ?", [$new]);
$sub = 'echo json_encode(outputlink("https://' . $new . '/x"));';
mb_check('a subscription address is kept on first sight', json_decode(tls_php($sub), true) === 'unauthorized' && (tls_row($new)['by'] ?? '') === 'first');
$r = json_decode(tls_php($get), true);
mb_check('and then its panel answers', ($r['status'] ?? 0) === 200, json_encode($r));
tls_use(TLS_NEW, 'self1.pem');
mb_check('but not with another certificate', json_decode(tls_php($sub), true) === null && isset(tls_row($new)['new']));

// --- an update whose table.php has not run -----------------------------------------------------------------
mb_q("DELETE FROM config WHERE scope = 'tls'");
$r = json_decode(tls_php('$p = select("marzban_panel", "*", "name_panel", "Old", "select"); echo json_encode((new ManifoldApi($p))->inbounds()["ok"]);'), true);
mb_check('existing panels work before table.php runs', $r === true && isset(tls_row($old)['pin'], tls_row('!grace')[0]));

mb_done();
