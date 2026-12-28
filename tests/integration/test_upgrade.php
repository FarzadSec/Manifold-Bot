<?php
// Renewing into a plan for more (or fewer) people: the service must end up as a fresh purchase
// of that plan would make it, and the new person's configs reach the customer at once.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_add_manifold_panel();
mb_setting('roll_Status', 'rolleoff');
mb_setting('statuscategorygenral', 'offcategorys');

$profile = function (string $code, array $settings): void {
    mb_q("INSERT INTO manifold_profile (scope, ref, settings, updated_at) VALUES ('product', ?, ?, ?)", [$code, json_encode($settings), time()]);
};
$one = mb_add_product('Manifold DE', 'One user', 100000);
$profile($one, ['accounts' => 1, 'user_limit' => 1, 'device_limit' => 1]);
$two = mb_add_product('Manifold DE', 'WireGuard for two', 180000);
$profile($two, ['accounts' => 2, 'user_limit' => 1, 'device_limit' => 2]);
$shared = mb_add_product('Manifold DE', 'Two on one login', 150000);
$profile($shared, ['accounts' => 1, 'user_limit' => 2, 'device_limit' => 2]);

$state = fn() => json_decode((string) file_get_contents(mb_mf_state()), true);
$accountsCalls = fn() => array_values(array_filter($state()['calls'], fn($c) => preg_match('~/accounts$~', $c['path'])));
$balance = fn(int $uid) => (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$uid]);
$bundle = fn(string $service) => array_column(mb_q('SELECT email FROM manifold_account WHERE service = ? ORDER BY position', [$service]), 'email');
$renew = function (int $uid, array $inv, string $code, int $balance = 1000000): array {
    mb_q('UPDATE user SET Balance = ? WHERE id = ?', [$balance, $uid]);
    mb_cb($uid, 'extend_' . $inv['id_invoice']);
    mb_cb($uid, 'serviceextendselect_' . $code);
    return mb_cb($uid, 'confirmserivce');
};
// The renewal's confirmation, shown before the customer pays.
$confirmText = function (int $uid, array $inv, string $code): string {
    mb_cb($uid, 'extend_' . $inv['id_invoice']);
    return implode("\n", mb_texts(mb_cb($uid, 'serviceextendselect_' . $code), $uid));
};
$removalWarned = fn(string $text, string $account) => str_contains($text, 'حذف می‌شود') && str_contains($text, '<code>' . $account . '</code>');
$sentTo = fn(array $calls, int $uid) => array_values(array_filter($calls, fn($c) => in_array(strtolower($c['method']), ['senddocument', 'sendmessage', 'sendphoto'], true) && (string) ($c['params']['chat_id'] ?? '') === (string) $uid));
$docs = fn(array $calls, int $uid) => array_values(array_filter($sentTo($calls, $uid), fn($c) => strtolower($c['method']) === 'senddocument'));

// 1. One person to two: the bug Farzad found.
$u = 6001;
$inv = mb_buy($u, $one);
$svc = $inv['username'];
$first = mb_mf_client($svc);
mb_check('a bigger plan: the confirmation warns of no removal', !str_contains($confirmText($u, $inv, $two), 'حذف می‌شود'));
$c = $renew($u, $inv, $two);
$second = mb_mf_client($svc . '_2');
mb_check('the second account is made on the panel', $second !== null && $second['inboundIds'] === $first['inboundIds'], json_encode($state()['clients'], JSON_UNESCAPED_SLASHES));
$call = $accountsCalls()[0] ?? null;
mb_check('through the panel\'s accounts route', $call !== null && $call['path'] === '/panel/api/clients/' . rawurlencode($svc) . '/accounts'
    && $call['body']['count'] === 2 && $call['body']['accounts'] === [] && $call['body']['userLimit'] === 1 && $call['body']['limitHwid'] === 2, json_encode($call));
mb_check('the first account keeps its key, login and subscription', mb_mf_client($svc)['client']['privateKey'] === $first['client']['privateKey']
    && mb_mf_client($svc)['client']['password'] === $first['client']['password'] && mb_mf_client($svc)['client']['subId'] === $first['client']['subId']);
