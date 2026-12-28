<?php
// Manifold Bot: the admin's "growth centre", included from manifold/admin.php (so it runs
// in admin.php's scope and only for administrators). Its buttons use the callback prefix
// "mg:". A page lists settings of manifold/src/Growth.php: switches toggle in place,
// numbers and lists are typed in. Features with their own tools (ad links, statistics,
// audiences…) add pages through ManifoldGrowthAdmin::$extra.
//
// Returns true when it handled the update.

if (!isset($adminrulecheck) || ($adminrulecheck['rule'] ?? '') !== 'administrator') {
    return false;
}

if (!class_exists('ManifoldGrowthAdmin')) {
    final class ManifoldGrowthAdmin
    {
        /** page => [setting key => type]; types: bool, list, int, tiers, choice:<a>|<b> */
        public const PAGES = [
            'rem' => [
                'rem_on' => 'bool', 'rem_volume' => 'list', 'rem_days' => 'list',
                'end_on' => 'bool', 'end_again' => 'list', 'del_on' => 'bool', 'del_days' => 'int', 'del_buy' => 'bool',
                'winback_days' => 'list', 'winback_pct' => 'int', 'winback_hours' => 'int',
                'noconn_hours' => 'int',
            ],
            'test' => ['test_follow' => 'list', 'test_pct' => 'int', 'test_hours' => 'int'],
            'ref' => ['ref_mode' => 'choice:purchase|join', 'ref_both' => 'bool', 'ref_inviter' => 'int', 'ref_friend' => 'int', 'ref_renew_pct' => 'int'],
            'cash' => ['cashback_tiers' => 'tiers'],
            'outage' => ['outage_on' => 'bool', 'outage_min' => 'int', 'outage_extra' => 'int'],
            'sales' => ['renew_max_days' => 'int', 'renew_max_gb' => 'int', 'join_gift' => 'int', 'happ_btn' => 'bool'],
            'biz' => ['biz_on' => 'bool', 'biz_hours' => 'int'],
        ];

        /** Extra pages: page => [label key, callable(int $chatId, int $messageId, string $arg): bool]. */
        public static array $extra = [];

        /** Pages added by later features: page => fields (same shape as PAGES). */
        public static array $morePages = [];

        public static function pages(): array
        {
            return array_merge(self::PAGES, self::$morePages);
        }

        public static function home(): array
        {
            $rows = [];
            $row = [];
            foreach (array_keys(self::pages()) as $page) {
                $row[] = ['text' => ManifoldGrowth::t('page_' . $page), 'callback_data' => 'mg:p:' . $page];
                if (count($row) === 1) {
                    $rows[] = $row;
                    $row = [];
                }
            }
            foreach (self::$extra as $page => $def) {
                $rows[] = [['text' => ManifoldGrowth::t($def[0]), 'callback_data' => 'mg:x:' . $page]];
            }
            $rows[] = [['text' => ManifoldGrowth::t('btnBack'), 'callback_data' => 'mg:close']];
            return [ManifoldGrowth::t('adminTitle'), json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE)];
        }

        public static function value(string $key, string $type): string
        {
            $v = ManifoldGrowth::get($key);
            if ($type === 'bool') {
                return $v === '1' ? ManifoldGrowth::t('on') : ManifoldGrowth::t('off');
            }
            if (str_starts_with($type, 'choice:')) {
                return ManifoldGrowth::t('choice_' . $key . '_' . $v);
            }
            return $v === '' ? ManifoldGrowth::t('empty') : htmlspecialchars($v, ENT_NOQUOTES, 'UTF-8');
        }

        public static function page(string $page): ?array
        {
            $fields = self::pages()[$page] ?? null;
            if ($fields === null) {
                return null;
            }
            $lines = ['<b>' . ManifoldGrowth::t('page_' . $page) . '</b>', ''];
            $kb = [];
            foreach ($fields as $key => $type) {
                $lines[] = '▫️ ' . ManifoldGrowth::t('f_' . $key) . ': <b>' . self::value($key, $type) . '</b>';
                if ($type === 'bool') {
                    $kb[] = [['text' => (ManifoldGrowth::on($key) ? '✅ ' : '⬜️ ') . ManifoldGrowth::t('f_' . $key), 'callback_data' => 'mg:t:' . $key]];
                } elseif (str_starts_with($type, 'choice:')) {
                    $row = [];
                    foreach (explode('|', substr($type, 7)) as $option) {
                        $row[] = ['text' => (ManifoldGrowth::get($key) === $option ? '🔘 ' : '⚪️ ') . ManifoldGrowth::t('choice_' . $key . '_' . $option), 'callback_data' => 'mg:c:' . $key . ':' . $option];
                    }
                    $kb[] = $row;
                } else {
                    $kb[] = [['text' => '✏️ ' . ManifoldGrowth::t('f_' . $key), 'callback_data' => 'mg:e:' . $key]];
                }
            }
            $note = ManifoldGrowth::t('note_' . $page);
            if ($note !== 'note_' . $page) {
                $lines[] = '';
                $lines[] = $note;
            }
            $kb[] = [['text' => ManifoldGrowth::t('btnBack'), 'callback_data' => 'mg:h']];
            return [implode("\n", $lines), json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE)];
        }

        public static function pageOf(string $key): ?string
        {
            foreach (self::pages() as $page => $fields) {
                if (isset($fields[$key])) {
                    return $page;
                }
            }
            return null;
        }

        public static function typeOf(string $key): ?string
        {
            $page = self::pageOf($key);
            return $page === null ? null : self::pages()[$page][$key];
        }

        /** The stored form of a typed value, or null when it is not valid. */
        public static function parse(string $type, string $text): ?string
        {
            $text = trim(convertDigits($text));
            if ($type === 'list') {
                if ($text === '-' || $text === '0') {
                    return '';
                }
                $n = ManifoldGrowth::parseNumbers($text);
                return $n ? implode(',', array_map(fn($x) => rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.'), $n)) : null;
            }
            if ($type === 'int') {
                return preg_match('/^\d{1,9}$/', $text) ? (string) intval($text) : null;
            }
            if ($type === 'tiers') {
                if ($text === '-' || $text === '0') {
                    return '';
                }
                $parts = preg_split('/[\s,،]+/u', $text);
                foreach ($parts as $p) {
                    if (!preg_match('/^\d+:\d+(\.\d+)?$/', $p) || (int) $p < 1) {
                        return null;
                    }
                }
                return implode(',', $parts);
            }
            if ($type === 'text') {
                return $text === '-' ? '' : $text;
            }
            return null;
        }
    }
}

