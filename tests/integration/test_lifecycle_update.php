<?php
// Updating a bot whose services ended long ago (1.4.1 kept them: its delete cron was off) must
// not delete them a day later. Automatic deletion starts its clock at the first cron run that
// has it: each such service gets the end message, the deletion warning on day 2 and is deleted
// on day 3, counted from that run. The admin is told once, after the first pass, how many
// services are in that sequence, when the first deletions come and how to switch it off.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
mb_setting('roll_Status', 'rolleoff');
mb_setting('daywarn', '2');
mb_setting('volumewarn', '3');

$U = time();
$run = function (int $at): array {
    mb_clock($at);
    return mb_cron('NoticationsService');
};
$ended = function (int $uid, int $endAt) use ($product): array {
    $inv = mb_buy($uid, $product);
    mb_mf_set($inv['username'], ['expiryTime' => $endAt * 1000, 'enable' => false], 5 * MB_GB, $endAt * 1000);
    return $inv;
};
$show = fn(array $texts) => json_encode($texts, JSON_UNESCAPED_UNICODE);
$admin = fn(array $calls) => array_merge(mb_texts($calls, MB_ADMIN), mb_texts($calls, -1001234567890));
$gone = fn(array $inv) => mb_mf_client($inv['username']) === null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$inv['id_invoice']]) === 'removeTime';

