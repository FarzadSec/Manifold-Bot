<?php
// Manifold Bot: runs the bot end to end against MariaDB, a fake Bot API and a fake
// Manifold panel. Needs a local MariaDB/MySQL with a user that may create databases
// (MB_DB_USER / MB_DB_PASS, default mbot / mbotpass) and the PHP CLI.
//
// Usage from a test file:  require 'harness.php'; mb_setup(); mb_text(2001, '/start');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

const MB_ADMIN = 1000;
// MB_PORT_BASE moves every test server, so two checkouts can run the suite at once.
define('MB_PORT_BASE', (int) (getenv('MB_PORT_BASE') ?: 18080));
const MB_PORT_BOT = MB_PORT_BASE;
const MB_PORT_TG = MB_PORT_BASE + 1;
const MB_PORT_MF = MB_PORT_BASE + 2;

$GLOBALS['mb'] = [
    'repo' => realpath(__DIR__ . '/../..'),
    'run' => getenv('MB_RUN_DIR') ?: sys_get_temp_dir() . '/manifold-bot-run',
    'db' => getenv('MB_DB_NAME') ?: 'manifold_bot_test',
    'dbuser' => getenv('MB_DB_USER') ?: 'mbot',
    'dbpass' => getenv('MB_DB_PASS') ?: 'mbotpass',
    'update' => 1000,
    'fail' => 0,
    'count' => 0,
];

function mb_run(): string
{
    return $GLOBALS['mb']['run'];
}

function mb_tg_log(): string
{
    return mb_run() . '/.test/telegram.jsonl';
}

function mb_mf_state(): string
{
    return mb_run() . '/.test/manifold.json';
}

function mb_sh(string $cmd): string
{
    $out = [];
    exec($cmd . ' 2>&1', $out, $code);
    if ($code !== 0) {
        throw new RuntimeException("command failed ($code): $cmd\n" . implode("\n", $out));
    }
    return implode("\n", $out);
}

function mb_port_open(int $port): bool
{
    $s = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
    if ($s) {
        fclose($s);
        return true;
    }
    return false;
}

function mb_serve(int $port, string $docroot, ?string $router, array $env): void
{
    if (mb_port_open($port)) {
        return;
    }
    $envs = '';
    foreach ($env as $k => $v) {
        $envs .= $k . '=' . escapeshellarg($v) . ' ';
    }
    // OPcache off: every test rewrites config.php and the code, and a reused server must see it.
    $cmd = $envs . 'PHP_CLI_SERVER_WORKERS=4 nohup php -d opcache.enable=0 -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($docroot)
        . ($router ? ' ' . escapeshellarg($router) : '') . ' > ' . escapeshellarg(mb_run() . '/.test/server-' . $port . '.log') . ' 2>&1 &';
    exec($cmd);
    for ($i = 0; $i < 50 && !mb_port_open($port); $i++) {
        usleep(100000);
    }
    if (!mb_port_open($port)) {
        throw new RuntimeException("server on port $port did not start");
    }
}

