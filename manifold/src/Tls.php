<?php
// Manifold Bot: the certificate check of every connection to a VPN panel. The bot sends its
// token or password on these connections, so the panel at the other end has to prove who it is.
//
// - A certificate that a public authority vouches for is all a panel needs; it can be renewed
//   at will.
// - Any other certificate (self-signed, expired, a panel reached by its IP) is trusted by
//   itself: the admin confirms its fingerprint once, and from then on only that key is
//   accepted (CURLOPT_PINNEDPUBLICKEY). When a public certificate stands for another name than
//   the address, that name is kept instead, so its renewals need nobody.
// - Panels that were in the database when this check arrived are trusted as they answer the
//   first time, and the admin is told.
//
// What is known of a server is kept per host:port in the config table, scope "tls":
//   {"ok": time}                      its public certificate has been seen
//   {"pin": "sha256//…", "fp": "…"}   this key only
//   {"name": "…", "fp": "…"}          a public certificate for this name
//   plus "new": {…}, "told": time     what it shows now, waiting for the admin

final class ManifoldTls
{
    private const SCOPE = 'tls';
    private const GRACE = '!grace';
    private const TELL_AGAIN = 86400;
    /** curl's answers to a certificate it does not take: 51 and 60, and 90 for another key. */
    private const CERT_ERRORS = [51, 60, 90];
    private static string $refusal = '';
    /** @var array<string, int> servers refused in this process, not looked at again for a minute */
    private static array $refused = [];
    /** curl's error number of the last look at a certificate */
    private static int $shakeError = 0;

    /**
     * curl_exec() for a panel. $url is what the handle was given, $headers its header list.
     * On a refusal it returns false like curl does, curl_errno() is set and refusal() says why.
     *
     * @param array{proxy?: array<int, mixed>, first?: bool} $options proxy: the handle's proxy
     *        options, for looking at the certificate the same way; first: take a server that was
     *        never seen as it is (subscription addresses, which carry no credential of the bot)
     */
    public static function exec($ch, string $url, array $headers = [], array $options = [])
    {
        self::$refusal = '';
        $key = self::key($url);
        $known = $key === null ? [] : self::known($key);
        self::apply($ch, $url, $known, $headers);
        $result = curl_exec($ch);
        $errno = curl_errno($ch);
        if (!in_array($errno, self::CERT_ERRORS, true)) {
            if ($errno === 0 && $key !== null && $known === []) {
                self::remember($key, ['ok' => time()]);
            }
            return $result;
        }

        $target = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        if (!empty($options['first']) && self::key($target) !== null && self::key($target) !== $key && ($options['hop'] ?? 0) < 2 && !isset($known['name'])) {
            // A subscription address that redirects: the certificate is the next server's.
            curl_setopt($ch, CURLOPT_URL, $target);
            return self::exec($ch, $target, $headers, ['hop' => ($options['hop'] ?? 0) + 1] + $options);
        }
        if ($key === null || self::key($target) === null || (self::$refused[$key] ?? 0) > time() || !function_exists('config_set')) {
            self::$refusal = self::text('refusedShort', ['{host}' => (string) parse_url($url, PHP_URL_HOST)]);
            return false;
        }

        $seen = self::look($url, $options['proxy'] ?? []);
        if ($seen === null) {
            return false;
        }
        $known = self::known($key, true);
        if (!empty($seen['public'])) {
            // It has a public certificate now: go on with that one, and with any later one.
            self::put($key, ['ok' => time()]);
            self::apply($ch, $url, ['pin' => $seen['pin']], $headers);
            return curl_exec($ch);
        }
        if ($known === [] && (!empty($options['first']) || self::graced($url))) {
            $first = self::identity($seen) + ['by' => 'first', 'at' => time()];
            if (self::remember($key, $first)) {
                self::tell(isset($seen['name']) ? 'keptName' : 'pinnedFirst', self::describe($key, $seen));
            }
            $known = self::known($key, true);
        }
        if (self::same($known, $seen)) {
            self::apply($ch, $url, $known, $headers);
            return curl_exec($ch);
        }
        self::refuse($key, $known, $seen);
        return false;
    }

    /** Why the last exec() refused a certificate, for the admin's screen; '' when it did not. */
    public static function refusal(): string
    {
        return self::$refusal;
    }

