<?php
// Manifold Bot: the admin pages for Manifold panels, included from admin.php.
//
// Returns true when it handled the update, so admin.php stops there. Its buttons use the
// callback prefix "mf:"; a page is either a panel's defaults ("pn", ref = code_panel) or a
// product's own settings ("pr", ref = "<product id>.<code_panel>").
//
// Runs in admin.php's scope: $text, $datain, $from_id, $message_id, $user, $textbotlang,
// $adminrulecheck and $backadmin are its variables.

if (($adminrulecheck['rule'] ?? '') !== 'administrator') {
    return false;
}

if (!function_exists('mf_t')) {
    function mf_t(string $key, array $vars = []): string
    {
        global $textbotlang;
        $node = $textbotlang['manifold']['admin'] ?? [];
        $text = is_array($node) && isset($node[$key]) && is_string($node[$key]) ? $node[$key] : $key;
        return strtr($text, $vars);
    }

    function mf_h(string $value): string
    {
        return htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8');
    }

    /** @return array{scope: string, ref: string, panel: array, product: ?array, label: string}|null */
    function mf_context(string $scope, string $ref): ?array
    {
        if ($scope === 'pn') {
            $panel = select('marzban_panel', '*', 'code_panel', $ref, 'select');
            if (!is_array($panel)) {
                return null;
            }
            return ['scope' => $scope, 'ref' => $ref, 'panel' => $panel, 'product' => null, 'label' => mf_t('pagePanel', ['{panel}' => mf_h($panel['name_panel'])])];
        }
        if ($scope === 'pr' && preg_match('/^(\d+)\.(\w+)$/', $ref, $m)) {
            $product = select('product', '*', 'id', $m[1], 'select');
            $panel = select('marzban_panel', '*', 'code_panel', $m[2], 'select');
            if (!is_array($product) || !is_array($panel)) {
                return null;
            }
            return ['scope' => $scope, 'ref' => $ref, 'panel' => $panel, 'product' => $product, 'label' => mf_t('pageProduct', ['{product}' => mf_h($product['name_product']), '{panel}' => mf_h($panel['name_panel'])])];
        }
        return null;
    }

    /** Settings stored for this page (what it changes), and what they add up to. */
    function mf_settings(array $ctx): array
    {
        if ($ctx['scope'] === 'pn') {
            $own = ManifoldProfile::stored('panel', (string) $ctx['panel']['code_panel']) ?? [];
            return [$own, ManifoldProfile::forPanel($ctx['panel'])];
        }
        $own = ManifoldProfile::stored('product', (string) $ctx['product']['code_product']);
        return [$own, ManifoldProfile::effective($ctx['panel'], $ctx['product'])];
    }

    function mf_store(array $ctx, array $own): void
    {
        if ($ctx['scope'] === 'pn') {
            ManifoldProfile::save('panel', (string) $ctx['panel']['code_panel'], $own);
        } else {
            ManifoldProfile::save('product', (string) $ctx['product']['code_product'], $own);
        }
    }

    function mf_live(array $panel): array
    {
        static $cache = [];
        $key = (string) $panel['code_panel'];
        if (!isset($cache[$key])) {
            $api = new ManifoldApi($panel);
            $inb = $api->inbounds();
            $loc = $api->locations();
            $cache[$key] = [
                'ok' => $inb['ok'],
                'msg' => $inb['msg'],
                'inbounds' => $inb['ok'] && is_array($inb['obj']) ? $inb['obj'] : [],
                'locations' => $loc['ok'] && is_array($loc['obj']) ? $loc['obj'] : [],
            ];
        }
        return $cache[$key];
    }

    function mf_on(bool $on): string
    {
        return $on ? '✅' : '⬜️';
    }

    function mf_limit(int $n, string $unit = ''): string
    {
        return $n > 0 ? $n . $unit : mf_t('noLimit');
    }

    function mf_page(array $ctx): array
    {
        [$own, $p] = mf_settings($ctx);
        $live = mf_live($ctx['panel']);
        $sc = $ctx['scope'];
        $ref = $ctx['ref'];
        $cb = fn(string $action, string $arg = '') => "mf:$action:$sc:$ref" . ($arg !== '' ? ":$arg" : '');

        $locNames = [];
        foreach ($live['locations'] as $loc) {
            if (in_array(intval($loc['id']), $p['locations'], true)) {
                $locNames[] = $loc['name'];
            }
        }
        $inboundIds = $live['ok'] ? ManifoldProfile::resolveInbounds($p, $live['inbounds'], $live['locations']) : [];
        $byKind = ManifoldProfile::countByKind($inboundIds, $live['inbounds']);
        $d = $p['deliver'];
        $lines = [];
        $lines[] = mf_t('title');
        $lines[] = $ctx['label'];
        if ($sc === 'pr') {
            $lines[] = $own === null ? mf_t('productInherits') : mf_t('productOwn');
        }
        $lines[] = '';
        $lines[] = mf_t('lineLocations', ['{v}' => $p['locations'] ? mf_h(implode('، ', $locNames ?: array_map('strval', $p['locations']))) : mf_t('all')]);
        $kinds = [];
        foreach (array_keys(ManifoldProfile::KINDS) as $kind) {
            $kinds[] = mf_on(ManifoldProfile::hasKind($p, $kind)) . ' ' . mf_t('kind_' . $kind);
        }
        $lines[] = mf_t('linePlan', ['{v}' => implode(' · ', $kinds)]);
        // Protocols picked one by one (not whole families): the ones the panel has.
        $present = array_values(array_unique(array_map(fn($i) => (string) ($i['protocol'] ?? ''), $live['inbounds'])));
        $picked = array_values(array_intersect($p['protocols'], $present));
        $wholeFamilies = true;
        foreach (ManifoldProfile::KINDS as $family) {
            $have = array_intersect($family, $present);
            $on = array_intersect($have, $p['protocols']);
            if ($on && count($on) !== count($have)) {
                $wholeFamilies = false;
            }
        }
        if ($p['protocols'] && !$p['inbounds'] && !$wholeFamilies && $picked) {
            $lines[] = mf_t('lineProtocols', ['{v}' => implode('، ', array_map('mf_protocol', $picked))]);
        }
        if ($p['inbounds']) {
            $lines[] = mf_t('lineInbounds', ['{v}' => implode('، ', $p['inbounds'])]);
        }
        if (!$live['ok']) {
            $lines[] = mf_t('panelError', ['{msg}' => mf_h($live['msg'])]);
        } elseif (!$inboundIds) {
            $lines[] = mf_t('resolvedNone');
        } else {
            $parts = [];
            foreach ($byKind as $kind => $n) {
                if ($n > 0) {
                    $parts[] = mf_t('kind_' . $kind) . ' ' . $n;
                }
            }
            $lines[] = mf_t('resolved', ['{n}' => count($inboundIds), '{kinds}' => implode(' · ', $parts)]);
            // What the plan is meant to give but cannot, so a missing file is seen here and
            // not by a customer.
            $deliverOf = ['wireguard' => !empty($d['wireguard']), 'openvpn' => !empty($d['openvpn']), 'l2tp' => !empty($d['l2tp']), 'xray' => !empty($d['sub']) || !empty($d['links']) || !empty($d['app'])];
            foreach ($byKind as $kind => $n) {
                if (!$p['inbounds'] && ManifoldProfile::hasKind($p, $kind) && $n === 0) {
                    $lines[] = mf_t('warnNoInbound', ['{kind}' => mf_t('kind_' . $kind)]);
                } elseif ($n > 0 && !$deliverOf[$kind]) {
                    $lines[] = mf_t('warnNotDelivered', ['{kind}' => mf_t('kind_' . $kind)]);
                }
            }
        }
        $lines[] = '';
        $lines[] = mf_t('lineAccounts', ['{v}' => $p['accounts']]);
        $lines[] = mf_t('lineVolume', ['{v}' => mf_t($p['volume_mode'] === 'split' ? 'volumeSplit' : 'volumeEach')]);
        $lines[] = mf_t('lineIp', ['{v}' => mf_limit($p['ip_limit'])]);
        $lines[] = mf_t('lineUser', ['{v}' => mf_limit($p['user_limit'])]);
        $lines[] = mf_t('lineDevice', ['{v}' => mf_limit($p['device_limit'])]);
        $lines[] = mf_t('lineSpeed', ['{v}' => mf_limit($p['speed_limit'], ' Mbps')]);
        $lines[] = mf_t('lineGroup', ['{v}' => $p['group'] !== '' ? mf_h($p['group']) : mf_t('none')]);
        $primaryName = mf_t('primaryFirst');
        foreach ($live['locations'] as $loc) {
            if (intval($loc['id']) === intval($p['primary_location'])) {
                $primaryName = mf_h(trim(mf_flag((string) ($loc['countryCode'] ?? '')) . ' ' . $loc['name']));
            }
        }
        $lines[] = mf_t('linePrimary', ['{v}' => $primaryName]);
        $lines[] = mf_t('lineApp', ['{v}' => $p['app_name'] !== '' ? mf_h($p['app_name']) : mf_t('none')]);
        $lines[] = mf_t('lineAppUrl', ['{v}' => $p['app_url'] !== '' ? mf_h($p['app_url']) : mf_t('none')]);
        $lines[] = '';
        $lines[] = mf_t('deliverTitle');
        $chips = [];
        foreach (ManifoldProfile::DELIVERABLES as $k) {
            if (!empty($d[$k])) {
                $chips[] = mf_t('deliver_' . $k);
            }
        }
        $lines[] = $chips ? '✅ ' . implode('، ', $chips) : mf_t('none');

        $kb = [];
        // The plan's protocol families, switched on and off right here: a plan for
        // OpenVPN, L2TP and WireGuard only is V2Ray switched off.
        $kindRow = [];
        foreach (array_keys(ManifoldProfile::KINDS) as $kind) {
            $kindRow[] = ['text' => mf_on(ManifoldProfile::hasKind($p, $kind)) . ' ' . mf_t('kind_' . $kind), 'callback_data' => $cb('k', $kind)];
            if (count($kindRow) === 2) {
                $kb[] = $kindRow;
                $kindRow = [];
            }
        }
        $kb[] = [['text' => mf_t('btnLocations'), 'callback_data' => $cb('loc')], ['text' => mf_t('btnProtocols'), 'callback_data' => $cb('pro')]];
        $kb[] = [['text' => mf_t('btnInbounds'), 'callback_data' => $cb('inb')], ['text' => mf_t('btnPreview'), 'callback_data' => $cb('pv')]];
        $kb[] = [
            ['text' => mf_t('btnAccounts', ['{v}' => $p['accounts']]), 'callback_data' => $cb('n', 'accounts')],
            ['text' => mf_t($p['volume_mode'] === 'split' ? 'btnVolumeSplit' : 'btnVolumeEach'), 'callback_data' => $cb('t', 'volume_mode')],
        ];
        $kb[] = [
            ['text' => mf_t('btnIp', ['{v}' => $p['ip_limit']]), 'callback_data' => $cb('n', 'ip_limit')],
            ['text' => mf_t('btnUser', ['{v}' => $p['user_limit']]), 'callback_data' => $cb('n', 'user_limit')],
        ];
        $kb[] = [
            ['text' => mf_t('btnDevice', ['{v}' => $p['device_limit']]), 'callback_data' => $cb('n', 'device_limit')],
            ['text' => mf_t('btnSpeed', ['{v}' => $p['speed_limit']]), 'callback_data' => $cb('n', 'speed_limit')],
        ];
        $kb[] = [['text' => mf_t('btnGroup'), 'callback_data' => $cb('s', 'group')], ['text' => mf_t('btnApp'), 'callback_data' => $cb('s', 'app_name')]];
        $kb[] = [['text' => mf_t('btnAppUrl'), 'callback_data' => $cb('s', 'app_url')], ['text' => mf_t('btnPrimary'), 'callback_data' => $cb('plp')]];
        $row = [];
        foreach (ManifoldProfile::DELIVERABLES as $k) {
            $row[] = ['text' => mf_on(!empty($d[$k])) . ' ' . mf_t('deliver_' . $k), 'callback_data' => $cb('d', $k)];
            if (count($row) === 2) {
                $kb[] = $row;
                $row = [];
            }
        }
        if ($row) {
            $kb[] = $row;
        }
        $kb[] = [['text' => mf_t('btnTemplates'), 'callback_data' => 'mft:home']];
        if ($sc === 'pr' && $own !== null) {
            $kb[] = [['text' => mf_t('btnInherit'), 'callback_data' => $cb('inh')]];
        }
        $kb[] = [['text' => mf_t('btnClose'), 'callback_data' => 'mf:x']];
        return [implode("\n", $lines), json_encode(['inline_keyboard' => $kb])];
    }

    function mf_show(array $ctx, $chatId, $messageId = null): void
    {
        [$text, $markup] = mf_page($ctx);
        if ($messageId) {
            Editmessagetext($chatId, $messageId, $text, $markup);
        } else {
            sendmessage($chatId, $text, $markup, 'HTML');
        }
    }

    function mf_picker(array $ctx, string $kind): array
    {
        [, $p] = mf_settings($ctx);
        $live = mf_live($ctx['panel']);
        $sc = $ctx['scope'];
        $ref = $ctx['ref'];
        $kb = [];
        if ($kind === 'loc') {
            $text = mf_t('pickLocations');
            $kb[] = [['text' => mf_on(!$p['locations']) . ' ' . mf_t('all'), 'callback_data' => "mf:la:$sc:$ref"]];
            foreach ($live['locations'] as $loc) {
                $id = intval($loc['id']);
                $label = trim(($loc['countryCode'] ? mf_flag($loc['countryCode']) . ' ' : '') . $loc['name'] . ($loc['city'] ? ' · ' . $loc['city'] : ''));
                $kb[] = [['text' => mf_on(in_array($id, $p['locations'], true)) . ' ' . $label . ' (' . count((array) $loc['inboundIds']) . ')', 'callback_data' => "mf:lx:$sc:$ref:$id"]];
            }
            if (!$live['locations']) {
                $text .= "\n\n" . mf_t('noLocations');
            }
        } elseif ($kind === 'plp') {
            $text = mf_t('pickPrimary');
            $kb[] = [['text' => mf_on(intval($p['primary_location']) === 0) . ' ' . mf_t('primaryFirst'), 'callback_data' => "mf:pls:$sc:$ref:0"]];
            foreach ($live['locations'] as $loc) {
                $id = intval($loc['id']);
                $label = trim(mf_flag((string) ($loc['countryCode'] ?? '')) . ' ' . $loc['name'] . ($loc['city'] ? ' · ' . $loc['city'] : ''));
                $kb[] = [['text' => mf_on(intval($p['primary_location']) === $id) . ' ' . $label, 'callback_data' => "mf:pls:$sc:$ref:$id"]];
            }
        } elseif ($kind === 'pro') {
            $text = mf_t('pickProtocols');
            $present = [];
            foreach ($live['inbounds'] as $inbound) {
                if (in_array($inbound['protocol'], ManifoldProfile::PROTOCOLS, true)) {
                    $present[$inbound['protocol']] = ($present[$inbound['protocol']] ?? 0) + 1;
                }
            }
            $row = [];
            foreach (array_keys(ManifoldProfile::KINDS) as $kind) {
                $row[] = ['text' => mf_on(ManifoldProfile::hasKind($p, $kind)) . ' ' . mf_t('kind_' . $kind), 'callback_data' => "mf:pk:$sc:$ref:$kind"];
                if (count($row) === 2) {
                    $kb[] = $row;
                    $row = [];
                }
            }
            $kb[] = [['text' => mf_t('btnOnlyVpn'), 'callback_data' => "mf:po:$sc:$ref:vpn"], ['text' => mf_t('btnOnlyXray'), 'callback_data' => "mf:po:$sc:$ref:xray"]];
            $kb[] = [['text' => mf_on(!$p['protocols']) . ' ' . mf_t('allProtocols'), 'callback_data' => "mf:pa:$sc:$ref"]];
            $selected = ManifoldProfile::selectedProtocols($p);
            $row = [];
            foreach ($present as $proto => $n) {
                $row[] = ['text' => mf_on(in_array($proto, $selected, true)) . ' ' . mf_protocol($proto) . " ($n)", 'callback_data' => "mf:px:$sc:$ref:$proto"];
                if (count($row) === 2) {
                    $kb[] = $row;
                    $row = [];
                }
            }
            if ($row) {
                $kb[] = $row;
            }
        } else {
            $text = mf_t('pickInbounds');
            $kb[] = [['text' => mf_on(!$p['inbounds']) . ' ' . mf_t('autoLong'), 'callback_data' => "mf:ia:$sc:$ref"]];
            foreach ($live['inbounds'] as $inbound) {
                if (!in_array($inbound['protocol'], ManifoldProfile::PROTOCOLS, true)) {
                    continue;
                }
                $id = intval($inbound['id']);
                $label = "#$id " . ($inbound['remark'] ?: $inbound['tag']) . ' · ' . mf_protocol($inbound['protocol']) . ':' . $inbound['port'] . (empty($inbound['enable']) ? ' ⏸' : '');
                $kb[] = [['text' => mf_on(in_array($id, $p['inbounds'], true)) . ' ' . $label, 'callback_data' => "mf:ix:$sc:$ref:$id"]];
            }
        }
        if (!$live['ok']) {
            $text .= "\n\n" . mf_t('panelError', ['{msg}' => mf_h($live['msg'])]);
        }
        $kb[] = [['text' => mf_t('btnBack'), 'callback_data' => "mf:p:$sc:$ref"]];
        return [$text, json_encode(['inline_keyboard' => $kb])];
    }

    function mf_preview(array $ctx): array
    {
        [, $p] = mf_settings($ctx);
        $live = mf_live($ctx['panel']);
        $ids = $live['ok'] ? ManifoldProfile::resolveInbounds($p, $live['inbounds'], $live['locations']) : [];
        $byId = [];
        foreach ($live['inbounds'] as $inbound) {
            $byId[intval($inbound['id'])] = $inbound;
        }
        $locOf = [];
        foreach ($live['locations'] as $loc) {
            foreach ((array) $loc['inboundIds'] as $id) {
                $locOf[intval($id)] = $loc['name'];
            }
        }
        $lines = [mf_t('previewTitle', ['{accounts}' => $p['accounts']])];
        if (!$live['ok']) {
            $lines[] = mf_t('panelError', ['{msg}' => mf_h($live['msg'])]);
        } elseif (!$ids) {
            $lines[] = mf_t('resolvedNone');
        }
        foreach ($ids as $id) {
            $in = $byId[$id];
            $lines[] = '• #' . $id . ' ' . mf_h($in['remark'] ?: $in['tag']) . ' · ' . mf_protocol($in['protocol']) . ':' . $in['port'] . (isset($locOf[$id]) ? ' · 📍' . mf_h($locOf[$id]) : '');
        }
        $lines[] = '';
        $lines[] = mf_t('previewVolume', ['{v}' => mf_t($p['volume_mode'] === 'split' ? 'volumeSplit' : 'volumeEach')]);
        $kb = [[['text' => mf_t('btnBack'), 'callback_data' => "mf:p:{$ctx['scope']}:{$ctx['ref']}"]]];
        return [implode("\n", $lines), json_encode(['inline_keyboard' => $kb])];
    }

    function mf_protocol(string $proto): string
    {
        return [
            'vless' => 'VLESS', 'vmess' => 'VMess', 'trojan' => 'Trojan', 'shadowsocks' => 'Shadowsocks',
            'hysteria' => 'Hysteria', 'tuic' => 'TUIC', 'wireguard' => 'WireGuard', 'openvpn' => 'OpenVPN',
            'l2tp' => 'L2TP', 'mtproto' => 'MTProto', 'amneziawg' => 'AmneziaWG',
        ][$proto] ?? $proto;
    }

    function mf_flag(string $cc): string
    {
        $cc = strtoupper($cc);
        if (!preg_match('/^[A-Z]{2}$/', $cc)) {
            return '';
        }
        return mb_chr(0x1F1E6 + ord($cc[0]) - 65) . mb_chr(0x1F1E6 + ord($cc[1]) - 65);
    }

    function mf_state_get($fromId): ?array
    {
        $raw = config_get('mfstate', (string) $fromId);
        $state = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($state) ? $state : null;
    }

    function mf_state_set($fromId, ?array $state): void
    {
        config_set('mfstate', (string) $fromId, $state === null ? '' : json_encode($state, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Before a panel address is saved: false when the bot can go on with it. Otherwise the
     * admin is asked to confirm the certificate it shows, and this step waits for that.
     */
    function mf_tls_ask(string $url, $fromId, string $step): bool
    {
        $ask = ManifoldTls::ask($url);
        config_set('mfstate', $fromId . '.tls', $ask === null ? '' : ['step' => $step, 'text' => $url]);
        if ($ask === null) {
            return false;
        }
        sendmessage($fromId, $ask['text'], $ask['keyboard'], 'HTML');
        return true;
    }

    /** A short summary for an admin who has just added a Manifold panel. */
    function mf_after_add(array $panel, $chatId): void
    {
        $live = mf_live($panel);
        $count = 0;
        $protos = [];
        foreach ($live['inbounds'] as $inbound) {
            if (in_array($inbound['protocol'], ManifoldProfile::PROTOCOLS, true)) {
                $count++;
                $protos[mf_protocol($inbound['protocol'])] = true;
            }
        }
        $text = mf_t('addedSummary', [
            '{inbounds}' => $count,
            '{protocols}' => $protos ? implode('، ', array_keys($protos)) : mf_t('none'),
            '{locations}' => count($live['locations']),
        ]);
        $kb = json_encode(['inline_keyboard' => [[['text' => mf_t('btnOpenProfile'), 'callback_data' => 'mf:p:pn:' . $panel['code_panel']]]]]);
        sendmessage($chatId, $text, $kb, 'HTML');
    }
}

if (!function_exists('mf_look_page')) {
    function mf_look_page(): array
    {
        $settings = ManifoldEmojiTheme::settings();
        $map = ManifoldEmojiTheme::map($settings);
        $sample = implode(' ', array_slice(array_keys($map), 0, 24));
        $lines = [
            mf_t('lookTitle'),
            '',
            mf_t('lookPack', ['{pack}' => mf_h((string) ($settings['pack'] ?? '')) ?: mf_t('none'), '{n}' => count($map)]),
            $sample !== '' ? mf_t('lookSample', ['{emoji}' => $sample]) : mf_t('lookEmpty'),
            '',
            mf_on(ManifoldEmojiTheme::enabled('buttons', $settings)) . ' ' . mf_t('lookButtons'),
            mf_on(ManifoldEmojiTheme::enabled('messages', $settings)) . ' ' . mf_t('lookMessages'),
            mf_on(ManifoldEmojiTheme::enabled('styles', $settings)) . ' ' . mf_t('lookStyles'),
            '',
            mf_t('lookPremium'),
        ];
        $kb = [
            [['text' => mf_t('btnImportPack'), 'callback_data' => 'mfe:pack'], ['text' => mf_t('btnImportTelegram'), 'callback_data' => 'mfe:tg']],
            [['text' => mf_t('btnAddEmoji'), 'callback_data' => 'mfe:one'], ['text' => mf_t('btnClearEmoji'), 'callback_data' => 'mfe:clear']],
            [['text' => mf_on(ManifoldEmojiTheme::enabled('buttons', $settings)) . ' ' . mf_t('lookButtonsShort'), 'callback_data' => 'mfe:t:buttons'],
             ['text' => mf_on(ManifoldEmojiTheme::enabled('messages', $settings)) . ' ' . mf_t('lookMessagesShort'), 'callback_data' => 'mfe:t:messages']],
            [['text' => mf_on(ManifoldEmojiTheme::enabled('styles', $settings)) . ' ' . mf_t('lookStylesShort'), 'callback_data' => 'mfe:t:styles']],
            [['text' => mf_t('btnClose'), 'callback_data' => 'mf:x']],
        ];
        return [implode("\n", $lines), json_encode(['inline_keyboard' => $kb])];
    }
}

if (!function_exists('mf_tpl_page')) {
    function mf_tt(string $key, array $vars = []): string
    {
        global $textbotlang;
        $node = $textbotlang['manifold']['templates'] ?? [];
        $text = is_array($node) && isset($node[$key]) && is_string($node[$key]) ? $node[$key] : $key;
        return strtr($text, $vars);
    }

    /** Made-up values for every placeholder, already escaped like a delivery's. */
    function mf_tpl_sample_vars(): array
    {
        global $textbotlang, $domainhosts;
        $d = $textbotlang['manifold']['delivery'] ?? [];
        $open = ManifoldDelivery::appOpenUrl('https://sub.example.com/sub/8990d3b8af2e41dc', 'demo_1234', (string) ($domainhosts ?: 'bot.example.com'));
        return [
            '{title}' => (string) ($d['header'] ?? ''),
            '{product}' => mf_h(mf_tt('sampleProduct')),
            '{days}' => strtr((string) ($d['days'] ?? '{days}'), ['{days}' => '30']),
            '{volume}' => strtr((string) ($d['volumeGb'] ?? '{gb}'), ['{gb}' => '50']),
            '{location}' => 'Germany',
            '{n}' => '1',
            '{count}' => '2',
            '{username}' => '<code>demo_1234</code>',
            '{password}' => '<code>X7pQ2mLk9sTa4vBn</code>',
            '{remark}' => 'DE-demo_1234',
            '{location}' => '· 🇩🇪 Germany',
            '{protocol}' => 'OpenVPN',
            '{server}' => '<code>de.example.com</code>',
            '{psk}' => '<code>SharedKey123</code>',
            '{url}' => '<code>https://sub.example.com/sub/8990d3b8af2e41dc</code>',
            '{link}' => htmlspecialchars($open, ENT_QUOTES, 'UTF-8'),
            '{app}' => 'DT Connect',
            '{signin}' => '<code>' . mf_h(ManifoldLinks::appSignIn('https://sub.example.com/sub/8990d3b8af2e41dc', 'demo_1234')) . '</code>',
            '{links}' => "▫️ DE-VLESS-demo_1234\n<code>vless://00000000-0000-4000-8000-000000000000@de.example.com:443?type=tcp#DE-VLESS-demo_1234</code>",
        ];
    }

    function mf_tpl_render_sample(string $block, ?string $text = null): string
    {
        $text = $text ?? ManifoldTemplates::text($block);
        return trim(strtr($text, mf_tpl_sample_vars()));
    }

    function mf_tpl_list(): array
    {
        $lines = [mf_tt('title', ['{lang}' => ManifoldTemplates::lang()]), '', mf_tt('intro')];
        $kb = [];
        $row = [];
        foreach (array_keys(ManifoldTemplates::BLOCKS) as $block) {
            $custom = ManifoldTemplates::custom($block);
            $mark = $custom === null ? '' : ($custom === '' ? '🚫 ' : '✍️ ');
            $row[] = ['text' => $mark . mf_tt('block_' . $block), 'callback_data' => 'mft:b:' . $block];
            if (count($row) === 2) {
                $kb[] = $row;
                $row = [];
            }
        }
        if ($row) {
            $kb[] = $row;
        }
        $kb[] = [['text' => mf_tt('btnSample'), 'callback_data' => 'mft:s']];
        $kb[] = [['text' => mf_tt('btnResetAll'), 'callback_data' => 'mft:r'], ['text' => mf_t('btnClose'), 'callback_data' => 'mf:x']];
        return [implode("\n", $lines), json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE)];
    }

    function mf_tpl_page(string $block): array
    {
        $custom = ManifoldTemplates::custom($block);
        $text = ManifoldTemplates::text($block);
        $lines = [
            '📝 <b>' . mf_h(mf_tt('block_' . $block)) . '</b>' . ($custom !== null ? mf_tt('customMark') : ''),
            mf_tt('help_' . $block),
            '',
            mf_tt('currentText'),
            trim($text) === '' ? mf_tt('hidden') : '<pre>' . mf_h($text) . '</pre>',
            '',
            mf_tt('vars', ['{vars}' => implode(' ', ManifoldTemplates::BLOCKS[$block])]),
        ];
        if (trim($text) !== '') {
            $lines[] = '';
            $lines[] = mf_tt('sampleTitle');
            $lines[] = mf_tpl_render_sample($block);
        }
        $kb = [
            [['text' => mf_tt('btnEdit'), 'callback_data' => 'mft:e:' . $block]],
            [['text' => mf_tt('btnHide'), 'callback_data' => 'mft:h:' . $block], ['text' => mf_tt('btnDefault'), 'callback_data' => 'mft:d:' . $block]],
            [['text' => mf_tt('btnBackList'), 'callback_data' => 'mft:home']],
        ];
        return [implode("\n", $lines), json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE)];
    }

    /**
     * A message's text as Telegram HTML: the formatting the admin applied (bold, code,
     * links, premium emoji...) becomes tags. A message without formatting, or one that is
     * a single code block (a template copied from the bot), is taken as HTML already.
     */
    function mf_message_html(string $text, array $entities): string
    {
        $tags = [];
        $u16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $len = intdiv(strlen($u16), 2);
        foreach ($entities as $i => $e) {
            $type = (string) ($e['type'] ?? '');
            $open = match ($type) {
                'bold' => '<b>', 'italic' => '<i>', 'underline' => '<u>', 'strikethrough' => '<s>',
                'spoiler' => '<tg-spoiler>', 'code' => '<code>', 'pre' => '<pre>', 'blockquote' => '<blockquote>',
                'expandable_blockquote' => '<blockquote expandable>',
                'text_link' => '<a href="' . htmlspecialchars((string) ($e['url'] ?? ''), ENT_QUOTES, 'UTF-8') . '">',
                'custom_emoji' => '<tg-emoji emoji-id="' . preg_replace('/\D/', '', (string) ($e['custom_emoji_id'] ?? '')) . '">',
                default => null,
            };
            if ($open === null) {
                continue;
            }
            $close = match ($type) {
                'bold' => '</b>', 'italic' => '</i>', 'underline' => '</u>', 'strikethrough' => '</s>',
                'spoiler' => '</tg-spoiler>', 'code' => '</code>', 'pre' => '</pre>',
                'blockquote', 'expandable_blockquote' => '</blockquote>', 'text_link' => '</a>', 'custom_emoji' => '</tg-emoji>',
            };
            $tags[] = ['start' => intval($e['offset'] ?? 0), 'end' => intval($e['offset'] ?? 0) + intval($e['length'] ?? 0), 'open' => $open, 'close' => $close, 'i' => $i, 'type' => $type];
        }
        $whole = count($tags) === 1 && in_array($tags[0]['type'], ['code', 'pre'], true) && $tags[0]['start'] === 0 && $tags[0]['end'] >= $len;
        if (!$tags || $whole) {
            return $text;
        }
        $slice = fn(int $a, int $b) => htmlspecialchars((string) mb_convert_encoding(substr($u16, $a * 2, ($b - $a) * 2), 'UTF-8', 'UTF-16LE'), ENT_NOQUOTES, 'UTF-8');
        $points = [0, $len];
        foreach ($tags as $t) {
            $points[] = $t['start'];
            $points[] = $t['end'];
        }
        $points = array_values(array_unique(array_map(fn($p) => max(0, min($len, $p)), $points)));
        sort($points);
        $out = '';
        $prev = 0;
        foreach ($points as $p) {
            if ($p > $prev) {
                $out .= $slice($prev, $p);
            }
            $ending = array_filter($tags, fn($t) => $t['end'] === $p && $t['end'] > $t['start']);
            usort($ending, fn($a, $b) => [$b['start'], $b['i']] <=> [$a['start'], $a['i']]);
            foreach ($ending as $t) {
                $out .= $t['close'];
            }
            $starting = array_filter($tags, fn($t) => $t['start'] === $p && $t['end'] > $t['start']);
            usort($starting, fn($a, $b) => [$b['end'], $a['i']] <=> [$a['end'], $b['i']]);
            foreach ($starting as $t) {
                $out .= $t['open'];
            }
            $prev = $p;
        }
        return $out;
    }
}

if (!function_exists('mf_np_ask')) {
    /** The limits asked while a product is made, in order: field => quick values. */
    function mf_np_fields(): array
    {
        return [
            'user_limit' => ['1', '2', '3', '4', '5', '10'],
            'ip_limit' => ['1', '2', '3', '4', '5', '10'],
            'device_limit' => ['1', '2', '3', '4', '5', '10'],
            'speed_limit' => ['10', '20', '50', '100', '200', '500'],
        ];
    }

    /** Whether a new product's location sells on Manifold, so the limits are asked. */
    function mf_np_applies(array $user): bool
    {
        $data = json_decode((string) ($user['Processing_value'] ?? ''), true);
        $location = is_array($data) ? (string) ($data['Location'] ?? '') : '';
        if ($location === '/all') {
            return (int) select('marzban_panel', '*', 'type', 'manifold', 'count') > 0;
        }
        $panel = $location !== '' ? select('marzban_panel', '*', 'name_panel', $location, 'select') : null;
        return is_array($panel) && ($panel['type'] ?? '') === 'manifold';
    }

    function mf_np_ask($chatId, int $i, array $limits): void
    {
        global $textbotlang;
        $fields = array_keys(mf_np_fields());
        $field = $fields[$i];
        $quick = mf_np_fields()[$field];
        $rows = [array_slice($quick, 0, 3), array_slice($quick, 3, 3)];
        $rows[1][] = mf_t($field === 'speed_limit' ? 'npNoSpeedLimit' : 'npUnlimited');
        $rows[] = [mf_t('npInherit'), mf_t('npSkipAll')];
        $rows[] = [$textbotlang['Admin']['backAdminBtn'], $textbotlang['Admin']['backMenuBtn']];
        $kb = json_encode(['keyboard' => array_map(fn($r) => array_map(fn($t) => ['text' => (string) $t], $r), $rows), 'resize_keyboard' => true], JSON_UNESCAPED_UNICODE);
        sendmessage($chatId, mf_t('npAsk_' . $field, ['{step}' => $i + 1, '{steps}' => count($fields)]), $kb, 'HTML');
    }

    /** "2 · 3 IP · …" for the limits a new product got. */
    function mf_np_summary(array $limits): string
    {
        $parts = [];
        foreach (array_keys(mf_np_fields()) as $field) {
            if (array_key_exists($field, $limits)) {
                $n = intval($limits[$field]);
                $parts[] = mf_t('npShort_' . $field, ['{v}' => $n > 0 ? (string) $n : mf_t('noLimit')]);
            } else {
                $parts[] = mf_t('npShort_' . $field, ['{v}' => mf_t('npFromPanel')]);
            }
        }
        return implode("\n", $parts);
    }
}

// --- entry points ----------------------------------------------------------

// The back buttons belong to admin.php, whatever Manifold step the admin was in.
if (str_starts_with((string) ($user['step'] ?? ''), 'mf_') && in_array($text, [$textbotlang['Admin']['backAdminBtn'] ?? null, $textbotlang['Admin']['backMenuBtn'] ?? null], true)) {
    mf_state_set($from_id, null);
    return false;
}

// The button under a panel certificate the admin was asked about (manifold/src/Tls.php).
if (is_string($datain) && preg_match('/^mftls:([0-9a-f]{16}):([0-9A-F]{32})$/', $datain, $mm)) {
    $host = ManifoldTls::confirm($mm[1], $mm[2]);
    $tlsTexts = $textbotlang['manifold']['tls'];
    if ($host === null) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => $tlsTexts['stale'], 'show_alert' => true]);
        return true;
    }
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '']);
    Editmessagetext($from_id, $message_id, strtr($tlsTexts['trusted'], ['{host}' => mf_h($host)]), null);
    $waiting = json_decode((string) config_get('mfstate', $from_id . '.tls'), true);
    if (!is_array($waiting) || ($user['step'] ?? '') !== $waiting['step'] || ManifoldTls::key($waiting['text']) !== $host) {
        return true;
    }
    // The step that asked goes on as if its address had just been sent.
    config_set('mfstate', $from_id . '.tls', '');
    $text = $waiting['text'];
    $datain = '';
}