mb_check('the second account has its own', $second !== null && $second['client']['privateKey'] !== $first['client']['privateKey'] && $second['client']['subId'] !== $first['client']['subId']);
mb_check('both carry the new plan\'s limits', mb_mf_client($svc)['client']['limitHwid'] === 2 && ($second['client']['limitHwid'] ?? null) === 2 && ($second['client']['userLimit'] ?? null) === 1);
mb_check('the new plan\'s volume and time on both', ($second['client']['expiryTime'] ?? 0) > time() * 1000 && ($second['client']['expiryTime'] ?? 0) === mb_mf_client($svc)['client']['expiryTime']
    && ($second['client']['totalGB'] ?? 0) === mb_mf_client($svc)['client']['totalGB'] && mb_mf_client($svc)['client']['totalGB'] === 30 * MB_GB);
mb_check('the service holds both accounts', $bundle($svc) === [$svc, $svc . '_2'], json_encode($bundle($svc)));
mb_check('charged once, the new plan\'s price', $balance($u) === 1000000 - 180000, (string) $balance($u));

$sent = $sentTo($c, $u);
$files = $docs($c, $u);
$successAt = null;
foreach ($sent as $i => $s) {
    if (str_contains((string) ($s['params']['text'] ?? ''), 'تمدید انجام شد')) {
        $successAt = $i;
    }
}
$bodies = implode("\n", array_map(fn($d) => (string) ($d['params']['document_body'] ?? ''), $files));
mb_check('the second person\'s files are sent', count($files) === 2 && str_contains($bodies, $second['client']['privateKey'] ?? '-') && str_contains($bodies, "\n" . $svc . "_2\n"), json_encode(array_column(array_column($files, 'params'), 'caption'), JSON_UNESCAPED_UNICODE));
mb_check('and only theirs', !str_contains($bodies, $first['client']['privateKey']) && !str_contains($bodies, "\n" . $svc . "\n"));
mb_check('after the renewal message', $successAt !== null && strtolower($sent[$successAt + 1]['method'] ?? '') === 'senddocument', json_encode(array_column($sent, 'method')));
$text = (string) (end($sent)['params']['text'] ?? '');
mb_check('their details, as a two-person purchase sends them', str_contains($text, 'اطلاعات اتصال کاربر جدید') && str_contains($text, 'کاربر 2 از 2') && str_contains($text, '<code>' . $svc . '_2</code>')
    && str_contains($text, 'sub.example.com/sub/' . $second['client']['subId']), $text);
mb_check('with their own app sign-in', mb_has_button([end($sent)], 'https://127.0.0.1', $u));

$c = mb_cb($u, 'product_' . $inv['id_invoice']);
mb_check('the service view shows both people', mb_contains(mb_texts($c, $u), 'کاربران این سرویس') && mb_contains(mb_texts($c, $u), $svc . '_2') && mb_contains(mb_texts($c, $u), 'WireGuard for two'), implode("\n", mb_texts($c, $u)));

$c = mb_cb($u, 'config_' . $inv['id_invoice']);
mb_check('connection details sent again cover both people', count($docs($c, $u)) === 4 && mb_contains(mb_texts($c, $u), 'کاربر 2 از 2'));

// 2. The same plan again: renewed as before, nothing else changes.
mb_check('the same plan: the confirmation warns of no removal', !str_contains($confirmText($u, $inv, $two), 'حذف می‌شود'));
$before = count($accountsCalls());
$c = $renew($u, $inv, $two);
mb_check('same plan: no accounts call, no files', count($accountsCalls()) === $before && $docs($c, $u) === [] && mb_contains(mb_texts($c, $u), 'تمدید انجام شد'), (string) count($accountsCalls()));
mb_check('same plan: still two accounts', $bundle($svc) === [$svc, $svc . '_2'] && mb_mf_client($svc . '_2') !== null);

