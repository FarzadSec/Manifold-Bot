<?php
// Warnings only for live services, once per threshold however the cron runs, and the
// deletion of bot-sold services that were not renewed (warning on day 2, deletion on
// day 3). The cron runs on a test clock (mb_clock / MB_TEST_NOW).
require __DIR__ . '/harness.php';

mb_setup();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
$unlimitedVolume = mb_add_product('Manifold DE', 'Plan unlimited', 100000, 0, 30);
$unlimitedTime = mb_add_product('Manifold DE', 'Plan forever', 100000, 30, 0);
mb_setting('roll_Status', 'rolleoff');
// The admin's own warning values (the bot's cron settings): 3 GB and 2 days.
mb_setting('volumewarn', '3');
mb_setting('daywarn', '2');

$T0 = time();
$run = function (int $at): array {
    mb_clock($at);
    return mb_cron('NoticationsService');
};
$to = fn(array $calls, int $uid) => mb_texts($calls, $uid);
$show = fn(array $texts) => json_encode($texts, JSON_UNESCAPED_UNICODE);
$renew = function (int $uid, array $inv) use ($product) {
    mb_q('UPDATE user SET Balance = 1000000 WHERE id = ?', [$uid]);
    mb_cb($uid, 'extend_' . $inv['id_invoice']);
    mb_cb($uid, 'serviceextendselect_' . $product);
    return mb_cb($uid, 'confirmserivce');
};

// --- A. warnings ---------------------------------------------------------------------
$u = 3101;
$inv = mb_buy($u, $product);
$svc = $inv['username'];
mb_check('bought', ($inv['Status'] ?? '') === 'active');

$c = $run($T0);
mb_check('fresh service: silent', count($to($c, $u)) === 0, $show($to($c, $u)));

// 2.5 GB left: the admin's 3 GB warning, exactly once.
mb_mf_set($svc, [], (int) (27.5 * MB_GB));
$c = $run($T0 + 3600);
mb_check('3 GB warning at the admin value', count($to($c, $u)) === 1 && mb_contains($to($c, $u), 'حجم سرویس رو به اتمام') && mb_has_button($c, 'extend_' . $inv['id_invoice'], $u), $show($to($c, $u)));
$c = $run($T0 + 2 * 3600);
mb_check('3 GB warning once', count($to($c, $u)) === 0, $show($to($c, $u)));

// Renewed with the same plan (same volume): the warning comes again in the new period.
$renew($u, $inv);
$c = $run($T0 + 3 * 3600);
mb_check('renewed: silent', count($to($c, $u)) === 0, $show($to($c, $u)));
mb_mf_set($svc, [], (int) (27.5 * MB_GB));
$c = $run($T0 + 4 * 3600);
mb_check('3 GB warning again after renewal', count($to($c, $u)) === 1 && mb_contains($to($c, $u), 'حجم سرویس رو به اتمام'), $show($to($c, $u)));

// Time: runs skipped across the 2 day mark, and the panel down at the first run after it.
mb_mf_set($svc, ['expiryTime' => ($T0 + 10 * 86400) * 1000]);
$c = $run($T0 + 5 * 3600);
mb_check('10 days left: silent', count($to($c, $u)) === 0, $show($to($c, $u)));
mb_mf_down(true);
$c = $run($T0 + 8 * 86400 + 12 * 3600);
mb_check('panel down: nothing sent', count($to($c, $u)) === 0, $show($to($c, $u)));
mb_mf_down(false);
$c = $run($T0 + 8 * 86400 + 13 * 3600);
mb_check('2 day warning after skipped runs and a panel failure', count($to($c, $u)) === 1 && mb_contains($to($c, $u), 'به‌زودی تمام می‌شود') && mb_contains($to($c, $u), '1 روز'), $show($to($c, $u)));
$c = $run($T0 + 8 * 86400 + 14 * 3600);
mb_check('2 day warning once', count($to($c, $u)) === 0, $show($to($c, $u)));