// A new product on Manifold: right after its volume and time, the plan's limits are asked
// (simultaneous users, IP, devices, speed) and kept in the product's sale profile.
if (($user['step'] ?? '') === 'get_price' && ctype_digit((string) $text) && mf_np_applies($user)) {
    savedata('save', 'Service_time', $text);
    mf_state_set($from_id, ['np' => 0, 'limits' => []]);
    step('mf_np', $from_id);
    sendmessage($from_id, mf_t('npIntro'), null, 'HTML');
    mf_np_ask($from_id, 0, []);
    return true;
}
if (($user['step'] ?? '') === 'mf_np') {
    $state = mf_state_get($from_id) ?? [];
    $i = intval($state['np'] ?? 0);
    $limits = is_array($state['limits'] ?? null) ? $state['limits'] : [];
    $fields = array_keys(mf_np_fields());
    if (!isset($fields[$i])) {
        step('home', $from_id);
        return false;
    }
    $answer = trim(strtr((string) $text, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
    $skipAll = $answer === mf_t('npSkipAll');
    if (!$skipAll) {
        if (in_array($answer, [mf_t('npUnlimited'), mf_t('npNoSpeedLimit')], true)) {
            $limits[$fields[$i]] = 0;
        } elseif ($answer === mf_t('npInherit')) {
            unset($limits[$fields[$i]]);
        } elseif (preg_match('/^\d{1,6}$/', $answer)) {
            $limits[$fields[$i]] = intval($answer);
        } else {
            sendmessage($from_id, mf_t('badNumber'), null, 'HTML');
            mf_np_ask($from_id, $i, $limits);
            return true;
        }
        $i++;
    }
    if (!$skipAll && isset($fields[$i])) {
        mf_state_set($from_id, ['np' => $i, 'limits' => $limits]);
        mf_np_ask($from_id, $i, $limits);
        return true;
    }
    savedata('save', 'mf_limits', $limits);
    mf_state_set($from_id, null);
    sendmessage($from_id, mf_t('npDone', ['{summary}' => mf_np_summary($limits)]), null, 'HTML');
    sendmessage($from_id, $textbotlang['Admin']['Product']['getPrice'], $backadmin, 'HTML');
    step('gettimereset', $from_id);
    return true;
}

// The delivery's templates: every block of the message a customer gets is editable.
if (($user['step'] ?? '') === 'mf_tpl_input') {
    global $update;
    $state = mf_state_get($from_id) ?? [];
    $block = (string) ($state['tpl'] ?? '');
    if (!isset(ManifoldTemplates::BLOCKS[$block])) {
        step('home', $from_id);
        return false;
    }
    $message = $update['message'] ?? [];
    $raw = (string) ($message['text'] ?? $message['caption'] ?? '');
    if (trim($raw) === '') {
        sendmessage($from_id, mf_tt('askAgain'), $backadmin, 'HTML');
        return true;
    }
    $html = trim(mf_message_html($raw, (array) ($message['entities'] ?? $message['caption_entities'] ?? [])));
    // Telegram is the judge of the HTML: the block is sent once with made-up values.
    $probe = telegram('sendmessage', ['chat_id' => $from_id, 'text' => mf_tpl_render_sample($block, $html), 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]);
    if (!is_array($probe) || empty($probe['ok'])) {
        sendmessage($from_id, mf_tt('badHtml', ['{msg}' => mf_h((string) ($probe['description'] ?? 'Bad Request'))]), $backadmin, 'HTML');
        return true;
    }
    ManifoldTemplates::save($block, $html);
    step('home', $from_id);
    mf_state_set($from_id, null);
    $note = mf_tt('savedTpl');
    $unknown = ManifoldTemplates::unknownPlaceholders($block, $html);
    if ($unknown) {
        $note .= "\n" . mf_tt('unknownVars', ['{vars}' => implode(' ', $unknown)]);
    }
    sendmessage($from_id, $note, $keyboardadmin ?? null, 'HTML');
    [$t, $m] = mf_tpl_page($block);
    sendmessage($from_id, $t, $m, 'HTML');
    return true;
}
if (is_string($datain) && preg_match('/^mft:(home|s|r|ry|[behd]:(\w+))$/', $datain, $mm)) {
    $what = $mm[1];
    $block = $mm[2] ?? '';
    if ($block !== '' && !isset(ManifoldTemplates::BLOCKS[$block])) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => mf_t('gone'), 'show_alert' => true]);
        return true;
    }
    if ($what === 's') {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '']);
        sendmessage($from_id, mf_tt('sampleIntro'), null, 'HTML');
        ManifoldDelivery::run(ManifoldDelivery::sample(), $from_id);
        return true;
    }
    if ($what === 'r') {
        $kb = json_encode(['inline_keyboard' => [[['text' => mf_tt('btnResetConfirm'), 'callback_data' => 'mft:ry'], ['text' => mf_tt('btnBackList'), 'callback_data' => 'mft:home']]]], JSON_UNESCAPED_UNICODE);
        Editmessagetext($from_id, $message_id, mf_tt('resetAsk'), $kb);
        return true;
    }
    if ($what === 'ry') {
        ManifoldTemplates::resetAll();
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => mf_tt('resetDone')]);
        $what = 'home';
    }
    if (str_starts_with($what, 'e:')) {
        mf_state_set($from_id, ['tpl' => $block]);
        step('mf_tpl_input', $from_id);
        sendmessage($from_id, mf_tt('askText', [
            '{name}' => mf_h(mf_tt('block_' . $block)),
            '{vars}' => implode(' ', ManifoldTemplates::BLOCKS[$block]),
            '{current}' => mf_h(ManifoldTemplates::text($block)),
        ]), $backadmin, 'HTML');
        return true;
    }
    if (str_starts_with($what, 'h:')) {
        ManifoldTemplates::save($block, '');
    } elseif (str_starts_with($what, 'd:')) {
        ManifoldTemplates::save($block, null);
    }
    [$t, $m] = $what === 'home' ? mf_tpl_list() : mf_tpl_page($block);
    Editmessagetext($from_id, $message_id, $t, $m);
    return true;
}