// What the 1.4.1 bot leaves behind: services that ended 10 days and 1 day before the update,
// one of a customer whose messages the admin turned off, one with 1.4.1's end-message mark.
$a = $ended(3401, $U - 10 * 86400);
$b = $ended(3402, $U - 86400);
$c = $ended(3403, $U - 10 * 86400);
mb_q('UPDATE user SET status_cron = 0 WHERE id = 3403');
$d = $ended(3404, $U - 6 * 86400);
mb_q("INSERT INTO manifold_reminder (id_invoice, id_user, kind, period_limit, period_expire, sent, ended_at, removed_at, winback, done, updated_at)
    VALUES (?, '3404', 'service', 0, 0, '{\"v\":[],\"d\":[\"3\"],\"again\":[\"24\"],\"why\":\"time\"}', ?, 0, '[]', 0, ?)", [$d['id_invoice'], $U - 6 * 86400, $U - 5 * 86400]);
$live = mb_buy(3405, $product);
// Live services a day and a half from their end, already warned by 1.4.1: its reminder engine
// (marks of its 3-day step) or its single warning (the invoice's notifctions flag); and one never warned.
$soon = function (int $uid) use ($product, $U): array {
    $inv = mb_buy($uid, $product);
    mb_mf_set($inv['username'], ['expiryTime' => ($U + 36 * 3600) * 1000]);
    return $inv;
};
$e = $soon(3406);
mb_q("INSERT INTO manifold_reminder (id_invoice, id_user, kind, period_limit, period_expire, sent, ended_at, removed_at, winback, done, updated_at)
    VALUES (?, '3406', 'service', ?, ?, '{\"v\":[],\"d\":[\"3\"]}', 0, 0, '[]', 0, ?)", [$e['id_invoice'], 30 * MB_GB, $U + 36 * 3600, $U - 3600]);
$f = $soon(3407);
mb_q("UPDATE invoice SET notifctions = '{\"volume\":false,\"time\":true}' WHERE id_invoice = ?", [$f['id_invoice']]);
$g = $soon(3408);
// 1.8 GB left: warned by 1.4.1 at its 2 GB step, and one never warned.
$low = function (int $uid) use ($product): array {
    $inv = mb_buy($uid, $product);
    mb_mf_set($inv['username'], [], 30 * MB_GB - (int) (1.8 * MB_GB));
    return $inv;
};
$h = $low(3409);
mb_q("INSERT INTO manifold_reminder (id_invoice, id_user, kind, period_limit, period_expire, sent, ended_at, removed_at, winback, done, updated_at)
    VALUES (?, '3409', 'service', ?, 0, '{\"v\":[\"2\"],\"d\":[]}', 0, 0, '[]', 0, ?)", [$h['id_invoice'], 30 * MB_GB, $U - 3600]);
$i = $low(3410);
mb_check('no automatic deletion before the first run', mb_one("SELECT value FROM config WHERE scope = 'lifecycle' AND name = 'since'") === null);

// The first run after the update.
$t = $U + 60;
$calls = $run($t);
foreach ([3401 => $a, 3402 => $b] as $uid => $inv) {
    mb_check("ended before the update ($uid): the end message, not the deletion warning", mb_contains(mb_texts($calls, $uid), 'تمام شد') && !mb_contains(mb_texts($calls, $uid), 'فردا حذف می‌شود'), $show(mb_texts($calls, $uid)));
}
mb_check('1.4.1 end mark: no deletion warning on the first run', !mb_contains(mb_texts($calls, 3404), 'فردا حذف می‌شود'), $show(mb_texts($calls, 3404)));
mb_check('the clock starts at the first run', (int) mb_one("SELECT value FROM config WHERE scope = 'lifecycle' AND name = 'since'") === $t);
$warned = fn(array $calls, int $uid) => mb_contains(mb_texts($calls, $uid), 'تمام می‌شود');
mb_check('warned by 1.4.1\'s reminders: not warned again on the first run', !$warned($calls, 3406), $show(mb_texts($calls, 3406)));
mb_check('warned by 1.4.1\'s single warning: not warned again on the first run', !$warned($calls, 3407), $show(mb_texts($calls, 3407)));
mb_check('never warned: the 2-day warning on the first run', $warned($calls, 3408), $show(mb_texts($calls, 3408)));
$volumeWarned = fn(array $calls, int $uid) => mb_contains(mb_texts($calls, $uid), 'رو به اتمام');
mb_check('warned by 1.4.1 at 2 GB: no 3 GB warning on the first run', !$volumeWarned($calls, 3409), $show(mb_texts($calls, 3409)));
mb_check('never warned: the 3 GB warning on the first run', $volumeWarned($calls, 3410), $show(mb_texts($calls, 3410)));

$report = array_values(array_filter($admin($calls), fn($x) => str_contains($x, 'حذف خودکار') && str_contains($x, 'روشن است')));
mb_check('the admin is told once, after the first pass', count($report) === 2, $show($admin($calls)));
$text = $report[0] ?? '';
mb_check('the report counts the services in the sequence', str_contains($text, '<b>4</b>'), $text);
mb_check('the report names the muted customers', str_contains($text, '1 سرویس') && str_contains($text, 'اعلان'), $text);
require_once mb_run() . '/jdf.php';
mb_check('the report says when the first deletions come', str_contains($text, jdate('Y/m/d', $t + 3 * 86400)), $text);
mb_check('the report says how to switch it off', str_contains($text, 'مرکز رشد فروش') && str_contains($text, 'حذف خودکار سرویس‌های تمدیدنشده'), $text);
mb_check('the main admin gets a button to the setting', mb_has_button($calls, 'mg:p:rem', MB_ADMIN));
$page = mb_cb(MB_ADMIN, 'mg:p:rem');
mb_check('the button opens the deletion setting', mb_contains(mb_texts($page, MB_ADMIN), 'حذف خودکار سرویس‌های تمدیدنشده') || mb_has_button($page, 'mg:t:del_on', MB_ADMIN), $show(mb_texts($page, MB_ADMIN)));

$calls = $run($t + 3600 + 60);
mb_check('the report is not repeated', !mb_contains($admin($calls), 'روشن است'), $show($admin($calls)));

// Under a day left: the next threshold still comes for those 1.4.1 warned.
$calls = $run($t + 14 * 3600);
mb_check('1.4.1-warned services still get the 1-day warning', $warned($calls, 3406) && $warned($calls, 3407), $show([mb_texts($calls, 3406), mb_texts($calls, 3407)]));

// Day 2 counted from the update: the warning; muted customers get none.
$calls = $run($t + 47 * 3600);
mb_check('no deletion warning before day 2 after the update', !mb_contains(mb_texts($calls, 3401), 'فردا حذف می‌شود') && !mb_contains(mb_texts($calls, 3404), 'فردا حذف می‌شود'), $show(mb_texts($calls, 3401)));
$calls = $run($t + 48 * 3600 + 60);
foreach ([3401, 3402, 3404] as $uid) {
    mb_check("deletion warning on day 2 after the update ($uid)", mb_contains(mb_texts($calls, $uid), 'فردا حذف می‌شود'), $show(mb_texts($calls, $uid)));
}
mb_check('muted customer: no warning', count(mb_texts($calls, 3403)) === 0, $show(mb_texts($calls, 3403)));
$calls = $run($t + 71 * 3600);
mb_check('nothing deleted before day 3 after the update', !$gone($a) && !$gone($b) && !$gone($c) && !$gone($d));

// Day 3: deleted, the muted one too (as before: no message, still deleted).
$calls = $run($t + 72 * 3600 + 120);
mb_check('deleted on day 3 after the update', $gone($a) && $gone($b) && $gone($d));
mb_check('muted customer deleted on schedule, silently', $gone($c) && count(mb_texts($calls, 3403)) === 0);
mb_check('a live service is untouched', mb_mf_client($live['username']) !== null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$live['id_invoice']]) === 'active');

mb_done();