/** Copies the working tree to the run directory, recreates the database and starts the servers. */
function mb_setup(array $configExtra = []): void
{
    $repo = $GLOBALS['mb']['repo'];
    $run = mb_run();
    @mkdir($run . '/.test', 0777, true);
    mb_sh('rsync -a --delete --exclude .git --exclude install --exclude tests --exclude vendor --exclude .test --exclude error_log '
        . escapeshellarg($repo . '/') . ' ' . escapeshellarg($run . '/'));
    if (PHP_VERSION_ID < 80400) {
        // The bot refuses PHP older than 8.4 at run time; the tests may run on an older CLI.
        $fn = file_get_contents($run . '/function.php');
        file_put_contents($run . '/function.php', preg_replace("/const MIN_PHP_VERSION = [^;]+;/", "const MIN_PHP_VERSION = '8.2.0';", $fn, 1));
    }
    if (!is_file($run . '/vendor/autoload.php')) {
        mb_sh('cd ' . escapeshellarg($run) . ' && composer install --no-dev -q');
    }
    $db = $GLOBALS['mb']['db'];
    $extra = '';
    foreach ($configExtra as $k => $v) {
        $extra .= '$' . $k . ' = ' . var_export($v, true) . ";\n";
    }
    $config = file_get_contents($repo . '/config.php');
    $config = strtr($config, [
        '{database_url}' => '127.0.0.1',
        '{database_name}' => $db,
        '{username_db}' => $GLOBALS['mb']['dbuser'],
        '{password_db}' => $GLOBALS['mb']['dbpass'],
        '{API_KEY}' => '123456:TEST-TOKEN',
        '{admin_number}' => (string) MB_ADMIN,
        '{domain_name}' => '127.0.0.1:' . MB_PORT_BOT,
        '{username_bot}' => 'manifold_test_bot',
    ]);
    $config = preg_replace('/\?>\s*$/', '', $config) . "\$telegram_api_base = 'http://127.0.0.1:" . MB_PORT_TG . "';\n" . $extra;
    file_put_contents($run . '/config.php', $config);

    $pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', $GLOBALS['mb']['dbuser'], $GLOBALS['mb']['dbpass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("DROP DATABASE IF EXISTS `$db`");
    $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    @unlink(mb_tg_log());
    @unlink(mb_tg_log() . '.counter');
    @unlink(mb_tg_log() . '.left');
    @unlink(mb_mf_state());
    @unlink(mb_mf_state() . '.down');
    @unlink(mb_mf_state() . '.slow');
    @unlink(mb_mf_state() . '.delfail');
    $GLOBALS['mb']['now'] = null;
    @unlink($run . '/error_log');
    @unlink($run . '/cronbot/error_log');

    $env = ['MB_TG_LOG' => mb_tg_log(), 'MB_MF_STATE' => mb_mf_state()];
    mb_serve(MB_PORT_TG, $run, $repo . '/tests/integration/mock_telegram.php', $env);
    mb_serve(MB_PORT_MF, $run, $repo . '/tests/integration/mock_manifold.php', $env);
    mb_serve(MB_PORT_BOT, $run, null, []);

    mb_sh('cd ' . escapeshellarg($run) . ' && php table.php');
    $GLOBALS['mb']['pdo'] = null;
}

