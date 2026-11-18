<?php
// Test accounts: follow-up after the test ends with a personal code that only its owner
// can use, with its own expiry; the code works in a purchase.
require __DIR__ . '/harness.php';

mb_setup();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000);
mb_setting('roll_Status', 'rolleoff');

$u = 4001;
mb_text($u, '/start');
mb_cb($u, 'usertestbtn');
$test = mb_q("SELECT * FROM invoice WHERE id_user = ?", [$u])[0] ?? [];
mb_check('test account made', ($test['name_product'] ?? '') === 'سرویس تست', json_encode($test, JSON_UNESCAPED_UNICODE));

// The test runs out.
mb_mf_set($test['username'], ['expiryTime' => (time() - 60) * 1000, 'enable' => false]);
$c = mb_cron('configtest');
mb_check('test expired message', count(mb_texts($c, $u)) >= 1);
mb_check('test disabled', mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$test['id_invoice']]) === 'disabled');
mb_check('follow-up scheduled', mb_one("SELECT kind FROM manifold_reminder WHERE id_invoice = ?", [$test['id_invoice']]) === 'test');
$c = mb_cron('configtest');
mb_check('no follow-up yet', !mb_contains(mb_texts($c, $u), 'اکانت تست‌تان تمام شد'));

// A day later: follow-up with a personal code.
mb_q('UPDATE manifold_reminder SET removed_at = ? WHERE id_invoice = ?', [time() - 25 * 3600, $test['id_invoice']]);
$c = mb_cron('configtest');
$t = mb_texts($c, $u);
mb_check('follow-up sent', mb_contains($t, 'اکانت تست‌تان تمام شد') && mb_has_button($c, 'buy', $u), json_encode($t, JSON_UNESCAPED_UNICODE));
$code = (string) mb_one('SELECT code FROM manifold_personal_code WHERE id_user = ?', [$u]);
mb_check('personal code made', $code !== '' && mb_contains($t, $code));
$row = mb_q('SELECT * FROM discountsell WHERE codeDiscount = ?', [$code])[0] ?? [];
mb_check('code: 10%, one use, own expiry', ($row['price'] ?? '') === '10' && ($row['limitDiscount'] ?? '') === '1' && abs((int) $row['time'] - (time() + 48 * 3600)) < 120, json_encode($row));
$c = mb_cron('configtest');
mb_check('follow-up once', !mb_contains(mb_texts($c, $u), 'اکانت تست‌تان تمام شد'));

// Someone else cannot use it.
$other = 4002;
mb_text($other, '/start');
mb_q('UPDATE user SET Balance = 500000 WHERE id = ?', [$other]);
mb_cb($other, 'buy');
mb_cb($other, 'prodcutservice_' . $product);
mb_cb($other, 'aptdc');
$c = mb_text($other, $code);
mb_check('not for others', mb_contains(mb_texts($c, $other), 'شخصی'), json_encode(mb_texts($c, $other), JSON_UNESCAPED_UNICODE));

// The owner buys with it.
mb_q('UPDATE user SET Balance = 500000 WHERE id = ?', [$u]);
mb_cb($u, 'buy');
mb_cb($u, 'prodcutservice_' . $product);
mb_cb($u, 'aptdc');
$c = mb_text($u, $code);
mb_check('code accepted', mb_has_button($c, 'confirmandgetserviceDiscount', $u), json_encode(mb_texts($c, $u), JSON_UNESCAPED_UNICODE));
$c = mb_cb($u, 'confirmandgetserviceDiscount');
$bought = mb_q("SELECT * FROM invoice WHERE id_user = ? AND name_product = 'Plan 30GB'", [$u])[0] ?? [];
mb_check('bought at 90%', (int) ($bought['price_product'] ?? 0) === 90000 && (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$u]) === 410000, json_encode($bought, JSON_UNESCAPED_UNICODE));
mb_check('code used up', mb_one('SELECT usedDiscount FROM discountsell WHERE codeDiscount = ?', [$code]) === '1');

// A customer who already paid gets no test follow-up.
mb_text(4003, '/start');
mb_buy(4003, $product);
mb_cb(4003, 'usertestbtn');
$t2 = mb_q("SELECT * FROM invoice WHERE id_user = 4003 AND name_product = 'سرویس تست'")[0] ?? null;
if ($t2) {
    mb_mf_set($t2['username'], ['expiryTime' => (time() - 60) * 1000, 'enable' => false]);
    mb_cron('configtest');
    mb_q('UPDATE manifold_reminder SET removed_at = ? WHERE id_invoice = ?', [time() - 25 * 3600, $t2['id_invoice']]);
    $c = mb_cron('configtest');
    mb_check('no follow-up for a customer', !mb_contains(mb_texts($c, 4003), 'اکانت تست‌تان تمام شد'));
}

mb_done();