// 3. Back to one person: the second account is taken away and the customer is told.
$text = $confirmText($u, $inv, $one);
mb_check('a smaller plan: the confirmation says, before payment, which account goes', $removalWarned($text, $svc . '_2') && !str_contains($text, '<code>' . $svc . '</code>'), $text);
// The same after a discount code.
mb_q("INSERT INTO discountsell (codeDiscount, price, limitDiscount, agent, usefirst, useuser, code_product, code_panel, time, type, usedDiscount) VALUES ('LESS10', '10', '100', 'allusers', '0', '5', 'all', '/all', '0', 'all', '0')");
mb_cb($u, 'discountextend');
$text = implode("\n", mb_texts(mb_text($u, 'LESS10'), $u));
mb_check('a smaller plan: the discounted confirmation says it too', $removalWarned($text, $svc . '_2'), $text);
$c = $renew($u, $inv, $one);
$calls = $accountsCalls();
$call = end($calls);
mb_check('one person again: the panel removes the second', $call['body']['count'] === 1 && $call['body']['accounts'] === [$svc . '_2'] && mb_mf_client($svc . '_2') === null && $bundle($svc) === [$svc], json_encode($call));
mb_check('the customer is told who no longer connects', mb_contains(mb_texts($c, $u), $svc . '_2') && $docs($c, $u) === [], implode("\n", mb_texts($c, $u)));

// 3b. Three people to one: the confirmation names both accounts that go.
$three = mb_add_product('Manifold DE', 'Family of three', 240000);
$profile($three, ['accounts' => 3, 'user_limit' => 1, 'device_limit' => 1]);
$inv8 = mb_buy(6012, $three);
$text = $confirmText(6012, $inv8, $one);
mb_check('three to one: both accounts named', str_contains($text, 'این حساب‌ها') && $removalWarned(str_replace('حذف می‌شوند', 'حذف می‌شود', $text), $inv8['username'] . '_2')
    && str_contains($text, '<code>' . $inv8['username'] . '_3</code>'), $text);

// 4. Two people on one login: the limit changes, no account is made.
$c = $renew($u, $inv, $shared);
mb_check('one account with a limit of two', mb_mf_client($svc)['client']['userLimit'] === 2 && $bundle($svc) === [$svc] && $docs($c, $u) === []);

// 5. A plain renewal of an unchanged plan never calls the accounts route.
$v = 6002;
$inv2 = mb_buy($v, $one);
$before = count($accountsCalls());
$c = $renew($v, $inv2, $one);
mb_check('plain renewal as before', count($accountsCalls()) === $before && mb_contains(mb_texts($c, $v), 'تمدید انجام شد') && $docs($c, $v) === []);

// 6. The panel refuses: the customer is not charged and nothing is left behind.
$w = 6003;
$inv3 = mb_buy($w, $one);
touch(mb_mf_state() . '.accountsfail');
$c = $renew($w, $inv3, $two, 500000);
unlink(mb_mf_state() . '.accountsfail');
mb_check('refused upgrade: money back', $balance($w) === 500000, (string) $balance($w));
mb_check('refused upgrade: no second account, no success', mb_mf_client($inv3['username'] . '_2') === null && $bundle($inv3['username']) === [$inv3['username']] && !mb_contains(mb_texts($c, $w), 'تمدید انجام شد')
    && mb_contains(mb_texts($c, $w), 'تمدید انجام نشد'), implode("\n", mb_texts($c, $w)));

// 7. A panel older than the accounts route: the bot makes the account itself, as a purchase does.
$x = 6004;
$inv4 = mb_buy($x, $one);
touch(mb_mf_state() . '.noaccounts');
$c = $renew($x, $inv4, $two);
unlink(mb_mf_state() . '.noaccounts');
$older = mb_mf_client($inv4['username'] . '_2');
mb_check('older panel: second account made with add', $older !== null && $older['inboundIds'] === mb_mf_client($inv4['username'])['inboundIds'] && ($older['client']['limitHwid'] ?? null) === 2
    && mb_mf_client($inv4['username'])['client']['limitHwid'] === 2, json_encode($older));
mb_check('older panel: second person\'s files sent', count($docs($c, $x)) === 2 && $bundle($inv4['username']) === [$inv4['username'], $inv4['username'] . '_2']);
// 7b. And back to one person there: the second account is deleted once the renewal is written.
touch(mb_mf_state() . '.noaccounts');
$c = $renew($x, $inv4, $one);
unlink(mb_mf_state() . '.noaccounts');
mb_check('older panel: one person again', mb_mf_client($inv4['username'] . '_2') === null && $bundle($inv4['username']) === [$inv4['username']]
    && mb_contains(mb_texts($c, $x), 'تمدید انجام شد') && mb_contains(mb_texts($c, $x), $inv4['username'] . '_2'), implode("\n", mb_texts($c, $x)));

