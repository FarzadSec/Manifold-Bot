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
// The DT Connect app signs in from one link: in the text to copy, and as a QR code to scan.
mb_check('app sign-in link sent', mb_contains(mb_texts($c, $u), 'dtconnect://login?sub=https%3A%2F%2Fsub.example.com'));
$appQr = array_filter($c, fn($call) => strtolower($call['method']) === 'sendphoto' && str_contains((string) ($call['params']['caption'] ?? ''), 'DT Connect'));
mb_check('app sign-in QR code sent', count($appQr) === 1, json_encode(array_column($c, 'method')));
$state = json_decode(file_get_contents(mb_mf_state()), true);
mb_check('account on panel', isset($state['clients'][$inv[0]['username'] ?? '']));

mb_done();