function mb_pdo(): PDO
{
    if (empty($GLOBALS['mb']['pdo'])) {
        $GLOBALS['mb']['pdo'] = new PDO('mysql:host=127.0.0.1;dbname=' . $GLOBALS['mb']['db'] . ';charset=utf8mb4', $GLOBALS['mb']['dbuser'], $GLOBALS['mb']['dbpass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $GLOBALS['mb']['pdo'];
}

function mb_q(string $sql, array $params = []): array
{
    $st = mb_pdo()->prepare($sql);
    $st->execute($params);
    return $st->columnCount() ? $st->fetchAll() : [];
}

function mb_one(string $sql, array $params = [])
{
    $rows = mb_q($sql, $params);
    return $rows ? reset($rows[0]) : null;
}

function mb_setting(string $key, $value, string $section = 'setting'): void
{
    mb_q('INSERT INTO config (scope, name, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$section, $key, is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)]);
}

function mb_secret(): string
{
    return (string) mb_one("SELECT value FROM config WHERE scope = 'setting' AND name = 'webhook_secret'");
}

function mb_log_size(): int
{
    clearstatcache();
    return is_file(mb_tg_log()) ? filesize(mb_tg_log()) : 0;
}

/** @return array<int, array{method: string, params: array}> calls written after $offset */
function mb_calls_since(int $offset): array
{
    clearstatcache();
    if (!is_file(mb_tg_log())) {
        return [];
    }
    $fh = fopen(mb_tg_log(), 'r');
    fseek($fh, $offset);
    $calls = [];
    while (($line = fgets($fh)) !== false) {
        $d = json_decode($line, true);
        if (is_array($d)) {
            $calls[] = $d;
        }
    }
    fclose($fh);
    return $calls;
}

function mb_post_update(array $update, string $path = '/index.php', ?string $secret = null): array
{
    $update['update_id'] = ++$GLOBALS['mb']['update'] + random_int(0, 1000) * 100000;
    $offset = mb_log_size();
    $ch = curl_init('http://127.0.0.1:' . ($GLOBALS['mb']['bot_port'] ?? MB_PORT_BOT) . $path . '?secret=' . urlencode($secret ?? mb_secret()));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($update, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($code >= 500 || (is_string($body) && preg_match('/(Fatal error|Uncaught|Parse error|Warning:|Deprecated:)/', $body))) {
        echo "BOT ERROR (HTTP $code): " . substr((string) $body, 0, 1500) . "\n";
        $GLOBALS['mb']['fail']++;
    }
    return mb_calls_since($offset);
}

/**
 * Posts several updates at once (each [update, path, secret]) and waits for all of them. They
 * start $staggerMs apart: a built-in server worker takes every connection waiting when it is idle.
 */
function mb_post_parallel(array $requests, int $staggerMs = 100): void
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as [$update, $path, $secret]) {
        $update['update_id'] = ++$GLOBALS['mb']['update'] + random_int(0, 1000) * 100000;
        $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . $path . '?secret=' . urlencode($secret ?? mb_secret()));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($update, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[] = $ch;
        for ($until = microtime(true) + $staggerMs / 1000; microtime(true) < $until;) {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.02);
        }
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 0.2);
        }
    } while ($running && $status === CURLM_OK);
    foreach ($handles as $ch) {
        $body = (string) curl_multi_getcontent($ch);
        if (curl_getinfo($ch, CURLINFO_HTTP_CODE) >= 500 || preg_match('/(Fatal error|Uncaught|Parse error|Warning:|Deprecated:)/', $body)) {
            echo 'BOT ERROR: ' . substr($body, 0, 1500) . "\n";
            $GLOBALS['mb']['fail']++;
        }
        curl_multi_remove_handle($multi, $ch);
    }
    curl_multi_close($multi);
}

/**
 * Starts posting an update and gives it $settleMs (less if it is answered sooner);
 * mb_post_finish() waits for the answer.
 */
function mb_post_start(array $update, string $path = '/index.php', ?string $secret = null, int $settleMs = 300): array
{
    $multi = curl_multi_init();
    $update['update_id'] = ++$GLOBALS['mb']['update'] + random_int(0, 1000) * 100000;
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . $path . '?secret=' . urlencode($secret ?? mb_secret()));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($update, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    curl_multi_add_handle($multi, $ch);
    for ($until = microtime(true) + $settleMs / 1000; microtime(true) < $until;) {
        curl_multi_exec($multi, $running);
        if (!$running) {
            break;
        }
        curl_multi_select($multi, 0.02);
    }
    return [$multi, $ch];
}

function mb_post_finish(array $pending): void
{
    [$multi, $ch] = $pending;
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 0.2);
        }
    } while ($running && $status === CURLM_OK);
    $body = (string) curl_multi_getcontent($ch);
    if (curl_getinfo($ch, CURLINFO_HTTP_CODE) >= 500 || preg_match('/(Fatal error|Uncaught|Parse error|Warning:|Deprecated:)/', $body)) {
        echo 'BOT ERROR: ' . substr($body, 0, 1500) . "\n";
        $GLOBALS['mb']['fail']++;
    }
    curl_multi_remove_handle($multi, $ch);
    curl_multi_close($multi);
}

/** Makes a reseller's own bot from vpnbot/Default the way admin.php does; returns its web path. */
function mb_add_reseller_bot(int $owner, string $botUser, string $token, string $secret, array $setting = []): string
{
    if (!mb_one('SELECT id FROM user WHERE id = ?', [$owner])) {
        mb_text($owner, '/start');
    }
    $dir = mb_run() . '/vpnbot/' . $owner . $botUser;
    mb_sh('rm -rf ' . escapeshellarg($dir) . ' && cp -a ' . escapeshellarg(mb_run() . '/vpnbot/Default') . ' ' . escapeshellarg($dir));
    file_put_contents($dir . '/config.php', str_replace('BotTokenNew', $token, file_get_contents($dir . '/config.php')));
    file_put_contents($dir . '/product.json', '{}');
    file_put_contents($dir . '/product_name.json', '{}');
    mb_q('INSERT INTO botsaz (id_user, bot_token, admin_ids, username, time, setting, hide_panel, webhook_secret) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
        (string) $owner, $token, json_encode([(string) $owner]), $botUser, (string) time(),
        json_encode($setting + ['minpricetime' => 4000, 'pricetime' => 4000, 'minpricevolume' => 4000, 'pricevolume' => 4000, 'support_username' => '@support', 'Channel_Report' => 0, 'show_product' => true]),
        '{}', $secret,
    ]);
    return '/vpnbot/' . $owner . $botUser . '/index.php';
}

