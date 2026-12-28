<?php
// A plan whose volume resets every period (Marzban, Marzneshin, Rebecca, Nexora, Mirza agent
// report the reset) is not over when one period's volume is used up while its paid time runs:
// the panel gives the volume back at the next reset. No end message, no deletion warning, no
// deletion. Once its paid time is over, or without a reset, it ends as any other service.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
$url = 'http://127.0.0.1:' . MB_PORT_MF;
mb_add_manifold_panel('Marzban DE', ['type' => 'marzban', 'url_panel' => $url, 'username_panel' => 'admin', 'password_panel' => 'pw', 'version_panel' => '0']);
mb_add_manifold_panel('Marzneshin NL', ['type' => 'marzneshin', 'url_panel' => $url, 'username_panel' => 'admin', 'password_panel' => 'pw']);

$T = time();
$run = function (int $at): array {
    mb_clock($at);
    return mb_cron('NoticationsService');
};
$sold = function (int $uid, string $name, string $panel) use ($T): string {
    mb_text($uid, '/start');
    mb_q("INSERT INTO invoice (id_invoice, id_user, username, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions)
        VALUES (?, ?, ?, ?, ?, 'Plan 90 days', '300000', '50', '90', 'active', '{}')", ['inv' . $uid, (string) $uid, $name, $panel, (string) ($T - 20 * 86400)]);
    return 'inv' . $uid;
};
// A Marzban user whose 50 GB of this period are used up.
$usedUp = fn(string $status, string $reset, int $expire) => [
    'status' => $status, 'data_limit' => 50 * MB_GB, 'used_traffic' => 50 * MB_GB, 'expire' => $expire,
    'data_limit_reset_strategy' => $reset, 'online_at' => null, 'links' => ['vless://a@203.0.113.7:443#x'], 'subscription_url' => '/sub/x',
];
$all = [];
$sold(3301, 'mz_month', 'Marzban DE');
mb_other_add('mz_month', $usedUp('limited', 'month', $T + 60 * 86400));
$sold(3302, 'mz_noreset', 'Marzban DE');
mb_other_add('mz_noreset', $usedUp('limited', 'no_reset', $T + 60 * 86400));
// Limited before its paid time ran out: Marzban keeps it "limited" after the expiry.
$sold(3303, 'mz_month_over', 'Marzban DE');
mb_other_add('mz_month_over', $usedUp('limited', 'month', $T - 3600));
$sold(3304, 'mz_week_forever', 'Marzban DE');
mb_other_add('mz_week_forever', $usedUp('limited', 'week', 0));
$sold(3305, 'mn_month', 'Marzneshin NL');
mb_other_add('mn_month', [
    'enabled' => true, 'expired' => false, 'expire_strategy' => 'fixed_date', 'expire_date' => gmdate('Y-m-d\TH:i:s', $T + 60 * 86400),
    'data_limit' => 50 * MB_GB, 'used_traffic' => 50 * MB_GB, 'data_limit_reset_strategy' => 'month',
    'subscription_url' => '/mzsub/mn_month', 'online_at' => null, 'sub_updated_at' => null, 'sub_last_user_agent' => null,
]);

foreach ([3600, 49 * 3600, 74 * 3600] as $dt) {
    foreach ($run($T + $dt) as $call) {
        $all[] = $call;
    }
}
$to = fn(int $uid) => mb_texts($all, $uid);
$show = fn(int $uid) => json_encode($to($uid), JSON_UNESCAPED_UNICODE);
$kept = fn(string $name, string $invoice) => mb_other_user($name) !== null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$invoice]) === 'active';

mb_check('monthly reset, paid time left: kept on the panel and in the bot', $kept('mz_month', 'inv3301'));
mb_check('monthly reset, paid time left: no end message, no deletion warning', count($to(3301)) === 0, $show(3301));
mb_check('weekly reset, no time limit: kept, silent', $kept('mz_week_forever', 'inv3304') && count($to(3304)) === 0, $show(3304));
mb_check('Marzneshin monthly reset, paid time left: kept, silent', $kept('mn_month', 'inv3305') && count($to(3305)) === 0, $show(3305));

mb_check('no reset: the deletion warning on day 2', mb_contains($to(3302), 'فردا حذف می‌شود'), $show(3302));
mb_check('no reset: deleted on day 3', mb_other_user('mz_noreset') === null && mb_one("SELECT Status FROM invoice WHERE id_invoice = 'inv3302'") === 'removevolume');
mb_check('reset, but the paid time is over: deleted on day 3', mb_other_user('mz_month_over') === null && mb_one("SELECT Status FROM invoice WHERE id_invoice = 'inv3303'") !== 'active'
    && mb_contains($to(3303), 'فردا حذف می‌شود'), $show(3303));

mb_done();
