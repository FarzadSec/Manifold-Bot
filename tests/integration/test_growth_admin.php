<?php
// The admin's growth centre: open it, open a page, toggle a switch and type a value.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
$a = MB_ADMIN;
mb_text($a, '/start');
$c = mb_text($a, '👨‍💼 پنل مدیریت');
mb_check('admin menu has growth centre', in_array('🚀 مرکز رشد فروش', array_column(mb_buttons($c, $a), 'text'), true), json_encode(array_column(mb_buttons($c, $a), 'text'), JSON_UNESCAPED_UNICODE));
$c = mb_text($a, '🚀 مرکز رشد فروش');
mb_check('home', mb_has_button($c, 'mg:p:rem', $a));
foreach (array_keys(ManifoldGrowthAdminPages()) as $page) {
    $c = mb_cb($a, 'mg:p:' . $page);
    mb_check("page $page opens", count(mb_texts($c, $a)) === 1, $page);
}
$c = mb_cb($a, 'mg:t:end_on');
mb_check('toggle off', mb_one("SELECT value FROM config WHERE scope = 'growth' AND name = 'end_on'") === '0');
$c = mb_cb($a, 'mg:t:end_on');
mb_check('toggle on', mb_one("SELECT value FROM config WHERE scope = 'growth' AND name = 'end_on'") === '1');
$c = mb_cb($a, 'mg:e:rem_days');
mb_check('asks value', mb_contains(mb_texts($c, $a), 'مقدار جدید'));
$c = mb_text($a, 'abc');
mb_check('rejects bad value', mb_contains(mb_texts($c, $a), 'درست نیست'));
$c = mb_text($a, '۵, 2 ,0.5');
mb_check('stores list', mb_one("SELECT value FROM config WHERE scope = 'growth' AND name = 'rem_days'") === '5,2,0.5');
$c = mb_cb($a, 'mg:e:winback_pct');
$c = mb_text($a, '15');
mb_check('stores number', mb_one("SELECT value FROM config WHERE scope = 'growth' AND name = 'winback_pct'") === '15');
mb_check('step cleared', mb_one('SELECT step FROM user WHERE id = ?', [$a]) === 'home');

mb_done();

function ManifoldGrowthAdminPages(): array
{
    // The pages the bot offers, read from its own source.
    $src = file_get_contents(__DIR__ . '/../../manifold/growth_admin.php');
    preg_match_all("/^\s{12}'([a-z]+)' => \[/m", $src, $m);
    return array_flip($m[1]);
}
