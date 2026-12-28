<?php
// The customer's full subscription page, with its connection guide, opens from the bot: inside
// Telegram as a Mini App for an https page, in the browser otherwise, one button per account,
// after a purchase and in the service view, also in a reseller's bot.
require __DIR__ . '/harness.php';
require_once __DIR__ . '/../../manifold/src/MiniApp.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_add_manifold_panel('Manifold DE');
$plan = mb_add_product('Manifold DE');
$fa = array_replace_recursive(require __DIR__ . '/../../lang/fa.php', require __DIR__ . '/../../manifold/lang/fa.php');
$label = $fa['manifold']['miniApp']['open'];
mb_check('the button is labelled in Persian', $label === '📱 مشاهده کامل اشتراک و راهنمای اتصال', $label);

/** The page buttons a chat was sent, in order. */
function page_buttons(array $calls, int $chat): array
{
    $out = [];
    foreach ($calls as $call) {
        if ((string) ($call['params']['chat_id'] ?? '') !== (string) $chat) {
            continue;
        }
        foreach (mb_markup_buttons($call) as $b) {
            if (isset($b['web_app']) || str_contains((string) ($b['text'] ?? ''), 'اشتراک') && isset($b['url']) && str_contains((string) $b['url'], '/sub/')) {
                $out[] = $b;
            }
        }
    }
    return $out;
}

// 1. After a purchase: the account's own panel page, opened inside Telegram.
$uid = 9201;
$offset = mb_log_size();
$inv = mb_buy($uid, $plan);
$subUrl = (string) mb_one('SELECT sub_url FROM manifold_account WHERE service = ?', [$inv['username']]);
$buttons = page_buttons(mb_calls_since($offset), $uid);
mb_check('the delivery has the page as a Mini App', count($buttons) === 1 && ($buttons[0]['web_app']['url'] ?? '') === $subUrl && str_starts_with($subUrl, 'https://sub.example.com/sub/'), json_encode($buttons, JSON_UNESCAPED_UNICODE) . ' ' . $subUrl);
mb_check('with the Persian label', ($buttons[0]['text'] ?? '') === $label, (string) ($buttons[0]['text'] ?? ''));

// 2. The service view: the button comes first, above the service's actions.
$calls = mb_cb($uid, 'product_' . $inv['id_invoice']);
$view = [];
foreach ($calls as $call) {
    if (in_array(strtolower($call['method']), ['editmessagetext', 'sendmessage'], true) && (string) ($call['params']['chat_id'] ?? '') === (string) $uid) {
        $view = mb_markup_buttons($call);
    }
}
mb_check('the service view opens the page first', isset($view[0]['web_app']) && $view[0]['web_app']['url'] === $subUrl, json_encode($view, JSON_UNESCAPED_UNICODE));

