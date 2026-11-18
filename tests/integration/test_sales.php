<?php
// Renewal threshold, the Happ button, advertising links with their numbers, the
// statistics page and the one-time channel gift.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
mb_setting('roll_Status', 'rolleoff');

// Happ button under the account details, pointing at the bot's own open page.
$u = 7001;
mb_text($u, '/start');
mb_q('UPDATE user SET Balance = 500000 WHERE id = ?', [$u]);
mb_cb($u, 'buy');
mb_cb($u, 'prodcutservice_' . $product);
$c = mb_cb($u, 'confirmandgetservice');
$happ = null;
foreach (mb_buttons($c, $u) as $b) {
    if (str_contains((string) $b['data'], '/manifold/open.php?app=happ')) {
        $happ = $b['data'];
    }
}
mb_check('happ button', $happ !== null, json_encode(mb_buttons($c, $u), JSON_UNESCAPED_UNICODE));
if ($happ !== null) {
    $page = (string) @file_get_contents('http://127.0.0.1:' . MB_PORT_BOT . parse_url($happ, PHP_URL_PATH) . '?' . parse_url($happ, PHP_URL_QUERY));
    mb_check('open page hands over to happ', str_contains($page, 'happ://add/https://sub.example.com/sub/'));
}
$bad = @file_get_contents('http://127.0.0.1:' . MB_PORT_BOT . '/manifold/open.php?app=happ&u=' . rtrim(strtr(base64_encode('javascript:alert(1)'), '+/', '-_'), '='));
mb_check('open page refuses other links', $bad === false || !str_contains((string) $bad, 'javascript'));

// Renewal only when 5 days or 2 GB are left.
$inv = mb_q('SELECT * FROM invoice WHERE id_user = ?', [$u])[0];
mb_setting('renew_max_days', '5', 'growth');
mb_setting('renew_max_gb', '2', 'growth');
$c = mb_cb($u, 'extend_' . $inv['id_invoice']);
mb_check('renewal closed early', mb_contains(mb_texts($c, $u), 'هنوز وقت تمدید'), json_encode(mb_texts($c, $u), JSON_UNESCAPED_UNICODE));
mb_mf_set($inv['username'], ['expiryTime' => (time() + 4 * 86400) * 1000]);
$c = mb_cb($u, 'extend_' . $inv['id_invoice']);
mb_check('open with 4 days left', mb_has_button($c, 'serviceextendselect_', $u));
mb_mf_set($inv['username'], ['expiryTime' => (time() + 20 * 86400) * 1000], 29 * MB_GB);
$c = mb_cb($u, 'extend_' . $inv['id_invoice']);
mb_check('open with 1 GB left', mb_has_button($c, 'serviceextendselect_', $u));
mb_setting('renew_max_days', '0', 'growth');
mb_setting('renew_max_gb', '0', 'growth');

// Advertising links.
$a = MB_ADMIN;
mb_text($a, '/start');
mb_text($a, '👨‍💼 پنل مدیریت');
mb_text($a, '🚀 مرکز رشد فروش');
$c = mb_cb($a, 'mg:x:ads');
mb_check('ads page', mb_has_button($c, 'mg:x:ads:new', $a));
mb_cb($a, 'mg:x:ads:new');
$c = mb_text($a, 'Channel X');
$code = (string) mb_one("SELECT code FROM manifold_adlink WHERE title = 'Channel X'");
mb_check('link created', $code !== '' && mb_contains(mb_texts($c, $a), '?start=ad_' . $code));
mb_text(7101, '/start ad_' . $code);
mb_text(7102, '/start ad_' . $code);
mb_text($u, '/start ad_' . $code);
mb_buy(7101, $product);
mb_check('starts counted', (int) mb_one('SELECT starts FROM manifold_adlink WHERE code = ?', [$code]) === 3);
mb_check('only new users attributed', (int) mb_one('SELECT COUNT(*) FROM manifold_adlink_user WHERE code = ?', [$code]) === 2);
$c = mb_cb($a, 'mg:x:ads');
mb_check('ad numbers', mb_contains(mb_texts($c, $a), '2 کاربر جدید') && mb_contains(mb_texts($c, $a), '1 خریدار') && mb_contains(mb_texts($c, $a), '100,000'), json_encode(mb_texts($c, $a), JSON_UNESCAPED_UNICODE));
$c = mb_text(7103, '/start ad_nope');
mb_check('unknown ad code still starts', count(mb_texts($c, 7103)) > 0);

// Statistics.
$c = mb_cb($a, 'mg:x:stats');
mb_check('stats page', mb_contains(mb_texts($c, $a), 'امروز') && mb_contains(mb_texts($c, $a), 'فروش: 2'), json_encode(mb_texts($c, $a), JSON_UNESCAPED_UNICODE));
$c = mb_cb($a, 'mg:x:stats:buy');
mb_check('top buyers', mb_contains(mb_texts($c, $a), '7001') && mb_contains(mb_texts($c, $a), '7101'));
mb_cb($a, 'mg:x:stats:balance');
mb_cb($a, 'mg:x:stats:charge');
$c = mb_cb($a, 'mg:x:ads:del:' . $code);
mb_check('link deleted', mb_one('SELECT COUNT(*) FROM manifold_adlink') == 0);

// Channel gift: once.
mb_setting('join_gift', '5000', 'growth');
$before = (int) mb_one('SELECT Balance FROM user WHERE id = 7102');
require_once mb_run() . '/config.php';
require_once mb_run() . '/function.php';
require_once mb_run() . "/botapi.php";
require_once mb_run() . '/panels.php';
$textbotlang = languagechange();
ManifoldGrowth::reset();
ManifoldSales::joinGift('7102');
ManifoldSales::joinGift('7102');
mb_check('join gift once', (int) mb_one('SELECT Balance FROM user WHERE id = 7102') === $before + 5000);

mb_done();
