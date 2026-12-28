<?php
// P2-01: a reseller bot charges its owner's wallet in the main bot. Customers confirming at the
// same time must not sell more than that wallet holds (the check and the charge were apart).
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();

$owner = 3101;
$token = '654322:RESELLER-RACE';
$secret = 'reseller-race-secret';
$bot = mb_add_reseller_bot($owner, 'race_test_bot', $token, $secret);
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
mb_q("UPDATE user SET Balance = 100000, agent = 'n' WHERE id = ?", [$owner]);

$customers = [4101, 4102, 4103, 4104];
$confirm = function (array $uids, string $prefix) use ($bot, $secret, $product): void {
    $requests = [];
    foreach ($uids as $uid) {
        mb_q("UPDATE user SET step = 'payment', Processing_value = ? WHERE id = ?", [json_encode(['name_panel' => 'Manifold DE', 'code_product' => $product, 'username' => $prefix . $uid]), $uid]);
        $requests[] = [mb_update_cb($uid, 'confirmandgetservice'), $bot, $secret];
    }
    mb_post_parallel($requests);
};
foreach ($customers as $uid) {
    mb_post_update(mb_update_text($uid, '/start'), $bot, $secret);
    mb_reseller_wallet($bot, $uid, 1000000);
}

mb_mf_slow(400);
$confirm($customers, 'race');
$sold = (int) mb_one("SELECT COUNT(*) FROM invoice WHERE bottype = ? AND Status = 'active'", [$token]);
$ownerBalance = (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$owner]);
$spent = array_sum(array_map(fn($uid) => 1000000 - mb_reseller_wallet($bot, $uid), $customers));
mb_check('a wallet holding one plan sells exactly one', $sold === 1, "sold $sold");
mb_check("the owner's wallet does not go below zero", $ownerBalance === 0, "balance $ownerBalance");
mb_check('only the customer who got the service paid', $spent === 100000, "customers paid $spent");
$made = array_filter(json_decode((string) file_get_contents(mb_mf_state()), true)['clients'] ?? [], fn($c, $email) => str_starts_with($email, 'race'), ARRAY_FILTER_USE_BOTH);
mb_check('the panel got one account, not one per customer', count($made) === 1, implode(', ', array_keys($made)));

// A panel that fails gives the charge back to both wallets.
mb_q('UPDATE user SET Balance = 100000 WHERE id = ?', [$owner]);
mb_reseller_wallet($bot, 4102, 1000000);
mb_mf_down(true);
$confirm([4102], 'down');
mb_mf_down(false);
mb_check("a failed sale gives the owner's money back", (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$owner]) === 100000);
mb_check("a failed sale gives the customer's money back", mb_reseller_wallet($bot, 4102) === 1000000, (string) mb_reseller_wallet($bot, 4102));

// A reseller allowed to go negative (n2 with a cap) is held at the cap the same way.
mb_q("UPDATE user SET Balance = 0, agent = 'n2', maxbuyagent = '100000' WHERE id = ?", [$owner]);
mb_q("UPDATE invoice SET Status = 'disabled' WHERE bottype = ?", [$token]);
$confirm([4101, 4102, 4103, 4104], 'cap');
$sold = (int) mb_one("SELECT COUNT(*) FROM invoice WHERE bottype = ? AND Status = 'active'", [$token]);
$ownerBalance = (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$owner]);
mb_mf_slow(0);
mb_check('a capped reseller sells only up to the cap', $sold === 1 && $ownerBalance === -100000, "sold $sold, balance $ownerBalance");

mb_done();