    /**
     * For an address an admin has just typed: null when the bot can go on with it, otherwise
     * the question to ask, whose button confirms the certificate shown.
     *
     * @return array{text: string, keyboard: string}|null
     */
    public static function ask(string $url): ?array
    {
        $key = self::key($url);
        $seen = $key === null ? null : self::look($url);
        if ($seen === null || !empty($seen['public'])) {
            return null;
        }
        $known = self::known($key, true);
        if (self::same($known, $seen)) {
            return null;
        }
        self::put($key, ['new' => self::identity($seen), 'told' => time()] + $known);
        return [
            'text' => self::text('ask', self::describe($key, $seen)),
            'keyboard' => self::button($key, $seen),
        ];
    }

    /**
     * The admin pressed the button of ask() or of a refusal: the certificate it showed is
     * trusted. Returns the server's host:port, or null when it shows another one by now.
     */
    public static function confirm(string $keyHash, string $fingerprint): ?string
    {
        foreach (config_all(self::SCOPE, true) as $key => $raw) {
            $row = json_decode((string) $raw, true);
            if ($key === self::GRACE || self::hash((string) $key) !== $keyHash || !is_array($row['new'] ?? null)) {
                continue;
            }
            if (!hash_equals(self::short((string) $row['new']['fp']), $fingerprint)) {
                return null;
            }
            self::put((string) $key, $row['new'] + ['by' => 'admin', 'at' => time()]);
            return (string) $key;
        }
        return null;
    }

    /** Notes, once, the panels that were there before the check (db/migrations/018). */
    public static function startGrace(): void
    {
        global $pdo;
        $hosts = [];
        foreach ($pdo->query('SELECT url_panel, linksubx FROM marzban_panel')->fetchAll(PDO::FETCH_ASSOC) as $panel) {
            foreach ([$panel['url_panel'], $panel['linksubx']] as $url) {
                $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
                if ($host !== '') {
                    $hosts[$host] = true;
                }
            }
        }
        $pdo->prepare('INSERT IGNORE INTO config (scope, name, value) VALUES (?, ?, ?)')
            ->execute([self::SCOPE, self::GRACE, json_encode(array_map('strval', array_keys($hosts)))]);
        config_all(self::SCOPE, true);
    }

