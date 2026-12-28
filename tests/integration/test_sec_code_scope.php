<?php
// P2-06: gift codes and sell discounts record who used them in one table, giftcodeconsumed, by
// code alone. Deleting a sell discount deleted every record of that code, so a gift code with the
// same name could be redeemed again by everybody who already had.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
$customer = 9101;
mb_text($customer, '/start');
mb_q("INSERT INTO discount (code, price, limituse, limitused) VALUES ('SAME', '20000', '100', '0')");
mb_q("INSERT INTO discountsell (codeDiscount, price, limitDiscount, agent, usefirst, useuser, code_product, code_panel, time, type, usedDiscount) VALUES ('SAME', '10', '100', 'allusers', '0', '1', 'all', '/all', '0', 'all', '0')");

$redeem = function () use ($customer): void {
    mb_cb($customer, 'Discount');
    mb_text($customer, 'SAME');
};
$balance = fn() => (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$customer]);
$redeem();
mb_check('the gift code pays once', $balance() === 20000, (string) $balance());

mb_cb(MB_ADMIN, 'discountcode_delete_SAME');
mb_check('the sell discount is deleted', (int) mb_one("SELECT COUNT(*) FROM discountsell WHERE codeDiscount = 'SAME'") === 0);
$redeem();
mb_check('deleting a sell discount does not let a gift code of that name pay again', $balance() === 20000, (string) $balance());

// Records made before the scope existed still count for both kinds of code.
mb_q("INSERT INTO discount (code, price, limituse, limitused) VALUES ('OLD', '5000', '100', '0')");
mb_q("INSERT INTO giftcodeconsumed (id_user, code) VALUES (?, 'OLD')", [(string) $customer]);
$before = $balance();
mb_cb($customer, 'Discount');
mb_text($customer, 'OLD');
mb_check('a gift code used before the update stays used', $balance() === $before, (string) ($balance() - $before));

mb_done();
