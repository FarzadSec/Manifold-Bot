<?php
// The delivery and its settings: a plan without V2Ray, the admin's own templates, and the
// limits asked while a product is made.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
$cp = mb_add_manifold_panel();
mb_setting('roll_Status', 'rolleoff');
mb_setting('statuscategorygenral', 'offcategorys');
$a = MB_ADMIN;
mb_text($a, '/start');
$fa = require __DIR__ . '/../../lang/fa.php';
$fa = array_replace_recursive($fa, require __DIR__ . '/../../manifold/lang/fa.php');

/** The delivery's message: the first text sent to $uid after its files. */
function delivery_text(array $calls, int $uid): string
{
    $sent = array_values(array_filter($calls, fn($c) => in_array(strtolower($c['method']), ['senddocument', 'sendmessage', 'sendphoto'], true) && (string) ($c['params']['chat_id'] ?? '') === (string) $uid));
    $after = null;
    foreach ($sent as $i => $c) {
        if (strtolower($c['method']) === 'senddocument') {
            $after = $sent[$i + 1] ?? null;
        }
    }
    return (string) ($after['params']['text'] ?? '');
}

function mb_buttons_raw(array $calls, int $chat): array
{
    $out = [];
    foreach ($calls as $c) {
        if ((string) ($c['params']['chat_id'] ?? '') !== (string) $chat) {
            continue;
        }
        $m = json_decode((string) ($c['params']['reply_markup'] ?? ''), true);
        foreach (['inline_keyboard', 'keyboard'] as $k) {
            foreach ((array) ($m[$k] ?? []) as $row) {
                foreach ((array) $row as $b) {
                    $out[] = $b;
                }
            }
        }
    }
    return $out;
}

function buy_calls(int $uid, string $code): array
{
    mb_text($uid, '/start');
    mb_q('UPDATE user SET Balance = 1000000 WHERE id = ?', [$uid]);
    mb_cb($uid, 'buy');
    mb_cb($uid, 'prodcutservice_' . $code);
    return mb_cb($uid, 'confirmandgetservice');
}

// 1. A plan for OpenVPN, L2TP and WireGuard only: V2Ray switched off on the product's page.
$code = mb_add_product('Manifold DE', 'VPN only');
$pid = mb_one('SELECT id FROM product WHERE code_product = ?', [$code]);
$c = mb_cb($a, "mf:p:pr:$pid.$cp");
mb_check('product page shows the families', mb_has_button($c, "mf:k:pr:$pid.$cp:xray", $a) && mb_contains(mb_texts($c, $a), 'OpenVPN 2'), implode("\n", mb_texts($c, $a)));
$c = mb_cb($a, "mf:k:pr:$pid.$cp:xray");
$own = json_decode((string) mb_one("SELECT settings FROM manifold_profile WHERE scope = 'product' AND ref = ?", [$code]), true);
mb_check('V2Ray left out of the plan', ($own['protocols'] ?? null) === ['wireguard', 'openvpn', 'l2tp', 'amneziawg'], json_encode($own));
mb_check('page says V2Ray is off', mb_contains(mb_texts($c, $a), '⬜️ V2Ray'));

$u = 3001;
$c = buy_calls($u, $code);
$inv = mb_q('SELECT * FROM invoice WHERE id_user = ?', [$u]);
$client = mb_mf_client((string) ($inv[0]['username'] ?? ''));
mb_check('account only on VPN inbounds', ($client['inboundIds'] ?? null) === [2, 4, 5, 6, 7], json_encode($client));
$text = delivery_text($c, $u);
mb_check('no V2Ray delivered', $text !== '' && !str_contains($text, 'vless://'), $text);
mb_check('L2TP, subscription for the app, username', str_contains($text, 'psk: <code>') && str_contains($text, 'sub.example.com/sub/') && str_contains($text, '<code>' . $inv[0]['username'] . '</code>'), $text);
mb_check('app sign-in button', mb_has_button($c, 'https://127.0.0.1', $u) && in_array('📲 ورود خودکار به DT Connect', array_column(mb_buttons($c, $u), 'text'), true));
$docs = array_values(array_filter($c, fn($x) => strtolower($x['method']) === 'senddocument'));
mb_check('one file per protocol with two locations', count($docs) === 2, json_encode(array_column(array_column($docs, 'params'), 'caption'), JSON_UNESCAPED_UNICODE));