    /** host:port of an https address, null for anything else. */
    public static function key(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
            return null;
        }
        $key = strtolower($parts['host']) . ':' . ($parts['port'] ?? 443);
        return strlen($key) <= 180 ? $key : sha1($key);
    }

    /** The curl options that hold a connection to what is known of its server. */
    public static function options(string $url, array $known, array $headers = []): array
    {
        if (isset($known['pin'])) {
            return [
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_PINNEDPUBLICKEY => (string) $known['pin'],
            ];
        }
        $options = [CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2];
        if (isset($known['name']) && preg_match('~^(https://(?:[^/@?#]*@)?)(\[[^\]]+\]|[^/:?#]+)(?::(\d+))?~i', $url, $m)) {
            // Checked against the certificate's name, still sent to the address and with its Host.
            $port = $m[3] ?? '443';
            $options[CURLOPT_URL] = $m[1] . $known['name'] . ':' . $port . substr($url, strlen($m[0]));
            $options[CURLOPT_CONNECT_TO] = [$known['name'] . ':' . $port . ':' . $m[2] . ':' . $port];
            $options[CURLOPT_HTTPHEADER] = array_merge($headers, ['Host: ' . $m[2] . (isset($m[3]) ? ':' . $m[3] : '')]);
        }
        return $options;
    }

    private static function apply($ch, string $url, array $known, array $headers): void
    {
        curl_setopt_array($ch, self::options($url, $known, $headers));
    }

    /**
     * The certificate a server shows, without sending it a request.
     *
     * @return array{public: bool, pin: string, fp: string, names: string[], issuer: string, until: int, name?: string}|null
     */
    private static function look(string $url, array $proxy = []): ?array
    {
        $public = self::shake(self::options($url, []), $url, $proxy);
        if ($public !== null) {
            return ['public' => true] + $public;
        }
        if (!in_array(self::$shakeError, self::CERT_ERRORS, true)) {
            // It does not answer at all.
            return null;
        }
        // Signed by a public authority, for another name than the address?
        $signed = self::shake([CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 0], $url, $proxy);
        if ($signed !== null) {
            $name = self::pickName($signed['names']);
            if ($name !== null) {
                $byName = self::shake(self::options($url, ['name' => $name]), $url, $proxy);
                if ($byName !== null) {
                    return ['public' => false, 'name' => $name] + $byName;
                }
            }
        }
        $any = self::shake([CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0], $url, $proxy);
        return $any === null ? null : ['public' => false] + $any;
    }

    /** One TLS handshake; the certificate when it passed. */
    private static function shake(array $options, string $url, array $proxy): ?array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            self::$shakeError = CURLE_FAILED_INIT;
            return null;
        }
        curl_setopt_array($ch, $proxy + $options + [
            CURLOPT_CONNECT_ONLY => true,
            CURLOPT_CERTINFO => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 8000,
            CURLOPT_TIMEOUT_MS => 10000,
        ]);
        $ok = curl_exec($ch) !== false;
        self::$shakeError = curl_errno($ch);
        $chain = $ok ? curl_getinfo($ch, CURLINFO_CERTINFO) : [];
        unset($ch);
        return self::describePem((string) ($chain[0]['Cert'] ?? ''));
    }

    /** @return array{pin: string, fp: string, names: string[], issuer: string, until: int}|null */
    public static function describePem(string $pem): ?array
    {
        $cert = $pem === '' ? false : @openssl_x509_parse($pem);
        $key = $cert === false ? false : openssl_pkey_get_public($pem);
        $public = $key === false ? false : openssl_pkey_get_details($key);
        if ($public === false) {
            return null;
        }
        $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $public['key']));
        $names = [];
        foreach (explode(',', (string) ($cert['extensions']['subjectAltName'] ?? '')) as $entry) {
            if (preg_match('/^\s*(?:DNS|IP Address):\s*(\S+)/', $entry, $m)) {
                $names[] = $m[1];
            }
        }
        $first = fn($value): string => is_array($value) ? (string) reset($value) : (string) $value;
        if ($names === [] && isset($cert['subject']['CN'])) {
            $names[] = $first($cert['subject']['CN']);
        }
        return [
            'pin' => 'sha256//' . base64_encode(hash('sha256', $der, true)),
            'fp' => strtoupper((string) openssl_x509_fingerprint($pem, 'sha256')),
            'names' => $names,
            'issuer' => $first($cert['issuer']['O'] ?? $cert['issuer']['CN'] ?? ''),
            'until' => (int) ($cert['validTo_time_t'] ?? 0),
        ];
    }

    /** A host name to hold a certificate to: its first plain one, or one under its wildcard. */
    public static function pickName(array $names): ?string
    {
        $wild = null;
        foreach ($names as $name) {
            $name = strtolower($name);
            if (preg_match('/^(?=.*[a-z])[a-z0-9-]+(\.[a-z0-9-]+)+$/', $name)) {
                return $name;
            }
            if ($wild === null && preg_match('/^\*((\.[a-z0-9-]+)+)$/', $name, $m)) {
                $wild = 'panel' . $m[1];
            }
        }
        return $wild;
    }

    /** What is kept of a certificate that is trusted. */
    private static function identity(array $seen): array
    {
        return (isset($seen['name']) ? ['name' => $seen['name']] : ['pin' => $seen['pin']]) + ['fp' => $seen['fp']];
    }

    private static function same(array $known, array $seen): bool
    {
        return isset($known['name'])
            ? ($seen['name'] ?? null) === $known['name']
            : isset($known['pin']) && hash_equals((string) $known['pin'], $seen['pin']);
    }

    private static function known(string $key, bool $fresh = false): array
    {
        if (!function_exists('config_all')) {
            return [];
        }
        $row = json_decode((string) (config_all(self::SCOPE, $fresh)[$key] ?? ''), true);
        return is_array($row) ? $row : [];
    }

    private static function put(string $key, array $row): void
    {
        config_set(self::SCOPE, $key, $row);
    }

    /** Stores what the first connection showed; false when another one was quicker. */
    private static function remember(string $key, array $row): bool
    {
        global $pdo;
        if (!function_exists('config_all') || !$pdo instanceof PDO) {
            return false;
        }
        try {
            $stmt = $pdo->prepare('INSERT IGNORE INTO config (scope, name, value) VALUES (?, ?, ?)');
            $stmt->execute([self::SCOPE, $key, json_encode($row)]);
            config_all(self::SCOPE, true);
            return $stmt->rowCount() === 1;
        } catch (PDOException $e) {
            error_log('tls: ' . $e->getMessage());
            return false;
        }
    }

    private static function graced(string $url): bool
    {
        if (!array_key_exists(self::GRACE, config_all(self::SCOPE))) {
            // An update whose table.php has not run yet.
            self::startGrace();
        }
        $hosts = json_decode((string) config_get(self::SCOPE, self::GRACE), true);
        return is_array($hosts) && in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), $hosts, true);
    }

    private static function refuse(string $key, array $known, array $seen): void
    {
        self::$refused[$key] = time() + 60;
        self::$refusal = self::text('refusedShort', ['{host}' => $key]);
        error_log("[tls] $key refused: its certificate is {$seen['fp']}" . (isset($known['fp']) ? ", the trusted one is {$known['fp']}" : ', not vouched for by a public authority'));
        if (($known['new']['fp'] ?? '') === $seen['fp'] && time() - intval($known['told'] ?? 0) < self::TELL_AGAIN) {
            return;
        }
        self::put($key, ['new' => self::identity($seen), 'told' => time()] + $known);
        $was = isset($known['fp']) ? 'refusedChanged' : 'refusedNew';
        self::tell($was, self::describe($key, $seen) + ['{old}' => self::readable((string) ($known['fp'] ?? ''))], self::button($key, $seen));
    }

    private static function button(string $key, array $seen): string
    {
        return (string) json_encode(['inline_keyboard' => [[
            ['text' => self::text('btnTrust'), 'callback_data' => 'mftls:' . self::hash($key) . ':' . self::short($seen['fp'])],
        ]]], JSON_UNESCAPED_UNICODE);
    }

    private static function describe(string $key, array $seen): array
    {
        $h = fn(string $v): string => htmlspecialchars($v !== '' ? $v : '-', ENT_NOQUOTES, 'UTF-8');
        return [
            '{host}' => $h($key),
            '{name}' => $h((string) ($seen['name'] ?? '')),
            '{names}' => $h(implode(', ', array_slice($seen['names'], 0, 5))),
            '{issuer}' => $h($seen['issuer']),
            '{until}' => $seen['until'] > 0 ? gmdate('Y-m-d', $seen['until']) : '-',
            '{fp}' => self::readable($seen['fp']),
        ];
    }

    /** The fingerprint as openssl and browsers write it. */
    private static function readable(string $fingerprint): string
    {
        return $fingerprint === '' ? '-' : implode(':', str_split($fingerprint, 2));
    }

    private static function hash(string $key): string
    {
        return substr(sha1($key), 0, 16);
    }

    private static function short(string $fingerprint): string
    {
        return substr($fingerprint, 0, 32);
    }

    private static function text(string $name, array $vars = []): string
    {
        static $texts = null;
        if ($texts === null) {
            global $adminnumber;
            $lang = function_exists('select') ? (select('user', '*', 'id', $adminnumber, 'select')['lang'] ?? 'fa') : 'en';
            $file = __DIR__ . '/../lang/' . ($lang === 'fa' ? 'fa' : 'en') . '.php';
            $texts = (include $file)['manifold']['tls'] ?? [];
        }
        return strtr((string) ($texts[$name] ?? $name), $vars);
    }

    /** To the bot's owner from the main bot, whichever bot or job made the connection. */
    private static function tell(string $name, array $vars, ?string $keyboard = null): void
    {
        global $APIKEY, $adminnumber;
        require_once __DIR__ . '/BotApi.php';
        $ch = curl_init(telegramApiBase() . '/bot' . $APIKEY . '/sendMessage');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_POSTFIELDS => ['chat_id' => (string) $adminnumber, 'text' => self::text($name, $vars), 'parse_mode' => 'HTML']
                + ($keyboard !== null ? ['reply_markup' => $keyboard] : []),
        ]);
        curl_exec($ch);
    }
}
