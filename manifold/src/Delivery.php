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

    /**
     * Finds the product a service was sold or last renewed as, for its deliver settings and its
     * number of accounts: the latest paid renewal names its product, as the service view reads it.
     */
    public static function productOf(array $invoice): ?array
    {
        global $pdo;
        if (!empty($invoice['username'])) {
            try {
                $st = $pdo->prepare("SELECT value FROM service_other WHERE username = ? AND type IN ('extend_user', 'extends_not_user') AND status IN ('paid', '') ORDER BY id DESC LIMIT 1");
                $st->execute([(string) $invoice['username']]);
                $value = json_decode((string) $st->fetchColumn(), true);
                $code = is_array($value) ? (string) ($value['code_product'] ?? '') : '';
                if ($code !== '' && !in_array($code, ['custom_volume', 'customvolume'], true)) {
                    $st = $pdo->prepare('SELECT * FROM product WHERE code_product = ? LIMIT 1');
                    $st->execute([$code]);
                    $row = $st->fetch(PDO::FETCH_ASSOC);
                    if (is_array($row)) {
                        return $row;
                    }
                }
            } catch (Throwable $e) {
                error_log('[manifold] renewed product: ' . $e->getMessage());
            }
        }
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
            $entries = [];
            $pages = false;
            if (!empty($account['sub_id'])) {
                // A panel that tells each link's location also serves the per-location pages.
                $e = $api->subEntries($account['sub_id']);
                if ($e['ok']) {
                    $entries = $e['entries'];
                    $links = array_column($entries, 'link');
                    $pages = true;
                } else {
                    $r = $api->subLinks($account['sub_id']);
                    if ($r['ok'] && is_array($r['obj'])) {
                        $links = array_values(array_filter($r['obj'], 'is_string'));
                    }
                }
            }
            $out[] = ['email' => $account['email'], 'sub_url' => $subUrl, 'panel_sub_url' => $subUrl, 'links' => $links, 'entries' => $entries, 'pages' => $pages];
        }
        return $out;
    }

    /** An app location's flag, from its two-letter country code. */
    public static function flag(string $cc): string
    {
        $cc = strtoupper(trim($cc));
        if (!preg_match('/^[A-Z]{2}$/', $cc)) {
            return '';
        }
        return mb_chr(0x1F1E6 + ord($cc[0]) - 65) . mb_chr(0x1F1E6 + ord($cc[1]) - 65);
    }

    /** "🇩🇪 Germany", or '' for a link in no location. */
    public static function placeName(array $entry): string
    {
        $name = trim((string) ($entry['location'] ?? ''));
        if ($name === '') {
            return '';
        }
        return trim(self::flag((string) ($entry['countryCode'] ?? '')) . ' ' . $name);
    }

    /**
     * An account's links of one kind with their locations, in the panel's location order
     * (links in no location last); $primary (an app location id) first when it has one.
     *
     * @return array<int, array{link: string, location: string, countryCode: string, locationId: int, sortOrder: int}>
     */
    public static function linksOfKind(array $account, string $kind, int $primary = 0): array
    {
        $entries = $account['entries'] ?? [];
        if (!$entries) {
            $entries = array_map(fn($l) => ['link' => $l, 'location' => '', 'countryCode' => '', 'locationId' => 0, 'sortOrder' => 0], $account['links'] ?? []);
        }
        $out = [];
        foreach (array_values($entries) as $i => $entry) {
            if (is_string($entry['link'] ?? null) && ManifoldLinks::kind($entry['link']) === $kind) {
                $entry['i'] = $i;
                $out[] = $entry;
            }
        }
        usort($out, function ($a, $b) use ($primary) {
            $rank = fn($e) => [
                $primary > 0 && intval($e['locationId'] ?? 0) === $primary ? 0 : 1,
                intval($e['locationId'] ?? 0) > 0 ? 0 : 1,
                intval($e['sortOrder'] ?? 0),
                $e['i'],
            ];
            return $rank($a) <=> $rank($b);
        });
        return $out;
    }

    /** The panel's page with every location's files: <subscription>/openvpn or /wireguard. */
    public static function filesPage(string $subUrl, string $kind): string
    {
        $base = rtrim((string) preg_replace('/[?#].*$/', '', $subUrl), '/');
        return preg_match('~^https?://~i', $base) ? $base . '/' . $kind : '';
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
     * days (all HTML-ready), domain (the bot's host), reply_markup (an inline keyboard
     * for the first message with the service's details) and panel (its marzban_panel row).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function compose(array $accounts, array $profile, array $meta): array
    {
        $deliver = $profile['deliver'];
        // A delivery of some accounts only (people added by an upgrade) numbers them in the whole service.
        $count = intval($meta['count'] ?? 0) ?: count($accounts);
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

            // 1. Files: OpenVPN (with its login under it), then WireGuard. With several
            // locations only the first location's file is sent, with a button to the panel's
            // page of every location's file; an older panel without that page sends them all.
            $primary = intval($profile['primary_location'] ?? 0);
            $pageBase = (string) ($account['panel_sub_url'] ?? $subUrl);
            foreach ([ManifoldLinks::KIND_OPENVPN, ManifoldLinks::KIND_WIREGUARD] as $kind) {
                if (empty($deliver[$kind])) {
                    continue;
                }
                $files = [];
                foreach (self::linksOfKind($account, $kind, $primary) as $entry) {
                    $file = $kind === ManifoldLinks::KIND_OPENVPN ? ManifoldLinks::openvpnProfile($entry['link']) : ManifoldLinks::wireguardConf($entry['link']);
                    if ($file !== null) {
                        $files[] = [$entry, $file];
                    }
                }
                $total = count($files);
                $page = !empty($account['pages']) && $total > 1 ? self::filesPage($pageBase, $kind) : '';
                if ($page !== '') {
                    $files = array_slice($files, 0, 1);
                }
                $used = [];
                foreach ($files as [$entry, $file]) {
                    $place = self::placeName($entry);
                    $where = $place !== '' ? '· ' . self::plain($place) : '';
                    // A location's name makes the file's name; the panel's remark otherwise.
                    $base = $place !== '' ? ManifoldLinks::fileName((string) $entry['location'], $kind) . ($kind === ManifoldLinks::KIND_WIREGUARD ? '-WG' : '') : ManifoldLinks::fileName($file['remark'], $kind);
                    $markup = null;
                    if ($page !== '') {
                        $label = ManifoldTemplates::render('more', ['{protocol}' => $kind === ManifoldLinks::KIND_OPENVPN ? 'OpenVPN' : 'WireGuard', '{count}' => (string) ($total - 1)]);
                        $markup = json_encode(['inline_keyboard' => [[['text' => $label !== '' ? strip_tags($label) : '📥', 'url' => $page, 'style' => 'primary']]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                    if ($kind === ManifoldLinks::KIND_OPENVPN) {
                        $user = $file['username'] !== '' ? $file['username'] : $email;
                        $pass = $file['password'] !== '' ? $file['password'] : (string) ($account['password'] ?? '');
                        $caption = ManifoldTemplates::render('openvpn', [
                            '{location}' => $where,
                            '{username}' => self::code($user),
                            '{password}' => $pass !== '' ? self::code($pass) : '—',
                            '{remark}' => self::plain($file['remark']),
                        ]);
                        $steps[] = ['type' => 'document', 'name' => self::uniqueName($used, $base, '.ovpn'), 'body' => $file['profile'], 'caption' => $caption, 'reply_markup' => $markup];
                        continue;
                    }
                    $caption = ManifoldTemplates::render('wireguard', ['{location}' => $where, '{remark}' => self::plain($file['remark'])]);
                    $steps[] = ['type' => 'document', 'name' => self::uniqueName($used, $base, '.conf'), 'body' => $file['conf'], 'caption' => $caption, 'reply_markup' => $markup];
                    if (!empty($deliver['wg_qr'])) {
                        $steps[] = ['type' => 'qr', 'content' => $file['conf'], 'caption' => ManifoldTemplates::render('wireguard_qr', ['{remark}' => self::plain($place !== '' ? $place : $file['remark'])]), 'background' => false];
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
                $n = intval($account['n'] ?? 0) ?: $index + 1;
                $blocks[] = ManifoldTemplates::render('account', ['{n}' => (string) $n, '{count}' => (string) $count, '{username}' => self::code($email)]);
            }
            if (!empty($deliver['l2tp'])) {
                // Every location's L2TP server in one block: the login is the same on all.
                $servers = [];
                foreach (self::linksOfKind($account, ManifoldLinks::KIND_L2TP, intval($profile['primary_location'] ?? 0)) as $entry) {
                    $l = ManifoldLinks::l2tp($entry['link']);
                    if ($l !== null) {
                        $servers[] = [$entry, $l];
                    }
                }
                if ($servers) {
                    $first = $servers[0][1];
                    $ipsec = (bool) array_filter($servers, fn($s) => $s[1]['ipsec']);
                    $psks = array_values(array_unique(array_filter(array_map(fn($s) => $s[1]['psk'], $servers), fn($p) => $p !== '')));
                    $line = function (array $s, string $value): string {
                        $place = self::placeName($s[0]);
                        return ($place !== '' ? self::plain($place) . ' ' : '') . self::code($value);
                    };
                    $serverText = count($servers) === 1
                        ? self::code($first['server'])
                        : "\n" . implode("\n", array_map(fn($s) => $line($s, $s[1]['server']), $servers));
                    $pskText = count($psks) <= 1
                        ? self::code($psks[0] ?? '')
                        : "\n" . implode("\n", array_map(fn($s) => $line($s, $s[1]['psk']), array_filter($servers, fn($s) => $s[1]['psk'] !== '')));
                    $blocks[] = ManifoldTemplates::render($ipsec ? 'l2tp' : 'l2tp_noipsec', [
                        '{server}' => $serverText,
                        '{username}' => self::code($first['username']),
                        '{password}' => self::code($first['password']),
                        '{psk}' => $pskText,
                        '{remark}' => self::plain($first['remark']),
                    ]);
                }
            }
            $wantsApp = !empty($deliver['app']) && $subUrl !== '';
            if ($subUrl !== '' && (($hasXray && !empty($deliver['sub'])) || $wantsApp)) {
                $blocks[] = ManifoldTemplates::render('sub', ['{url}' => self::code($subUrl)]);
            }
            $blocks[] = ManifoldTemplates::render('username', ['{username}' => self::code($email)]);
            $open = '';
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

            // Buttons, most useful first: the app's one-tap sign-in, the subscription page, the
            // app's download page, Happ, then the keyboard the caller gave (the connection guide).
            $rows = [];
            if ($wantsApp && $open !== '') {
                $label = ManifoldTemplates::render('app_button', ['{app}' => $appName]);
                if ($label !== '') {
                    $rows[] = [['text' => strip_tags($label), 'url' => $open, 'style' => 'success']];
                }
            }
            // The account's whole page with the connection guide, inside Telegram where it can be.
            foreach (ManifoldMiniApp::rows((array) ($meta['panel'] ?? []), [['sub_url' => $pageBase]]) as $row) {
                $rows[] = $row;
            }
            if ($wantsApp && ($profile['app_url'] ?? '') !== '') {
                $rows[] = [['text' => self::t('appDownload', ['{app}' => $appName]), 'url' => $profile['app_url'], 'style' => 'primary']];
            }
            if ($hasXray && !empty($deliver['sub']) && $subUrl !== '') {
                $happ = json_decode((string) ManifoldSales::appKeyboard($subUrl), true);
                foreach ((array) ($happ['inline_keyboard'] ?? []) as $row) {
                    $rows[] = $row;
                }
            }
            if ($index === 0 && is_string($meta['reply_markup'] ?? null)) {
                $given = json_decode($meta['reply_markup'], true);
                if (is_array($given) && is_array($given['inline_keyboard'] ?? null)) {
                    foreach ($given['inline_keyboard'] as $row) {
                        $rows[] = $row;
                    }
                }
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
                    'caption' => ManifoldTemplates::render('app_qr', ['{app}' => self::plain($appName), '{username}' => self::code($email), '{n}' => (string) (intval($account['n'] ?? 0) ?: $index + 1)])];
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
                    self::sendFile($userId, $step['name'], $step['body'], $step['caption'], $token, $step['reply_markup'] ?? null);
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
        return self::deliver($panel, $service, $invoiceId, $userId, $replyMarkup, $token, $intro, null, null);
    }

    /**
     * Sends the accounts $emails of a service, numbered in the whole service, under $product's
     * name and figures: the people an upgrade added, as a purchase of that plan sends them.
     */
    public static function sendAccounts(array $panel, string $service, array $emails, $userId, ?array $product, ?string $token = null): bool
    {
        $intro = self::t('headerAdded', ['{count}' => (string) count(ManifoldBundle::accounts((string) $panel['code_panel'], $service))]);
        return self::deliver($panel, $service, null, $userId, null, $token, $intro, $product, $emails);
    }

    private static function deliver(array $panel, string $service, $invoiceId, $userId, $replyMarkup, ?string $token, ?string $intro, ?array $product, ?array $only): bool
    {
        global $domainhosts;
        if (isTelegramChatIdEmpty($userId)) {
            return false;
        }
        $invoice = $invoiceId ? select('invoice', '*', 'id_invoice', $invoiceId, 'select') : false;
        if (!is_array($invoice)) {
            $invoice = select('invoice', '*', 'username', $service, 'select') ?: [];
        }
        $isTest = $product === null && self::isTest($invoice);
        $profile = ManifoldProfile::effective($panel, $isTest ? null : ($product ?? self::productOf($invoice)), $isTest);
        $accounts = self::package($panel, $service);
        if (!$accounts) {
            return false;
        }
        if (($panel['subvip'] ?? '') === 'onsubvip' && !empty($invoice['id_invoice'])) {
            // The bot serves the first account's subscription at its own address.
            $accounts[0]['sub_url'] = ManifoldSubAddress::url($invoice, $domainhosts);
        }
        $count = count($accounts);
        if ($only !== null) {
            foreach ($accounts as $i => &$account) {
                $account['n'] = $i + 1;
            }
            unset($account);
            $accounts = array_values(array_filter($accounts, fn($a) => in_array($a['email'], $only, true)));
            if (!$accounts) {
                return false;
            }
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
        $figures = self::figures($product !== null ? ['Volume' => $product['Volume_constraint'] ?? 0, 'Service_time' => $product['Service_time'] ?? 0] : $invoice, $isTest);
        $steps = self::compose($accounts, $profile, [
            'title' => $intro ?? self::t($isTest ? 'headerTest' : 'header'),
            'product' => self::plain((string) ($product['name_product'] ?? $invoice['name_product'] ?? '')),
            'location' => self::plain((string) ($invoice['Service_location'] ?? $panel['name_panel'] ?? '')),
            'volume' => $figures['volume'],
            'days' => $figures['days'],
            'domain' => (string) ($domainhosts ?? ''),
            'reply_markup' => is_string($replyMarkup) ? $replyMarkup : null,
            'count' => $count,
            'panel' => $panel,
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
        $ovpn = fn(string $cc, string $host) => 'openvpn://' . rtrim(strtr(base64_encode("# {$cc}-OVPN-demo_1234\nclient\ndev tun\nproto udp\nremote {$host} 1194\n<auth-user-pass>\ndemo_1234\nX7pQ2mLk9sTa4vBn\n</auth-user-pass>\n"), '+/', '-_'), '=');
        $wg = fn(string $cc, string $host) => 'wireguard://ULaQxD24QGq6XBdI9Y4owI9UR9RloDIioN0KJlE3PXE%3D@' . $host . ':51820?address=10.0.0.2%2F32&publickey=LLwo23Tdppkf6qAY9oxUfxlvrDyyfu%2FasBIvbgEDNE8%3D#' . $cc . '-WG-demo_1234';
        $l2tp = fn(string $cc, string $host) => 'l2tp://demo_1234:X7pQ2mLk9sTa4vBn@' . $host . '?ipsec=1&psk=SharedKey123#' . $cc . '-L2TP-demo_1234';
        $places = [['DE', 'Germany', 'de.example.com', 1], ['NL', 'Netherlands', 'nl.example.com', 2], ['FI', 'Finland', 'fi.example.com', 3]];
        $entries = [];
        foreach ($places as [$cc, $name, $host, $order]) {
            foreach ([$ovpn($cc, $host), $wg($cc, $host), $l2tp($cc, $host)] as $link) {
                $entries[] = ['link' => $link, 'location' => $name, 'countryCode' => $cc, 'locationId' => $order, 'sortOrder' => $order];
            }
        }
        $entries[] = ['link' => 'vless://00000000-0000-4000-8000-000000000000@de.example.com:443?type=tcp&security=reality#DE-VLESS-demo_1234', 'location' => 'Germany', 'countryCode' => 'DE', 'locationId' => 1, 'sortOrder' => 1];
        $accounts = [[
            'email' => 'demo_1234',
            'sub_url' => 'https://sub.example.com/sub/8990d3b8af2e41dc',
            'panel_sub_url' => 'https://sub.example.com/sub/8990d3b8af2e41dc',
            'links' => array_column($entries, 'link'),
            'entries' => $entries,
            'pages' => true,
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
        // A reseller's bot loads its own Bot API helpers, without the splitter.
        $chunks = function_exists('splitTelegramText') ? splitTelegramText($text) : [$text];
        foreach ($chunks as $n => $chunk) {
            $msg = ['chat_id' => $userId, 'text' => $chunk, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
            if ($replyMarkup !== null && $n === count($chunks) - 1) {
                $msg['reply_markup'] = $replyMarkup;
            }
            telegram('sendmessage', $msg, $token);
        }
    }

    private static function sendFile($userId, string $name, string $body, string $caption, ?string $token, ?string $replyMarkup = null): void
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
        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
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