// An older invoice of the same service never speaks; only the current one does.
$u2 = 3102;
$cur = mb_buy($u2, $product);
// An older database's second row of a name is marked shared by migration 019, which keeps it out of the unique key.
mb_q("INSERT INTO invoice (id_invoice, id_user, username, username_shared, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions) VALUES ('old3102', ?, ?, 1, 'Manifold DE', ?, 'Plan 30GB', '100000', '30', '30', 'active', '{}')", [(string) $u2, $cur['username'], (string) ($T0 - 40 * 86400)]);
mb_mf_set($cur['username'], [], 28 * MB_GB);
$c = $run($T0 + 9 * 86400);
mb_check('one warning for a service with an old invoice', count($to($c, $u2)) === 1 && mb_has_button($c, 'extend_' . $cur['id_invoice'], $u2) && !mb_has_button($c, 'extend_old3102', $u2), $show($to($c, $u2)));

// A test account is never warned, whatever the language it was taken in.
$u3 = 3103;
mb_text($u3, '/start');
mb_q("INSERT INTO invoice (id_invoice, id_user, username, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions) VALUES ('test3103', ?, 'entest_3103', 'Manifold DE', ?, 'Test service', '0', '30', '30', 'active', '{}')", [(string) $u3, (string) $T0]);
mb_mf_add('entest_3103', ['totalGB' => 30 * MB_GB, 'expiryTime' => ($T0 + 9 * 86400 + 3600 * 20) * 1000], [1], 28 * MB_GB);
$c = $run($T0 + 9 * 86400 + 3600);
mb_check('no warning for a test account (English name)', count($to($c, $u3)) === 0, $show($to($c, $u3)));

// Switched off in the panel, or gone from it: no warning.
$u4 = 3104;
$off = mb_buy($u4, $product);
mb_mf_set($off['username'], ['enable' => false], 28 * MB_GB);
$u5 = 3105;
$gone = mb_buy($u5, $product);
mb_mf_remove($gone['username']);
$c = $run($T0 + 9 * 86400 + 2 * 3600);
mb_check('disabled in the panel: silent', count($to($c, $u4)) === 0, $show($to($c, $u4)));
mb_check('deleted from the panel: silent', count($to($c, $u5)) === 0, $show($to($c, $u5)));

// Unlimited volume: no volume warning; unlimited time: no time warning.
$u6 = 3106;
$uv = mb_buy($u6, $unlimitedVolume);
mb_mf_set($uv['username'], [], 500 * MB_GB);
$u7 = 3107;
$ut = mb_buy($u7, $unlimitedTime);
mb_mf_set($ut['username'], [], MB_GB);
mb_check('unlimited time sold without an end', (int) (mb_mf_client($ut['username'])['client']['expiryTime'] ?? -1) === 0);
$c = $run($T0 + 9 * 86400 + 3 * 3600);
mb_check('unlimited volume: no volume warning', count($to($c, $u6)) === 0, $show($to($c, $u6)));
mb_check('unlimited time: no time warning', count($to($c, $u7)) === 0, $show($to($c, $u7)));

// --- B. deletion of services that were not renewed ----------------------------------
$E = $T0 + 12 * 86400;
$ended = function (int $uid, int $endAt) use ($product): array {
    $inv = mb_buy($uid, $product);
    mb_mf_set($inv['username'], ['expiryTime' => $endAt * 1000, 'enable' => $endAt > mb_now()], 5 * MB_GB, mb_now() * 1000);
    return $inv;
};
$s1 = $ended(3201, $E);
$s2 = $ended(3202, $E);
$s3 = $ended(3203, $E + 6 * 3600);
$s4 = mb_buy(3204, $product);
$s5 = $ended(3205, $E - 30 * 86400);
$s8 = $ended(3208, $E);
$s9 = $ended(3209, $E + 10 * 3600);
$s10 = $ended(3210, $E);
$s11 = $ended(3211, $E);
// Ended 30 hours ago, seen only now (the cron was down): the end message, then a day's rest.
$s13 = $ended(3213, $E - 30 * 3600);
// Sold by a reseller's bot: its messages go through that bot.
$s12 = $ended(3212, $E);
mb_q("UPDATE invoice SET bottype = '777000:RESELLER' WHERE id_invoice = ?", [$s12['id_invoice']]);
// A client made by hand on the panel, and a test account: never deleted by the bot.
mb_mf_add('byhand_3206', ['totalGB' => 30 * MB_GB, 'expiryTime' => ($E - 10 * 86400) * 1000, 'enable' => false]);
mb_text(3207, '/start');
mb_q("INSERT INTO invoice (id_invoice, id_user, username, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions) VALUES ('test3207', '3207', 'test_3207', 'Manifold DE', ?, 'سرویس تست', '0', '1', '1', 'active', '{}')", [(string) $T0]);
mb_mf_add('test_3207', ['totalGB' => MB_GB, 'expiryTime' => $E * 1000, 'enable' => false]);

