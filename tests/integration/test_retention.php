<?php
// Reminders in steps, the end-of-service message, the buy button on deletion and win-back.
require __DIR__ . '/harness.php';

mb_setup();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
mb_setting('roll_Status', 'rolleoff');

$u = 2101;
$inv = mb_buy($u, $product);
$svc = $inv['username'];
mb_check('bought', $inv['Status'] === 'active');

$notify = function () {
    mb_q('UPDATE invoice SET time_cron = NULL');
    return mb_cron('NoticationsService');
};
$sentTo = fn(array $calls) => mb_texts($calls, 2101);

// Nothing to say for a fresh service.
$c = $notify();
mb_check('fresh: silent', count($sentTo($c)) === 0, json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));

// 1 GB left: the 2 GB step.
mb_mf_set($svc, [], 29 * MB_GB);
$c = $notify();
mb_check('volume 2GB step', mb_contains($sentTo($c), 'حجم سرویس رو به اتمام') && mb_has_button($c, 'extend_' . $inv['id_invoice'], $u), json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));
$c = $notify();
mb_check('volume step once', count($sentTo($c)) === 0);
// 0.4 GB left: the 0.5 GB step.
mb_mf_set($svc, [], (int) (29.6 * MB_GB));
$c = $notify();
mb_check('volume 0.5GB step', mb_contains($sentTo($c), 'حجم سرویس رو به اتمام'));

// 40 hours left: one message for the main 2 day warning (setting daywarn).
mb_mf_set($svc, ['expiryTime' => (time() + 40 * 3600) * 1000]);
$c = $notify();
mb_check('days step', mb_contains($sentTo($c), '2 روز'), json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));
$c = $notify();
mb_check('days step once', count($sentTo($c)) === 0);
// 5 hours left: the last-day message (the 1 day and 0.25 day steps at once: one message).
mb_mf_set($svc, ['expiryTime' => (time() + 5 * 3600) * 1000]);
$c = $notify();
mb_check('last hours', count($sentTo($c)) === 1 && mb_contains($sentTo($c), 'آخرین روز'), json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));

// Expired: the end message with a renew button, once.
mb_mf_set($svc, ['expiryTime' => (time() - 60) * 1000, 'enable' => false]);
$c = $notify();
mb_check('end message', mb_contains($sentTo($c), 'زمان سرویس‌تان تمام شد') && mb_has_button($c, 'extend_' . $inv['id_invoice'], $u), json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));
$c = $notify();
mb_check('end once', count($sentTo($c)) === 0);
// A day later and still not renewed: reminded again.
mb_q("UPDATE manifold_reminder SET ended_at = ?, sent = JSON_SET(sent, '$.end', ?) WHERE id_invoice = ?", [time() - 25 * 3600, time() - 25 * 3600, $inv['id_invoice']]);
$c = $notify();
mb_check('end again', mb_contains($sentTo($c), 'هنوز خاموش'), json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));

// Renewed (new expiry, enabled): the count starts again.
mb_mf_set($svc, ['expiryTime' => (time() + 30 * 86400) * 1000, 'enable' => true], 0);
$c = $notify();
mb_check('renewed: silent', count($sentTo($c)) === 0, json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));
$st = mb_q('SELECT * FROM manifold_reminder WHERE id_invoice = ?', [$inv['id_invoice']])[0];
mb_check('renewed: state reset', (int) $st['ended_at'] === 0 && json_decode($st['sent'], true)['d'] === []);

// Deletion by the bot's own delete cron (with the deletion of unrenewed services off):
// buy button, no end message first, then win-back.
mb_setting('del_on', '0', 'growth');
mb_setting('cron_status', ['day' => true, 'volume' => true, 'remove' => true, 'remove_volume' => false, 'test' => false, 'on_hold' => false, 'uptime_node' => false, 'uptime_panel' => false]);
mb_setting('removedayc', '0');
mb_mf_set($svc, ['expiryTime' => (time() - 3600) * 1000, 'enable' => false]);
$c = $notify();
$t = $sentTo($c);
mb_check('deleted message', count($t) === 1 && mb_contains($t, 'حذف شد') && mb_has_button($c, 'buy', $u), json_encode($t, JSON_UNESCAPED_UNICODE));
mb_check('invoice removed', mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$inv['id_invoice']]) === 'removeTime');
$c = mb_cron('NoticationsService');
mb_check('win-back not yet', count($sentTo($c)) === 0);
mb_q('UPDATE manifold_reminder SET removed_at = ? WHERE id_invoice = ?', [time() - 4 * 86400, $inv['id_invoice']]);
$c = mb_cron('NoticationsService');
mb_check('win-back day 3', mb_contains($sentTo($c), 'جای‌تان خالی') && mb_has_button($c, 'buy', $u), json_encode($sentTo($c), JSON_UNESCAPED_UNICODE));
$c = mb_cron('NoticationsService');
mb_check('win-back once', count($sentTo($c)) === 0);
mb_setting('winback_pct', '20', 'growth');
mb_q('UPDATE manifold_reminder SET removed_at = ? WHERE id_invoice = ?', [time() - 11 * 86400, $inv['id_invoice']]);
$c = mb_cron('NoticationsService');
mb_check('win-back day 10', mb_contains($sentTo($c), 'جای‌تان خالی'));
$wcode = (string) mb_one("SELECT code FROM manifold_personal_code WHERE id_user = ? AND reason = 'winback'", [$u]);
mb_check('win-back personal code', $wcode !== '' && mb_contains($sentTo($c), $wcode) && mb_one('SELECT price FROM discountsell WHERE codeDiscount = ?', [$wcode]) === '20');
mb_check('win-back done', (int) mb_one('SELECT done FROM manifold_reminder WHERE id_invoice = ?', [$inv['id_invoice']]) === 1);

// A customer with a live service gets no win-back.
$u2 = 2102;
$a = mb_buy($u2, $product);
$b = mb_buy($u2, $product);
mb_mf_set($a['username'], ['expiryTime' => (time() - 3600) * 1000, 'enable' => false]);
$notify();
mb_q('UPDATE manifold_reminder SET removed_at = ? WHERE id_invoice = ?', [time() - 4 * 86400, $a['id_invoice']]);
$c = mb_cron('NoticationsService');
mb_check('no win-back with live service', !mb_contains(mb_texts($c, $u2), 'جای‌تان خالی'));

// Switched off: the upstream single warnings come back.
mb_setting('rem_on', '0', 'growth');
mb_mf_set($b['username'], [], 29 * MB_GB);
$c = $notify();
mb_check('upstream warning when off', count(mb_texts($c, $u2)) === 1 && !mb_contains(mb_texts($c, $u2), 'رو به اتمام'), json_encode(mb_texts($c, $u2), JSON_UNESCAPED_UNICODE));

mb_done();
