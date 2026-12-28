<?php
// P2-04: cronbot/run.php is served (for hosts whose cron can only fetch an address), so anyone
// could run every job at will. Over the web it now needs the bot's cron key; the CLI needs none.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
$statusFile = mb_run() . '/storage/cron_status.json';
$dispatched = function () use ($statusFile): int {
    clearstatcache();
    return (int) (json_decode((string) @file_get_contents($statusFile), true)['dispatcher'] ?? 0);
};
$get = function (string $query) {
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . '/cronbot/run.php' . $query);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    curl_exec($ch);
    return curl_getinfo($ch, CURLINFO_HTTP_CODE);
};

@unlink($statusFile);
$code = $get('');
mb_check('run.php over the web without the key is refused', $code === 403 && $dispatched() === 0, "HTTP $code, dispatched " . $dispatched());
$code = $get('?key=' . str_repeat('0', 48));
mb_check('and with a wrong key', $code === 403 && $dispatched() === 0, "HTTP $code");

$key = trim(mb_php('require_once "cronbot/jobs.php"; echo mirza_cron_secret($pdo);'));
mb_check('the bot has a cron key of its own', (bool) preg_match('/^[0-9a-f]{48}$/', $key), $key);
$code = $get('?key=' . $key);
mb_check('the key starts the jobs', $code === 200 && $dispatched() > 0, "HTTP $code");

@unlink($statusFile);
mb_sh('cd ' . escapeshellarg(mb_run() . '/cronbot') . ' && php run.php');
mb_check('the command line needs no key', $dispatched() > 0);

$menu = mb_php('require_once "keyboard.php"; @unlink("storage/cron_status.json"); echo cronStatusMenu()[0];');
mb_check("the admin's cron screen gives the address with the key", str_contains($menu, '/cronbot/run.php?key=' . $key), $menu);

mb_done();