// The pre-invoice says what the plan gives.
mb_text(3009, '/start');
mb_q('UPDATE user SET Balance = 1000000 WHERE id = 3009');
mb_cb(3009, 'buy');
$c = mb_cb(3009, 'prodcutservice_' . $code);
mb_check('pre-invoice lists locations and protocols', mb_contains(mb_texts($c, 3009), '🇩🇪 Germany، 🇳🇱 Netherlands') && mb_contains(mb_texts($c, 3009), 'WireGuard · OpenVPN · L2TP') && !mb_contains(mb_texts($c, 3009), 'V2Ray'), implode("\n", mb_texts($c, 3009)));
mb_check('no empty note line', !mb_contains(mb_texts($c, 3009), 'توضیحات'));

// An older panel without the per-location pages: every file is sent.
touch(mb_mf_state() . '.old');
$c = buy_calls(3010, $code);
mb_check('older panel: all files', count(array_filter($c, fn($x) => strtolower($x['method']) === 'senddocument')) === 4);
unlink(mb_mf_state() . '.old');

// 2. The admin rewrites one block and hides another.
$c = mb_cb($a, 'mft:home');
mb_check('templates list', mb_has_button($c, 'mft:b:username', $a) && mb_has_button($c, 'mft:s', $a));
$c = mb_cb($a, 'mft:e:username');
mb_check('asks for the text', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'mf_tpl_input');
$c = mb_text($a, 'USER: {username}', ['entities' => [['type' => 'bold', 'offset' => 0, 'length' => 5]]]);
mb_check('formatting kept as HTML', mb_one("SELECT value FROM config WHERE scope = 'mftpl' AND name = 'fa.username'") === '<b>USER:</b> {username}');
mb_check('step cleared', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'home');
mb_cb($a, 'mft:h:sub');
mb_check('block hidden', mb_one("SELECT value FROM config WHERE scope = 'mftpl' AND name = 'fa.sub'") === '');
$u = 3002;
$c = buy_calls($u, $code);
$text = delivery_text($c, $u);
mb_check('own template used', str_contains($text, '<b>USER:</b> <code>'), $text);
mb_check('hidden block left out', !str_contains($text, '🔗'), $text);
mb_cb($a, 'mft:d:sub');
mb_check('back to default', mb_one("SELECT value FROM config WHERE scope = 'mftpl' AND name = 'fa.sub'") === null);
$c = mb_cb($a, 'mft:s');
mb_check('sample delivery', count(array_filter($c, fn($x) => strtolower($x['method']) === 'senddocument')) === 2);
mb_check('buttons are coloured', !array_filter(mb_buttons_raw($c, $a), fn($b) => !isset($b['style'])), json_encode(mb_buttons_raw($c, $a), JSON_UNESCAPED_UNICODE));

// 3. A new product on Manifold: the limits are asked right after its volume and time.
mb_text($a, $fa['keyboard']['addProduct']);
mb_text($a, 'Two users');
mb_text($a, 'f');
mb_text($a, 'Manifold DE');
mb_text($a, '50');
$c = mb_text($a, '30');
mb_check('asks simultaneous users', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'mf_np' && in_array('⏩ بقیه مثل پنل', array_column(mb_buttons($c, $a), 'text'), true), implode("\n", mb_texts($c, $a)));
mb_text($a, '۲');
mb_text($a, '3');
mb_text($a, '♾ نامحدود');
$c = mb_text($a, '⏭ مثل تنظیمات پنل');
mb_check('then the price', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'gettimereset', implode("\n", mb_texts($c, $a)));
mb_text($a, '120000');
mb_text($a, 'note');
$newCode = (string) mb_one("SELECT code_product FROM product WHERE name_product = 'Two users'");
$limits = json_decode((string) mb_one("SELECT settings FROM manifold_profile WHERE scope = 'product' AND ref = ?", [$newCode]), true);
mb_check('limits saved with the product', $limits === ['user_limit' => 2, 'ip_limit' => 3, 'device_limit' => 0], json_encode($limits));
mb_check('product volume and time', mb_q('SELECT Volume_constraint, Service_time, price_product FROM product WHERE code_product = ?', [$newCode]) === [['Volume_constraint' => '50', 'Service_time' => '30', 'price_product' => '120000']]);
$u = 3003;
buy_calls($u, $newCode);
$inv = mb_q('SELECT * FROM invoice WHERE id_user = ?', [$u]);
$client = mb_mf_client((string) ($inv[0]['username'] ?? ''));
mb_check('limits reach the panel', [($client['client']['userLimit'] ?? null), ($client['client']['limitIp'] ?? null), ($client['client']['limitHwid'] ?? null)] === [2, 3, 0], json_encode($client));

// The back button leaves a Manifold step.
mb_cb($a, 'mft:e:header');
mb_text($a, $fa['Admin']['backAdminBtn']);
mb_check('back leaves the step', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'home');

mb_done();