// Advertising links and customer statistics: pages with their own tools.
if (!isset(ManifoldGrowthAdmin::$extra['ads'])) {
    ManifoldGrowthAdmin::$extra['ads'] = ['page_ads', function (int $chat, int $msg, string $arg): bool {
        global $text, $backadmin, $keyboardadmin;
        $show = function (bool $edit) use ($chat, $msg) {
            $lines = ['<b>' . ManifoldGrowth::t('page_ads') . '</b>', '', ManifoldGrowth::t('adsHint')];
            $kb = [[['text' => ManifoldGrowth::t('btnAdNew'), 'callback_data' => 'mg:x:ads:new']]];
            foreach (ManifoldAdLinks::stats() as $row) {
                $lines[] = '';
                $lines[] = ManifoldGrowth::t('adLine', [
                    '{title}' => htmlspecialchars((string) $row['title'], ENT_NOQUOTES),
                    '{url}' => ManifoldAdLinks::url((string) $row['code']),
                    '{starts}' => number_format((int) $row['starts']),
                    '{users}' => number_format((int) $row['users']),
                    '{buyers}' => number_format((int) $row['buyers']),
                    '{sales}' => number_format((int) $row['sales']),
                    '{revenue}' => ManifoldGrowth::money((int) $row['revenue']),
                ]);
                $kb[] = [['text' => '🗑 ' . mb_substr((string) $row['title'], 0, 30), 'callback_data' => 'mg:x:ads:del:' . $row['code']]];
            }
            $kb[] = [['text' => ManifoldGrowth::t('btnBack'), 'callback_data' => 'mg:h']];
            $markup = json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE);
            $body = implode("\n", $lines);
            $edit ? Editmessagetext($chat, $msg, $body, $markup) : sendmessage($chat, $body, $markup, 'HTML');
        };
        if ($arg === 'new') {
            step('mgx_ads_title', $chat);
            sendmessage($chat, ManifoldGrowth::t('askAdTitle'), $backadmin, 'HTML');
            return true;
        }
        if ($arg === 'step:mgx_ads_title') {
            $title = trim((string) $text);
            if ($title === '' || mb_strlen($title) > 100) {
                sendmessage($chat, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
                return true;
            }
            $code = ManifoldAdLinks::create($title);
            step('home', $chat);
            sendmessage($chat, ManifoldGrowth::t('adCreated', ['{url}' => ManifoldAdLinks::url($code)]), $keyboardadmin, 'HTML');
            $show(false);
            return true;
        }
        if (strpos($arg, 'del:') === 0) {
            ManifoldAdLinks::delete(substr($arg, 4));
        }
        $show(true);
        return true;
    }];
    ManifoldGrowthAdmin::$extra['stats'] = ['page_stats', function (int $chat, int $msg, string $arg): bool {
        $back = [[['text' => ManifoldGrowth::t('btnBack'), 'callback_data' => $arg === '' ? 'mg:h' : 'mg:x:stats']]];
        if (in_array($arg, ['buy', 'charge', 'balance'], true)) {
            $lines = ['<b>' . ManifoldGrowth::t('top_' . $arg) . '</b>', ''];
            foreach (ManifoldStats::top($arg, 15) as $n => $row) {
                $lines[] = ManifoldGrowth::t('topLine', [
                    '{n}' => $n + 1,
                    '{id}' => $row['id'],
                    '{name}' => htmlspecialchars((string) ($row['username'] ?? ''), ENT_NOQUOTES),
                    '{total}' => ManifoldGrowth::money((int) $row['total']),
                    '{count}' => $arg === 'balance' ? '' : ManifoldGrowth::t('topCount', ['{c}' => (int) $row['n']]),
                ]);
            }
            if (count($lines) === 2) {
                $lines[] = ManifoldGrowth::t('empty');
            }
            Editmessagetext($chat, $msg, implode("\n", $lines), json_encode(['inline_keyboard' => $back], JSON_UNESCAPED_UNICODE));
            return true;
        }
        $fmt = function (array $s): string {
            return ManifoldGrowth::t('statsBlock', [
                '{users}' => number_format($s['users']),
                '{sales}' => number_format($s['sales']),
                '{revenue}' => ManifoldGrowth::money($s['revenue']),
                '{renewals}' => number_format($s['renewals']),
                '{tests}' => number_format($s['tests']),
                '{conv}' => $s['tests'] > 0 ? (string) round(100 * $s['testBuyers'] / $s['tests']) : '0',
            ]);
        };
        $body = '<b>' . ManifoldGrowth::t('page_stats') . "</b>\n\n" . ManifoldGrowth::t('statsToday') . "\n" . $fmt(ManifoldStats::summary(strtotime('today')))
            . "\n\n" . ManifoldGrowth::t('stats7') . "\n" . $fmt(ManifoldStats::summary(time() - 7 * 86400))
            . "\n\n" . ManifoldGrowth::t('stats30') . "\n" . $fmt(ManifoldStats::summary(time() - 30 * 86400));
        $kb = [
            [['text' => ManifoldGrowth::t('top_buy'), 'callback_data' => 'mg:x:stats:buy']],
            [['text' => ManifoldGrowth::t('top_charge'), 'callback_data' => 'mg:x:stats:charge'], ['text' => ManifoldGrowth::t('top_balance'), 'callback_data' => 'mg:x:stats:balance']],
        ];
        $kb[] = $back[0];
        Editmessagetext($chat, $msg, $body, json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE));
        return true;
    }];
}

