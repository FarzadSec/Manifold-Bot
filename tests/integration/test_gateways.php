<?php
// The admin's own gateways: made from the growth centre, shown with the amount and
// instructions, receipt as a file, confirmed by the admin with the gateway's cashback;
// display rules hide gateways until enough payments or membership days.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_setting('Cartstatus', 'oncard', 'pay');
mb_setting('chashbackcart', '10', 'pay');
$a = MB_ADMIN;
mb_text($a, '/start');
mb_text($a, '👨‍💼 پنل مدیریت');

// The admin makes a gateway.
$c = mb_cb($a, 'mg:x:gw');
mb_check('gateway page', mb_has_button($c, 'mg:x:gw:new', $a));
mb_cb($a, 'mg:x:gw:new');
mb_text($a, '💎 Tether');
mb_text($a, 'Send USDT (TRC20) to <code>TXYZ123</code>');
$c = mb_text($a, '10000,0,5,0,0');
$g = mb_q('SELECT * FROM manifold_gateway')[0] ?? [];
mb_check('gateway saved', ($g['name'] ?? '') === '💎 Tether' && (int) $g['enabled'] === 1 && (int) $g['cashback'] === 5 && str_contains($g['instructions'], 'TXYZ123'), json_encode($g, JSON_UNESCAPED_UNICODE));

// A customer tops up the wallet through it and sends a file as the receipt.
$u = 8001;
mb_text($u, '/start');
mb_cb($u, 'Add_Balance');
$c = mb_text($u, '50000');
mb_check('custom gateway listed', mb_has_button($c, 'mgw_' . $g['id'], $u) && mb_has_button($c, 'cart_to_offline', $u), json_encode(mb_buttons($c, $u), JSON_UNESCAPED_UNICODE));
$c = mb_cb($u, 'mgw_' . $g['id']);
$t = mb_texts($c, $u);
mb_check('instructions with amount', mb_contains($t, 'TXYZ123') && mb_contains($t, '50,000'), json_encode($t, JSON_UNESCAPED_UNICODE));
$order = (string) mb_one('SELECT id_order FROM manifold_gateway_payment');
mb_check('payment recorded', $order !== '' && mb_has_button($c, 'sendresidcart-' . $order, $u));
mb_cb($u, 'sendresidcart-' . $order);
$c = mb_document($u, 'receipt.pdf');
$toAdmin = array_filter($c, fn($x) => (string) ($x['params']['chat_id'] ?? '') === (string) $a);
$methods = array_map(fn($x) => strtolower($x['method']), $toAdmin);
mb_check('file receipt to admin', in_array('senddocument', $methods, true) && mb_has_button($c, 'Confirm_pay_' . $order, $a) && mb_contains(mb_texts($c, $a), 'Tether'), json_encode($methods));
mb_check('waiting', mb_one('SELECT payment_Status FROM payment_report WHERE id_order = ?', [$order]) === 'waiting');

// The auto-confirm cron leaves it for the admin.
mb_setting('autoconfirmcart', 'onauto', 'pay');
mb_cron('croncard');
mb_check('not auto-confirmed', mb_one('SELECT payment_Status FROM payment_report WHERE id_order = ?', [$order]) === 'waiting');

// The admin confirms: wallet + the gateway's 5% (not the card's 10%).
$c = mb_cb($a, 'Confirm_pay_' . $order);
mb_check('wallet topped up with gateway cashback', (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$u]) === 52500, (string) mb_one('SELECT Balance FROM user WHERE id = ?', [$u]));

// Display rules.
mb_q('UPDATE manifold_gateway SET min_pay = 2');
mb_cb($u, 'Add_Balance');
$c = mb_text($u, '50000');
mb_check('hidden until 2 payments', !mb_has_button($c, 'mgw_', $u));
$c = mb_cb($u, 'mgw_' . $g['id']);
mb_check('direct click refused', mb_contains(mb_texts($c, $u), 'در دسترس نیست'));
// keyboard.php runs before a new user's row exists, with a stand-in user that has no id.
$c = mb_text(2299, '/start');
mb_check("a new user's first message under a payment rule", count(mb_texts($c, 2299)) > 0 && mb_php_errors() === [], json_encode(mb_php_errors(), JSON_UNESCAPED_UNICODE));
mb_cb($a, 'mg:x:gw:rules');
mb_cb($a, 'mg:x:gw:r:cart_to_offline');
mb_text($a, '0,30');
mb_cb($u, 'Add_Balance');
$c = mb_text($u, '50000');
mb_check('card hidden for new members', !mb_has_button($c, 'cart_to_offline', $u), json_encode(mb_buttons($c, $u), JSON_UNESCAPED_UNICODE));
mb_q('UPDATE user SET register = ? WHERE id = ?', [time() - 40 * 86400, $u]);
mb_cb($u, 'Add_Balance');
$c = mb_text($u, '50000');
mb_check('card shown after 30 days', mb_has_button($c, 'cart_to_offline', $u));

// Range check and switching off.
mb_q('UPDATE manifold_gateway SET min_pay = 0, max_amount = 20000');
mb_cb($u, 'Add_Balance');
mb_text($u, '50000');
$c = mb_cb($u, 'mgw_' . $g['id']);
mb_check('range enforced', mb_contains(mb_texts($c, $u), 'بین'));
mb_cb($a, 'mg:x:gw:t:' . $g['id']);
mb_check('switched off', (int) mb_one('SELECT enabled FROM manifold_gateway') === 0);
mb_cb($a, 'mg:x:gw:d:' . $g['id']);
mb_check('deleted', (int) mb_one('SELECT COUNT(*) FROM manifold_gateway') === 0);

mb_done();
