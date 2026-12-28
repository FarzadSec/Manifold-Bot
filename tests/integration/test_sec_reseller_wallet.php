<?php
// P2-02 / P2-08: a reseller bot customer's wallet (data/<id>/<id>.json) is changed by the
// customer, the bot's admins and payment approvals at once. Every change must happen under
// the wallet's lock, and a receipt can be approved or rejected only once.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();

$owner = 3201;
$admin2 = 3202;
$customer = 4201;
$token = '654323:RESELLER-WALLET';
$secret = 'reseller-wallet-secret';
$bot = mb_add_reseller_bot($owner, 'wallet_test_bot', $token, $secret);
mb_q('UPDATE botsaz SET admin_ids = ? WHERE bot_token = ?', [json_encode([(string) $owner, (string) $admin2]), $token]);
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
mb_q("UPDATE user SET Balance = 10000000, agent = 'n' WHERE id = ?", [$owner]);
foreach ([$admin2, $customer] as $uid) {
    mb_post_update(mb_update_text($uid, '/start'), $bot, $secret);
}
$walletFile = mb_run() . dirname($bot) . "/data/$customer/$customer.json";

// The test is the other writer: it takes the wallet's lock, reads it, lets the request run
// (until it is answered, or 2 s), then adds $other to what it read. A request that waits for
// the lock applies its change on top; one that does not is overwritten.
$underLock = function (callable $start, int $other) use ($walletFile): void {
    $fp = fopen($walletFile, 'c+');
    flock($fp, LOCK_EX);
    $data = json_decode((string) stream_get_contents($fp), true);
    $pending = $start();
    $data['Balance'] = intval($data['Balance']) + $other;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    mb_post_finish($pending);
};

mb_reseller_wallet($bot, $customer, 100000);
mb_post_update(mb_update_cb($owner, 'addbalanceuser_' . $customer), $bot, $secret);
$underLock(fn() => mb_post_start(mb_update_text($owner, '50000'), $bot, $secret, 2000), 7000);
mb_check("an admin's top-up keeps a change made at the same time", mb_reseller_wallet($bot, $customer) === 157000, (string) mb_reseller_wallet($bot, $customer));

mb_reseller_wallet($bot, $customer, 100000);
mb_post_update(mb_update_cb($owner, 'lowbalanceuser_' . $customer), $bot, $secret);
$underLock(fn() => mb_post_start(mb_update_text($owner, '20000'), $bot, $secret, 2000), 7000);
mb_check("an admin's deduction keeps a change made at the same time", mb_reseller_wallet($bot, $customer) === 87000, (string) mb_reseller_wallet($bot, $customer));

$order = function (string $id, int $price) use ($customer, $token): void {
    mb_q("INSERT INTO payment_report (id_user, id_order, time, price, payment_Status, Payment_Method, bottype) VALUES (?, ?, ?, ?, 'waiting', 'cart to cart', ?)", [(string) $customer, $id, date('Y/m/d H:i:s'), (string) $price, $token]);
};
$order('wl1', 30000);
mb_reseller_wallet($bot, $customer, 100000);
$underLock(fn() => mb_post_start(mb_update_cb($owner, 'Confirm_pay_wl1'), $bot, $secret, 2000), 7000);
mb_check('an approved receipt keeps a change made at the same time', mb_reseller_wallet($bot, $customer) === 137000, (string) mb_reseller_wallet($bot, $customer));

mb_reseller_wallet($bot, $customer, 100000);
mb_q("UPDATE user SET step = 'payment', Processing_value = ? WHERE id = ?", [json_encode(['name_panel' => 'Manifold DE', 'code_product' => $product, 'username' => 'wallet' . $customer]), $customer]);
$underLock(fn() => mb_post_start(mb_update_cb($customer, 'confirmandgetservice'), $bot, $secret, 2000), 7000);
mb_check('a purchase keeps a change made at the same time', mb_reseller_wallet($bot, $customer) === 7000, (string) mb_reseller_wallet($bot, $customer));

// Two admins answer one receipt at the same moment: the test holds the receipt's row while
// both requests run, so both find it waiting.
$rowHeld = function (string $id, array $starts): array {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=' . $GLOBALS['mb']['db'] . ';charset=utf8mb4', $GLOBALS['mb']['dbuser'], $GLOBALS['mb']['dbpass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->beginTransaction();
    $pdo->prepare('SELECT * FROM payment_report WHERE id_order = ? FOR UPDATE')->execute([$id]);
    $offset = mb_log_size();
    $pending = array_map(fn($start) => $start(), $starts);
    usleep(300000);
    $pdo->commit();
    array_map('mb_post_finish', $pending);
    return mb_calls_since($offset);
};
$before = mb_reseller_wallet($bot, $customer);
$order('wl2', 30000);
$calls = $rowHeld('wl2', [
    fn() => mb_post_start(mb_update_cb($owner, 'Confirm_pay_wl2'), $bot, $secret),
    fn() => mb_post_start(mb_update_cb($admin2, 'Confirm_pay_wl2'), $bot, $secret),
]);
mb_check('a receipt two admins approve at once is paid once', mb_reseller_wallet($bot, $customer) - $before === 30000, (string) (mb_reseller_wallet($bot, $customer) - $before));
$told = count(array_filter(mb_texts($calls, $customer), fn($t) => str_contains($t, 'wl2')));
mb_check('the customer hears of the payment once', $told === 1, (string) $told);

// One admin rejects while another approves: either the money is added or the rejecting admin
// is asked for the reason, never both.
$before = mb_reseller_wallet($bot, $customer);
$order('wl3', 30000);
$rowHeld('wl3', [
    fn() => mb_post_start(mb_update_cb($admin2, 'reject_pay_wl3'), $bot, $secret),
    fn() => mb_post_start(mb_update_cb($owner, 'Confirm_pay_wl3'), $bot, $secret),
]);
$credited = mb_reseller_wallet($bot, $customer) - $before;
$askedForReason = mb_one('SELECT step FROM user WHERE id = ?', [$admin2]) === 'reject-dec';
$status = mb_one("SELECT payment_Status FROM payment_report WHERE id_order = 'wl3'");
mb_check('approve and reject at once: one of them wins', $askedForReason !== ($credited === 30000) && in_array($credited, [0, 30000], true), "credited $credited, reason asked: " . var_export($askedForReason, true) . ", status $status");
mb_check('the receipt ends the way the winner left it', $status === ($askedForReason ? 'reject' : 'paid'), (string) $status);

mb_done();