mb_mf_set($s4['username'], ['enable' => false], 30 * MB_GB, mb_now() * 1000);
$c = $run($E + 3600);
mb_check('late end message', count($to($c, 3213)) === 1 && mb_contains($to($c, 3213), 'زمان سرویس‌تان تمام شد'), $show($to($c, 3213)));
mb_check('end message', count($to($c, 3201)) === 1 && mb_contains($to($c, 3201), 'زمان سرویس‌تان تمام شد') && mb_contains($to($c, 3201), 'حذف می‌شود'), $show($to($c, 3201)));
mb_check('long-ended service: only the deletion warning', count($to($c, 3205)) === 1 && mb_contains($to($c, 3205), 'فردا حذف می‌شود') && mb_has_button($c, 'extend_' . $s5['id_invoice'], 3205) && mb_has_button($c, 'buy', 3205), $show($to($c, 3205)));
mb_check('long-ended service not deleted at once', mb_mf_client($s5['username']) !== null);

mb_check('volume end message', mb_contains($to($c, 3204), 'حجم سرویس‌تان تمام شد'), $show($to($c, 3204)));
$c = $run($E + 7 * 3600);
mb_check('end message, later end', mb_contains($to($c, 3203), 'زمان سرویس‌تان تمام شد'), $show($to($c, 3203)));
mb_check('reminder not right after a late end message', count($to($c, 3213)) === 0, $show($to($c, 3213)));
mb_check('long-ended service kept for 24 h after its warning', mb_mf_client($s5['username']) !== null && count($to($c, 3205)) === 0, $show($to($c, 3205)));

$c = $run($E + 25 * 3600);
mb_check('reminded a day after the end', count($to($c, 3201)) === 1 && mb_contains($to($c, 3201), 'هنوز خاموش'), $show($to($c, 3201)));
mb_check('long-ended service deleted 24 h after its warning', mb_mf_client($s5['username']) === null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s5['id_invoice']]) === 'removeTime');
mb_check('deleted message', count($to($c, 3205)) === 1 && mb_contains($to($c, 3205), 'حذف شد') && mb_has_button($c, 'buy', 3205), $show($to($c, 3205)));

$c = $run($E + 47 * 3600);
mb_check('no deletion warning before day 2', !mb_contains($to($c, 3201), 'فردا حذف می‌شود'), $show($to($c, 3201)));

// The warning's text is the admin's to change, from the bot's own text editor.
mb_admin_ready();
mb_text(MB_ADMIN, '/start');
mb_cb(MB_ADMIN, 'bt_edit|fa|textbot.mfDeleteSoon');
mb_text(MB_ADMIN, "⚠️ <b>فردا حذف می‌شود</b>\nسرویس <code>{service}</code> را تمدید کنید. (متن مدیر)");
mb_check('admin edits the warning', str_contains((string) mb_one("SELECT value FROM config WHERE scope = 'setting' AND name = 'text_edit'"), 'متن مدیر'));