// 8. The renewal itself fails after the second account was made: it is taken back, money returned.
$y = 6005;
$inv5 = mb_buy($y, $one);
touch(mb_mf_state() . '.updatefail');
$c = $renew($y, $inv5, $two, 500000);
unlink(mb_mf_state() . '.updatefail');
mb_check('failed renewal: the new account is taken back', mb_mf_client($inv5['username'] . '_2') === null && $bundle($inv5['username']) === [$inv5['username']] && $balance($y) === 500000
    && $docs($c, $y) === [], json_encode(array_keys($state()['clients'])));
mb_check('failed renewal: the first account keeps its old limits', mb_mf_client($inv5['username'])['client']['limitHwid'] === 1 && mb_mf_client($inv5['username'])['client']['userLimit'] === 1,
    json_encode(mb_mf_client($inv5['username'])['client']));

// 8b. Two people back to one, and the renewal write fails: refunded, and both people keep what they had.
$y2 = 6011;
$inv7 = mb_buy($y2, $two);
$svc7 = $inv7['username'];
$second7 = mb_mf_client($svc7 . '_2');
touch(mb_mf_state() . '.updatefail');
$c = $renew($y2, $inv7, $one, 500000);
unlink(mb_mf_state() . '.updatefail');
mb_check('failed downgrade: money back, no success', $balance($y2) === 500000 && !mb_contains(mb_texts($c, $y2), 'تمدید انجام شد'), implode("\n", mb_texts($c, $y2)));
mb_check('failed downgrade: the second account is still on the panel, unchanged', $second7 !== null && mb_mf_client($svc7 . '_2') !== null
    && mb_mf_client($svc7 . '_2')['client']['privateKey'] === $second7['client']['privateKey'], json_encode(array_keys($state()['clients'])));
mb_check('failed downgrade: the service still holds both', $bundle($svc7) === [$svc7, $svc7 . '_2'], json_encode($bundle($svc7)));
mb_check('failed downgrade: both keep the plan-for-two limits', mb_mf_client($svc7)['client']['limitHwid'] === 2 && (mb_mf_client($svc7 . '_2')['client']['limitHwid'] ?? null) === 2,
    json_encode([mb_mf_client($svc7)['client']['limitHwid'], mb_mf_client($svc7 . '_2')['client']['limitHwid'] ?? null]));
mb_check('failed downgrade: nobody is told an account was removed', !mb_contains(mb_texts($c, $y2), $svc7 . '_2'), implode("\n", mb_texts($c, $y2)));