/** A reseller bot customer's wallet, kept by the reseller bot in data/<id>/<id>.json. */
function mb_reseller_wallet(string $botPath, int $uid, ?int $set = null): ?int
{
    $file = mb_run() . dirname($botPath) . "/data/$uid/$uid.json";
    if ($set !== null) {
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, json_encode(['Balance' => $set]));
    }
    clearstatcache();
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return isset($data['Balance']) ? (int) $data['Balance'] : null;
}

function mb_update_text(int $uid, string $text): array
{
    return ['message' => [
        'message_id' => random_int(1, 900000),
        'from' => mb_from($uid),
        'chat' => ['id' => $uid, 'type' => 'private', 'first_name' => 'Test' . $uid],
        'date' => time(),
        'text' => $text,
    ]];
}

function mb_update_cb(int $uid, string $data, int $messageId = 777): array
{
    return ['callback_query' => [
        'id' => (string) random_int(1, PHP_INT_MAX),
        'from' => mb_from($uid),
        'message' => ['message_id' => $messageId, 'chat' => ['id' => $uid, 'type' => 'private'], 'date' => time(), 'text' => 'x'],
        'chat_instance' => '1',
        'data' => $data,
    ]];
}

/** @return array<int, array> every button of one call's reply_markup, reply and inline */
function mb_markup_buttons(array $call): array
{
    $markup = json_decode((string) ($call['params']['reply_markup'] ?? ''), true);
    $buttons = [];
    foreach (['keyboard', 'inline_keyboard'] as $kind) {
        foreach ($markup[$kind] ?? [] as $row) {
            $buttons = array_merge($buttons, $row);
        }
    }
    return $buttons;
}

function mb_from(int $uid, string $first = 'Test'): array
{
    return ['id' => $uid, 'is_bot' => false, 'first_name' => $first . $uid, 'username' => 'user' . $uid, 'language_code' => 'fa'];
}

function mb_text(int $uid, string $text, array $extra = []): array
{
    return mb_post_update(['message' => array_merge([
        'message_id' => random_int(1, 900000),
        'from' => mb_from($uid),
        'chat' => ['id' => $uid, 'type' => 'private', 'first_name' => 'Test' . $uid],
        'date' => time(),
        'text' => $text,
    ], $extra)]);
}

function mb_photo(int $uid, string $caption = ''): array
{
    return mb_post_update(['message' => [
        'message_id' => random_int(1, 900000),
        'from' => mb_from($uid),
        'chat' => ['id' => $uid, 'type' => 'private'],
        'date' => time(),
        'photo' => [['file_id' => 'PHOTO_' . $uid, 'file_unique_id' => 'p' . $uid, 'width' => 90, 'height' => 90]],
        'caption' => $caption,
    ]]);
}

function mb_document(int $uid, string $name = 'file.txt', string $caption = ''): array
{
    return mb_post_update(['message' => [
        'message_id' => random_int(1, 900000),
        'from' => mb_from($uid),
        'chat' => ['id' => $uid, 'type' => 'private'],
        'date' => time(),
        'document' => ['file_id' => 'DOC_' . $uid, 'file_unique_id' => 'd' . $uid, 'file_name' => $name],
        'caption' => $caption,
    ]]);
}