// 3. A plan for two people: a page per account, numbered.
$second = 'second' . $inv['username'];
$first = (string) mb_one('SELECT email FROM manifold_account WHERE service = ?', [$inv['username']]);
$state = json_decode((string) file_get_contents(mb_mf_state()), true);
$state['clients'][$second] = $state['clients'][$first];
$state['clients'][$second]['client'] = array_merge($state['clients'][$first]['client'], ['email' => $second, 'subId' => 'secondsub']);
file_put_contents(mb_mf_state(), json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
mb_q('INSERT INTO manifold_account (code_panel, service, email, position, sub_id, sub_url, volume_mode) SELECT code_panel, service, ?, 2, ?, ?, volume_mode FROM manifold_account WHERE service = ?', [$second, 'secondsub', 'https://sub.example.com/sub/secondsub', $inv['username']]);
$view = [];
foreach (mb_cb($uid, 'product_' . $inv['id_invoice']) as $call) {
    if (in_array(strtolower($call['method']), ['editmessagetext', 'sendmessage'], true)) {
        $view = mb_markup_buttons($call);
    }
}
$pages = array_values(array_filter($view, fn($b) => isset($b['web_app'])));
mb_check('two accounts get two numbered pages', count($pages) === 2 && $pages[0]['text'] !== $pages[1]['text'] && str_contains($pages[1]['text'], '2') && $pages[1]['web_app']['url'] !== $pages[0]['web_app']['url'], json_encode($pages, JSON_UNESCAPED_UNICODE));

// 4. Telegram opens only https pages inside itself: an http page opens in the browser.
$GLOBALS['textbotlang'] = $fa;
$rows = ManifoldMiniApp::rows(['subvip' => 'offsubvip'], [['sub_url' => 'http://203.0.113.5:2096/sub/abc'], ['sub_url' => 'not a link']]);
mb_check('an http page is a link button', count($rows) === 1 && ($rows[0][0]['url'] ?? '') === 'http://203.0.113.5:2096/sub/abc' && !isset($rows[0][0]['web_app']), json_encode($rows));

// 5. A reseller's own bot shows the same button in its service view.
$owner = 3101;
$botUser = 'reseller_mini_bot';
$token = '765432:RESELLER-MINI';
$secret = 'reseller-mini-secret';
$dir = mb_run() . '/vpnbot/' . $owner . $botUser;
mb_sh('rm -rf ' . escapeshellarg($dir) . ' && cp -a ' . escapeshellarg(mb_run() . '/vpnbot/Default') . ' ' . escapeshellarg($dir));
file_put_contents($dir . '/config.php', str_replace('BotTokenNew', $token, file_get_contents($dir . '/config.php')));
mb_q('INSERT INTO botsaz (id_user, bot_token, admin_ids, username, time, setting, hide_panel, webhook_secret) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
    (string) $owner, $token, json_encode([(string) $owner]), $botUser, (string) time(),
    json_encode(['minpricetime' => 4000, 'pricetime' => 4000, 'minpricevolume' => 4000, 'pricevolume' => 4000, 'support_username' => '@support', 'Channel_Report' => 0, 'show_product' => true]),
    '{}', $secret,
]);
$customer = 4101;
$sold = mb_buy($customer, $plan);
mb_q('UPDATE invoice SET bottype = ? WHERE id_invoice = ?', [$token, $sold['id_invoice']]);
$soldUrl = (string) mb_one('SELECT sub_url FROM manifold_account WHERE service = ?', [$sold['username']]);
$calls = mb_post_update(['callback_query' => [
    'id' => (string) random_int(1, PHP_INT_MAX),
    'from' => mb_from($customer),
    'message' => ['message_id' => 55, 'chat' => ['id' => $customer, 'type' => 'private'], 'date' => time(), 'text' => 'x'],
    'chat_instance' => '1',
    'data' => 'product_' . $sold['id_invoice'],
]], '/vpnbot/' . $owner . $botUser . '/index.php', $secret);
$resold = [];
foreach ($calls as $call) {
    if ($call['token'] === $token && (string) ($call['params']['chat_id'] ?? '') === (string) $customer) {
        $resold = array_merge($resold, array_filter(mb_markup_buttons($call), fn($b) => isset($b['web_app'])));
    }
}
$resold = array_values($resold);
mb_check("the reseller's service view opens the page", count($resold) === 1 && $resold[0]['web_app']['url'] === $soldUrl, json_encode($calls, JSON_UNESCAPED_UNICODE));

// 6. A test account a reseller's bot makes: its delivery is followed by the page.
$tester = 4102;
$resellerCall = fn(array $update) => mb_post_update($update, '/vpnbot/' . $owner . $botUser . '/index.php', $secret);
$resellerCall(['message' => ['message_id' => 1, 'from' => mb_from($tester), 'chat' => ['id' => $tester, 'type' => 'private'], 'date' => time(), 'text' => '/start']]);
mb_q('UPDATE user SET limit_usertest = 1 WHERE id = ?', [$tester]);
$calls = $resellerCall(['callback_query' => [
    'id' => (string) random_int(1, PHP_INT_MAX),
    'from' => mb_from($tester),
    'message' => ['message_id' => 56, 'chat' => ['id' => $tester, 'type' => 'private'], 'date' => time(), 'text' => 'x'],
    'chat_instance' => '1',
    'data' => 'locationtest_' . mb_one('SELECT code_panel FROM marzban_panel LIMIT 1'),
]]);
$testUrl = (string) mb_one('SELECT a.sub_url FROM manifold_account a JOIN invoice i ON i.username = a.service WHERE i.id_user = ? ORDER BY a.id DESC LIMIT 1', [(string) $tester]);
$tested = [];
foreach ($calls as $call) {
    if ($call['token'] === $token && (string) ($call['params']['chat_id'] ?? '') === (string) $tester) {
        $tested = array_merge($tested, array_filter(mb_markup_buttons($call), fn($b) => isset($b['web_app'])));
    }
}
$tested = array_values($tested);
mb_check("a reseller's test account comes with its page", $testUrl !== '' && count($tested) === 1 && $tested[0]['web_app']['url'] === $testUrl, $testUrl . ' ' . json_encode($calls, JSON_UNESCAPED_UNICODE));

