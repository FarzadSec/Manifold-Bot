<?php
// P1-04: the "join the channel" check carried an old referral branch: whatever Processing_value_four
// held as "affiliates_<id>" made <id> the customer's referrer, counted a referral and (with gifts
// paid on joining) paid it, every time the button was pressed. Referrals come only from /start now.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_setting('ref_mode', 'join', 'growth');
mb_q("UPDATE affiliates SET Discount = 'onDiscountaffiliates', price_Discount = '5000'");
mb_q("INSERT INTO channels (remark, linkjoin, link) VALUES ('news', 'https://t.me/news', '-1001112223334')");

$customer = 9001;
$other = 9002;
mb_text($other, '/start');
mb_text($customer, '/start');
mb_tg_left([(string) $customer]);
mb_q("UPDATE user SET joinchannel = '0', affiliates = '0', Processing_value_four = ? WHERE id = ?", ['affiliates_' . $other, $customer]);
$before = (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$other]);
foreach ([1, 2, 3] as $press) {
    mb_q('UPDATE user SET Processing_value_four = ? WHERE id = ?', ['affiliates_' . $other, $customer]);
    mb_cb($customer, 'confirmchannel');
}
mb_check('pressing "I joined" pays no referral gift', (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$other]) === $before, (string) mb_one('SELECT Balance FROM user WHERE id = ?', [$other]));
mb_check('nor sets a referrer', (string) mb_one('SELECT affiliates FROM user WHERE id = ?', [$customer]) === '0');
mb_check('nor counts a referral', (int) mb_one('SELECT affiliatescount FROM user WHERE id = ?', [$other]) === 0);

mb_done();
