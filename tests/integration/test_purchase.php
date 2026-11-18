<?php
// Baseline: a customer starts the bot, buys a Manifold plan from the wallet and gets it.
require __DIR__ . '/harness.php';

mb_setup();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE');
mb_setting('roll_Status', 'rolleoff');

$u = 2001;
$c = mb_text($u, '/start');
mb_check('start answers', count(mb_texts($c, $u)) > 0);
mb_q('UPDATE user SET Balance = 500000 WHERE id = ?', [$u]);

$c = mb_cb($u, 'buy');
mb_check('product list', mb_has_button($c, 'prodcutservice_' . $product, $u));
$c = mb_cb($u, 'prodcutservice_' . $product);
mb_check('pre-invoice', mb_has_button($c, 'confirmandgetservice', $u));
$c = mb_cb($u, 'confirmandgetservice');
$inv = mb_q('SELECT * FROM invoice WHERE id_user = ?', [$u]);
mb_check('invoice active', count($inv) === 1 && $inv[0]['Status'] === 'active', json_encode($inv));
mb_check('wallet charged', (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$u]) === 400000);
mb_check('subscription link sent', mb_contains(mb_texts($c, $u), 'sub.example.com/sub/'));
// Files first (OpenVPN with its login under it, then WireGuard), then one short message.
$sent = array_values(array_filter($c, fn($call) => in_array(strtolower($call['method']), ['senddocument', 'sendmessage', 'sendphoto'], true) && (string) ($call['params']['chat_id'] ?? '') === (string) $u));
$docs = array_values(array_filter($sent, fn($call) => strtolower($call['method']) === 'senddocument'));
mb_check('OpenVPN file with its login', count($docs) === 2 && str_contains((string) $docs[0]['params']['caption'], 'OpenVPN') && str_contains((string) $docs[0]['params']['caption'], 'password: <code>'), json_encode($docs, JSON_UNESCAPED_UNICODE));
mb_check('then the WireGuard file', isset($docs[1]) && str_contains((string) $docs[1]['params']['caption'], 'WireGuard'));
$after = null;
foreach ($sent as $i => $call) {
    if (strtolower($call['method']) === 'senddocument') {
        $after = $sent[$i + 1] ?? null;
    }
}
$text = (string) ($after['params']['text'] ?? '');
mb_check('details right after the files', strtolower((string) ($after['method'] ?? '')) === 'sendmessage' && str_contains($text, 'psk: <code>SharedKey123</code>'), $text);
mb_check('L2TP server to copy', str_contains($text, 'server: <code>de.example.com</code>'));
// The DT Connect app signs in from one tap: an https link that hands dtconnect://login to the app.
mb_check('app sign-in link', str_contains($text, '/manifold/open.php?app=dtconnect&amp;u='), $text);
mb_check('no QR codes by default', !array_filter($sent, fn($call) => strtolower($call['method']) === 'sendphoto'));
$state = json_decode(file_get_contents(mb_mf_state()), true);
mb_check('account on panel', isset($state['clients'][$inv[0]['username'] ?? '']));

mb_done();
