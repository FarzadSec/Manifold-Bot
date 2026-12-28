<?php
// P1-01: a ticket forwarded to a support group keeps its answer button. A member of the group who
// is neither the department's support nor an admin must not answer the customer through it.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');

$customer = 5201;
$member = 5202;
$support = 5300;
$group = -1009876543210;
foreach ([$customer, $member, $support] as $uid) {
    mb_text($uid, '/start');
}
mb_q("INSERT INTO departman (idsupport, name_departman) VALUES (?, 'فنی')", [(string) $support]);
$dep = mb_one('SELECT id FROM departman WHERE idsupport = ?', [(string) $support]);
mb_cb($customer, 'departman_' . $dep);
mb_text($customer, 'مشکل اتصال');
$ticket = mb_one('SELECT Tracking FROM support_message WHERE iduser = ?', [(string) $customer]);

$inGroup = function (array $payload) use ($group): array {
    $payload['message']['chat'] = ['id' => $group, 'type' => 'supergroup', 'title' => 'support'];
    return mb_post_update($payload);
};
$press = mb_update_cb($member, 'Responsesupport_' . $ticket);
$press['callback_query']['message']['chat'] = ['id' => $group, 'type' => 'supergroup', 'title' => 'support'];
$calls = mb_post_update($press);
$calls = array_merge($calls, $inGroup(['message' => mb_update_text($member, 'پاسخ عضو گروه')['message']]));
$calls = array_merge($calls, mb_text($member, 'پاسخ عضو گروه در خصوصی'));
mb_check('a group member cannot answer the ticket', mb_texts($calls, $customer) === [], json_encode(mb_texts($calls, $customer), JSON_UNESCAPED_UNICODE));
mb_check('the ticket stays open for its support', mb_one('SELECT status FROM support_message WHERE Tracking = ?', [$ticket]) === 'Unseen');
mb_check('the member is told the button is not theirs', (bool) array_filter($calls, fn($c) => strtolower($c['method']) === 'answercallbackquery' && ($c['params']['text'] ?? '') !== ''), json_encode($calls, JSON_UNESCAPED_UNICODE));

$press = mb_update_cb($support, 'Responsesupport_' . $ticket);
$press['callback_query']['message']['chat'] = ['id' => $group, 'type' => 'supergroup', 'title' => 'support'];
mb_post_update($press);
$calls = mb_text($support, 'پاسخ پشتیبان');
mb_check("the department's support still answers from the group's button", mb_contains(mb_texts($calls, $customer), 'پاسخ پشتیبان'));

mb_done();