function mb_cb(int $uid, string $data, int $messageId = 777): array
{
    return mb_post_update(['callback_query' => [
        'id' => (string) random_int(1, PHP_INT_MAX),
        'from' => mb_from($uid),
        'message' => ['message_id' => $messageId, 'chat' => ['id' => $uid, 'type' => 'private'], 'date' => time(), 'text' => 'x'],
        'chat_instance' => '1',
        'data' => $data,
    ]]);
}

/** The test clock the cron jobs run on (MB_TEST_NOW, see ManifoldClock); null = real time. */
function mb_clock(?int $now): void
{
    $GLOBALS['mb']['now'] = $now;
}

function mb_now(): int
{
    return $GLOBALS['mb']['now'] ?? time();
}

/** Moves the test clock forward. */
function mb_tick(int $seconds): int
{
    $GLOBALS['mb']['now'] = mb_now() + $seconds;
    return $GLOBALS['mb']['now'];
}

function mb_cron_command(string $job): string
{
    $clock = isset($GLOBALS['mb']['now']) ? 'MB_TEST_NOW=' . intval($GLOBALS['mb']['now']) . ' ' : '';
    return 'cd ' . escapeshellarg(mb_run() . '/cronbot') . ' && ' . $clock . 'php ' . escapeshellarg($job . '.php') . ' 2>&1';
}

/** Runs one cron job script the way the dispatcher does and returns the Bot API calls it made. */
function mb_cron(string $job): array
{
    $offset = mb_log_size();
    $out = [];
    exec(mb_cron_command($job), $out, $code);
    $text = implode("\n", $out);
    if ($code !== 0 || preg_match('/(Fatal error|Uncaught|Parse error|Warning:|Deprecated:)/', $text)) {
        echo "CRON $job ERROR ($code): " . substr($text, 0, 1500) . "\n";
        $GLOBALS['mb']['fail']++;
    }
    return mb_calls_since($offset);
}

/**
 * Runs $code with the bot loaded the way its entry point loads it: the main bot, or with
 * $botPath (mb_add_reseller_bot's) a reseller bot. Returns what $code printed.
 */
function mb_php(string $code, string $botPath = ''): string
{
    $load = $botPath === ''
        ? "chdir(" . var_export(mb_run(), true) . ");\nrequire_once 'config.php';\nrequire_once 'botapi.php';\nrequire_once 'function.php';\nrequire_once 'panels.php';\n"
        : "chdir(" . var_export(mb_run() . dirname($botPath), true) . ");\n\$Pathfiles = " . var_export(mb_run() . '/', true) . ";\n"
            . "require_once 'config.php';\nrequire_once \$Pathfiles . 'function.php';\nrequire_once \$Pathfiles . 'config.php';\nrequire_once 'botapi.php';\n";
    $script = mb_run() . '/.test/run-' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($script, "<?php\n" . $load . "\$textbotlang = languagechange();\n" . $code . "\n");
    $out = mb_sh('php ' . escapeshellarg($script));
    unlink($script);
    return $out;
}

/** Starts $copies runs of one cron job at the same moment and returns the Bot API calls they made. */
function mb_cron_parallel(string $job, int $copies): array
{
    $offset = mb_log_size();
    $procs = [];
    $outs = [];
    for ($i = 0; $i < $copies; $i++) {
        $procs[] = proc_open(mb_cron_command($job), [1 => ['pipe', 'w']], $pipes);
        $outs[$i] = $pipes[1];
    }
    foreach ($procs as $i => $p) {
        $text = stream_get_contents($outs[$i]);
        fclose($outs[$i]);
        $code = proc_close($p);
        if ($code !== 0 || preg_match('/(Fatal error|Uncaught|Parse error|Warning:|Deprecated:)/', (string) $text)) {
            echo "CRON $job ERROR ($code): " . substr((string) $text, 0, 1500) . "\n";
            $GLOBALS['mb']['fail']++;
        }
    }
    return mb_calls_since($offset);
}

