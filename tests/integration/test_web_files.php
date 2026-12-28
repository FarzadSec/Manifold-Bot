<?php
// What the web server gives away: table.php asks for the bot token, the schema files answer
// nobody, backups are made outside the web root, and a new reseller bot's config.php is
// readable by the bot's own account only.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();

/** @return array{0: int, 1: string, 2: array} status, body and the Bot API calls it caused */
function web(string $path, ?array $post = null): array
{
    $at = mb_log_size();
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60] + ($post !== null ? [CURLOPT_POSTFIELDS => $post] : []));
    $body = (string) curl_exec($ch);
    return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body, mb_calls_since($at)];
}

// --- table.php ----------------------------------------------------------------------------
[$code, $body, $calls] = web('/table.php');
mb_check('table.php does nothing for a visitor', $code === 403 && $calls === [], $code . ' ' . json_encode(array_column($calls, 'method')));
mb_check('it asks for the token, in both languages', str_contains($body, 'name="token"') && str_contains($body, 'BotFather') && str_contains($body, 'توکن ربات'));
[$code, , $calls] = web('/table.php', ['token' => '123456:WRONG']);
mb_check('a wrong token is refused', $code === 403 && $calls === []);
[$code, , $calls] = web('/table.php?token=' . urlencode('123456:TEST-TOKEN'));
mb_check('the token is not taken from the address', $code === 403 && $calls === []);
mb_q('DROP TABLE manifold_sub_guess');
[$code, $body, $calls] = web('/table.php', ['token' => '123456:TEST-TOKEN']);
mb_check('with the token it runs', $code === 200 && in_array('setWebhook', array_column($calls, 'method'), true) && str_contains($body, '✅'), $code . ' ' . $body);
mb_check('and brings the tables up to date', (int) mb_one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'manifold_sub_guess'") === 1);
$at = mb_log_size();
$out = mb_sh('cd ' . escapeshellarg(mb_run()) . ' && php table.php');
mb_check('the command line needs no token', in_array('setWebhook', array_column(mb_calls_since($at), 'method'), true) && $out === '', $out);
[$code, $body, $calls] = web('/db/bootstrap.php');
mb_check('the schema is not run over the web', $code === 403 && $body === '' && $calls === [], (string) $code);

// --- a new reseller bot ---------------------------------------------------------------------
@mkdir(mb_run() . '/lang/override', 0777, true);
file_put_contents(mb_run() . '/lang/override/fa.php', '<?php return ["Admin" => ["agentbot" => ["activatedUrlAlt" => "http://127.0.0.1:' . MB_PORT_TG . '/bot%s/sendMessage?chat_id=%s"]]];');
mb_text(MB_ADMIN, '/start');
mb_text(9301, '/start');
mb_q("UPDATE user SET step = 'getadminidbot', Processing_value = ? WHERE id = ?", [json_encode(['id_user' => 9301, 'token' => '777:RESELLER', 'username' => 'res_bot']), MB_ADMIN]);
mb_text(MB_ADMIN, '9301');
$config = mb_run() . '/vpnbot/9301res_bot/config.php';
clearstatcache();
mb_check('its config.php holds the token', str_contains((string) @file_get_contents($config), '777:RESELLER'));
mb_check('and is private', is_file($config) && (fileperms($config) & 0777) === 0600, is_file($config) ? decoct(fileperms($config)) : 'missing');
@unlink(mb_run() . '/lang/override/fa.php');

// --- backups ------------------------------------------------------------------------------------
@mkdir(dirname($config) . '/data', 0777, true);
file_put_contents(dirname($config) . '/data/1.json', '{}');
$cron = mb_run() . '/cronbot';
// Folders where the web root's copies would go: a backup made there would fail.
foreach (['file.zip', 'file.tar', 'backup_' . date('Y-m-d') . '.sql'] as $name) {
    @mkdir("$cron/$name");
}
file_put_contents("$cron/file.tar.gz", 'left by a stopped run');
$before = glob(sys_get_temp_dir() . '/manifold-bot-????????????????????????????????') ?: [];
$sent = array_values(array_filter(mb_cron('backupbot'), fn($c) => strtolower($c['method']) === 'senddocument'));
mb_check('the reseller archive and the dump are sent', count($sent) === 2 && $sent[0]['params']['document'] === '@file:file.zip' && $sent[1]['params']['document'] === '@file:backup_' . date('Y-m-d') . '.sql', json_encode($sent));
mb_check('an old archive in the web root goes', !file_exists("$cron/file.tar.gz"));
mb_check('no copy stays behind', (glob(sys_get_temp_dir() . '/manifold-bot-????????????????????????????????') ?: []) === $before && (glob(mb_run() . '/storage/cache/manifold-bot-*') ?: []) === []);
foreach (['file.zip', 'file.tar', 'backup_' . date('Y-m-d') . '.sql'] as $name) {
    @rmdir("$cron/$name");
}
$mode = mb_sh('php -r ' . escapeshellarg('require "' . mb_run() . '/manifold/src/PrivateDir.php"; $d = ManifoldPrivateDir::make(); echo decoct(fileperms($d) & 0777), " ", strlen(basename($d));'));
mb_check('the folder is private and has a random name', $mode === '700 45', $mode);

mb_done();
