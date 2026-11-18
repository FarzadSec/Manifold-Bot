<?php
// Manifold Bot: handing a Manifold service to its customer.
//
// One purchase can be several accounts (a plan for two people), each with a subscription
// link and, by protocol, WireGuard files, OpenVPN profiles and L2TP/IPsec values. Per
// account the customer gets its files (OpenVPN with its login under it, then WireGuard)
// and one short message: the L2TP values, the subscription link and the username to copy,
// and a link that signs in to the app in one tap. What is sent follows the deliver
// settings of the product's profile; every text is a template the admin can edit
// (ManifoldTemplates).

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
     * The https address that opens the app's sign-in. Telegram only makes http(s) links
     * clickable, so the link goes to the bot's own manifold/open.php, which hands
     * dtconnect://login?sub=…&user=… to the app.
     */
    public static function appOpenUrl(string $subUrl, string $username, string $domain): string
    {
        $domain = trim($domain);
        if ($domain === '' || !preg_match('~^https?://~i', $subUrl)) {
            return '';
        }
        $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        return 'https://' . $domain . '/manifold/open.php?app=dtconnect&u=' . $b64($subUrl) . '&n=' . $b64($username);
    }

    /** A volume and a time in the delivery's words. A test account counts megabytes and hours. */
    public static function figures(array $invoice, bool $isTest): array
    {
        $volume = intval($invoice['Volume'] ?? 0);
        $time = intval($invoice['Service_time'] ?? 0);
        return [
            'volume' => $volume > 0 ? self::t($isTest ? 'volumeMb' : 'volumeGb', ['{gb}' => $volume, '{mb}' => $volume]) : self::t('unlimited'),
            'days' => $time > 0 ? self::t($isTest ? 'hours' : 'days', ['{days}' => $time, '{hours}' => $time]) : self::t('unlimited'),
        ];
    }

    /**
     * What a delivery sends, in order, without sending it: each step is a document, a QR
     * photo or a text. $accounts are package()'s (an account may carry 'password', for an
     * OpenVPN profile that asks for its login). $meta: title, product, location, volume,
     * days (all HTML-ready), domain (the bot's host) and reply_markup (an inline keyboard
     * for the first message with the service's details).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function compose(array $accounts, array $profile, array $meta): array
    {
        $deliver = $profile['deliver'];
        $count = count($accounts);
        $appName = ($profile['app_name'] ?? '') !== '' ? $profile['app_name'] : self::t('appDefaultName');
        // The subscription link is for proxy apps (v2rayNG and the like): a plan with no
        // V2Ray inbound gets nothing from it there, so then it is only given for the app.
        $hasXray = false;
        foreach ($accounts as $account) {
            if (ManifoldLinks::group($account['links'])[ManifoldLinks::KIND_XRAY]) {
                $hasXray = true;
                break;
            }
        }
        $steps = [];
        foreach ($accounts as $index => $account) {
            $grouped = ManifoldLinks::group($account['links']);
            $email = (string) $account['email'];
            $subUrl = (string) ($account['sub_url'] ?? '');

            // 1. Files: OpenVPN (with its login under it), then WireGuard. The panel names a
            // link "<inbound>-<account>", so file names already tell the accounts apart.
            if (!empty($deliver['openvpn'])) {
                $used = [];
                foreach ($grouped[ManifoldLinks::KIND_OPENVPN] as $link) {
                    $ovpn = ManifoldLinks::openvpnProfile($link);
                    if ($ovpn === null) {
                        continue;
                    }
                    $user = $ovpn['username'] !== '' ? $ovpn['username'] : $email;
                    $pass = $ovpn['password'] !== '' ? $ovpn['password'] : (string) ($account['password'] ?? '');
                    $steps[] = [
                        'type' => 'document',
                        'name' => self::uniqueName($used, ManifoldLinks::fileName($ovpn['remark'], 'openvpn'), '.ovpn'),
                        'body' => $ovpn['profile'],
                        'caption' => ManifoldTemplates::render('openvpn', [
                            '{username}' => self::code($user),
                            '{password}' => $pass !== '' ? self::code($pass) : '—',
                            '{remark}' => self::plain($ovpn['remark']),
                        ]),
                    ];
                }
            }
            if (!empty($deliver['wireguard'])) {
                $used = [];
                foreach ($grouped[ManifoldLinks::KIND_WIREGUARD] as $link) {
                    $wg = ManifoldLinks::wireguardConf($link);
                    if ($wg === null) {
                        continue;
                    }
                    $steps[] = [
                        'type' => 'document',
                        'name' => self::uniqueName($used, ManifoldLinks::fileName($wg['remark'], 'wireguard'), '.conf'),
                        'body' => $wg['conf'],
                        'caption' => ManifoldTemplates::render('wireguard', ['{remark}' => self::plain($wg['remark'])]),
                    ];
                    if (!empty($deliver['wg_qr'])) {
                        $steps[] = ['type' => 'qr', 'content' => $wg['conf'], 'caption' => ManifoldTemplates::render('wireguard_qr', ['{remark}' => self::plain($wg['remark'])]), 'background' => false];
                    }
                }
            }

            // 2. One message: L2TP, subscription link, username, app sign-in.
            $blocks = [];
            if ($index === 0) {
                $blocks[] = ManifoldTemplates::render('header', [
                    '{title}' => (string) ($meta['title'] ?? ''),
                    '{product}' => (string) ($meta['product'] ?? ''),
                    '{location}' => (string) ($meta['location'] ?? ''),
                    '{volume}' => (string) ($meta['volume'] ?? ''),
                    '{days}' => (string) ($meta['days'] ?? ''),
                ]);
            }
            if ($count > 1) {
                $blocks[] = ManifoldTemplates::render('account', ['{n}' => (string) ($index + 1), '{count}' => (string) $count, '{username}' => self::code($email)]);
            }
            if (!empty($deliver['l2tp'])) {
                foreach ($grouped[ManifoldLinks::KIND_L2TP] as $link) {
                    $l = ManifoldLinks::l2tp($link);
                    if ($l === null) {
                        continue;
                    }
                    $blocks[] = ManifoldTemplates::render($l['ipsec'] ? 'l2tp' : 'l2tp_noipsec', [
                        '{server}' => self::code($l['server']),
                        '{username}' => self::code($l['username']),
                        '{password}' => self::code($l['password']),
                        '{psk}' => self::code($l['psk']),
                        '{remark}' => self::plain($l['remark']),
                    ]);
                }
            }
            $wantsApp = !empty($deliver['app']) && $subUrl !== '';
            if ($subUrl !== '' && (($hasXray && !empty($deliver['sub'])) || $wantsApp)) {
                $blocks[] = ManifoldTemplates::render('sub', ['{url}' => self::code($subUrl)]);
            }
            $blocks[] = ManifoldTemplates::render('username', ['{username}' => self::code($email)]);
            if ($wantsApp) {
                $signIn = ManifoldLinks::appSignIn($subUrl, $email);
                $open = self::appOpenUrl($subUrl, $email, (string) ($meta['domain'] ?? ''));
                $blocks[] = $open !== ''
                    ? ManifoldTemplates::render('app', ['{link}' => htmlspecialchars($open, ENT_QUOTES, 'UTF-8'), '{app}' => self::plain($appName), '{signin}' => self::code($signIn)])
                    // Without the bot's address there is nothing clickable: the link to paste.
                    : self::t('appCopy', ['{app}' => self::plain($appName), '{signin}' => self::code($signIn)]);
            }
            if (!empty($deliver['links']) && $grouped[ManifoldLinks::KIND_XRAY]) {
                $lines = [];
                foreach ($grouped[ManifoldLinks::KIND_XRAY] as $link) {
                    $remark = ManifoldLinks::remark($link);
                    $lines[] = ($remark !== '' ? '▫️ ' . self::plain($remark) . "\n" : '') . self::code($link);
                }
                $blocks[] = ManifoldTemplates::render('links', ['{links}' => implode("\n\n", $lines)]);
            }
            $text = implode("\n\n", array_filter($blocks, fn($b) => $b !== ''));

            $rows = [];
            if ($index === 0 && is_string($meta['reply_markup'] ?? null)) {
                $given = json_decode($meta['reply_markup'], true);
                if (is_array($given) && is_array($given['inline_keyboard'] ?? null)) {
                    $rows = $given['inline_keyboard'];
                }
            }
            // A button that adds the subscription to Happ (growth centre) and the app's download page.
            if ($hasXray && !empty($deliver['sub']) && $subUrl !== '') {
                $happ = json_decode((string) ManifoldSales::appKeyboard($subUrl), true);
                foreach ((array) ($happ['inline_keyboard'] ?? []) as $row) {
                    $rows[] = $row;
                }
            }
            if ($wantsApp && ($profile['app_url'] ?? '') !== '') {
                $rows[] = [['text' => self::t('appDownload', ['{app}' => $appName]), 'url' => $profile['app_url']]];
            }
            $markup = $rows ? json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

            // The subscription's QR code carries the message as its caption when it fits.
            $qr = $hasXray && !empty($deliver['qr']) && !empty($deliver['sub']) && $subUrl !== '';
            if ($qr && $text !== '' && mb_strlen(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')) <= 1000) {
                $steps[] = ['type' => 'qr', 'content' => $subUrl, 'caption' => $text, 'reply_markup' => $markup, 'background' => true, 'carries_text' => true];
            } else {
                if ($qr) {
                    $steps[] = ['type' => 'qr', 'content' => $subUrl, 'caption' => '', 'background' => true];
                }
                if ($text !== '' || $markup !== null) {
                    $steps[] = ['type' => 'text', 'text' => $text !== '' ? $text : self::code($email), 'reply_markup' => $markup];
                }
            }
            // The app's sign-in QR code: scanned in the app it signs in with both values.
            if ($wantsApp && !empty($deliver['app_qr'])) {
                $steps[] = ['type' => 'qr', 'content' => ManifoldLinks::appSignIn($subUrl, $email), 'background' => false,
                    'caption' => ManifoldTemplates::render('app_qr', ['{app}' => self::plain($appName), '{username}' => self::code($email), '{n}' => (string) ($index + 1)])];
            }
        }
        return $steps;
    }

    /** Sends what compose() made. */
    public static function run(array $steps, $userId, ?string $token = null): void
    {
        foreach ($steps as $step) {
            switch ($step['type']) {
                case 'document':
                    self::sendFile($userId, $step['name'], $step['body'], $step['caption'], $token);
                    break;
                case 'qr':
                    $sent = self::sendQr($userId, $step['content'], $step['caption'], $step['reply_markup'] ?? null, $token, !empty($step['background']));
                    if (!$sent && !empty($step['carries_text'])) {
                        // No QR code (too long, or no image library): the message still goes.
                        self::sendText($userId, $step['caption'], $step['reply_markup'] ?? null, $token);
                    }
                    break;
                default:
                    self::sendText($userId, $step['text'], $step['reply_markup'] ?? null, $token);
            }
        }
    }

    /**
     * Sends a service. $intro replaces the first line (for a renewal or a link change);
     * $replyMarkup (an inline keyboard) goes on the message with the service's details.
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
        $accounts = self::package($panel, $service);
        if (!$accounts) {
            return false;
        }
        if (($panel['subvip'] ?? '') === 'onsubvip' && !empty($invoice['id_invoice'])) {
            // The bot serves the first account's subscription at its own address.
            $accounts[0]['sub_url'] = "https://$domainhosts/sub/" . $invoice['id_invoice'];
        }
        // An OpenVPN profile that asks for its login: the password comes from the panel.
        if (!empty($profile['deliver']['openvpn'])) {
            $api = null;
            foreach ($accounts as &$account) {
                foreach (ManifoldLinks::group($account['links'])[ManifoldLinks::KIND_OPENVPN] as $link) {
                    $ovpn = ManifoldLinks::openvpnProfile($link);
                    if ($ovpn !== null && $ovpn['password'] === '') {
                        $api = $api ?? new ManifoldApi($panel);
                        $r = $api->get($account['email']);
                        $account['password'] = $r['ok'] ? (string) ($r['obj']['client']['password'] ?? '') : '';
                        break;
                    }
                }
            }
            unset($account);
        }
        $figures = self::figures($invoice, $isTest);
        $steps = self::compose($accounts, $profile, [
            'title' => $intro ?? self::t($isTest ? 'headerTest' : 'header'),
            'product' => self::plain((string) ($invoice['name_product'] ?? '')),
            'location' => self::plain((string) ($invoice['Service_location'] ?? $panel['name_panel'] ?? '')),
            'volume' => $figures['volume'],
            'days' => $figures['days'],
            'domain' => (string) ($domainhosts ?? ''),
            'reply_markup' => is_string($replyMarkup) ? $replyMarkup : null,
        ]);
        self::run($steps, $userId, $token);
        return true;
    }

    /**
     * A delivery with made-up values, so an admin sees the templates as a customer would:
     * OpenVPN, WireGuard, L2TP/IPsec, a V2Ray link and the app, with every block on but
     * the subscription QR code (which would carry the message as its caption).
     */
    public static function sample(): array
    {
        $ovpn = "# DE-OVPN-demo_1234\nclient\ndev tun\nproto udp\nremote de.example.com 1194\n<auth-user-pass>\ndemo_1234\nX7pQ2mLk9sTa4vBn\n</auth-user-pass>\n";
        $accounts = [[
            'email' => 'demo_1234',
            'sub_url' => 'https://sub.example.com/sub/8990d3b8af2e41dc',
            'links' => [
                'openvpn://' . rtrim(strtr(base64_encode($ovpn), '+/', '-_'), '='),
                'wireguard://ULaQxD24QGq6XBdI9Y4owI9UR9RloDIioN0KJlE3PXE%3D@de.example.com:51820?address=10.0.0.2%2F32&publickey=LLwo23Tdppkf6qAY9oxUfxlvrDyyfu%2FasBIvbgEDNE8%3D#DE-WG-demo_1234',
                'l2tp://demo_1234:X7pQ2mLk9sTa4vBn@de.example.com?ipsec=1&psk=SharedKey123#DE-L2TP-demo_1234',
                'vless://00000000-0000-4000-8000-000000000000@de.example.com:443?type=tcp&security=reality#DE-VLESS-demo_1234',
            ],
        ]];
        $profile = ManifoldProfile::DEFAULTS;
        $profile['deliver'] = array_fill_keys(ManifoldProfile::DELIVERABLES, true);
        $profile['deliver']['qr'] = false;
        global $domainhosts;
        return self::compose($accounts, $profile, [
            'title' => self::t('header'),
            'product' => self::plain(self::t('sampleProduct')),
            'location' => 'Germany',
            'volume' => self::t('volumeGb', ['{gb}' => 50]),
            'days' => self::t('days', ['{days}' => 30]),
            'domain' => (string) ($domainhosts ?? ''),
            'reply_markup' => null,
        ]);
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

    private static function sendText($userId, string $text, $replyMarkup, ?string $token): void
    {
        $chunks = splitTelegramText($text);
        foreach ($chunks as $n => $chunk) {
            $msg = ['chat_id' => $userId, 'text' => $chunk, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
            if ($replyMarkup !== null && $n === count($chunks) - 1) {
                $msg['reply_markup'] = $replyMarkup;
            }
            telegram('sendmessage', $msg, $token);
        }
    }

    private static function sendFile($userId, string $name, string $body, string $caption, ?string $token): void
    {
        $path = qrTempPath(bin2hex(random_bytes(6)) . '.tmp');
        if (@file_put_contents($path, $body) === false) {
            return;
        }
        $payload = ['chat_id' => $userId, 'document' => new CURLFile($path, 'text/plain', $name)];
        if ($caption !== '') {
            $payload['caption'] = $caption;
            $payload['parse_mode'] = 'HTML';
        }
        telegram('sendDocument', $payload, $token);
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
        $payload = ['chat_id' => $userId, 'photo' => new CURLFile($path)];
        if ($caption !== '') {
            $payload['caption'] = $caption;
            $payload['parse_mode'] = 'HTML';
        }
        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }
        $r = telegram('sendphoto', $payload, $token);
        @unlink($path);
        return is_array($r) && !empty($r['ok']);
    }
}