// 9. A reseller's bot renews the same way and sends the new person's details with its own token.
$owner = 3001;
$botUser = 'reseller_up_bot';
$token = '654321:RESELLER-UPGRADE';
$secret = 'reseller-upgrade-secret';
mb_text($owner, '/start');
$dir = mb_run() . '/vpnbot/' . $owner . $botUser;
mb_sh('rm -rf ' . escapeshellarg($dir) . ' && cp -a ' . escapeshellarg(mb_run() . '/vpnbot/Default') . ' ' . escapeshellarg($dir));
file_put_contents($dir . '/config.php', str_replace('BotTokenNew', $token, file_get_contents($dir . '/config.php')));
mb_q('INSERT INTO botsaz (id_user, bot_token, admin_ids, username, time, setting, hide_panel, webhook_secret) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
    (string) $owner, $token, json_encode([(string) $owner]), $botUser, (string) time(),
    json_encode(['minpricetime' => 4000, 'pricetime' => 4000, 'minpricevolume' => 4000, 'pricevolume' => 4000, 'support_username' => '@support', 'Channel_Report' => 0, 'show_product' => false]),
    '{}', $secret,
]);
mb_q('UPDATE user SET Balance = 10000000 WHERE id = ?', [$owner]);
$resellerCb = function (int $uid, string $data) use ($owner, $botUser, $secret): array {
    return mb_post_update(['callback_query' => [
        'id' => (string) random_int(1, PHP_INT_MAX),
        'from' => mb_from($uid),
        'message' => ['message_id' => 777, 'chat' => ['id' => $uid, 'type' => 'private'], 'date' => time(), 'text' => 'x'],
        'chat_instance' => '1',
        'data' => $data,
    ]], '/vpnbot/' . $owner . $botUser . '/index.php', $secret);
};
$z = 6006;
$inv6 = mb_buy($z, $one);
mb_q('UPDATE invoice SET bottype = ? WHERE id_invoice = ?', [$token, $inv6['id_invoice']]);
// A reseller's bot keeps its customers' wallets in its own files.
@mkdir($dir . '/data/' . $z, 0777, true);
file_put_contents($dir . '/data/' . $z . '/' . $z . '.json', json_encode(['Balance' => 1000000]));
$resellerCb($z, 'extend_' . $inv6['id_invoice']);
$resellerCb($z, 'selectproductextends_' . $two);
$c = $resellerCb($z, 'confirmserivce-' . $inv6['id_invoice']);
$resold = mb_mf_client($inv6['username'] . '_2');
$fromReseller = array_values(array_filter($docs($c, $z), fn($d) => $d['token'] === $token));
mb_check('reseller bot: the second account is made', $resold !== null && $bundle($inv6['username']) === [$inv6['username'], $inv6['username'] . '_2'], json_encode(mb_texts($c, $z), JSON_UNESCAPED_UNICODE));
$resellerCb($z, 'extend_' . $inv6['id_invoice']);
$text = implode("\n", mb_texts($resellerCb($z, 'selectproductextends_' . $one), $z));
mb_check('reseller bot: a smaller plan\'s confirmation says which account goes', $removalWarned($text, $inv6['username'] . '_2'), $text);
$text = implode("\n", mb_texts($resellerCb($z, 'selectproductextends_' . $two), $z));
mb_check('reseller bot: the same plan\'s confirmation does not', !str_contains($text, 'حذف می‌شود') && str_contains($text, 'فاکتور تمدید'), $text);
mb_check('reseller bot: the second person\'s files come from the reseller\'s bot', count($fromReseller) === 2
    && str_contains(implode("\n", array_map(fn($d) => (string) ($d['params']['document_body'] ?? ''), $fromReseller)), (string) ($resold['client']['privateKey'] ?? '-')), json_encode(array_column($c, 'method')));

// 10. A test account renewed into the plan for two ends up as a fresh purchase of that plan.
$testOf = function (int $uid): array {
    mb_text($uid, '/start');
    mb_cb($uid, 'usertestbtn');
    $inv = mb_q('SELECT * FROM invoice WHERE id_user = ?', [$uid])[0] ?? [];
    // Connected once: the test runs and has an hour left.
    mb_mf_set((string) ($inv['username'] ?? ''), ['expiryTime' => (time() + 3600) * 1000], 10 * 1048576);
    return $inv;
};
$t = 6007;
$tinv = $testOf($t);
$tsvc = (string) ($tinv['username'] ?? '');
mb_check('a test account is made', $tsvc !== '' && mb_mf_client($tsvc) !== null && $tinv['name_product'] === 'سرویس تست', json_encode($tinv, JSON_UNESCAPED_UNICODE));
$c = $renew($t, $tinv, $two);
mb_check('test renewed into the plan for two: renewed', mb_contains(mb_texts($c, $t), 'تمدید انجام شد'), implode("\n", mb_texts($c, $t)));
mb_check('test renewed into the plan for two: two accounts', $bundle($tsvc) === [$tsvc, $tsvc . '_2'] && mb_mf_client($tsvc . '_2') !== null, json_encode($bundle($tsvc)));
mb_check('test renewed into the plan for two: the plan\'s limits on both', mb_mf_client($tsvc)['client']['limitHwid'] === 2 && (mb_mf_client($tsvc . '_2')['client']['limitHwid'] ?? null) === 2
    && mb_mf_client($tsvc)['client']['userLimit'] === 1, json_encode(mb_mf_client($tsvc)['client']));
mb_check('test renewed into the plan for two: the second person\'s files sent', count($docs($c, $t)) === 2);
mb_check('test renewed into the plan for two: the invoice carries the plan', mb_one('SELECT name_product FROM invoice WHERE id_invoice = ?', [$tinv['id_invoice']]) === 'WireGuard for two'
    && mb_one('SELECT price_product FROM invoice WHERE id_invoice = ?', [$tinv['id_invoice']]) === '180000');

