<?php
// Manifold Bot: the admin's "growth centre", included from manifold/admin.php (so it runs
// in admin.php's scope and only for administrators). Its buttons use the callback prefix
// "mg:". A page lists settings of manifold/src/Growth.php: switches toggle in place,
// numbers and lists are typed in. Features with their own tools (ad links, statistics,
// audiences…) add pages through ManifoldGrowthAdmin::$extra.
//
// Returns true when it handled the update.

if (!class_exists('ManifoldGrowthAdmin')) {
    final class ManifoldGrowthAdmin
    {
        /** page => [setting key => type]; types: bool, list, int, tiers, choice:<a>|<b> */
        public const PAGES = [
            'rem' => [
                'rem_on' => 'bool', 'rem_volume' => 'list', 'rem_days' => 'list',
                'end_on' => 'bool', 'end_again' => 'list', 'del_buy' => 'bool',
                'winback_days' => 'list', 'winback_pct' => 'int', 'winback_hours' => 'int',
                'noconn_hours' => 'int',
            ],
            'test' => ['test_follow' => 'list', 'test_pct' => 'int', 'test_hours' => 'int'],
            'ref' => ['ref_mode' => 'choice:purchase|join', 'ref_both' => 'bool', 'ref_inviter' => 'int', 'ref_friend' => 'int', 'ref_renew_pct' => 'int'],
            'cash' => ['cashback_tiers' => 'tiers'],
            'outage' => ['outage_on' => 'bool', 'outage_min' => 'int', 'outage_extra' => 'int'],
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
