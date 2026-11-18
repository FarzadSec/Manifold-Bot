<?php
// Manifold Bot: unit tests for the Manifold integration that need no database, panel or
// Telegram. Run with: php tests/run.php

require_once __DIR__ . '/../manifold/src/Links.php';
require_once __DIR__ . '/../manifold/src/Profile.php';
require_once __DIR__ . '/../manifold/src/EmojiTheme.php';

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

// --- the DT Connect app: its sign-in link and download page ---------------------------------
// The app reads dtconnect://login?sub=…&user=… (its QR code, a tapped link, a pasted text).
check('app sign-in link', ManifoldLinks::appSignIn('https://sub.example.com:2096/sub/ab12cd', 'z7b21tfbhc'), 'dtconnect://login?sub=https%3A%2F%2Fsub.example.com%3A2096%2Fsub%2Fab12cd&user=z7b21tfbhc');
check('app sign-in link keeps + and spaces apart', ManifoldLinks::appSignIn('https://s.example.com/sub/x?n=a+b', 'کاربر 1'), 'dtconnect://login?sub=https%3A%2F%2Fs.example.com%2Fsub%2Fx%3Fn%3Da%2Bb&user=%DA%A9%D8%A7%D8%B1%D8%A8%D8%B1%201');
check('app is DT Connect', ManifoldProfile::DEFAULTS['app_name'], 'DT Connect');
check('app sign-in QR on by default', ManifoldProfile::DEFAULTS['deliver']['app_qr'], true);
check('app page must be a web link', ManifoldProfile::clean(['app_url' => 'javascript:alert(1)']), ['app_url' => '']);
check('app page kept', ManifoldProfile::clean(['app_url' => ' https://github.com/DataCraft/dt-connect/releases/latest ']), ['app_url' => 'https://github.com/DataCraft/dt-connect/releases/latest']);
check('merge drops unknown key', array_key_exists('unknown', $merged), false);

// --- emoji theme --------------------------------------------------------------------------
$map = ['🔐' => '111', '🛍' => '222'];
check('theme html', ManifoldEmojiTheme::themeHtml('<b>🔐 buy</b> <code>🔐</code> 🛍️', $map), '<b><tg-emoji emoji-id="111">🔐</tg-emoji> buy</b> <code>🔐</code> <tg-emoji emoji-id="222">🛍️</tg-emoji>');
check('theme keeps existing', ManifoldEmojiTheme::themeHtml('<tg-emoji emoji-id="5">🔐</tg-emoji>', $map), '<tg-emoji emoji-id="5">🔐</tg-emoji>');
check('key strips selector', ManifoldEmojiTheme::key("🛍\u{FE0F}"), '🛍');

echo $failures === 0 ? "ok: $count checks\n" : "$failures of $count checks failed\n";
exit($failures === 0 ? 0 : 1);