// 11. A test account whose renewal fails stays a test: refunded, not renamed to the paid plan.
$f = 6008;
$finv = $testOf($f);
touch(mb_mf_state() . '.updatefail');
$c = $renew($f, $finv, $two, 500000);
unlink(mb_mf_state() . '.updatefail');
mb_check('failed renewal of a test: money back, no success', $balance($f) === 500000 && !mb_contains(mb_texts($c, $f), 'تمدید انجام شد'), implode("\n", mb_texts($c, $f)));
mb_check('failed renewal of a test: still a test', mb_one('SELECT name_product FROM invoice WHERE id_invoice = ?', [$finv['id_invoice']]) === 'سرویس تست'
    && mb_one('SELECT price_product FROM invoice WHERE id_invoice = ?', [$finv['id_invoice']]) === (string) $finv['price_product'],
    (string) mb_one('SELECT name_product FROM invoice WHERE id_invoice = ?', [$finv['id_invoice']]));
mb_check('failed renewal of a test: no second account', mb_mf_client($finv['username'] . '_2') === null && $bundle($finv['username']) === [$finv['username']]);

// 12. A test that ran out while its renewal holds it: the test cron leaves it to the renewal.
$h = 6009;
$hinv = $testOf($h);
mb_mf_set($hinv['username'], ['expiryTime' => (time() - 60) * 1000]);
$lock = 'mb_svc_' . sha1(strtolower($hinv['username']));
$held = mb_pdo()->query("SELECT GET_LOCK('$lock', 0)")->fetchColumn();
mb_cron('configtest');
mb_check('the test cron leaves a held test alone', (int) $held === 1 && mb_mf_client($hinv['username']) !== null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$hinv['id_invoice']]) !== 'disabled');
mb_pdo()->query("SELECT RELEASE_LOCK('$lock')");
mb_cron('configtest');
mb_check('and ends it once released', mb_mf_client($hinv['username']) === null && mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$hinv['id_invoice']]) === 'disabled');

// 13. Paid by a gateway (receipt confirmed by the admin): the test gets the plan's two accounts.
mb_text(MB_ADMIN, '/start');
mb_text(MB_ADMIN, '👨‍💼 پنل مدیریت');
mb_cb(MB_ADMIN, 'mg:x:gw');
mb_cb(MB_ADMIN, 'mg:x:gw:new');
mb_text(MB_ADMIN, '💎 Tether');
mb_text(MB_ADMIN, 'Send USDT to <code>TXYZ123</code>');
mb_text(MB_ADMIN, '10000,0,0,0,0');
$gw = (string) mb_one('SELECT id FROM manifold_gateway LIMIT 1');
$g = 6010;
$ginv = $testOf($g);
$c = $renew($g, $ginv, $two, 0);
$c = mb_cb($g, 'mgw_' . $gw);
$order = (string) mb_one('SELECT id_order FROM payment_report WHERE id_user = ? ORDER BY time DESC LIMIT 1', [(string) $g]);
mb_cb($g, 'sendresidcart-' . $order);
mb_document($g, 'receipt.pdf');
$c = mb_cb(MB_ADMIN, 'Confirm_pay_' . $order);
mb_check('gateway renewal of a test: renewed', mb_contains(mb_texts($c, $g), 'تمدید'), implode("\n", mb_texts($c, $g)));
mb_check('gateway renewal of a test: two accounts with the plan\'s limits', $bundle($ginv['username']) === [$ginv['username'], $ginv['username'] . '_2']
    && (mb_mf_client($ginv['username'] . '_2')['client']['limitHwid'] ?? null) === 2 && mb_mf_client($ginv['username'])['client']['limitHwid'] === 2, json_encode($bundle($ginv['username'])));
mb_check('gateway renewal of a test: the second person\'s files sent', count($docs($c, $g)) === 2, json_encode(array_column($c, 'method')));
mb_check('gateway renewal of a test: the invoice carries the plan', mb_one('SELECT name_product FROM invoice WHERE id_invoice = ?', [$ginv['id_invoice']]) === 'WireGuard for two');

mb_done();