/** Texts (and captions) of messages delivered in $calls (not those the API refused), optionally to one chat. */
function mb_texts(array $calls, ?int $chat = null): array
{
    $t = [];
    foreach ($calls as $c) {
        if (isset($c['error']) || !in_array(strtolower($c['method']), ['sendmessage', 'editmessagetext', 'sendphoto', 'senddocument', 'editmessagecaption', 'sendvideo'], true)) {
            continue;
        }
        if ($chat !== null && (string) ($c['params']['chat_id'] ?? '') !== (string) $chat) {
            continue;
        }
        $t[] = (string) ($c['params']['text'] ?? $c['params']['caption'] ?? '');
    }
    return $t;
}

/** Every button (text and callback_data/url) in the delivered messages of $calls. */
function mb_buttons(array $calls, ?int $chat = null): array
{
    $b = [];
    foreach ($calls as $c) {
        if (isset($c['error']) || ($chat !== null && (string) ($c['params']['chat_id'] ?? '') !== (string) $chat)) {
            continue;
        }
        $markup = json_decode((string) ($c['params']['reply_markup'] ?? ''), true);
        foreach (['inline_keyboard', 'keyboard'] as $k) {
            foreach ((array) ($markup[$k] ?? []) as $row) {
                foreach ((array) $row as $btn) {
                    $b[] = ['text' => strip_tags((string) ($btn['text'] ?? '')), 'data' => $btn['callback_data'] ?? ($btn['url'] ?? ($btn['web_app']['url'] ?? ''))];
                }
            }
        }
    }
    return $b;
}

function mb_has_button(array $calls, string $dataPrefix, ?int $chat = null): bool
{
    foreach (mb_buttons($calls, $chat) as $b) {
        if (is_string($b['data']) && strncmp($b['data'], $dataPrefix, strlen($dataPrefix)) === 0) {
            return true;
        }
    }
    return false;
}

function mb_contains(array $texts, string $needle): bool
{
    foreach ($texts as $t) {
        if (mb_stripos(strip_tags($t), $needle) !== false || mb_stripos($t, $needle) !== false) {
            return true;
        }
    }
    return false;
}

function mb_check(string $name, bool $ok, string $detail = ''): void
{
    $GLOBALS['mb']['count']++;
    if (!$ok) {
        $GLOBALS['mb']['fail']++;
        echo "FAIL $name" . ($detail !== '' ? "\n  $detail" : '') . "\n";
    }
}

/** PHP errors the bot wrote to its error logs since setup. */
function mb_php_errors(): array
{
    $errors = [];
    foreach ([mb_run() . '/error_log', mb_run() . '/cronbot/error_log'] as $f) {
        if (!is_file($f)) {
            continue;
        }
        foreach (file($f) as $line) {
            if (preg_match('/PHP (Fatal|Parse|Warning|Deprecated|Notice)|Uncaught/', $line)) {
                $errors[] = trim($line);
            }
        }
    }
    return array_values(array_unique($errors));
}

