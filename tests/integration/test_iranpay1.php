<?php
// The iranpay1 (tetra98) callback settles only the order its authority was issued for.
require __DIR__ . '/harness.php';

const MB_PORT_T98 = MB_PORT_BASE + 3;
$GLOBALS['mb_t98'] = mb_run() . '/.test/tetra98.json';
mb_setup(['tetra98_api_base' => 'http://127.0.0.1:' . MB_PORT_T98]);
@unlink($GLOBALS['mb_t98'] . '.log');
mb_serve(MB_PORT_T98, mb_run(), __DIR__ . '/mock_tetra98.php', ['MB_T98_STATE' => $GLOBALS['mb_t98']]);

function t98_order(int $uid, ?string $authority, int $price = 50000): string
{
    $order = bin2hex(random_bytes(5));
    mb_q('INSERT INTO payment_report (id_user,id_order,time,price,payment_Status,Payment_Method,dec_not_confirmed) VALUES (?,?,?,?,?,?,?)', [(string) $uid, $order, date('Y/m/d H:i:s'), (string) $price, 'Unpaid', 'Currency Rial 1', $authority]);
    return $order;
}
function t98_answers(array $answers): void
{
    file_put_contents($GLOBALS['mb_t98'], json_encode($answers));
}
function t98_callback(string $order, $authority): int
{
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . '/payment/iranpay1.php');
    curl_setopt_array($ch, [CURLOPT_POSTFIELDS => json_encode(['status' => 100, 'hashid' => $order, 'authority' => $authority]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    curl_exec($ch);
    return (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
}
function t98_status(string $order): string
{
    return (string) mb_one('SELECT payment_Status FROM payment_report WHERE id_order = ?', [$order]);
}
function t98_log(): string
{
    clearstatcache();
    return (string) @file_get_contents(mb_run() . '/payment/error_log');
}
@unlink(mb_run() . '/payment/error_log');

$u = 8101;
mb_text($u, '/start');
$balance = fn(): int => (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$u]);

// One order is paid at the gateway, a dearer one is not.
$paid = t98_order($u, 'AUTH-PAID', 10000);
$unpaid = t98_order($u, 'AUTH-UNPAID', 900000);
t98_answers(['AUTH-PAID' => ['status' => 100]]);

mb_check('authority of another order is refused', t98_callback($unpaid, 'AUTH-PAID') === 403 && t98_status($unpaid) === 'Unpaid' && $balance() === 0, t98_status($unpaid));
mb_check('the refusal is logged with its order', str_contains(t98_log(), "payment of order $unpaid refused"), t98_log());
mb_check('the gateway was not asked for it', !str_contains((string) @file_get_contents($GLOBALS['mb_t98'] . '.log'), $unpaid));
mb_check('no authority is refused', t98_callback($unpaid, '') === 403 && t98_callback($unpaid, ['AUTH-UNPAID']) === 403 && t98_status($unpaid) === 'Unpaid');
mb_check('an unpaid order stays unpaid', t98_callback($unpaid, 'AUTH-UNPAID') === 200 && t98_status($unpaid) === 'Unpaid');
mb_check('the paid order is settled', t98_callback($paid, 'AUTH-PAID') === 200 && t98_status($paid) === 'paid' && $balance() === 10000, t98_status($paid) . ' ' . $balance());
mb_check('once', t98_callback($paid, 'AUTH-PAID') === 200 && $balance() === 10000);

// An order whose authority was never stored finishes with its own, not with another order's.
$old = t98_order($u, null, 20000);
$empty = t98_order($u, '', 20000);
mb_check('no stored authority: another order\'s is refused', t98_callback($old, 'AUTH-PAID') === 403 && t98_status($old) === 'Unpaid');
t98_answers(['AUTH-PAID' => ['status' => 100], 'AUTH-OLD' => ['status' => '100']]);
mb_check('no stored authority: its own settles it', t98_callback($old, 'AUTH-OLD') === 200 && t98_status($old) === 'paid', t98_log());
mb_check('and is stored', mb_one('SELECT dec_not_confirmed FROM payment_report WHERE id_order = ?', [$old]) === 'AUTH-OLD');
mb_check('so it cannot settle a second one', t98_callback($empty, 'AUTH-OLD') === 403 && t98_status($empty) === 'Unpaid');

// What the answer names is compared.
$c = t98_order($u, 'AUTH-C', 30000);
t98_answers(['AUTH-C' => ['status' => 100, 'hash_id' => $paid]]);
mb_check('answer for another order', t98_callback($c, 'AUTH-C') === 200 && t98_status($c) === 'Unpaid' && str_contains(t98_log(), "order $c refused: the answer is for order $paid"), t98_log());
t98_answers(['AUTH-C' => ['status' => 100, 'hash_id' => $c, 'Amount' => 10000]]);
mb_check('answer for a smaller amount', t98_callback($c, 'AUTH-C') === 200 && t98_status($c) === 'Unpaid');
t98_answers(['AUTH-C' => ['status' => 100, 'data' => ['hash_id' => $c, 'amount' => '300000']]]);
mb_check('answer that fits', t98_callback($c, 'AUTH-C') === 200 && t98_status($c) === 'paid', t98_log());

mb_done();
