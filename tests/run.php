<?php
// Manifold Bot: unit tests for the Manifold integration that need no database, panel or
// Telegram. Run with: php tests/run.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../manifold/src/Links.php';
require_once __DIR__ . '/../manifold/src/Profile.php';
require_once __DIR__ . '/../manifold/src/EmojiTheme.php';
require_once __DIR__ . '/../manifold/src/Templates.php';
require_once __DIR__ . '/../manifold/src/Delivery.php';
require_once __DIR__ . '/../manifold/src/MiniApp.php';
require_once __DIR__ . '/../manifold/src/WebhookGuard.php';
require_once __DIR__ . '/../manifold/src/Iranpay1.php';
require_once __DIR__ . '/../manifold/src/SubAddress.php';
require_once __DIR__ . '/../manifold/src/Tls.php';
// The Happ button needs the growth centre's settings; it has no say in these checks.
if (!class_exists('ManifoldSales')) {
    final class ManifoldSales
    {
        public static function appKeyboard(string $subUrl): ?string
        {
            return null;
        }
    }
}
$textbotlang = require __DIR__ . '/../manifold/lang/fa.php';

$failures = 0;
$count = 0;
function check(string $name, $actual, $expected): void
{
    global $failures, $count;
    $count++;
    if ($actual !== $expected) {
        $failures++;
        echo "FAIL $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    }
}

// --- links: the same files the panel's own config pack holds ---------------------------
$wg = 'wireguard://ULaQxD24QGq6XBdI9Y4owI9UR9RloDIioN0KJlE3PXE%3D@vpn.example.com:51820?address=10.0.0.2%2F32&mtu=1420&publickey=LLwo23Tdppkf6qAY9oxUfxlvrDyyfu%2FasBIvbgEDNE8%3D&presharedkey=abc%2Bdef%3D&keepalive=25#DE-WG-alice';
$conf = ManifoldLinks::wireguardConf($wg);
check('wg remark', $conf['remark'], 'DE-WG-alice');
check('wg conf', $conf['conf'], "[Interface]\nPrivateKey = ULaQxD24QGq6XBdI9Y4owI9UR9RloDIioN0KJlE3PXE=\nAddress = 10.0.0.2/32\nDNS = 1.1.1.1, 1.0.0.1\nMTU = 1420\n\n[Peer]\nPublicKey = LLwo23Tdppkf6qAY9oxUfxlvrDyyfu/asBIvbgEDNE8=\nPresharedKey = abc+def=\nEndpoint = vpn.example.com:51820\nAllowedIPs = 0.0.0.0/0, ::/0\nPersistentKeepalive = 25\n");
check('wg dns kept', strpos(ManifoldLinks::wireguardConf('wireguard://k@h:1?dns=9.9.9.9&publickey=p')['conf'], 'DNS = 9.9.9.9') !== false, true);
check('wg bad', ManifoldLinks::wireguardConf('wireguard://nohost'), null);

$profile = "# DE-OVPN-alice\nclient\ndev tun\nremote vpn.example.com 1194\n";
$ovpnLink = 'openvpn://' . rtrim(strtr(base64_encode($profile), '+/', '-_'), '=');
$ovpn = ManifoldLinks::openvpnProfile($ovpnLink);
check('ovpn text', $ovpn['profile'], $profile);
check('ovpn remark', $ovpn['remark'], 'DE-OVPN-alice');
check('ovpn without inline login', [$ovpn['username'], $ovpn['password']], ['', '']);
$withLogin = "# DE-OVPN-bob\nclient\n<auth-user-pass>\nbob_1\nS3cr:et pw\n</auth-user-pass>\n";
$o = ManifoldLinks::openvpnProfile('openvpn://' . rtrim(strtr(base64_encode($withLogin), '+/', '-_'), '='));
check('ovpn inline login', [$o['username'], $o['password']], ['bob_1', 'S3cr:et pw']);

$l2tp = ManifoldLinks::l2tp('l2tp://alice:p%40ss@vpn.example.com?ipsec=1&psk=Sh%2Bared#DE-L2TP-alice');
check('l2tp', $l2tp, ['server' => 'vpn.example.com', 'username' => 'alice', 'password' => 'p@ss', 'psk' => 'Sh+ared', 'ipsec' => true, 'remark' => 'DE-L2TP-alice']);
check('l2tp no ipsec', ManifoldLinks::l2tp('l2tp://a:b@h?ipsec=0')['ipsec'], false);

$grouped = ManifoldLinks::group(['vless://x@h:1#a', $wg, $ovpnLink, 'l2tp://a:b@h', 'trojan://y@h:2#b', '']);
check('group xray', count($grouped['xray']), 2);
check('group wireguard', count($grouped['wireguard']), 1);
check('group openvpn', count($grouped['openvpn']), 1);
check('group l2tp', count($grouped['l2tp']), 1);
check('remark vless', ManifoldLinks::remark('vless://x@h:1?a=b#DE%20one'), 'DE one');
check('remark vmess', ManifoldLinks::remark('vmess://' . base64_encode('{"ps":"NL-vmess"}')), 'NL-vmess');
check('file name', ManifoldLinks::fileName('DE WG/alice'), 'DE_WG_alice');
check('file name empty', ManifoldLinks::fileName('///', 'wireguard'), 'wireguard');

// --- profiles: which inbounds a purchase uses ------------------------------------------------
$inbounds = [
    ['id' => 1, 'protocol' => 'vless', 'enable' => true],
    ['id' => 2, 'protocol' => 'wireguard', 'enable' => true],
    ['id' => 3, 'protocol' => 'openvpn', 'enable' => true],
    ['id' => 4, 'protocol' => 'l2tp', 'enable' => false],
    ['id' => 5, 'protocol' => 'vless', 'enable' => true],
    ['id' => 6, 'protocol' => 'tunnel', 'enable' => true],
];
$locations = [['id' => 1, 'name' => 'DE', 'inboundIds' => [1, 2, 3, 4]], ['id' => 2, 'name' => 'NL', 'inboundIds' => [5]]];
$p = ManifoldProfile::DEFAULTS;
check('all inbounds', ManifoldProfile::resolveInbounds($p, $inbounds, $locations), [1, 2, 3, 5]);
check('one location', ManifoldProfile::resolveInbounds(array_merge($p, ['locations' => [1]]), $inbounds, $locations), [1, 2, 3]);
check('location + protocol', ManifoldProfile::resolveInbounds(array_merge($p, ['locations' => [1, 2], 'protocols' => ['vless']]), $inbounds, $locations), [1, 5]);
check('fixed inbounds', ManifoldProfile::resolveInbounds(array_merge($p, ['inbounds' => [3, 6, 9], 'protocols' => ['vless']]), $inbounds, $locations), [3]);
check('each volume', ManifoldProfile::volumePerAccount(['accounts' => 2, 'volume_mode' => 'each'], 100), 100);
check('split volume', ManifoldProfile::volumePerAccount(['accounts' => 3, 'volume_mode' => 'split'], 100), 33);
check('unlimited volume', ManifoldProfile::volumePerAccount(['accounts' => 3, 'volume_mode' => 'split'], 0), 0);
$merged = ManifoldProfile::merge(ManifoldProfile::DEFAULTS, ['accounts' => '99', 'protocols' => ['wireguard', 'bogus'], 'deliver' => ['wg_qr' => 1], 'unknown' => 1]);
check('merge clamps accounts', $merged['accounts'], 20);
check('merge drops unknown protocol', $merged['protocols'], ['wireguard']);
check('merge keeps other deliverables', $merged['deliver']['sub'], true);
check('merge sets one deliverable', $merged['deliver']['wg_qr'], true);

// --- plan content: the protocol families -----------------------------------------------------
$all = ManifoldProfile::DEFAULTS;
check('all families by default', [ManifoldProfile::hasKind($all, 'xray'), ManifoldProfile::hasKind($all, 'openvpn')], [true, true]);
// From "all", tapping one protocol takes it out (it used to leave only that one).
$noVless = ManifoldProfile::toggleProtocol($all, 'vless');
check('tap from all removes', in_array('vless', $noVless, true) || $noVless === [], false);
check('tap from all keeps the rest', count($noVless), count(ManifoldProfile::PROTOCOLS) - 1);
check('last protocol of a family the panel has turns the family off', ManifoldProfile::hasKind(['protocols' => ManifoldProfile::toggleProtocol($all, 'vless', ['vless', 'wireguard', 'openvpn', 'l2tp'])], 'xray'), false);
check('tap back is all again', ManifoldProfile::toggleProtocol(['protocols' => $noVless], 'vless'), []);
$vpn = ManifoldProfile::toggleKind($all, 'xray');
check('V2Ray off leaves the VPN families', $vpn, ['wireguard', 'openvpn', 'l2tp', 'amneziawg']);
check('V2Ray off', ManifoldProfile::hasKind(['protocols' => $vpn], 'xray'), false);
check('only VPN preset', ManifoldProfile::onlyKinds(['wireguard', 'openvpn', 'l2tp']), $vpn);
check('V2Ray back on is all', ManifoldProfile::toggleKind(['protocols' => $vpn], 'xray'), []);
check('cannot remove the last', ManifoldProfile::toggleKind(['protocols' => ['l2tp']], 'l2tp'), null);
check('VPN plan inbounds', ManifoldProfile::resolveInbounds(array_merge($p, ['protocols' => $vpn]), $inbounds, $locations), [2, 3]);
check('count by family', ManifoldProfile::countByKind([1, 2, 3, 5], $inbounds), ['xray' => 2, 'wireguard' => 1, 'openvpn' => 1, 'l2tp' => 0]);

// --- delivery: files, then one short message ----------------------------------------------
$ovpnLogin = 'openvpn://' . rtrim(strtr(base64_encode("# DE-OVPN-u1\nclient\n<auth-user-pass>\nu1\npw1\n</auth-user-pass>\n"), '+/', '-_'), '=');
$vpnAccount = ['email' => 'u1', 'sub_url' => 'https://sub.example.com/sub/s1', 'links' => [$wg, $ovpnLogin, 'l2tp://u1:pw1@vpn.example.com?ipsec=1&psk=K1#DE-L2TP-u1']];
$meta = ['title' => '✅ <b>ready</b>', 'product' => 'Plan', 'location' => 'DE', 'volume' => '50 گیگ', 'days' => '30 روز', 'domain' => 'bot.example.com', 'reply_markup' => null];
$steps = ManifoldDelivery::compose([$vpnAccount], ManifoldProfile::DEFAULTS, $meta);
check('vpn plan: steps', array_map(fn($s) => $s['type'] . ($s['name'] ?? ''), $steps), ['documentDE-OVPN-u1.ovpn', 'documentDE-WG-alice.conf', 'text']);
check('openvpn caption has its login', $steps[0]['caption'], "🔒 <b>OpenVPN</b>\nusername: <code>u1</code>\npassword: <code>pw1</code>");
$text = $steps[2]['text'];
check('l2tp values mono', strpos($text, "server: <code>vpn.example.com</code>\nusername: <code>u1</code>\npassword: <code>pw1</code>\npsk: <code>K1</code>") !== false, true);
check('subscription link for the app', strpos($text, '<code>https://sub.example.com/sub/s1</code>') !== false, true);
check('username', strpos($text, '<code>u1</code>') !== false, true);
$button = json_decode((string) $steps[2]['reply_markup'], true)['inline_keyboard'][0][0] ?? [];
check('one-tap app button, green', [str_starts_with((string) ($button['url'] ?? ''), 'https://bot.example.com/manifold/open.php?app=dtconnect&u='), $button['style'] ?? null], [true, 'success']);
check('order: header, l2tp, sub, username', (function ($t) {
    $at = fn($n) => strpos($t, $n);
    return $at('ready') < $at('L2TP') && $at('L2TP') < $at('sub.example.com') && $at('sub.example.com') < $at('نام کاربری');
})($text), true);
check('no app text link by default', strpos($text, 'open.php'), false);
check('no V2Ray in a vpn plan', strpos($text, 'vless://'), false);
$noApp = ManifoldProfile::DEFAULTS;
$noApp['deliver']['app'] = false;
$steps = ManifoldDelivery::compose([$vpnAccount], $noApp, $meta);
check('vpn plan without app: no subscription link', strpos(end($steps)['text'], 'sub.example.com'), false);
$two = ManifoldDelivery::compose([$vpnAccount, array_merge($vpnAccount, ['email' => 'u1_2'])], ManifoldProfile::DEFAULTS, $meta);
$texts = array_values(array_map(fn($s) => $s['text'], array_filter($two, fn($s) => $s['type'] === 'text')));
check('two accounts: header once', [strpos($texts[0], 'ready') !== false, strpos($texts[1], 'ready')], [true, false]);
check('two accounts: numbered', strpos($texts[1], 'کاربر 2 از 2') !== false, true);
$xray = ['email' => 'u2', 'sub_url' => 'https://sub.example.com/sub/s2', 'links' => ['vless://x@h:1#DE-VLESS-u2']];
$qr = ManifoldProfile::DEFAULTS;
$qr['deliver']['qr'] = true;
$steps = ManifoldDelivery::compose([$xray], $qr, $meta);
check('subscription QR carries the message', [$steps[0]['type'], $steps[0]['content'], !empty($steps[0]['carries_text'])], ['qr', 'https://sub.example.com/sub/s2', true]);
check('open link decodes', (function () {
    $u = ManifoldDelivery::appOpenUrl('https://s.example.com/sub/a+b', 'u_1', 'bot.example.com');
    parse_str((string) parse_url($u, PHP_URL_QUERY), $q);
    $d = fn($v) => base64_decode(strtr($v, '-_', '+/'));
    return [$q['app'], $d($q['u']), $d($q['n'])];
})(), ['dtconnect', 'https://s.example.com/sub/a+b', 'u_1']);
check('no open link without the bot address', ManifoldDelivery::appOpenUrl('https://s/x', 'u', ''), '');
check('template placeholders', ManifoldTemplates::unknownPlaceholders('username', '{username} {usrname}'), ['{usrname}']);
check('templates have defaults', array_values(array_filter(array_keys(ManifoldTemplates::BLOCKS), fn($b) => ManifoldTemplates::defaultText($b) === '')), ['app']);

// --- a multi-location plan: one file per protocol, a button to the panel's page of the rest
$ovpnAt = fn(string $cc, string $host) => 'openvpn://' . rtrim(strtr(base64_encode("# {$cc}-OVPN-u3\nclient\nremote {$host} 1194\n<auth-user-pass>\nu3\npw3\n</auth-user-pass>\n"), '+/', '-_'), '=');
$wgAt = fn(string $cc, string $host) => "wireguard://k@{$host}:51820?publickey=p#{$cc}-WG-u3";
$l2tpAt = fn(string $cc, string $host) => "l2tp://u3:pw3@{$host}?ipsec=1&psk=K3#{$cc}-L2TP-u3";
$entries = [];
foreach ([['NL', 'Netherlands', 'nl.example.com', 7, 2], ['DE', 'Germany', 'de.example.com', 5, 1], ['FI', 'Finland', 'fi.example.com', 9, 3]] as [$cc, $name, $host, $id, $order]) {
    foreach ([$ovpnAt($cc, $host), $wgAt($cc, $host), $l2tpAt($cc, $host)] as $link) {
        $entries[] = ['link' => $link, 'location' => $name, 'countryCode' => $cc, 'locationId' => $id, 'sortOrder' => $order];
    }
}
$multi = ['email' => 'u3', 'sub_url' => 'https://bot.example.com/sub/inv1', 'panel_sub_url' => 'https://s.example.com:2096/user/abc', 'links' => array_column($entries, 'link'), 'entries' => $entries, 'pages' => true];
$steps = ManifoldDelivery::compose([$multi], ManifoldProfile::DEFAULTS, $meta);
check('multi-location: one file per protocol, first location', array_map(fn($s) => $s['type'] . ($s['name'] ?? ''), $steps), ['documentGermany.ovpn', 'documentGermany-WG.conf', 'text']);
check('file names its location', strpos($steps[0]['caption'], '🇩🇪 Germany') !== false, true);
$more = json_decode((string) $steps[0]['reply_markup'], true)['inline_keyboard'][0][0];
check('button to the panel page of the rest', [$more['url'], $more['text']], ['https://s.example.com:2096/user/abc/openvpn', '📥 فایل OpenVPN بقیه‌ی لوکیشن‌ها (2)']);
check('wireguard page', json_decode((string) $steps[1]['reply_markup'], true)['inline_keyboard'][0][0]['url'], 'https://s.example.com:2096/user/abc/wireguard');
check('L2TP: every server once, one login', [substr_count($steps[2]['text'], 'username: <code>u3</code>'), strpos($steps[2]['text'], "🇩🇪 Germany <code>de.example.com</code>\n🇳🇱 Netherlands <code>nl.example.com</code>\n🇫🇮 Finland <code>fi.example.com</code>") !== false, substr_count($steps[2]['text'], 'psk: <code>K3</code>')], [1, true, 1]);
$chosen = ManifoldProfile::DEFAULTS;
$chosen['primary_location'] = 9;
check('main file location chosen', ManifoldDelivery::compose([$multi], $chosen, $meta)[0]['name'], 'Finland.ovpn');
$old = $multi;
$old['pages'] = false;
check('older panel without pages: every file', count(array_filter(ManifoldDelivery::compose([$old], ManifoldProfile::DEFAULTS, $meta), fn($s) => $s['type'] === 'document')), 6);
check('files page keeps the subscription path', ManifoldDelivery::filesPage('https://h.example.com/subs/x?y=1', 'wireguard'), 'https://h.example.com/subs/x/wireguard');

// --- button colours
check('pay is green', ManifoldEmojiTheme::styleFor(['text' => 'x', 'callback_data' => 'confirmandgetservice']), 'success');
check('delete is red', ManifoldEmojiTheme::styleFor(['text' => '🗑 حذف']), 'danger');
check('buy is green', ManifoldEmojiTheme::styleFor(['text' => '<tg-emoji emoji-id="1">🛒</tg-emoji> خرید سرویس']), 'success');
check('the rest are blue', ManifoldEmojiTheme::styleFor(['text' => '📦 سرویس‌های من']), 'primary');

// --- the DT Connect app: its sign-in link and download page ---------------------------------
// The app reads dtconnect://login?sub=…&user=… (its QR code, a tapped link, a pasted text).
check('app sign-in link', ManifoldLinks::appSignIn('https://sub.example.com:2096/sub/ab12cd', 'z7b21tfbhc'), 'dtconnect://login?sub=https%3A%2F%2Fsub.example.com%3A2096%2Fsub%2Fab12cd&user=z7b21tfbhc');
check('app sign-in link keeps + and spaces apart', ManifoldLinks::appSignIn('https://s.example.com/sub/x?n=a+b', 'کاربر 1'), 'dtconnect://login?sub=https%3A%2F%2Fs.example.com%2Fsub%2Fx%3Fn%3Da%2Bb&user=%DA%A9%D8%A7%D8%B1%D8%A8%D8%B1%201');
check('app is DT Connect', ManifoldProfile::DEFAULTS['app_name'], 'DT Connect');
check('app sign-in QR off by default', ManifoldProfile::DEFAULTS['deliver']['app_qr'], false);
check('subscription QR off by default', ManifoldProfile::DEFAULTS['deliver']['qr'], false);
check('app page must be a web link', ManifoldProfile::clean(['app_url' => 'javascript:alert(1)']), ['app_url' => '']);
check('app page kept', ManifoldProfile::clean(['app_url' => ' https://github.com/DataCraft/dt-connect/releases/latest ']), ['app_url' => 'https://github.com/DataCraft/dt-connect/releases/latest']);
check('merge drops unknown key', array_key_exists('unknown', $merged), false);

// --- emoji theme --------------------------------------------------------------------------
$map = ['🔐' => '111', '🛍' => '222'];
check('theme html', ManifoldEmojiTheme::themeHtml('<b>🔐 buy</b> <code>🔐</code> 🛍️', $map), '<b><tg-emoji emoji-id="111">🔐</tg-emoji> buy</b> <code>🔐</code> <tg-emoji emoji-id="222">🛍️</tg-emoji>');
check('theme keeps existing', ManifoldEmojiTheme::themeHtml('<tg-emoji emoji-id="5">🔐</tg-emoji>', $map), '<tg-emoji emoji-id="5">🔐</tg-emoji>');
check('key strips selector', ManifoldEmojiTheme::key("🛍\u{FE0F}"), '🛍');

// --- webhook refusals say why ---------------------------------------------------------------
check('refused: cloudflare', strpos(ManifoldWebhookGuard::explain('ip', ['REMOTE_ADDR' => '172.70.1.2', 'HTTP_CF_CONNECTING_IP' => '149.154.167.1']), 'Cloudflare (172.70.1.2)') !== false, true);
check('refused: other address', ManifoldWebhookGuard::explain('ip', ['REMOTE_ADDR' => '203.0.113.9']), 'the request came from 203.0.113.9, which is not a Telegram address');
check('refused: secret', strpos(ManifoldWebhookGuard::explain('secret', []), 'Update') !== false, true);

// --- iranpay1: an authority counts for its own order ----------------------------------------
$free = fn() => false;
$taken = fn() => true;
$order = ['id_order' => 'ab12', 'dec_not_confirmed' => 'A1'];
check('authority of the order', ManifoldIranpay1::authority($order, 'A1', $taken), 'A1');
check('authority of another order', ManifoldIranpay1::authority($order, 'A2', $free), null);
check('no authority', [ManifoldIranpay1::authority($order, '', $free), ManifoldIranpay1::authority($order, ['A1'], $free)], [null, null]);
check('none stored: a free one', ManifoldIranpay1::authority(['id_order' => 'ab12', 'dec_not_confirmed' => null], 'A9', $free), 'A9');
check('none stored: another order has it', ManifoldIranpay1::authority(['id_order' => 'ab12', 'dec_not_confirmed' => ''], 'A9', $taken), null);
check('answer without details fits', ManifoldIranpay1::mismatch(['status' => 100], 'ab12', '5000'), '');
check('answer in rials or tomans fits', [ManifoldIranpay1::mismatch(['hash_id' => 'ab12', 'amount' => '50,000'], 'ab12', '5000'), ManifoldIranpay1::mismatch(['data' => ['Amount' => 5000]], 'ab12', '5000')], ['', '']);
check('answer for another order or amount', [ManifoldIranpay1::mismatch(['Hash_id' => 'cd34'], 'ab12', '5000') !== '', ManifoldIranpay1::mismatch(['amount' => 40000], 'ab12', '5000') !== ''], [true, true]);

// --- subscription addresses: what counts as one address -------------------------------------
check('address: IPv4', ManifoldSubAddress::network('203.0.113.9'), '203.0.113.9');
check('address: IPv4 in IPv6', ManifoldSubAddress::network('::ffff:203.0.113.9'), '203.0.113.9');
check('address: IPv6 by its /64', ManifoldSubAddress::network('2001:db8:1:2:aaaa::1'), '2001:db8:1:2::/64');

// --- certificates of panel connections --------------------------------------------------------
check('tls key', [ManifoldTls::key('https://Panel.example.com/x'), ManifoldTls::key('https://10.0.0.1:2053/mp'), ManifoldTls::key('http://a.example.com')], ['panel.example.com:443', '10.0.0.1:2053', null]);
check('tls: checked by default', ManifoldTls::options('https://a.example.com/x', []), [CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
check('tls: a kept key', ManifoldTls::options('https://a.example.com/x', ['pin' => 'sha256//k']), [CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_PINNEDPUBLICKEY => 'sha256//k']);
$byName = ManifoldTls::options('https://10.0.0.1:2053/mp/panel?x=1', ['name' => 'p.example.com'], ['Accept: a']);
check('tls: by the certificate\'s name', [$byName[CURLOPT_URL], $byName[CURLOPT_CONNECT_TO], $byName[CURLOPT_HTTPHEADER], $byName[CURLOPT_SSL_VERIFYPEER], $byName[CURLOPT_SSL_VERIFYHOST]], ['https://p.example.com:2053/mp/panel?x=1', ['p.example.com:2053:10.0.0.1:2053'], ['Accept: a', 'Host: 10.0.0.1:2053'], true, 2]);
check('tls: name of a certificate', [ManifoldTls::pickName(['10.0.0.1', '*.example.com', 'p.example.com']), ManifoldTls::pickName(['*.example.com']), ManifoldTls::pickName(['10.0.0.1'])], ['p.example.com', 'panel.example.com', null]);
foreach (['fa', 'en'] as $l) {
    $texts = (require __DIR__ . "/../manifold/lang/$l.php")['manifold']['tls'];
    check("tls texts $l", array_diff(['ask', 'btnTrust', 'trusted', 'stale', 'pinnedFirst', 'keptName', 'refusedNew', 'refusedChanged', 'refusedShort'], array_keys($texts)), []);
}

// --- reseller bots: an update copies vpnbot/update over every reseller bot ---------------------
// so each Manifold Bot hook of the template new bots are made from must be in the update too.
$hooks = function (string $file): array {
    preg_match_all('~// Manifold Bot:.*\n\s*(.+)~', (string) file_get_contents($file), $m);
    return array_count_values(array_map('trim', $m[1]));
};
$updated = $hooks(__DIR__ . '/../vpnbot/update/index.php');
$missing = array_filter($hooks(__DIR__ . '/../vpnbot/Default/index.php'), fn($n, $line) => ($updated[$line] ?? 0) < $n, ARRAY_FILTER_USE_BOTH);
check('reseller bots keep their Manifold hooks after an update', array_keys($missing), []);

echo $failures === 0 ? "ok: $count checks\n" : "$failures of $count checks failed\n";
exit($failures === 0 ? 0 : 1);