/** Adds a Manifold panel row pointing at the fake panel, with the defaults the bot's own add-panel flow uses. */
function mb_add_manifold_panel(string $name = 'Manifold DE', array $extra = []): string
{
    $price = json_encode(['f' => '4000', 'n' => '4000', 'n2' => '4000']);
    $main = json_encode(['f' => '1', 'n' => '1', 'n2' => '1']);
    $max = json_encode(['f' => '1000', 'n' => '1000', 'n2' => '1000']);
    $row = array_merge([
        'code_panel' => bin2hex(random_bytes(2)),
        'name_panel' => $name,
        'sublink' => 'onsublink',
        'config' => 'offconfig',
        'MethodUsername' => 'numericIdRandom',
        'TestAccount' => 'ONTestAccount',
        'status' => 'active',
        'limit_panel' => 'unlimited',
        'namecustom' => 'none',
        'Methodextend' => 'resetVolumeTime',
        'type' => 'manifold',
        'conecton' => 'offconecton',
        'inboundid' => '1',
        'agent' => 'all',
        'inbound_deactive' => '1',
        'inboundstatus' => 'offinbounddisable',
        'url_panel' => 'http://127.0.0.1:' . MB_PORT_MF,
        'linksubx' => 'http://127.0.0.1:' . MB_PORT_MF,
        'username_panel' => 'api',
        'password_panel' => 'test-token',
        'time_usertest' => '1',
        'val_usertest' => '100',
        'priceextravolume' => $price,
        'priceextratime' => $price,
        'pricecustomvolume' => $price,
        'pricecustomtime' => $price,
        'mainvolume' => $main,
        'maxvolume' => $max,
        'maintime' => $main,
        'maxtime' => $max,
        'status_extend' => 'on_extend',
        'subvip' => 'offsubvip',
        'changeloc' => 'offchangeloc',
        'customvolume' => json_encode(['f' => '0', 'n' => '0', 'n2' => '0']),
        'on_hold_test' => '1',
        'version_panel' => '0',
    ], $extra);
    mb_q('INSERT INTO marzban_panel (' . implode(',', array_map(fn($c) => "`$c`", array_keys($row))) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
    mb_q('UPDATE marzban_panel SET display_order = id');
    return $row['code_panel'];
}

/** Adds a product the way the web panel does; returns its code. */
function mb_add_product(string $panelName, string $name = 'Plan 30GB', int $price = 100000, int $gb = 30, int $days = 30, string $agent = 'f'): string
{
    $code = bin2hex(random_bytes(3));
    mb_q("INSERT INTO product (name_product,code_product,price_product,Volume_constraint,Service_time,Location,agent,data_limit_reset,note,category,hide_panel,one_buy_status) VALUES (?,?,?,?,?,?,?,'no_reset','','','{}','0')", [$name, $code, (string) $price, (string) $gb, (string) $days, $panelName, $agent]);
    return $code;
}

/** Changes an account on the fake panel: client fields, and "used" / "lastOnline" (ms). */
function mb_mf_set(string $email, array $client = [], ?int $used = null, ?int $lastOnline = null): void
{
    $fp = fopen(mb_mf_state(), 'c+');
    flock($fp, LOCK_EX);
    $state = json_decode((string) stream_get_contents($fp), true) ?: ['clients' => []];
    if (isset($state['clients'][$email])) {
        $state['clients'][$email]['client'] = array_merge($state['clients'][$email]['client'], $client);
        if ($used !== null) {
            $state['clients'][$email]['used'] = $used;
        }
        if ($lastOnline !== null) {
            $state['clients'][$email]['lastOnline'] = $lastOnline;
        }
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    flock($fp, LOCK_UN);
    fclose($fp);
}

function mb_mf_client(string $email): ?array
{
    $state = json_decode((string) @file_get_contents(mb_mf_state()), true);
    return $state['clients'][$email] ?? null;
}

/** Users the fake Bot API reports as not members of any chat (getChatMember "left"). */
function mb_tg_left(array $userIds): void
{
    file_put_contents(mb_tg_log() . '.left', implode("\n", $userIds));
}

/** Makes every call to the fake panel take $ms milliseconds (0: as fast as it can). */
function mb_mf_slow(int $ms): void
{
    $ms > 0 ? file_put_contents(mb_mf_state() . '.slow', (string) $ms) : @unlink(mb_mf_state() . '.slow');
}

/** Adds an account straight to the fake panel, as one made by hand on the panel would be. */
function mb_mf_add(string $email, array $client, array $inboundIds = [1], int $used = 0): void
{
    $fp = fopen(mb_mf_state(), 'c+');
    flock($fp, LOCK_EX);
    $state = json_decode((string) stream_get_contents($fp), true) ?: ['clients' => []];
    $client = array_merge(['email' => $email, 'id' => sprintf('%08x-0000-4000-8000-000000000000', crc32($email)), 'subId' => substr(md5($email), 0, 16), 'enable' => true, 'totalGB' => 0, 'expiryTime' => 0], $client);
    $state['clients'][$email] = ['client' => $client, 'inboundIds' => $inboundIds, 'used' => $used, 'lastOnline' => 0];
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    flock($fp, LOCK_UN);
    fclose($fp);
}

/**
 * A user on the fake Marzban or Marzneshin panel (same server as the fake Manifold panel), in
 * that panel's own fields (status, data_limit, used_traffic, expire, data_limit_reset_strategy…).
 */
function mb_other_add(string $username, array $user): void
{
    $fp = fopen(mb_mf_state(), 'c+');
    flock($fp, LOCK_EX);
    $state = json_decode((string) stream_get_contents($fp), true) ?: ['clients' => []];
    $state['others'][$username] = $user;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    flock($fp, LOCK_UN);
    fclose($fp);
}

function mb_other_user(string $username): ?array
{
    $state = json_decode((string) @file_get_contents(mb_mf_state()), true);
    return $state['others'][$username] ?? null;
}

/** Deletes an account from the fake panel, as an admin deleting it by hand would. */
function mb_mf_remove(string $email): void
{
    $fp = fopen(mb_mf_state(), 'c+');
    flock($fp, LOCK_EX);
    $state = json_decode((string) stream_get_contents($fp), true) ?: ['clients' => []];
    unset($state['clients'][$email]);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    flock($fp, LOCK_UN);
    fclose($fp);
}

/** Makes the fake panel refuse deletions (true) or accept them again (false). */
function mb_mf_delete_fails(bool $fail): void
{
    $fail ? touch(mb_mf_state() . '.delfail') : @unlink(mb_mf_state() . '.delfail');
}

/** Puts the fake panel down (true) or back up (false). */
function mb_mf_down(bool $down): void
{
    $down ? touch(mb_mf_state() . '.down') : @unlink(mb_mf_state() . '.down');
}

/** Buys $productCode for $uid from the wallet and returns the new invoice row. */
function mb_buy(int $uid, string $productCode, int $balance = 1000000): array
{
    if (!mb_one('SELECT id FROM user WHERE id = ?', [$uid])) {
        mb_text($uid, '/start');
    }
    mb_q('UPDATE user SET Balance = ? WHERE id = ?', [$balance, $uid]);
    $before = array_column(mb_q('SELECT id_invoice FROM invoice WHERE id_user = ?', [$uid]), 'id_invoice');
    mb_cb($uid, 'buy');
    mb_cb($uid, 'prodcutservice_' . $productCode);
    mb_cb($uid, 'confirmandgetservice');
    // The invoice this purchase made: two purchases in the same second share time_sell.
    foreach (mb_q('SELECT * FROM invoice WHERE id_user = ? ORDER BY time_sell DESC', [$uid]) as $row) {
        if (!in_array($row['id_invoice'], $before, true)) {
            return $row;
        }
    }
    return [];
}

const MB_GB = 1073741824;

/** Sets up the report group and its topics, which the admin panel requires before it opens. */
function mb_admin_ready(): void
{
    mb_setting('Channel_Report', '-1001234567890');
    $i = 10;
    foreach (['backupfile', 'buyreport', 'errorreport', 'otherreport', 'otherservice', 'paymentreport', 'porsantreport', 'reportcron', 'reportnight', 'reporttest'] as $t) {
        mb_setting($t, (string) $i++, 'topic');
    }
}

/** Lets this test's bot send messages the API refuses (a test of what follows a refusal). */
function mb_allow_refused(): void
{
    $GLOBALS['mb']['allowRefused'] = true;
}

/** Messages the fake Bot API refused since setup (unparsable HTML, too long), as the API said. */
function mb_refused(): array
{
    return array_values(array_map(
        fn($c) => $c['method'] . ' to ' . ($c['params']['chat_id'] ?? '?') . ': ' . $c['error'],
        array_filter(mb_calls_since(0), fn($c) => isset($c['error']))
    ));
}

function mb_done(): void
{
    $errors = mb_php_errors();
    if (empty($GLOBALS['mb']['allowRefused'])) {
        foreach (mb_refused() as $r) {
            $errors[] = "the Bot API refused $r";
        }
    }
    foreach ($errors as $e) {
        echo "ERROR: $e\n";
    }
    $fail = $GLOBALS['mb']['fail'] + count($errors);
    echo $fail === 0 ? "ok: {$GLOBALS['mb']['count']} checks\n" : "$fail problems in {$GLOBALS['mb']['count']} checks\n";
    exit($fail === 0 ? 0 : 1);
}