// Day 2, three cron runs at the same moment: one warning each.
mb_clock($E + 48 * 3600 + 60);
$c = mb_cron_parallel('NoticationsService', 3);
mb_check("the admin's text is used", mb_contains($to($c, 3201), 'متن مدیر') && mb_contains($to($c, 3201), $s1['username']), $show($to($c, 3201)));
foreach ([3201 => $s1, 3202 => $s2, 3208 => $s8] as $uid => $s) {
    mb_check("deletion warning on day 2, once ($uid)", count($to($c, $uid)) === 1 && mb_contains($to($c, $uid), 'فردا حذف می‌شود') && mb_has_button($c, 'extend_' . $s['id_invoice'], $uid) && mb_has_button($c, 'buy', $uid), $show($to($c, $uid)));
}
$viaReseller = array_values(array_filter($c, fn($call) => (string) ($call['params']['chat_id'] ?? '') === '3212'));
mb_check("reseller bot's customer warned through that bot, without the main bot's buy button", count($viaReseller) === 1 && $viaReseller[0]['token'] === '777000:RESELLER' && mb_has_button($viaReseller, 'extend_' . $s12['id_invoice']) && !mb_has_button($viaReseller, 'buy'), json_encode($viaReseller, JSON_UNESCAPED_UNICODE));
$c = $run($E + 49 * 3600 + 60);
mb_check('deletion warning not repeated', !mb_contains($to($c, 3201), 'فردا حذف می‌شود'), $show($to($c, 3201)));
mb_check('deletion warning by volume end', mb_contains($to($c, 3204), 'فردا حذف می‌شود'), $show($to($c, 3204)));

$c = $run($E + 54 * 3600 + 60);
mb_check('deletion warning, later end', mb_contains($to($c, 3203), 'فردا حذف می‌شود'), $show($to($c, 3203)));
$c = $run($E + 58 * 3600 + 60);
mb_check('deletion warning, held service', mb_contains($to($c, 3209), 'فردا حذف می‌شود'), $show($to($c, 3209)));

// Renewed on day 2: neither warned again nor deleted.
mb_clock($E + 60 * 3600);
$renew(3202, $s2);
mb_check('renewed in the panel', !empty(mb_mf_client($s2['username'])['client']['enable']));

// A run that died after the panel deleted the client: the next run finishes the deletion.
$st = mb_q('SELECT sent FROM manifold_reminder WHERE id_invoice = ?', [$s11['id_invoice']]);
$sent = json_decode((string) ($st[0]['sent'] ?? '{}'), true);
$sent['del'] = 'deleting';
mb_q('UPDATE manifold_reminder SET sent = ? WHERE id_invoice = ?', [json_encode($sent), $s11['id_invoice']]);
mb_mf_remove($s11['username']);

// A renewal while a deletion holds the service waits, then fails and refunds.
$held = mb_pdo()->query("SELECT GET_LOCK('mb_svc_" . sha1(strtolower($s10['username'])) . "', 0)")->fetchColumn();
mb_q('UPDATE user SET Balance = 1000000 WHERE id = 3210');
mb_cb(3210, 'extend_' . $s10['id_invoice']);
mb_cb(3210, 'serviceextendselect_' . $product);
$c = mb_cb(3210, 'confirmserivce');
mb_check('renewal refused while held', (int) $held === 1 && (int) mb_mf_client($s10['username'])['client']['expiryTime'] === $E * 1000 && (int) mb_one('SELECT Balance FROM user WHERE id = 3210') === 1000000, $show($to($c, 3210)));
mb_pdo()->query("SELECT RELEASE_LOCK('mb_svc_" . sha1(strtolower($s10['username'])) . "')");
$renew(3210, $s10);
mb_check('renewal goes through once released', (int) mb_mf_client($s10['username'])['client']['expiryTime'] > ($E + 20 * 86400) * 1000 - 40 * 86400 * 1000 && (int) mb_mf_client($s10['username'])['client']['expiryTime'] !== $E * 1000);

$c = $run($E + 71 * 3600);
mb_check('interrupted deletion finished', mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s11['id_invoice']]) === 'removeTime' && mb_contains($to($c, 3211), 'حذف شد'), $show($to($c, 3211)));
mb_check('not deleted before day 3', mb_mf_client($s1['username']) !== null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s1['id_invoice']]) === 'active');