// 7. An update copies vpnbot/update over every reseller bot (install.sh, the reseller's own update
// button): the updated bot still shows the page, in its service view and after a delivery.
mb_sh('cd ' . escapeshellarg(mb_run() . '/vpnbot/update') . ' && find . -mindepth 1 -maxdepth 1 ! -name config.php ! -name product.json ! -name product_name.json ! -name data -exec cp -a {} '
    . escapeshellarg($dir . '/') . ' \\;');
mb_check('the reseller bot now runs the update copy', file_get_contents($dir . '/index.php') === file_get_contents(mb_run() . '/vpnbot/update/index.php'));
$calls = mb_post_update(['callback_query' => [
    'id' => (string) random_int(1, PHP_INT_MAX),
    'from' => mb_from($customer),
    'message' => ['message_id' => 57, 'chat' => ['id' => $customer, 'type' => 'private'], 'date' => time(), 'text' => 'x'],
    'chat_instance' => '1',
    'data' => 'product_' . $sold['id_invoice'],
]], '/vpnbot/' . $owner . $botUser . '/index.php', $secret);
$resold = [];
foreach ($calls as $call) {
    if ($call['token'] === $token && (string) ($call['params']['chat_id'] ?? '') === (string) $customer) {
        $resold = array_merge($resold, array_filter(mb_markup_buttons($call), fn($b) => isset($b['web_app'])));
    }
}
$resold = array_values($resold);
mb_check("an updated reseller bot's service view opens the page", count($resold) === 1 && $resold[0]['web_app']['url'] === $soldUrl, json_encode($calls, JSON_UNESCAPED_UNICODE));
$tester2 = 4103;
$resellerCall(['message' => ['message_id' => 2, 'from' => mb_from($tester2), 'chat' => ['id' => $tester2, 'type' => 'private'], 'date' => time(), 'text' => '/start']]);
mb_q('UPDATE user SET limit_usertest = 1 WHERE id = ?', [$tester2]);
$calls = $resellerCall(['callback_query' => [
    'id' => (string) random_int(1, PHP_INT_MAX),
    'from' => mb_from($tester2),
    'message' => ['message_id' => 58, 'chat' => ['id' => $tester2, 'type' => 'private'], 'date' => time(), 'text' => 'x'],
    'chat_instance' => '1',
    'data' => 'locationtest_' . mb_one('SELECT code_panel FROM marzban_panel LIMIT 1'),
]]);
$tested = [];
foreach ($calls as $call) {
    if ($call['token'] === $token && (string) ($call['params']['chat_id'] ?? '') === (string) $tester2) {
        $tested = array_merge($tested, array_filter(mb_markup_buttons($call), fn($b) => isset($b['web_app'])));
    }
}
mb_check("an updated reseller bot's test account comes with its page", count($tested) === 1, json_encode($calls, JSON_UNESCAPED_UNICODE));

// 8. The admin hides the panel's address (subvip: the bot serves /sub/ itself). The bot's /sub/
// gives the links only, not the page, so there is no page button: it would show the panel's host.
mb_q("UPDATE marzban_panel SET subvip = 'onsubvip' WHERE name_panel = 'Manifold DE'");
$vu = 9202;
$offset = mb_log_size();
$vinv = mb_buy($vu, $plan);
$calls = mb_calls_since($offset);
$panelHost = fn(array $calls) => array_values(array_filter(mb_buttons($calls, $vu), fn($b) => str_contains($b['text'], 'راهنمای اتصال') && str_contains((string) $b['data'], 'sub.example.com')));
mb_check('hidden panel address: the service was delivered', mb_contains(mb_texts($calls, $vu), (string) ($vinv['username'] ?? '-')), json_encode(mb_texts($calls, $vu), JSON_UNESCAPED_UNICODE));
mb_check('hidden panel address: no page button after the purchase', page_buttons($calls, $vu) === [] && $panelHost($calls) === [], json_encode(mb_buttons($calls, $vu), JSON_UNESCAPED_UNICODE));
$calls = mb_cb($vu, 'product_' . $vinv['id_invoice']);
mb_check('hidden panel address: no page button in the service view', page_buttons($calls, $vu) === [] && $panelHost($calls) === [], json_encode(mb_buttons($calls, $vu), JSON_UNESCAPED_UNICODE));

mb_done();
