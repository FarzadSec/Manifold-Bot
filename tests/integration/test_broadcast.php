<?php
// Broadcast audiences (customers without test-only users, live, lapsed, tested-not-bought,
// never connected), the preview with its recipient count, and the queued send.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE');
mb_setting('roll_Status', 'rolleoff');
$test = 'سرویس تست';

$live = mb_buy(3001, $product);
mb_mf_set($live['username'], [], 5 * MB_GB, (time() - 600) * 1000);
mb_text(3002, '/start');
mb_q("INSERT INTO invoice (id_invoice, id_user, username, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions) VALUES ('t3002', '3002', 't_3002', 'Manifold DE', ?, ?, '0', '1', '1', 'active', '{}')", [time() - 86400, $test]);
$gone = mb_buy(3003, $product);
mb_q("UPDATE invoice SET Status = 'removeTime' WHERE id_invoice = ?", [$gone['id_invoice']]);
mb_text(3004, '/start');
$idle = mb_buy(3005, $product);
mb_q('UPDATE invoice SET time_sell = ? WHERE id_invoice = ?', [time() - 7200, $idle['id_invoice']]);
mb_q('UPDATE invoice SET time_sell = ? WHERE id_invoice = ?', [time() - 7200, $live['id_invoice']]);

$segments = function (string $segment): array {
    $ids = array_column(ManifoldAudience::ids($segment), 'id');
    sort($ids);
    return array_map('intval', $ids);
};
require_once mb_run() . '/config.php';
require_once mb_run() . '/function.php';
require_once mb_run() . '/panels.php';
$textbotlang = languagechange();
mb_check('customers exclude test-only', $segments('customer') === [3001, 3003, 3005], json_encode($segments('customer')));
mb_check('live service', $segments('active') === [3001, 3005], json_encode($segments('active')));
mb_check('lapsed', $segments('lapsed') === [3003], json_encode($segments('lapsed')));
mb_check('tested not bought', $segments('testonly') === [3002], json_encode($segments('testonly')));
mb_check('never connected', $segments('neverused') === [3005], json_encode($segments('neverused')));
mb_check('no invoice', $segments('nonecustomer') === [3004], json_encode($segments('nonecustomer')));

// The admin flow.
$a = MB_ADMIN;
mb_text($a, '/start');
mb_text($a, '👨‍💼 پنل مدیریت');
$c = mb_cb($a, 'typeservice-sendmessage');
mb_check('audience list has new segments', mb_has_button($c, 'typeusermessage-testonly', $a) && mb_has_button($c, 'typeusermessage-lapsed', $a) && mb_has_button($c, 'typeusermessage-neverused', $a));
mb_cb($a, 'typeusermessage-testonly');
mb_cb($a, 'typeagent-all');
mb_cb($a, 'typepinmessage-no');
mb_cb($a, 'btntypemessage-buy');
$c = mb_text($a, '🎁 <b>Come back</b> and buy!');
$t = mb_texts($c, $a);
mb_check('preview shows the message', mb_contains($t, 'Come back') && mb_has_button($c, 'buy', $a), json_encode($t, JSON_UNESCAPED_UNICODE));
mb_check('preview shows the count', mb_contains($t, 'تعداد گیرندگان: 1') || mb_contains($t, '<b>1</b> نفر'), json_encode($t, JSON_UNESCAPED_UNICODE));
mb_check('confirm button', mb_has_button($c, 'startaction', $a));
$c = mb_cb($a, 'startaction');
$queue = json_decode((string) @file_get_contents(mb_run() . '/cronbot/users.json'), true);
mb_check('queued recipients', is_array($queue) && array_map('intval', array_column($queue, 'id')) === [3002], json_encode($queue));
// P2-05: the job file has an extension the web server denies (cronbot/.htaccess, *.json).
mb_check('the job is kept in a file that is not served', is_file(mb_run() . '/cronbot/info.json') && !is_file(mb_run() . '/cronbot/info'));
$c = mb_cron('sendmessage');
mb_check('delivered to the segment', mb_contains(mb_texts($c, 3002), 'Come back') && mb_has_button($c, 'buy', 3002));
mb_check('not to others', count(mb_texts($c, 3001)) === 0 && count(mb_texts($c, 3003)) === 0);
$c = mb_cron('sendmessage');
mb_check('queue finished', !is_file(mb_run() . '/cronbot/info.json'));

// Broken HTML: refused before anything is queued (fake Bot API accepts everything, so
// only check the cancel path here).
mb_cb($a, 'typeservice-sendmessage');
mb_cb($a, 'typeusermessage-customer');
mb_cb($a, 'typeagent-all');
mb_cb($a, 'locationmessage_all');
mb_cb($a, 'typepinmessage-no');
mb_cb($a, 'btntypemessage-none');
$c = mb_text($a, 'Hello customers');
mb_check('customers count', mb_contains(mb_texts($c, $a), '<b>3</b> نفر'), json_encode(mb_texts($c, $a), JSON_UNESCAPED_UNICODE));
$c = mb_cb($a, 'mgb:cancel');
mb_check('cancel', !is_file(mb_run() . '/cronbot/info.json') && mb_contains(mb_texts($c, $a), 'لغو'));

// Never-connected help message from the notification cron.
mb_q('UPDATE invoice SET time_sell = ?, time_cron = NULL', [time() - 25 * 3600]);
$c = mb_cron('NoticationsService');
mb_check('not-connected help to 3005', mb_contains(mb_texts($c, 3005), 'هنوز وصل نشده') && mb_has_button($c, 'helpbtn', 3005), json_encode(mb_texts($c, 3005), JSON_UNESCAPED_UNICODE));
mb_check('no help to a connected service', !mb_contains(mb_texts($c, 3001), 'هنوز وصل نشده'));
mb_q('UPDATE invoice SET time_cron = NULL');
$c = mb_cron('NoticationsService');
mb_check('help once', !mb_contains(mb_texts($c, 3005), 'هنوز وصل نشده'));

mb_done();
