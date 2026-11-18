<?php
// Telegram Business auto-reply, the panel proxy setting and the nightly summary text.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
$panel = mb_add_manifold_panel();
mb_setting('biz_on', '1', 'growth');

mb_post_update(['business_connection' => ['id' => 'BC1', 'user' => ['id' => 9000, 'is_bot' => false, 'first_name' => 'Owner'], 'user_chat_id' => 9000, 'date' => time(), 'is_enabled' => true]]);
$msg = fn(int $from, string $t) => mb_post_update(['business_message' => [
    'message_id' => random_int(1, 99999), 'business_connection_id' => 'BC1',
    'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'x'], 'chat' => ['id' => $from === 9000 ? 9100 : $from, 'type' => 'private'],
    'date' => time(), 'text' => $t,
]]);
$c = $msg(9100, 'hi, do you sell vpn?');
$sent = array_values(array_filter($c, fn($x) => strtolower($x['method']) === 'sendmessage'));
mb_check('customer answered through the business connection', count($sent) === 1 && ($sent[0]['params']['business_connection_id'] ?? '') === 'BC1' && (string) $sent[0]['params']['chat_id'] === '9100', json_encode($c, JSON_UNESCAPED_UNICODE));
mb_check('reply has the bot button', str_contains((string) ($sent[0]['params']['reply_markup'] ?? ''), 't.me/manifold_test_bot'));
$c = $msg(9100, 'hello?');
mb_check('once per 12 hours', count(array_filter($c, fn($x) => strtolower($x['method']) === 'sendmessage')) === 0);
$c = $msg(9000, 'the owner writes');
mb_check('owner not answered', count(array_filter($c, fn($x) => strtolower($x['method']) === 'sendmessage')) === 0);
mb_setting('biz_on', '0', 'growth');
$c = $msg(9200, 'hi');
mb_check('off: silent', count(array_filter($c, fn($x) => strtolower($x['method']) === 'sendmessage')) === 0);

// Proxy: a dead proxy makes the panel unreachable, removing it brings it back.
require_once mb_run() . '/config.php';
require_once mb_run() . '/function.php';
require_once mb_run() . '/botapi.php';
require_once mb_run() . '/panels.php';
$textbotlang = languagechange();
$row = select('marzban_panel', '*', 'code_panel', $panel, 'select');
mb_check('direct works', (new ManifoldApi($row))->status()['ok']);
$a = MB_ADMIN;
mb_text($a, '/start');
mb_text($a, '👨‍💼 پنل مدیریت');
$c = mb_cb($a, 'mg:x:proxy');
mb_check('proxy page lists the panel', mb_has_button($c, 'mg:x:proxy:p:' . $panel, $a));
mb_cb($a, 'mg:x:proxy:p:' . $panel);
mb_text($a, 'socks5://127.0.0.1:1');
config_all('growth', true);
mb_check('proxy saved', str_contains((string) mb_one("SELECT value FROM config WHERE scope = 'growth' AND name = 'panel_proxy'"), 'socks5://127.0.0.1:1'));
mb_check('proxy applied', !(new ManifoldApi($row))->status()['ok']);
mb_cb($a, 'mg:x:proxy:p:' . $panel);
mb_text($a, '-');
config_all('growth', true);
mb_check('proxy removed', (new ManifoldApi($row))->status()['ok']);

// Nightly summary text.
ManifoldGrowth::reset();
$s = ManifoldStats::summary(strtotime('yesterday'));
$t = ManifoldGrowth::t('nightly', ['{users}' => $s['users'], '{sales}' => $s['sales'], '{revenue}' => ManifoldGrowth::money($s['revenue']), '{renewals}' => $s['renewals'], '{tests}' => $s['tests'], '{conv}' => 0]);
mb_check('nightly text', str_contains($t, 'خلاصه‌ی فروش دیروز') && !str_contains($t, '{'));

mb_done();