mb_clock($E + 72 * 3600 + 60);
$c = mb_cron_parallel('NoticationsService', 3);
mb_check('deleted on day 3 from the panel', mb_mf_client($s1['username']) === null && mb_mf_client($s8['username']) === null);
mb_check('admin told of the deletion', mb_contains(mb_texts($c, -1001234567890), 'حذف خودکار سرویس تمدیدنشده') && mb_contains(mb_texts($c, -1001234567890), $s1['username']));
mb_check('invoice kept, marked removed', mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s1['id_invoice']]) === 'removeTime');
mb_check('deleted message once', count($to($c, 3201)) === 1 && count($to($c, 3208)) === 1 && mb_contains($to($c, 3201), 'حذف شد'), $show($to($c, 3201)) . $show($to($c, 3208)));
mb_check('renewed service kept', mb_mf_client($s2['username']) !== null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s2['id_invoice']]) === 'active' && count($to($c, 3202)) === 0, $show($to($c, 3202)));
$list = mb_text(3201, '/services');
mb_check('gone from the customer\'s services', !mb_has_button($list, 'product_' . $s1['id_invoice'], 3201));

$c = $run($E + 73 * 3600 + 60);
mb_check('volume-ended service deleted', mb_mf_client($s4['username']) === null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s4['id_invoice']]) === 'removevolume');
mb_check('nothing more for a deleted service', count($to($c, 3201)) === 0, $show($to($c, 3201)));

// The panel refuses the deletion: the service stays, and the next run deletes it.
mb_mf_delete_fails(true);
$c = $run($E + 78 * 3600 + 60);
mb_check('admin told of the failed deletion', mb_contains(mb_texts($c, -1001234567890), 'انجام نشد') && mb_contains(mb_texts($c, -1001234567890), 'wg set failed'));
mb_check('failed deletion keeps the service', mb_mf_client($s3['username']) !== null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s3['id_invoice']]) === 'active' && !mb_contains($to($c, 3203), 'حذف شد'), $show($to($c, 3203)));
mb_mf_delete_fails(false);
$c = $run($E + 79 * 3600 + 60);
mb_check('failed deletion retried', mb_mf_client($s3['username']) === null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s3['id_invoice']]) === 'removeTime' && mb_contains($to($c, 3203), 'حذف شد'), $show($to($c, 3203)));

// A renewal holds the service: the cron does not delete it meanwhile.
$lock = mb_pdo()->query("SELECT GET_LOCK('mb_svc_" . sha1(strtolower($s9['username'])) . "', 0)")->fetchColumn();
$c = $run($E + 82 * 3600 + 60);
mb_check('held service not deleted', (int) $lock === 1 && mb_mf_client($s9['username']) !== null);
mb_pdo()->query("SELECT RELEASE_LOCK('mb_svc_" . sha1(strtolower($s9['username'])) . "')");
$c = $run($E + 83 * 3600 + 60);
mb_check('deleted once released', mb_mf_client($s9['username']) === null);

$c = $run($E + 100 * 3600);
mb_check('a client made on the panel is never deleted', mb_mf_client('byhand_3206') !== null);
mb_check('a test account is left to the test cron', mb_mf_client('test_3207') !== null && mb_one("SELECT Status FROM invoice WHERE id_invoice = 'test3207'") === 'active');
mb_check('renewed service still silent', count($to($c, 3202)) === 0, $show($to($c, 3202)));

// Win-back three days after the deletion, once.
$c = $run($E + 72 * 3600 + 3 * 86400 + 3600);
mb_check('win-back after deletion', mb_contains($to($c, 3201), 'جای‌تان خالی'), $show($to($c, 3201)));
// A reseller bot's customer is the reseller's: the main bot's win-back is not theirs to get.
mb_check("a reseller bot's service was deleted", mb_mf_client($s12['username']) === null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$s12['id_invoice']]) === 'removeTime');
mb_check("no win-back for a reseller bot's customer", count($to($c, 3212)) === 0, $show($to($c, 3212)));
$c = $run($E + 72 * 3600 + 3 * 86400 + 2 * 3600);
mb_check('win-back once', !mb_contains($to($c, 3201), 'جای‌تان خالی'));

// The test cron, not this one, ends test accounts, whatever language they were taken in.
mb_cron('configtest');
mb_check('test cron ends an English test account', mb_mf_client('entest_3103') === null && mb_one("SELECT Status FROM invoice WHERE id_invoice = 'test3103'") === 'disabled');
mb_check('test cron ends a Persian test account', mb_mf_client('test_3207') === null && mb_one("SELECT Status FROM invoice WHERE id_invoice = 'test3207'") === 'disabled');

mb_done();