// The growth centre: reminders, follow-ups, referral, cashback and the rest.
if ((include __DIR__ . '/growth_admin.php') === true) {
    return true;
}
if ((include __DIR__ . '/broadcast_admin.php') === true) {
    return true;
}

// Moving an existing panel's services onto Manifold: /tomanifold from that panel's page.
// Once Manifold has imported the panel's users (same names), the panel row is pointed at
// Manifold and every service on it is served from there.
if (trim((string) $text) === '/tomanifold') {
    $panel = select('marzban_panel', '*', 'name_panel', $user['Processing_value'], 'select');
    if (!is_array($panel)) {
        sendmessage($from_id, mf_t('switchPickPanel'), null, 'HTML');
        return true;
    }
    if ($panel['type'] === 'manifold') {
        sendmessage($from_id, mf_t('switchAlready'), null, 'HTML');
        return true;
    }
    mf_state_set($from_id, ['switch' => $panel['code_panel']]);
    step('mf_switch_url', $from_id);
    sendmessage($from_id, mf_t('switchIntro', ['{panel}' => mf_h($panel['name_panel']), '{type}' => mf_h($panel['type'])]) . "\n\n" . mf_t('askUrl'), $backadmin, 'HTML');
    return true;
}
if (in_array($user['step'] ?? '', ['mf_switch_url', 'mf_switch_token'], true)) {
    $state = mf_state_get($from_id) ?? [];
    $panel = isset($state['switch']) ? select('marzban_panel', '*', 'code_panel', $state['switch'], 'select') : null;
    if (!is_array($panel)) {
        step('home', $from_id);
        return false;
    }
    if ($user['step'] === 'mf_switch_url') {
        $state['url'] = normalizeManifoldUrl((string) $text);
        if (!filter_var($state['url'], FILTER_VALIDATE_URL)) {
            sendmessage($from_id, $textbotlang['Admin']['managepanel']['invalidDomain'] ?? '⛔️', $backadmin, 'HTML');
            return true;
        }
        if (mf_tls_ask($state['url'], $from_id, 'mf_switch_url')) {
            return true;
        }
        mf_state_set($from_id, $state);
        step('mf_switch_token', $from_id);
        sendmessage($from_id, mf_t('askToken'), $backadmin, 'HTML');
        return true;
    }
    $state['token'] = trim((string) $text);
    $api = new ManifoldApi(['url_panel' => $state['url'], 'password_panel' => $state['token']]);
    $probe = $api->inbounds();
    if (!$probe['ok']) {
        sendmessage($from_id, sprintf(mf_t('connectFailed'), mf_h($probe['msg'] !== '' ? $probe['msg'] : 'HTTP ' . $probe['status'])), $backadmin, 'HTML');
        return true;
    }
    // Which of this panel's live services Manifold already has.
    global $pdo;
    $st = $pdo->prepare("SELECT username FROM invoice WHERE Service_location = ? AND Status IN ('active','end_of_time','end_of_volume','sendedwarn','send_on_hold')");
    $st->execute([$panel['name_panel']]);
    $names = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $found = 0;
    $missing = [];
    foreach ($names as $name) {
        if ($api->exists((string) $name)) {
            $found++;
        } else {
            $missing[] = (string) $name;
        }
    }
    mf_state_set($from_id, $state);
    step('home', $from_id);
    $report = mf_t('switchReport', ['{panel}' => mf_h($panel['name_panel']), '{total}' => count($names), '{found}' => $found, '{missing}' => count($missing)]);
    if ($missing) {
        $report .= "\n" . mf_t('switchMissing', ['{list}' => mf_h(implode('، ', array_slice($missing, 0, 30))) . (count($missing) > 30 ? ' …' : '')]);
    }
    $kb = json_encode(['inline_keyboard' => [
        [['text' => mf_t('btnSwitch'), 'callback_data' => 'mfs:go:' . $panel['code_panel']]],
        [['text' => mf_t('btnClose'), 'callback_data' => 'mf:x']],
    ]]);
    sendmessage($from_id, $report, $kb, 'HTML');
    return true;
}
if (is_string($datain) && preg_match('/^mfs:go:(\w+)$/', $datain, $mm)) {
    $state = mf_state_get($from_id) ?? [];
    $panel = select('marzban_panel', '*', 'code_panel', $mm[1], 'select');
    if (!is_array($panel) || ($state['switch'] ?? '') !== $mm[1] || empty($state['url']) || empty($state['token'])) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => mf_t('gone'), 'show_alert' => true]);
        return true;
    }
    update('marzban_panel', 'type', 'manifold', 'code_panel', $panel['code_panel']);
    update('marzban_panel', 'url_panel', $state['url'], 'code_panel', $panel['code_panel']);
    update('marzban_panel', 'password_panel', $state['token'], 'code_panel', $panel['code_panel']);
    update('marzban_panel', 'datelogin', null, 'code_panel', $panel['code_panel']);
    mf_state_set($from_id, null);
    Editmessagetext($from_id, $message_id, mf_t('switchDone', ['{panel}' => mf_h($panel['name_panel'])]), json_encode(['inline_keyboard' => [[['text' => mf_t('btnOpenProfile'), 'callback_data' => 'mf:p:pn:' . $panel['code_panel']]]]]));
    return true;
}

