<?php
// Manifold Bot: a reseller's own bot (vpnbot/<id><username>, made from vpnbot/Default the way
// admin.php does) answers through the configured Bot API address.
require __DIR__ . '/harness.php';
require __DIR__ . '/../../manifold/src/EmojiTheme.php';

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

// Colours need no Premium, so a reseller's buttons get them; custom emoji need the owner's.
$coloured = fn(array $buttons) => $buttons !== [] && !array_filter($buttons, fn($b) => !in_array($b['style'] ?? null, ['primary', 'success', 'danger'], true));
$customEmoji = fn(array $buttons) => (bool) array_filter($buttons, fn($b) => isset($b['icon_custom_emoji_id']) || str_contains((string) ($b['text'] ?? ''), 'tg-emoji'));
mb_check('every button of the reseller bot is coloured', $coloured($menu), json_encode($menu, JSON_UNESCAPED_UNICODE));

mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
mb_setting('roll_Status', 'rolleoff');
mb_setting('map', json_encode([ManifoldEmojiTheme::key('♻️') => '5368324170671202287']), 'emoji');
$inv = mb_buy($customer, $product);
mb_q('UPDATE invoice SET bottype = ?, time_cron = NULL WHERE id_invoice = ?', [$token, $inv['id_invoice']]);
mb_mf_set($inv['username'], [], 29 * MB_GB);
$reminder = [];
foreach (mb_cron('NoticationsService') as $call) {
    if ($call['token'] === $token && (string) ($call['params']['chat_id'] ?? '') === (string) $customer && !empty($call['params']['reply_markup'])) {
        $reminder = mb_markup_buttons($call);
    }
}
mb_check("the main bot's reminder sent with the reseller's token is coloured", $coloured($reminder), json_encode($reminder, JSON_UNESCAPED_UNICODE));
mb_check("no custom emoji with the reseller's token", $reminder !== [] && !$customEmoji($reminder), json_encode($reminder, JSON_UNESCAPED_UNICODE));

mb_setting('styles', '0', 'emoji');
$styled = 0;
foreach ($resellerStart($customer) as $call) {
    $styled += count(array_filter(mb_markup_buttons($call), fn($b) => isset($b['style'])));
}
mb_check('colours turned off in the look settings stay off on reseller bots', $styled === 0, (string) $styled);

mb_done();
