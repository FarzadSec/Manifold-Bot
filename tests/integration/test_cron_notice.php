<?php
// Hosts that run the cron by fetching run.php (curl) stop running every job after the update,
// until their cron line carries the new key (P2-04). The admin sees it: opening the admin panel
// when the cron has not run for over 10 minutes since the update shows, once, the exact line.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
$statusFile = mb_run() . '/storage/cron_status.json';
$cronRanAt = function (int $at) use ($statusFile): void {
    @mkdir(dirname($statusFile), 0777, true);
    file_put_contents($statusFile, json_encode(['dispatcher' => $at]));
};
$updatedAt = fn(int $at) => mb_q("UPDATE config SET value = ? WHERE scope = 'cron' AND name = 'key_since'", [(string) $at]);
$open = fn() => mb_texts(mb_text(MB_ADMIN, '👨‍💼 پنل مدیریت'), MB_ADMIN);
$notice = fn(array $texts) => array_values(array_filter($texts, fn($t) => str_contains($t, 'کرون ربات') && str_contains($t, '۱۰ دقیقه')));
$now = time();

$since = mb_one("SELECT value FROM config WHERE scope = 'cron' AND name = 'key_since'");
mb_check('the update marks when the cron key began', is_numeric($since) && abs((int) $since - $now) < 120, (string) $since);
mb_text(MB_ADMIN, '/start');

// Ran before the update, and the update was 5 minutes ago: too early to say.
$cronRanAt($now - 2 * 86400);
$updatedAt($now - 5 * 60);
mb_check('no notice in the first 10 minutes', $notice($open()) === []);

// It runs: nothing to say.
$cronRanAt($now - 30);
$updatedAt($now - 3600);
mb_check('no notice while the cron runs', $notice($open()) === []);

// Not run since an update 11 minutes ago (a curl line without the key gets 403).
$cronRanAt($now - 2 * 86400);
$updatedAt($now - 11 * 60);
$texts = $notice($open());
$key = trim(mb_php('require_once "cronbot/jobs.php"; echo mirza_cron_secret($pdo);'));
$curl = trim(mb_php('require_once "cronbot/jobs.php"; echo mirza_cron_dispatcher_curl_command("https://" . $domainhosts, mirza_cron_secret($pdo));'));
$cli = trim(mb_php('require_once "cronbot/jobs.php"; echo mirza_cron_dispatcher_command((string) $domainhosts);'));
mb_check('the notice comes when the admin panel opens', count($texts) === 1, json_encode($open(), JSON_UNESCAPED_UNICODE));
mb_check('with the exact new curl line, key included', str_contains($texts[0] ?? '', '<code>' . htmlspecialchars($curl) . '</code>') && str_contains($curl, '?key=' . $key), ($texts[0] ?? '') . "\n" . $curl);
mb_check('and the server line', str_contains($texts[0] ?? '', htmlspecialchars($cli)), $texts[0] ?? '');
mb_check('once', $notice($open()) === []);

// Without the key run.php still refuses: the notice weakened nothing.
$ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . '/cronbot/run.php');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
curl_exec($ch);
mb_check('run.php without the key is still refused', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 403);

mb_done();
