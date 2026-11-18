<?php
// Referral gifts on the friend's first purchase (both sides), commission on the friend's
// renewals, and renewal cashback that grows with the number of renewals.
require __DIR__ . '/harness.php';

mb_setup();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000);
mb_setting('roll_Status', 'rolleoff');
mb_q("UPDATE affiliates SET Discount = 'onDiscountaffiliates', price_Discount = '20000', status_commission = 'offcommission'");
$bal = fn(int $id) => (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$id]);

$inviter = 5001;
$friend = 5002;
mb_text($inviter, '/start');
mb_q('UPDATE user SET Balance = 0 WHERE id = ?', [$inviter]);
$c = mb_text($friend, '/start ' . $inviter);
mb_check('friend linked', mb_one('SELECT affiliates FROM user WHERE id = ?', [$friend]) === (string) $inviter);
mb_check('nothing for joining', $bal($inviter) === 0);

$c = mb_cb($friend, 'get_gift_start');
mb_check('gift comes with the purchase', mb_contains(mb_texts($c, $friend), 'بعد از اولین خرید'));
mb_check('still nothing', $bal($inviter) === 0);

// First purchase: both get the gift.
mb_q('UPDATE user SET Balance = 300000 WHERE id = ?', [$friend]);
mb_cb($friend, 'buy');
mb_cb($friend, 'prodcutservice_' . $product);
$c = mb_cb($friend, 'confirmandgetservice');
mb_check('inviter gift', $bal($inviter) === 20000 && mb_contains(mb_texts($c, $inviter), 'هدیه‌ی دعوت'), (string) $bal($inviter));
mb_check('friend gift', $bal($friend) === 300000 - 100000 + 20000 && mb_contains(mb_texts($c, $friend), 'هدیه‌ی خوش‌آمد'), (string) $bal($friend));

// Second purchase: no gift.
mb_cb($friend, 'buy');
mb_cb($friend, 'prodcutservice_' . $product);
mb_cb($friend, 'confirmandgetservice');
mb_check('gift once', $bal($inviter) === 20000);

// Renewal commission and cashback tiers.
mb_setting('ref_renew_pct', '10', 'growth');
mb_setting('cashback_tiers', '1:5,2:10', 'growth');
$inv = mb_q("SELECT * FROM invoice WHERE id_user = ? ORDER BY time_sell LIMIT 1", [$friend])[0];
mb_q('UPDATE user SET Balance = 500000 WHERE id = ?', [$friend]);
mb_cb($friend, 'extend_' . $inv['id_invoice']);
mb_cb($friend, 'serviceextendselect_' . $product);
$c = mb_cb($friend, 'confirmserivce');
mb_check('first renewal: 5% cashback', $bal($friend) === 500000 - 95000, (string) $bal($friend));
mb_check('commission on renewal', $bal($inviter) === 20000 + 9500 && mb_contains(mb_texts($c, $inviter), 'پورسانت'), (string) $bal($inviter));
mb_cb($friend, 'extend_' . $inv['id_invoice']);
mb_cb($friend, 'serviceextendselect_' . $product);
mb_cb($friend, 'confirmserivce');
mb_check('second renewal: 10% cashback', $bal($friend) === 500000 - 95000 - 90000, (string) $bal($friend));

// The old way still works when chosen: no gift on purchase.
mb_setting('ref_mode', 'join', 'growth');
mb_text(5003, '/start');
mb_q('UPDATE user SET Balance = 0 WHERE id = 5003');
mb_text(5004, '/start 5003');
mb_buy(5004, $product);
mb_check('join mode: no purchase gift', $bal(5003) === 0, (string) $bal(5003));

mb_done();
