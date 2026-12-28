<?php
// P2-07: moving a customer's account to another Telegram id was written twice. The admin API's
// copy deleted the target account with its balance; the bot's copy kept the balance but left the
// customer's reseller bot with an owner that no longer exists. Both now use one transfer.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_setting('api_token', 'test-api-token');
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);

$prepare = function (int $from, int $to, string $botUser) use ($product): string {
    $inv = mb_buy($from, $product, 100000 + 1000);
    mb_text($to, '/start');
    mb_q('UPDATE user SET Balance = 500 WHERE id = ?', [$to]);
    mb_q("UPDATE user SET token = 'sess', token_expire = ? WHERE id = ?", [time() + 3600, $from]);
    mb_add_reseller_bot($from, $botUser, '7777' . $from . ':TOKEN', 'secret' . $from);
    return $inv['id_invoice'];
};
$moved = function (string $what, int $from, int $to, string $invoice, string $botUser): void {
    $calls = mb_calls_since(0);
    mb_check("$what keeps the target's balance and adds the source's", (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$to]) === 1500, (string) mb_one('SELECT Balance FROM user WHERE id = ?', [$to]));
    mb_check("$what moves the services", mb_one('SELECT id_user FROM invoice WHERE id_invoice = ?', [$invoice]) === (string) $to);
    mb_check("$what leaves no account under the old id", (int) mb_one('SELECT COUNT(*) FROM user WHERE id = ?', [$from]) === 0);
    mb_check("$what ends the Mini App session", mb_one('SELECT token FROM user WHERE id = ?', [$to]) === null);
    $bot = mb_q('SELECT id_user, admin_ids FROM botsaz WHERE username = ?', [$botUser])[0] ?? [];
    mb_check("$what gives the reseller bot to the new id", ($bot['id_user'] ?? '') === (string) $to && json_decode($bot['admin_ids'] ?? '[]', true) === [(string) $to], json_encode($bot));
    mb_check("$what moves the reseller bot's folder", is_dir(mb_run() . "/vpnbot/$to$botUser") && !is_dir(mb_run() . "/vpnbot/$from$botUser"));
    $hooked = array_filter($calls, fn($c) => strtolower($c['method']) === 'setwebhook' && str_contains((string) ($c['params']['url'] ?? ''), "/vpnbot/$to$botUser/index.php"));
    mb_check("$what points the reseller bot's webhook at the folder", $hooked !== []);
};

// The admin API.
$invoice = $prepare(9301, 9302, 'api_moved_bot');
$ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . '/api/users.php');
curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Token: test-api-token'],
    CURLOPT_POSTFIELDS => json_encode(['actions' => 'transfer_account', 'chat_id' => '9301', 'new_userid' => '9302']),
]);
$answer = (string) curl_exec($ch);
mb_check('the API answers', str_contains($answer, 'Successful'), $answer);
$moved('the API', 9301, 9302, $invoice, 'api_moved_bot');

// The bot's admin menu.
$invoice = $prepare(9303, 9304, 'bot_moved_bot');
mb_cb(MB_ADMIN, 'transferaccount_9303');
mb_text(MB_ADMIN, '9304');
$moved('the bot', 9303, 9304, $invoice, 'bot_moved_bot');

mb_done();