// Appearance: animated emoji and button colours.
if ($text !== '' && $text === ($textbotlang['keyboard']['mfAppearance'] ?? null)) {
    [$t, $m] = mf_look_page();
    sendmessage($from_id, $t, $m, 'HTML');
    return true;
}
if (in_array($user['step'] ?? '', ['mf_emoji_pack', 'mf_emoji_one'], true)) {
    global $update;
    if ($user['step'] === 'mf_emoji_pack') {
        $r = ManifoldEmojiTheme::importPack((string) $text, false);
        if (!$r['ok']) {
            sendmessage($from_id, mf_t('packFailed', ['{msg}' => mf_h($r['msg'])]), $backadmin, 'HTML');
            return true;
        }
        $done = mf_t('packImported', ['{title}' => mf_h($r['title']), '{added}' => $r['added'], '{total}' => $r['total']]);
    } else {
        $added = ManifoldEmojiTheme::captureFromMessage($update['message'] ?? []);
        if (!$added) {
            sendmessage($from_id, mf_t('noPremiumEmoji'), $backadmin, 'HTML');
            return true;
        }
        $done = mf_t('emojiAdded', ['{emoji}' => implode(' ', array_keys($added))]);
    }
    step('home', $from_id);
    sendmessage($from_id, $done, $keyboardadmin, 'HTML');
    [$t, $m] = mf_look_page();
    sendmessage($from_id, $t, $m, 'HTML');
    return true;
}
if (is_string($datain) && strpos($datain, 'mfe:') === 0) {
    $what = substr($datain, 4);
    if ($what === 'pack' || $what === 'one') {
        step($what === 'pack' ? 'mf_emoji_pack' : 'mf_emoji_one', $from_id);
        sendmessage($from_id, mf_t($what === 'pack' ? 'askPack' : 'askEmoji'), $backadmin, 'HTML');
        return true;
    }
    if ($what === 'tg') {
        $r = ManifoldEmojiTheme::importTelegramIcons(false);
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => $r['ok'] ? mf_t('packImportedShort', ['{added}' => $r['added']]) : mf_t('packFailed', ['{msg}' => $r['msg']]), 'show_alert' => !$r['ok']]);
    } elseif ($what === 'clear') {
        ManifoldEmojiTheme::saveMap([]);
        config_set('emoji', 'pack', '');
    } elseif (preg_match('/^t:(buttons|messages|styles)$/', $what, $mm)) {
        config_set('emoji', $mm[1], ManifoldEmojiTheme::enabled($mm[1]) ? '0' : '1');
    }
    [$t, $m] = mf_look_page();
    Editmessagetext($from_id, $message_id, $t, $m);
    return true;
}