// The admin's own payment gateways and display rules for all gateways.
if (!isset(ManifoldGrowthAdmin::$extra['gw'])) {
    ManifoldGrowthAdmin::$extra['gw'] = ['page_gw', function (int $chat, int $msg, string $arg): bool {
        global $text, $backadmin, $keyboardadmin, $textbotlang, $photoid, $fileid, $caption, $update;
        $labels = ['cart_to_offline' => 'cartToCart', 'plisio' => 'nowPayment', 'nowpayment' => 'cryptoPayment', 'digitaltron' => 'nowPaymentTron',
            'iranpay1' => 'iranPay2', 'iranpay2' => 'iranPay3', 'iranpay3' => 'iranPay1', 'iranpay4' => 'iranPay4', 'aqayepardakht' => 'aqayePardakht',
            'zarinpal' => 'zarinPal', 'variza' => 'variza', 'paymentnotverify' => 'paymentNotVerify', 'startelegrams' => 'starTelegram'];
        $ruleText = function (int $p, int $d): string {
            return ($p <= 0 && $d <= 0) ? ManifoldGrowth::t('gwRuleNone') : ManifoldGrowth::t('gwRule', ['{p}' => $p, '{d}' => $d]);
        };
        $list = function (bool $edit) use ($chat, $msg, $ruleText) {
            $lines = ['<b>' . ManifoldGrowth::t('page_gw') . '</b>', '', ManifoldGrowth::t('gwHint')];
            $kb = [];
            foreach (ManifoldGateways::all() as $g) {
                $lines[] = '';
                $lines[] = ManifoldGrowth::t('gwLine', [
                    '{on}' => (int) $g['enabled'] === 1 ? '✅' : '⬜️',
                    '{name}' => htmlspecialchars((string) $g['name'], ENT_NOQUOTES),
                    '{min}' => ManifoldGrowth::money((int) $g['min_amount']),
                    '{max}' => (int) $g['max_amount'] > 0 ? ManifoldGrowth::money((int) $g['max_amount']) : '∞',
                    '{cb}' => (int) $g['cashback'],
                    '{rule}' => $ruleText((int) $g['min_pay'], (int) $g['min_days']),
                    '{media}' => $g['media_type'] !== 'none' && $g['media_id'] !== '' ? '📎' : '',
                ]);
                $kb[] = [
                    ['text' => ((int) $g['enabled'] === 1 ? '✅ ' : '⬜️ ') . mb_substr((string) $g['name'], 0, 20), 'callback_data' => 'mg:x:gw:t:' . $g['id']],
                    ['text' => '⚙️', 'callback_data' => 'mg:x:gw:s:' . $g['id']],
                    ['text' => '📝', 'callback_data' => 'mg:x:gw:i:' . $g['id']],
                    ['text' => '🗑', 'callback_data' => 'mg:x:gw:d:' . $g['id']],
                ];
            }
            $kb[] = [['text' => ManifoldGrowth::t('btnGwNew'), 'callback_data' => 'mg:x:gw:new']];
            $kb[] = [['text' => ManifoldGrowth::t('btnGwRules'), 'callback_data' => 'mg:x:gw:rules']];
            $kb[] = [['text' => ManifoldGrowth::t('btnBack'), 'callback_data' => 'mg:h']];
            $body = implode("\n", $lines);
            $markup = json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE);
            $edit ? Editmessagetext($chat, $msg, $body, $markup) : sendmessage($chat, $body, $markup, 'HTML');
        };
        $rules = function (bool $edit) use ($chat, $msg, $labels, $ruleText, $textbotlang) {
            $kb = [];
            foreach ($labels as $key => $label) {
                [$p, $d] = ManifoldGateways::rule($key);
                $kb[] = [['text' => ($textbotlang['textbot'][$label] ?? $key) . ' · ' . strip_tags($ruleText($p, $d)), 'callback_data' => 'mg:x:gw:r:' . $key]];
            }
            $kb[] = [['text' => ManifoldGrowth::t('btnBack'), 'callback_data' => 'mg:x:gw']];
            $body = '<b>' . ManifoldGrowth::t('btnGwRules') . "</b>\n\n" . ManifoldGrowth::t('gwRulesHint');
            $markup = json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE);
            $edit ? Editmessagetext($chat, $msg, $body, $markup) : sendmessage($chat, $body, $markup, 'HTML');
        };
        $done = function () use ($chat, $keyboardadmin) {
            step('home', $chat);
            sendmessage($chat, ManifoldGrowth::t('pageSaved'), $keyboardadmin, 'HTML');
        };
        // Steps.
        if ($arg === 'step:mgx_gw_name') {
            $name = trim((string) $text);
            if ($name === '' || mb_strlen($name) > 60) {
                sendmessage($chat, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
                return true;
            }
            $id = ManifoldGateways::create($name);
            step('mgx_gw_i_' . $id, $chat);
            sendmessage($chat, ManifoldGrowth::t('askGwInstructions'), $backadmin, 'HTML');
            return true;
        }
        if (preg_match('/^step:mgx_gw_i_(\d+)$/', $arg, $m)) {
            $fields = null;
            if (!empty($update['message']['photo'])) {
                $fields = ['media_type' => 'photo', 'media_id' => (string) $photoid, 'instructions' => (string) $caption];
            } elseif (!empty($update['message']['document'])) {
                $fields = ['media_type' => 'document', 'media_id' => (string) $fileid, 'instructions' => (string) $caption];
            } elseif (trim((string) $text) !== '') {
                $fields = ['media_type' => 'none', 'media_id' => '', 'instructions' => trim((string) ($update['message']['text'] ?? $text))];
            }
            if ($fields === null) {
                sendmessage($chat, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
                return true;
            }
            ManifoldGateways::update((int) $m[1], $fields);
            $g = ManifoldGateways::find((int) $m[1]);
            if ($g !== null && (int) $g['enabled'] === 0 && (int) $g['created_at'] > time() - 3600 && (int) $g['min_amount'] === 0 && (int) $g['max_amount'] === 0) {
                step('mgx_gw_s_' . $m[1], $chat);
                sendmessage($chat, ManifoldGrowth::t('askGwSettings', ['{value}' => '0,0,0,0,0']), $backadmin, 'HTML');
                return true;
            }
            $done();
            $list(false);
            return true;
        }
        if (preg_match('/^step:mgx_gw_s_(\d+)$/', $arg, $m)) {
            $parts = array_map('trim', explode(',', convertDigits((string) $text)));
            if (count($parts) !== 5 || array_filter($parts, fn($p) => !preg_match('/^\d{1,12}$/', $p))) {
                sendmessage($chat, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
                return true;
            }
            [$min, $max, $cb, $mp, $md] = array_map('intval', $parts);
            if (($max > 0 && $max < $min) || $cb > 100) {
                sendmessage($chat, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
                return true;
            }
            $g = ManifoldGateways::find((int) $m[1]);
            $fields = ['min_amount' => $min, 'max_amount' => $max, 'cashback' => $cb, 'min_pay' => $mp, 'min_days' => $md];
            if ($g !== null && (int) $g['enabled'] === 0 && (int) $g['created_at'] > time() - 3600) {
                $fields['enabled'] = 1;
            }
            ManifoldGateways::update((int) $m[1], $fields);
            $done();
            $list(false);
            return true;
        }
        if (preg_match('/^step:mgx_gw_r_(\w+)$/', $arg, $m)) {
            $parts = array_map('trim', explode(',', convertDigits((string) $text)));
            if (count($parts) !== 2 || array_filter($parts, fn($p) => !preg_match('/^\d{1,6}$/', $p)) || !isset($labels[$m[1]])) {
                sendmessage($chat, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
                return true;
            }
            ManifoldGateways::setRule($m[1], (int) $parts[0], (int) $parts[1]);
            $done();
            $rules(false);
            return true;
        }
        // Buttons.
        if ($arg === 'new') {
            step('mgx_gw_name', $chat);
            sendmessage($chat, ManifoldGrowth::t('askGwName'), $backadmin, 'HTML');
            return true;
        }
        if ($arg === 'rules') {
            $rules(true);
            return true;
        }
        if (preg_match('/^r:(\w+)$/', $arg, $m) && isset($labels[$m[1]])) {
            [$p, $d] = ManifoldGateways::rule($m[1]);
            step('mgx_gw_r_' . $m[1], $chat);
            sendmessage($chat, ManifoldGrowth::t('askGwRule', ['{value}' => $p . ',' . $d]), $backadmin, 'HTML');
            return true;
        }
        if (preg_match('/^([tsid]):(\d+)$/', $arg, $m) && ($g = ManifoldGateways::find((int) $m[2])) !== null) {
            if ($m[1] === 't') {
                ManifoldGateways::update((int) $g['id'], ['enabled' => (int) $g['enabled'] === 1 ? 0 : 1]);
            } elseif ($m[1] === 'd') {
                ManifoldGateways::delete((int) $g['id']);
            } elseif ($m[1] === 's') {
                step('mgx_gw_s_' . $g['id'], $chat);
                sendmessage($chat, ManifoldGrowth::t('askGwSettings', ['{value}' => implode(',', [(int) $g['min_amount'], (int) $g['max_amount'], (int) $g['cashback'], (int) $g['min_pay'], (int) $g['min_days']])]), $backadmin, 'HTML');
                return true;
            } else {
                step('mgx_gw_i_' . $g['id'], $chat);
                sendmessage($chat, ManifoldGrowth::t('askGwInstructions'), $backadmin, 'HTML');
                return true;
            }
        }
        $list(true);
        return true;
    }];
}

// A proxy for reaching each Manifold panel.
if (!isset(ManifoldGrowthAdmin::$extra['proxy'])) {
    ManifoldGrowthAdmin::$extra['proxy'] = ['page_proxy', function (int $chat, int $msg, string $arg): bool {
        global $pdo, $text, $backadmin, $keyboardadmin;
        $proxies = json_decode(ManifoldGrowth::get('panel_proxy'), true);
        $proxies = is_array($proxies) ? $proxies : [];
        $panels = $pdo->query("SELECT code_panel, name_panel FROM marzban_panel WHERE type = 'manifold' ORDER BY display_order, id")->fetchAll(PDO::FETCH_ASSOC);
        $names = array_column($panels, 'name_panel', 'code_panel');
        if (preg_match('/^step:mgx_proxy_(\w+)$/', $arg, $m) && isset($names[$m[1]])) {
            $value = trim((string) $text);
            if ($value === '-' || $value === '0') {
                unset($proxies[$m[1]]);
            } elseif (preg_match('~^(socks5h?|socks4|https?)://[^\s/]+:\d{1,5}$~i', $value)) {
                $proxies[$m[1]] = $value;
            } else {
                sendmessage($chat, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
                return true;
            }
            ManifoldGrowth::set('panel_proxy', json_encode((object) $proxies, JSON_UNESCAPED_SLASHES));
            step('home', $chat);
            sendmessage($chat, ManifoldGrowth::t('pageSaved'), $keyboardadmin, 'HTML');
            $arg = '';
            $msg = 0;
        }
        if (preg_match('/^p:(\w+)$/', $arg, $m) && isset($names[$m[1]])) {
            step('mgx_proxy_' . $m[1], $chat);
            sendmessage($chat, ManifoldGrowth::t('askProxy', ['{panel}' => htmlspecialchars((string) $names[$m[1]], ENT_NOQUOTES)]), $backadmin, 'HTML');
            return true;
        }
        $lines = ['<b>' . ManifoldGrowth::t('page_proxy') . '</b>', '', ManifoldGrowth::t('proxyHint'), ''];
        $kb = [];
        foreach ($panels as $p) {
            $proxy = (string) ($proxies[$p['code_panel']] ?? '');
            $lines[] = ManifoldGrowth::t('proxyLine', [
                '{panel}' => htmlspecialchars((string) $p['name_panel'], ENT_NOQUOTES),
                '{proxy}' => $proxy === '' ? ManifoldGrowth::t('proxyNone') : '<code>' . htmlspecialchars(preg_replace('~//[^@/]*@~', '//***@', $proxy), ENT_NOQUOTES) . '</code>',
            ]);
            $kb[] = [['text' => '✏️ ' . mb_substr((string) $p['name_panel'], 0, 30), 'callback_data' => 'mg:x:proxy:p:' . $p['code_panel']]];
        }
        $kb[] = [['text' => ManifoldGrowth::t('btnBack'), 'callback_data' => 'mg:h']];
        $body = implode("\n", $lines);
        $markup = json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE);
        $msg > 0 ? Editmessagetext($chat, $msg, $body, $markup) : sendmessage($chat, $body, $markup, 'HTML');
        return true;
    }];
}

$mgAnswer = function (string $toast = '') use ($callback_query_id) {
    if (!empty($callback_query_id)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => $toast]);
    }
};

// The admin menu button.
if ($text !== '' && $text === ($textbotlang['keyboard']['mgCenter'] ?? null)) {
    [$t, $m] = ManifoldGrowthAdmin::home();
    sendmessage($from_id, $t, $m, 'HTML');
    return true;
}

// A typed value for a setting.
if (($user['step'] ?? '') === 'mg_input') {
    $state = mf_state_get($from_id) ?? [];
    $key = (string) ($state['mg'] ?? '');
    $type = ManifoldGrowthAdmin::typeOf($key);
    if ($type === null) {
        step('home', $from_id);
        mf_state_set($from_id, null);
        return false;
    }
    $value = ManifoldGrowthAdmin::parse($type, (string) $text);
    if ($value === null) {
        sendmessage($from_id, ManifoldGrowth::t('badValue'), $backadmin, 'HTML');
        return true;
    }
    ManifoldGrowth::set($key, $value);
    step('home', $from_id);
    mf_state_set($from_id, null);
    sendmessage($from_id, ManifoldGrowth::t('pageSaved'), $keyboardadmin, 'HTML');
    [$t, $m] = ManifoldGrowthAdmin::page((string) ManifoldGrowthAdmin::pageOf($key));
    sendmessage($from_id, $t, $m, 'HTML');
    return true;
}

// Steps of extra pages (ad links, audiences…): "mgx_<page>_…" is handed to that page.
if (preg_match('/^mgx_([a-z]+)/', (string) ($user['step'] ?? ''), $mgStep) && isset(ManifoldGrowthAdmin::$extra[$mgStep[1]])) {
    return (bool) (ManifoldGrowthAdmin::$extra[$mgStep[1]][1])((int) $from_id, (int) $message_id, 'step:' . $user['step']);
}

if (!is_string($datain) || strpos($datain, 'mg:') !== 0) {
    return false;
}
$mgParts = explode(':', $datain, 4);
$mgAction = $mgParts[1] ?? '';
$mgArg = $mgParts[2] ?? '';

if ($mgAction === 'close') {
    $mgAnswer();
    deletemessage($from_id, $message_id);
    return true;
}
if ($mgAction === 'h') {
    $mgAnswer();
    [$t, $m] = ManifoldGrowthAdmin::home();
    Editmessagetext($from_id, $message_id, $t, $m);
    return true;
}
if ($mgAction === 'p') {
    $mgAnswer();
    $page = ManifoldGrowthAdmin::page($mgArg);
    if ($page !== null) {
        Editmessagetext($from_id, $message_id, $page[0], $page[1]);
    }
    return true;
}
if ($mgAction === 't' && ManifoldGrowthAdmin::typeOf($mgArg) === 'bool') {
    ManifoldGrowth::set($mgArg, ManifoldGrowth::on($mgArg) ? '0' : '1');
    $mgAnswer(ManifoldGrowth::t('pageSaved'));
    [$t, $m] = ManifoldGrowthAdmin::page((string) ManifoldGrowthAdmin::pageOf($mgArg));
    Editmessagetext($from_id, $message_id, $t, $m);
    return true;
}
if ($mgAction === 'c' && str_starts_with((string) ManifoldGrowthAdmin::typeOf($mgArg), 'choice:')) {
    $option = $mgParts[3] ?? '';
    if (in_array($option, explode('|', substr((string) ManifoldGrowthAdmin::typeOf($mgArg), 7)), true)) {
        ManifoldGrowth::set($mgArg, $option);
    }
    $mgAnswer(ManifoldGrowth::t('pageSaved'));
    [$t, $m] = ManifoldGrowthAdmin::page((string) ManifoldGrowthAdmin::pageOf($mgArg));
    Editmessagetext($from_id, $message_id, $t, $m);
    return true;
}
if ($mgAction === 'e' && ManifoldGrowthAdmin::typeOf($mgArg) !== null) {
    $mgAnswer();
    mf_state_set($from_id, ['mg' => $mgArg]);
    step('mg_input', $from_id);
    sendmessage($from_id, ManifoldGrowth::t('askValue', [
        '{label}' => ManifoldGrowth::t('f_' . $mgArg),
        '{hint}' => ManifoldGrowth::t('h_' . $mgArg),
        '{value}' => ManifoldGrowth::get($mgArg) === '' ? ManifoldGrowth::t('empty') : htmlspecialchars(ManifoldGrowth::get($mgArg), ENT_NOQUOTES, 'UTF-8'),
    ]), $backadmin, 'HTML');
    return true;
}
if ($mgAction === 'x' && isset(ManifoldGrowthAdmin::$extra[$mgArg])) {
    $mgAnswer();
    return (bool) (ManifoldGrowthAdmin::$extra[$mgArg][1])((int) $from_id, (int) $message_id, (string) ($mgParts[3] ?? ''));
}
$mgAnswer();
return true;
