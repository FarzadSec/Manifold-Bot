<?php
// P1-02: what a customer types goes into messages the bot sends in HTML parse mode. One "<" made
// Telegram refuse the message: the receipt, the ticket or the request never reached the admin
// while the customer was told it had. The fake Bot API refuses unparsable HTML as Telegram does.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_allow_refused();

$customer = 6001;
$support = 6100;
mb_text($customer, '/start');
mb_text($support, '/start');
$tricky = 'مبلغ <50000> واریز شد & کد <b>12';

/** The admin's copy of what the customer typed, as the admin reads it (delivered messages only). */
$seen = function (array $calls, int $chat, string $needle): bool {
    foreach (mb_texts($calls, $chat) as $t) {
        if (str_contains(html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $needle)) {
            return true;
        }
    }
    return false;
};
$refusedTo = fn(array $calls, int $chat) => array_values(array_filter($calls, fn($c) => isset($c['error']) && (string) ($c['params']['chat_id'] ?? '') === (string) $chat));

// A card receipt: the photo's caption goes to the admins.
mb_q("INSERT INTO payment_report (id_user, id_order, time, price, payment_Status, Payment_Method) VALUES (?, 'hx1', ?, '50000', 'Unpaid', 'cart to cart')", [(string) $customer, date('Y/m/d H:i:s')]);
mb_q("UPDATE user SET step = 'cart_to_cart_user', Processing_value = 'hx1' WHERE id = ?", [$customer]);
$calls = mb_photo($customer, $tricky);
mb_check("a receipt photo's caption reaches the admin as typed", $seen($calls, MB_ADMIN, $tricky), json_encode($refusedTo($calls, MB_ADMIN), JSON_UNESCAPED_UNICODE));

// A crypto receipt: the transaction id and description are in the report.
mb_q("INSERT INTO payment_report (id_user, id_order, time, price, payment_Status, Payment_Method) VALUES (?, 'hx2', ?, '50000', 'Unpaid', 'arze digital offline')", [(string) $customer, date('Y/m/d H:i:s')]);
mb_q("UPDATE user SET step = 'getresidcurrency', Processing_value = 'hx2' WHERE id = ?", [$customer]);
$calls = mb_text($customer, $tricky);
mb_check('a receipt description reaches the admin as typed', $seen($calls, MB_ADMIN, $tricky), json_encode($refusedTo($calls, MB_ADMIN), JSON_UNESCAPED_UNICODE));

// A support ticket, the support's answer and the customer's reply.
mb_q("INSERT INTO departman (idsupport, name_departman) VALUES (?, 'فروش')", [(string) $support]);
mb_cb($customer, 'departman_' . mb_one('SELECT id FROM departman WHERE idsupport = ?', [(string) $support]));
$calls = mb_text($customer, $tricky);
mb_check('a ticket reaches the support as typed', $seen($calls, $support, $tricky), json_encode($refusedTo($calls, $support), JSON_UNESCAPED_UNICODE));
$ticket = mb_one('SELECT Tracking FROM support_message WHERE iduser = ?', [(string) $customer]);
mb_cb($support, 'Responsesupport_' . $ticket);
$calls = mb_text($support, 'اگر a < b بود <دوباره> وصل شوید');
mb_check("the support's answer reaches the customer as typed", $seen($calls, $customer, 'اگر a < b بود <دوباره> وصل شوید'), json_encode($refusedTo($calls, $customer), JSON_UNESCAPED_UNICODE));
mb_cb($customer, 'Responsesusera_' . $ticket);
$calls = mb_text($customer, $tricky . ' دوم');
mb_check("the customer's reply reaches the support as typed", $seen($calls, $support, $tricky . ' دوم'), json_encode($refusedTo($calls, $support), JSON_UNESCAPED_UNICODE));

// A message to the admins and an agent request (which the customer pays for).
mb_q("UPDATE user SET step = 'getmessageAsuser' WHERE id = ?", [$customer]);
$calls = mb_text($customer, $tricky);
mb_check('a message to the admins arrives as typed', $seen($calls, MB_ADMIN, $tricky), json_encode($refusedTo($calls, MB_ADMIN), JSON_UNESCAPED_UNICODE));
mb_setting('agentreqprice', '0');
mb_q("UPDATE user SET step = 'getagentrequest' WHERE id = ?", [$customer]);
$calls = mb_text($customer, $tricky);
mb_check('an agent request arrives as typed', $seen($calls, MB_ADMIN, $tricky), json_encode($refusedTo($calls, MB_ADMIN), JSON_UNESCAPED_UNICODE));

// Whatever still breaks the HTML is sent again as plain text, not lost.
$offset = mb_log_size();
$result = json_decode(mb_php('echo json_encode(sendmessage(' . $customer . ', "<b>رسید</b> a < b", null, "HTML"));'), true);
$calls = mb_calls_since($offset);
mb_check('a message the API cannot parse is sent again as plain text', ($result['ok'] ?? false) === true && in_array('رسید a < b', mb_texts($calls, $customer), true), json_encode($calls, JSON_UNESCAPED_UNICODE));
$offset = mb_log_size();
$photo = json_decode(mb_php('echo json_encode(telegram("sendphoto", ["chat_id" => ' . $customer . ', "photo" => "P", "caption" => "x < y", "parse_mode" => "HTML"]));'), true);
mb_check('a caption is sent again as plain text too', ($photo['ok'] ?? false) === true && in_array('x < y', mb_texts(mb_calls_since($offset), $customer), true));

// A long message is cut into pieces that each parse, and nothing of it is lost.
$long = "<b>گزارش</b>\n<code>" . implode("\n", array_map(fn($i) => "سطر $i: " . str_repeat('ا', 40) . ' &amp; ' . $i, range(1, 160))) . "</code>\n<i>پایان</i>";
$longLine = '<b>' . str_repeat('ب', 3000) . '</b> <a href="https://example.com/?a=1&amp;b=2">' . str_repeat('پ', 3000) . '</a> &amp; ' . str_repeat('ت', 2000);
foreach (['lines' => $long, 'one line' => $longLine] as $case => $text) {
    $offset = mb_log_size();
    mb_php('sendmessage(' . $customer . ', ' . var_export($text, true) . ', null, "HTML");');
    $calls = mb_calls_since($offset);
    $sent = array_values(array_filter($calls, fn($c) => strtolower($c['method']) === 'sendmessage'));
    $plain = fn(string $t) => preg_replace('/\s+/u', '', html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $joined = implode('', array_map(fn($c) => $plain((string) $c['params']['text']), $sent));
    mb_check("a long message ($case) goes in pieces Telegram accepts", count($sent) >= 2 && !array_filter($sent, fn($c) => isset($c['error'])) && !array_filter($sent, fn($c) => ($c['params']['parse_mode'] ?? '') !== 'HTML'), json_encode(array_map(fn($c) => $c['error'] ?? 'ok', $sent)));
    mb_check("a long message ($case) loses nothing", $joined === $plain($text), mb_strlen($joined) . ' of ' . mb_strlen($plain($text)));
}

// The reseller bots send through their own botapi.php and get the same retry.
$bot = mb_add_reseller_bot(6201, 'html_test_bot', '654324:RESELLER-HTML', 'reseller-html-secret');
$offset = mb_log_size();
$result = json_decode(mb_php('echo json_encode(sendmessage(' . $customer . ', "<b>رسید</b> a < b", null, "HTML"));', $bot), true);
mb_check('a reseller bot sends an unparsable message again as plain text', ($result['ok'] ?? false) === true && in_array('رسید a < b', mb_texts(mb_calls_since($offset), $customer), true));

mb_done();