// From the reply keyboards of a Manifold panel and of a product.
if ($text !== '' && $text === ($textbotlang['keyboard']['mfSalesProfile'] ?? null)) {
    $panel = select('marzban_panel', '*', 'name_panel', $user['Processing_value'], 'select');
    if (!is_array($panel) || $panel['type'] !== 'manifold') {
        sendmessage($from_id, mf_t('notManifold'), null, 'HTML');
        return true;
    }
    mf_show(mf_context('pn', (string) $panel['code_panel']), $from_id);
    return true;
}
if ($text !== '' && $text === ($textbotlang['keyboard']['mfProductProfile'] ?? null)) {
    $panel = select('marzban_panel', '*', 'code_panel', $user['Processing_value_one'], 'select');
    $product = select('product', '*', 'id', $user['Processing_value'], 'select');
    if (!is_array($panel) || !is_array($product) || $panel['type'] !== 'manifold') {
        sendmessage($from_id, mf_t('notManifold'), null, 'HTML');
        return true;
    }
    mf_show(mf_context('pr', $product['id'] . '.' . $panel['code_panel']), $from_id);
    return true;
}

// Typed values for a number or text field.
if (($user['step'] ?? '') === 'mf_input') {
    $state = mf_state_get($from_id);
    $ctx = is_array($state) ? mf_context((string) $state['scope'], (string) $state['ref']) : null;
    if ($ctx === null) {
        step('home', $from_id);
        return false;
    }
    $field = (string) $state['field'];
    [$own] = mf_settings($ctx);
    $own = $own ?? [];
    if (in_array($field, ['accounts', 'ip_limit', 'user_limit', 'device_limit', 'speed_limit'], true)) {
        $value = trim(strtr((string) $text, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
        if (!preg_match('/^\d{1,6}$/', $value) || ($field === 'accounts' && (intval($value) < 1 || intval($value) > 20))) {
            sendmessage($from_id, mf_t($field === 'accounts' ? 'badAccounts' : 'badNumber'), $backadmin, 'HTML');
            return true;
        }
        $own[$field] = intval($value);
    } else {
        $value = trim((string) $text);
        $value = $value === '0' || $value === '-' ? '' : $value;
        if ($field === 'app_url' && $value !== '' && ManifoldProfile::clean(['app_url' => $value])['app_url'] === '') {
            sendmessage($from_id, mf_t('badUrl'), $backadmin, 'HTML');
            return true;
        }
        $own[$field] = $value;
    }
    mf_store($ctx, $own);
    step('home', $from_id);
    mf_state_set($from_id, null);
    sendmessage($from_id, mf_t('saved'), null, 'HTML');
    mf_show($ctx, $from_id);
    return true;
}

if (!is_string($datain) || strpos($datain, 'mf:') !== 0) {
    return false;
}
if ($datain === 'mf:x') {
    deletemessage($from_id, $message_id);
    return true;
}
$parts = explode(':', $datain);
$action = $parts[1] ?? '';
$ctx = mf_context($parts[2] ?? '', $parts[3] ?? '');
$arg = $parts[4] ?? '';
if ($ctx === null) {
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => mf_t('gone'), 'show_alert' => true]);
    return true;
}
[$own, $effective] = mf_settings($ctx);
$own = $own ?? [];
$changed = false;
switch ($action) {
    case 'p':
        mf_show($ctx, $from_id, $message_id);
        return true;
    case 'loc':
    case 'pro':
    case 'inb':
    case 'plp':
        [$t, $m] = mf_picker($ctx, $action);
        Editmessagetext($from_id, $message_id, $t, $m);
        return true;
    case 'pv':
        [$t, $m] = mf_preview($ctx);
        Editmessagetext($from_id, $message_id, $t, $m);
        return true;
    case 'la':
        $own['locations'] = [];
        $changed = 'loc';
        break;
    case 'lx':
        $list = $effective['locations'];
        $id = intval($arg);
        $list = in_array($id, $list, true) ? array_values(array_diff($list, [$id])) : array_merge($list, [$id]);
        $own['locations'] = $list;
        $changed = 'loc';
        break;
    case 'pa':
        $own['protocols'] = [];
        $changed = 'pro';
        break;
    case 'px':
    case 'k':
    case 'pk':
        $present = array_values(array_unique(array_map(fn($i) => (string) ($i['protocol'] ?? ''), mf_live($ctx['panel'])['inbounds'])));
        $list = $action === 'px' ? ManifoldProfile::toggleProtocol($effective, $arg, $present) : ManifoldProfile::toggleKind($effective, $arg);
        if ($list === null) {
            telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => mf_t('keepOneProtocol'), 'show_alert' => true]);
            return true;
        }
        $own['protocols'] = $list;
        $changed = $action === 'k' ? 'page' : 'pro';
        break;
    case 'pls':
        $own['primary_location'] = max(0, intval($arg));
        $changed = 'page';
        break;
    case 'po':
        $own['protocols'] = ManifoldProfile::onlyKinds($arg === 'xray' ? ['xray'] : ['wireguard', 'openvpn', 'l2tp']);
        $changed = 'pro';
        break;
    case 'ia':
        $own['inbounds'] = [];
        $changed = 'inb';
        break;
    case 'ix':
        $list = $effective['inbounds'];
        $id = intval($arg);
        $list = in_array($id, $list, true) ? array_values(array_diff($list, [$id])) : array_merge($list, [$id]);
        $own['inbounds'] = $list;
        $changed = 'inb';
        break;
    case 't':
        if ($arg === 'volume_mode') {
            $own['volume_mode'] = $effective['volume_mode'] === 'split' ? 'each' : 'split';
            $changed = 'page';
        }
        break;
    case 'd':
        if (in_array($arg, ManifoldProfile::DELIVERABLES, true)) {
            $deliver = $own['deliver'] ?? [];
            $deliver[$arg] = empty($effective['deliver'][$arg]);
            $own['deliver'] = $deliver;
            $changed = 'page';
        }
        break;
    case 'n':
    case 's':
        mf_state_set($from_id, ['scope' => $ctx['scope'], 'ref' => $ctx['ref'], 'field' => $arg]);
        step('mf_input', $from_id);
        $prompt = $action === 'n'
            ? mf_t($arg === 'accounts' ? 'askAccounts' : 'askNumber', ['{field}' => mf_t('field_' . $arg), '{v}' => $effective[$arg] ?? 0])
            : mf_t('askText', ['{field}' => mf_t('field_' . $arg), '{v}' => mf_h((string) ($effective[$arg] ?? ''))]);
        sendmessage($from_id, $prompt, $backadmin, 'HTML');
        return true;
    case 'inh':
        if ($ctx['scope'] === 'pr') {
            ManifoldProfile::forget('product', (string) $ctx['product']['code_product']);
            mf_show($ctx, $from_id, $message_id);
        }
        return true;
}
if ($changed !== false) {
    mf_store($ctx, $own);
    if ($changed === 'page') {
        mf_show($ctx, $from_id, $message_id);
    } else {
        [$t, $m] = mf_picker($ctx, $changed);
        Editmessagetext($from_id, $message_id, $t, $m);
    }
}
return true;
