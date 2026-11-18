<?php
// Manifold Bot: handing a Manifold service to its customer.
//
// One purchase can be several accounts (a plan for two people), each with a subscription
// link and, by protocol, WireGuard files, OpenVPN profiles and L2TP/IPsec values. What is
// sent follows the deliver settings of the product's profile, so the same code serves a
// single V2Ray subscription and a multi-protocol, multi-location plan for the app.

class ManifoldDelivery
{
    private static function t(string $key, array $vars = []): string
    {
        global $textbotlang;
        $node = $textbotlang['manifold']['delivery'] ?? [];
        $text = is_array($node) && isset($node[$key]) && is_string($node[$key]) ? $node[$key] : $key;
        return strtr($text, $vars);
    }

    private static function code(string $value): string
    {
        return '<code>' . htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8') . '</code>';
    }

    private static function plain(string $value): string
    {
        return htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8');
    }

    /** Finds the product a service was sold as, for its deliver settings. */
    public static function productOf(array $invoice): ?array
    {
        global $pdo;
        if (empty($invoice['name_product'])) {
            return null;
        }
        try {
            $st = $pdo->prepare("SELECT * FROM product WHERE name_product = ? AND (Location = ? OR Location = '/all') LIMIT 1");
            $st->execute([$invoice['name_product'], $invoice['Service_location'] ?? '']);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function isTest(array $invoice): bool
    {
        global $textbotlang;
        $names = array_filter([
            $textbotlang['common']['labels']['testServiceName'] ?? null,
            $textbotlang['common']['labels']['testService1'] ?? null,
            $textbotlang['common']['labels']['testServiceFn'] ?? null,
            'usertest',
        ]);
        return in_array((string) ($invoice['name_product'] ?? ''), $names, true);
    }

    /**
     * The accounts of a service with their subscription address and share links.
     *
     * @return array<int, array{email: string, sub_url: string, links: string[]}>
     */
    public static function package(array $panel, string $service): array
    {
        $api = new ManifoldApi($panel);
        $accounts = ManifoldBundle::accounts((string) $panel['code_panel'], $service);
        $missing = [];
        foreach ($accounts as &$account) {
            if (empty($account['sub_id'])) {
                $r = $api->get($account['email']);
                $account['sub_id'] = $r['ok'] ? ($r['obj']['client']['subId'] ?? null) : null;
            }
            if (empty($account['sub_url'])) {
                $missing[] = $account['email'];
            }
        }
        unset($account);
        $urls = $missing ? $api->subscriptionUrls($missing) : [];
        $out = [];
        foreach ($accounts as $account) {
            $subUrl = $account['sub_url'] ?: ($urls[$account['email']] ?? '');
            if ($subUrl !== '' && empty($account['sub_url'])) {
                ManifoldBundle::setSubscription((string) $panel['code_panel'], $account['email'], $account['sub_id'], $subUrl);
            }
            $links = [];
            if (!empty($account['sub_id'])) {
                $r = $api->subLinks($account['sub_id']);
                if ($r['ok'] && is_array($r['obj'])) {
                    $links = array_values(array_filter($r['obj'], 'is_string'));
                }
            }
            $out[] = ['email' => $account['email'], 'sub_url' => $subUrl, 'links' => $links];
        }
        return $out;
    }

    /**
     * Sends a service: a summary (with the subscription QR code), then each account's
     * details, then its files. $intro replaces the summary's first line, for a renewal
     * or a link change; $replyMarkup goes on the summary.
     */
    public static function send(array $panel, string $service, $invoiceId, $userId, $replyMarkup = null, ?string $token = null, ?string $intro = null): bool
    {
        global $domainhosts;
        if (isTelegramChatIdEmpty($userId)) {
            return false;
        }
        $invoice = $invoiceId ? select('invoice', '*', 'id_invoice', $invoiceId, 'select') : false;
        if (!is_array($invoice)) {
            $invoice = select('invoice', '*', 'username', $service, 'select') ?: [];
        }
        $isTest = self::isTest($invoice);
        $profile = ManifoldProfile::effective($panel, $isTest ? null : self::productOf($invoice), $isTest);
        $deliver = $profile['deliver'];
        $accounts = self::package($panel, $service);
        if (!$accounts) {
            return false;
        }
        if (($panel['subvip'] ?? '') === 'onsubvip' && !empty($invoice['id_invoice'])) {
            // The bot serves the first account's subscription at its own address.
            $accounts[0]['sub_url'] = "https://$domainhosts/sub/" . $invoice['id_invoice'];
        }
        $count = count($accounts);
        // The subscription link is for proxy apps (v2rayNG and the like): a plan with no
        // V2Ray inbound gets nothing from it, so it is only offered when there is one.
        $hasXray = false;
        foreach ($accounts as $account) {
            if (ManifoldLinks::group($account['links'])[ManifoldLinks::KIND_XRAY]) {
                $hasXray = true;
                break;
            }
        }

        // 1. Summary
        // A test account's volume is in megabytes and its time in hours.
        $volume = intval($invoice['Volume'] ?? 0);
        $time = intval($invoice['Service_time'] ?? 0);
        $summary = ($intro ?? self::t($isTest ? 'headerTest' : 'header')) . "\n\n" . self::t('summary', [
            '{product}' => self::plain((string) ($invoice['name_product'] ?? '')),
            '{location}' => self::plain((string) ($invoice['Service_location'] ?? $panel['name_panel'] ?? '')),
            '{volume}' => $volume > 0 ? self::t($isTest ? 'volumeMb' : 'volumeGb', ['{gb}' => $volume, '{mb}' => $volume]) : self::t('unlimited'),
            '{days}' => $time > 0 ? self::t($isTest ? 'hours' : 'days', ['{days}' => $time, '{hours}' => $time]) : self::t('unlimited'),
        ]);
        if ($count > 1) {
            $summary .= "\n" . self::t('summaryAccounts', ['{count}' => $count]);
        }
        $summary .= "\n\n" . self::t('summaryFooter');
        $qrSent = false;
        if ($hasXray && !empty($deliver['qr']) && !empty($deliver['sub']) && $accounts[0]['sub_url'] !== '' && mb_strlen($summary) <= 1000) {
            $qrSent = self::sendQr($userId, $accounts[0]['sub_url'], $summary, $replyMarkup, $token, true);
        }
        if (!$qrSent) {
            telegram('sendmessage', ['chat_id' => $userId, 'text' => $summary, 'parse_mode' => 'HTML', 'reply_markup' => $replyMarkup, 'disable_web_page_preview' => true], $token);
        }

        // 2. Each account: values to copy, then files
        foreach ($accounts as $index => $account) {
            $grouped = ManifoldLinks::group($account['links']);
            $parts = [];
            $parts[] = $count > 1
                ? self::t('accountTitleMany', ['{n}' => $index + 1, '{count}' => $count, '{email}' => self::code($account['email'])])
                : self::t('accountTitleOne', ['{email}' => self::code($account['email'])]);
            if ($hasXray && !empty($deliver['sub']) && $account['sub_url'] !== '') {
                $parts[] = self::t('subscription', ['{url}' => self::code($account['sub_url'])]);
            }
            $appName = $profile['app_name'] !== '' ? $profile['app_name'] : self::t('appDefaultName');
            if (!empty($deliver['app']) && $account['sub_url'] !== '') {
                $parts[] = self::t('app', [
                    '{app}' => self::plain($appName),
                    '{url}' => self::code($account['sub_url']),
                    '{username}' => self::code($account['email']),
                    '{signin}' => self::code(ManifoldLinks::appSignIn($account['sub_url'], $account['email'])),
                ]);
            }
            if (!empty($deliver['l2tp'])) {
                foreach ($grouped[ManifoldLinks::KIND_L2TP] as $link) {
                    $l = ManifoldLinks::l2tp($link);
                    if ($l === null) {
                        continue;
                    }
                    $parts[] = self::t($l['ipsec'] ? 'l2tp' : 'l2tpNoIpsec', [
                        '{remark}' => self::plain($l['remark']),
                        '{server}' => self::code($l['server']),
                        '{username}' => self::code($l['username']),
                        '{password}' => self::code($l['password']),
                        '{psk}' => self::code($l['psk']),
                    ]);
                }
            }
            if (!empty($deliver['links']) && $grouped[ManifoldLinks::KIND_XRAY]) {
                $lines = [];
                foreach ($grouped[ManifoldLinks::KIND_XRAY] as $link) {
                    $remark = ManifoldLinks::remark($link);
                    $lines[] = ($remark !== '' ? '▫️ ' . self::plain($remark) . "\n" : '') . self::code($link);
                }
                $parts[] = self::t('links') . "\n" . implode("\n\n", $lines);
            }
            $hasWg = !empty($deliver['wireguard']) && $grouped[ManifoldLinks::KIND_WIREGUARD];
            $hasOvpn = !empty($deliver['openvpn']) && $grouped[ManifoldLinks::KIND_OPENVPN];
            if ($hasWg || $hasOvpn) {
                $parts[] = self::t('filesBelow');
            }
            $chunks = splitTelegramText(implode("\n\n", $parts));
            // A button that adds the subscription to Happ, under the account's details.
            $appKb = $hasXray && !empty($deliver['sub']) && $account['sub_url'] !== '' ? ManifoldSales::appKeyboard((string) $account['sub_url']) : null;
            foreach ($chunks as $n => $chunk) {
                $msg = ['chat_id' => $userId, 'text' => $chunk, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
                if ($appKb !== null && $n === count($chunks) - 1) {
                    $msg['reply_markup'] = $appKb;
                }
                telegram('sendmessage', $msg, $token);
            }
            // The app's sign-in QR code: scanned in the app it signs in with both values.
            if (!empty($deliver['app']) && !empty($deliver['app_qr']) && $account['sub_url'] !== '') {
                $download = ($profile['app_url'] ?? '') !== ''
                    ? json_encode(['inline_keyboard' => [[['text' => self::t('appDownload', ['{app}' => $appName]), 'url' => $profile['app_url']]]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : null;
                $caption = self::t($count > 1 ? 'appQrMany' : 'appQr', ['{app}' => self::plain($appName), '{username}' => self::code($account['email']), '{n}' => (string) ($index + 1)]);
                self::sendQr($userId, ManifoldLinks::appSignIn($account['sub_url'], $account['email']), $caption, $download, $token, false);
            }
            // The panel names a link "<inbound>-<account>", so file names already tell
            // the accounts apart.
            $prefix = '';
            if ($hasWg) {
                $used = [];
                foreach ($grouped[ManifoldLinks::KIND_WIREGUARD] as $link) {
                    $wg = ManifoldLinks::wireguardConf($link);
                    if ($wg === null) {
                        continue;
                    }
                    $name = self::uniqueName($used, $prefix . ManifoldLinks::fileName($wg['remark'], 'wireguard'), '.conf');
                    $caption = self::t('wireguardFile', ['{remark}' => self::plain($wg['remark'])]);
                    self::sendFile($userId, $name, $wg['conf'], $caption, $token);
                    if (!empty($deliver['wg_qr'])) {
                        self::sendQr($userId, $wg['conf'], self::t('wireguardQr', ['{remark}' => self::plain($wg['remark'])]), null, $token, false);
                    }
                }
            }
            if ($hasOvpn) {
                $used = [];
                foreach ($grouped[ManifoldLinks::KIND_OPENVPN] as $link) {
                    $ovpn = ManifoldLinks::openvpnProfile($link);
                    if ($ovpn === null) {
                        continue;
                    }
                    $name = self::uniqueName($used, $prefix . ManifoldLinks::fileName($ovpn['remark'], 'openvpn'), '.ovpn');
                    $caption = self::t('openvpnFile', ['{remark}' => self::plain($ovpn['remark'])]);
                    self::sendFile($userId, $name, $ovpn['profile'], $caption, $token);
                }
            }
        }
        return true;
    }

    /**
     * Lines added under a service's details: who the accounts of a multi-user service are
     * and how much each has used. Empty for other panel types and single accounts.
     */
    public static function accountsBlock($panel, $dataUser): string
    {
        if (!is_array($panel) || ($panel['type'] ?? '') !== 'manifold' || !is_array($dataUser)) {
            return '';
        }
        $accounts = $dataUser['manifold_accounts'] ?? [];
        if (!is_array($accounts) || count($accounts) < 2) {
            return '';
        }
        global $textbotlang;
        $names = [
            'active' => $textbotlang['users']['status']['active'] ?? 'active',
            'limited' => $textbotlang['users']['status']['limited'] ?? 'limited',
            'disabled' => $textbotlang['users']['status']['disabled'] ?? 'disabled',
            'expired' => $textbotlang['users']['status']['expired'] ?? 'expired',
            'on_hold' => $textbotlang['users']['status']['on_hold'] ?? 'on_hold',
        ];
        $lines = ["\n", self::t('accountsInService')];
        foreach (array_values($accounts) as $i => $account) {
            $lines[] = self::t('accountLine', [
                '{n}' => $i + 1,
                '{email}' => self::code((string) $account['email']),
                '{status}' => $names[$account['status']] ?? $account['status'],
                '{used}' => formatBytes(intval($account['used'])),
            ]) . (!empty($account['online']) ? ' 🟢' : '');
        }
        return implode("\n", $lines);
    }

    private static function uniqueName(array &$used, string $base, string $ext): string
    {
        $name = $base . $ext;
        for ($i = 2; isset($used[$name]); $i++) {
            $name = $base . '-' . $i . $ext;
        }
        $used[$name] = true;
        return $name;
    }

    private static function sendFile($userId, string $name, string $body, string $caption, ?string $token): void
    {
        $path = qrTempPath(bin2hex(random_bytes(6)) . '.tmp');
        if (@file_put_contents($path, $body) === false) {
            return;
        }
        telegram('sendDocument', [
            'chat_id' => $userId,
            'document' => new CURLFile($path, 'text/plain', $name),
            'caption' => $caption,
            'parse_mode' => 'HTML',
        ], $token);
        @unlink($path);
    }

    private static function sendQr($userId, string $content, string $caption, $replyMarkup, ?string $token, bool $withBackground): bool
    {
        $qr = createqrcode($content);
        if ($qr === null) {
            return false;
        }
        $path = qrTempPath(bin2hex(random_bytes(6)) . '.png');
        if (@file_put_contents($path, $qr->getString()) === false) {
            return false;
        }
        if ($withBackground && is_file(__DIR__ . '/../../images.jpg')) {
            addBackgroundImage($path, $qr, __DIR__ . '/../../images.jpg');
        }
        $payload = ['chat_id' => $userId, 'photo' => new CURLFile($path), 'caption' => $caption, 'parse_mode' => 'HTML'];
        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }
        $r = telegram('sendphoto', $payload, $token);
        @unlink($path);
        return is_array($r) && !empty($r['ok']);
    }
}
