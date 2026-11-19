<?php
// Manifold Bot: a reseller's own bot (vpnbot/<id><username>, made from vpnbot/Default the way
// admin.php does) answers through the configured Bot API address.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();

$owner = 3001;
$botUser = 'reseller_test_bot';
$token = '654321:RESELLER-TOKEN';
$secret = 'reseller-webhook-secret';
mb_text($owner, '/start');

$dir = mb_run() . '/vpnbot/' . $owner . $botUser;
mb_sh('rm -rf ' . escapeshellarg($dir) . ' && cp -a ' . escapeshellarg(mb_run() . '/vpnbot/Default') . ' ' . escapeshellarg($dir));
file_put_contents($dir . '/config.php', str_replace('BotTokenNew', $token, file_get_contents($dir . '/config.php')));
mb_q('INSERT INTO botsaz (id_user, bot_token, admin_ids, username, time, setting, hide_panel, webhook_secret) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
    (string) $owner, $token, json_encode([(string) $owner]), $botUser, (string) time(),
    json_encode(['minpricetime' => 4000, 'pricetime' => 4000, 'minpricevolume' => 4000, 'pricevolume' => 4000, 'support_username' => '@support', 'Channel_Report' => 0, 'show_product' => true]),
    '{}', $secret,
]);

$resellerStart = function (int $customer) use ($owner, $botUser, $secret): array {
    return mb_post_update(['message' => [
        'message_id' => random_int(1, 900000),
        'from' => mb_from($customer),
        'chat' => ['id' => $customer, 'type' => 'private', 'first_name' => 'Test' . $customer],
        'date' => time(),
        'text' => '/start',
    ]], '/vpnbot/' . $owner . $botUser . '/index.php', $secret);
};

$customer = 4001;
$calls = $resellerStart($customer);
$menu = [];
foreach ($calls as $call) {
    if ($call['token'] === $token && strtolower($call['method']) === 'sendmessage' && (string) ($call['params']['chat_id'] ?? '') === (string) $customer) {
        $menu = mb_markup_buttons($call);
    }
}
mb_check('reseller bot answers through the configured Bot API', count($menu) >= 3, json_encode($calls, JSON_UNESCAPED_UNICODE));

mb_done();
