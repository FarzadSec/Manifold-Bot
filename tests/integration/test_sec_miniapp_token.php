<?php
// P2-09: the Mini App's session token (api/verify.php) never expired and survived blocking the
// customer; Telegram's sign-in data was taken for a whole day after it was made.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
$customer = 9201;
mb_text($customer, '/start');

/** Telegram's Mini App sign-in data for $uid, signed with the bot's token, made at $when. */
$initData = function (int $uid, int $when): string {
    $fields = ['auth_date' => (string) $when, 'query_id' => 'AAH' . $uid, 'user' => json_encode(['id' => $uid, 'first_name' => 'T', 'username' => 'user' . $uid])];
    $check = $fields;
    ksort($check);
    $lines = [];
    foreach ($check as $k => $v) {
        $lines[] = "$k=$v";
    }
    $secret = hash_hmac('sha256', '123456:TEST-TOKEN', 'WebAppData', true);
    $fields['hash'] = hash_hmac('sha256', implode("\n", $lines), $secret);
    return http_build_query($fields);
};
$http = function (string $method, string $path, ?string $body = null, ?string $token = null): array {
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . $path);
    $headers = ['Content-Type: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 30]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $out = (string) curl_exec($ch);
    return [curl_getinfo($ch, CURLINFO_HTTP_CODE), json_decode($out, true)];
};
$signIn = fn(int $when) => $http('POST', '/api/verify.php', json_encode(['initData' => $initData($customer, $when)]));
$use = fn(string $token) => $http('GET', '/api/miniapp.php?actions=invoices', null, $token)[0];

[$code, $body] = $signIn(time());
$token = (string) ($body['token'] ?? '');
mb_check('fresh sign-in data gives a session', $code === 200 && $token !== '', "HTTP $code");
mb_check('which works', $use($token) !== 403);

[$code] = $signIn(time() - 2 * 3600);
mb_check('sign-in data two hours old is refused', $code === 403, "HTTP $code");

mb_q('UPDATE user SET token_expire = ? WHERE id = ?', [time() - 1, $customer]);
mb_check('an expired session is refused', $use($token) === 403);

[, $body] = $signIn(time());
$token = (string) ($body['token'] ?? '');
mb_cb(MB_ADMIN, 'acceptblock_' . $customer);
mb_text(MB_ADMIN, 'fake receipt');
mb_check("blocking a customer ends their session", mb_one('SELECT token FROM user WHERE id = ?', [$customer]) === null, (string) mb_one('SELECT token FROM user WHERE id = ?', [$customer]));
mb_q("UPDATE user SET User_Status = 'Active' WHERE id = ?", [$customer]);
mb_check('even after they are unblocked', $use($token) === 403);

mb_done();
