<?php
// Manifold Bot: what one purchase on a Manifold panel creates and hands out.
//
// A panel has defaults; a product may replace them. The effective profile of a purchase
// is DEFAULTS, then the panel's settings, then the product's, so a product only needs to
// store what it changes and a panel-wide change reaches every product that inherits it.

class ManifoldProfile
{
    /** Protocols the panel can attach an account to. */
    public const PROTOCOLS = ['vless', 'vmess', 'trojan', 'shadowsocks', 'hysteria', 'tuic', 'wireguard', 'openvpn', 'l2tp', 'mtproto', 'amneziawg'];

    /** What a delivery can contain. */
    public const DELIVERABLES = ['sub', 'qr', 'app', 'app_qr', 'links', 'wireguard', 'wg_qr', 'openvpn', 'l2tp'];

    public const DEFAULTS = [
        // Where the accounts are made. inbounds, when not empty, is used as it is;
        // otherwise every enabled inbound of the chosen locations and protocols
        // (an empty list meaning all of them) is picked at purchase time, so an inbound
        // added to a location later is part of new purchases without editing products.
        'locations' => [],
        'protocols' => [],
        'inbounds' => [],
        // Accounts made per purchase: a plan for two people is two accounts, so each
        // person has their own WireGuard peer and OpenVPN/L2TP login.
        'accounts' => 1,
        // each: every account gets the plan's whole volume; split: the volume is shared out.
        'volume_mode' => 'each',
        // Per account. 0 = no limit.
        'ip_limit' => 0,       // simultaneous IPs on Xray inbounds (limitIp)
        'user_limit' => 0,     // simultaneous OpenVPN and L2TP sessions (userLimit)
        'device_limit' => 0,   // devices that may fetch the subscription or sign in to the app (limitHwid)
        'speed_limit' => 0,    // Mbps in each direction
        'group' => '',         // group name on the panel, to find these accounts there
        'deliver' => [
            'sub' => true,       // subscription link
            'qr' => true,        // QR code of the subscription link
            'app' => true,       // sign-in details for the VPN app (subscription link + username)
            'app_qr' => true,    // the app's sign-in QR code (dtconnect://login), scanned in the app
            'links' => true,     // V2Ray/Xray share links as text
            'wireguard' => true, // WireGuard .conf files
            'wg_qr' => false,    // a QR code of each WireGuard config, for the phone app
            'openvpn' => true,   // .ovpn profiles
            'l2tp' => true,      // L2TP/IPsec server, username, password and key
        ],
        'app_name' => 'DT Connect',
        // The app's download page, shown as a button under the sign-in QR code; empty, no button.
        'app_url' => '',
    ];

    public static function table(): string
    {
        return 'manifold_profile';
    }

    /** Raw settings stored for a panel or product, or null when none are stored. */
    public static function stored(string $scope, string $ref): ?array
    {
        global $pdo;
        try {
            $st = $pdo->prepare('SELECT settings FROM manifold_profile WHERE scope = ? AND ref = ?');
            $st->execute([$scope, $ref]);
            $raw = $st->fetchColumn();
        } catch (Throwable $e) {
            error_log('[manifold] profile read: ' . $e->getMessage());
            return null;
        }
        if (!is_string($raw)) {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    public static function save(string $scope, string $ref, array $settings): void
    {
        global $pdo;
        $settings = self::clean($settings);
        $st = $pdo->prepare('INSERT INTO manifold_profile (scope, ref, settings, updated_at) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_at = VALUES(updated_at)');
        $st->execute([$scope, $ref, json_encode($settings, JSON_UNESCAPED_UNICODE), time()]);
    }

    public static function forget(string $scope, string $ref): void
    {
        global $pdo;
        $pdo->prepare('DELETE FROM manifold_profile WHERE scope = ? AND ref = ?')->execute([$scope, $ref]);
    }

    /** The panel's defaults, filled in. */
    public static function forPanel(array $panel): array
    {
        $stored = self::stored('panel', (string) ($panel['code_panel'] ?? '')) ?? [];
        return self::merge(self::DEFAULTS, $stored);
    }

    /**
     * What a purchase of $product on $panel creates. $product may be a product row, or
     * null for a test account or a custom-volume purchase, which use the panel's defaults.
     */
    public static function effective(array $panel, ?array $product, bool $isTest = false): array
    {
        $profile = self::forPanel($panel);
        $code = is_array($product) ? (string) ($product['code_product'] ?? '') : '';
        if (!$isTest && $code !== '' && !in_array($code, ['usertest', 'customvolume', 'custom_volume'], true)) {
            $own = self::stored('product', $code);
            if ($own !== null) {
                $profile = self::merge($profile, $own);
            }
        }
        if ($isTest) {
            // A test account is one account, whatever the plan it previews.
            $profile['accounts'] = 1;
        }
        return $profile;
    }

    public static function merge(array $base, array $over): array
    {
        foreach ($over as $key => $value) {
            if ($key === 'deliver' && is_array($value)) {
                $base['deliver'] = array_replace($base['deliver'] ?? [], array_map('boolval', $value));
            } elseif (array_key_exists($key, self::DEFAULTS)) {
                $base[$key] = $value;
            }
        }
        return self::clean($base);
    }

    /** Coerces stored values to what the rest of the code expects. */
    public static function clean(array $p): array
    {
        $out = [];
        foreach ($p as $key => $value) {
            switch ($key) {
                case 'locations':
                case 'inbounds':
                    $out[$key] = array_values(array_unique(array_filter(array_map('intval', (array) $value), fn($v) => $v > 0)));
                    break;
                case 'protocols':
                    $out[$key] = array_values(array_unique(array_intersect(array_map('strval', (array) $value), self::PROTOCOLS)));
                    break;
                case 'accounts':
                    $out[$key] = max(1, min(20, intval($value)));
                    break;
                case 'volume_mode':
                    $out[$key] = $value === 'split' ? 'split' : 'each';
                    break;
                case 'ip_limit':
                case 'user_limit':
                case 'device_limit':
                case 'speed_limit':
                    $out[$key] = max(0, min(100000, intval($value)));
                    break;
                case 'group':
                case 'app_name':
                    $out[$key] = mb_substr(trim(strip_tags((string) $value)), 0, 64);
                    break;
                case 'app_url':
                    $url = trim((string) $value);
                    $out[$key] = preg_match('~^https?://[^\s<>"]+$~i', $url) && strlen($url) <= 300 ? $url : '';
                    break;
                case 'deliver':
                    $out[$key] = [];
                    foreach ((array) $value as $k => $v) {
                        if (in_array($k, self::DELIVERABLES, true)) {
                            $out[$key][$k] = (bool) $v;
                        }
                    }
                    break;
            }
        }
        return $out;
    }

    /**
     * The inbound ids a purchase attaches its accounts to, chosen from the panel's
     * current inbounds (each an InboundOption: id, protocol, enable, ...) and locations.
     *
     * @return int[]
     */
    public static function resolveInbounds(array $profile, array $inbounds, array $locations): array
    {
        $byId = [];
        foreach ($inbounds as $inbound) {
            if (is_array($inbound) && isset($inbound['id'])) {
                $byId[intval($inbound['id'])] = $inbound;
            }
        }
        $holdsAccounts = function (array $inbound): bool {
            return in_array((string) ($inbound['protocol'] ?? ''), self::PROTOCOLS, true);
        };
        if (!empty($profile['inbounds'])) {
            return array_values(array_filter($profile['inbounds'], fn($id) => isset($byId[$id]) && $holdsAccounts($byId[$id])));
        }
        $pool = array_keys($byId);
        if (!empty($profile['locations'])) {
            $inLocations = [];
            foreach ($locations as $location) {
                if (in_array(intval($location['id'] ?? 0), $profile['locations'], true)) {
                    foreach ((array) ($location['inboundIds'] ?? []) as $id) {
                        $inLocations[intval($id)] = true;
                    }
                }
            }
            $pool = array_values(array_filter($pool, fn($id) => isset($inLocations[$id])));
        }
        $ids = [];
        foreach ($pool as $id) {
            $inbound = $byId[$id];
            if (empty($inbound['enable']) || !$holdsAccounts($inbound)) {
                continue;
            }
            if (!empty($profile['protocols']) && !in_array((string) $inbound['protocol'], $profile['protocols'], true)) {
                continue;
            }
            $ids[] = $id;
        }
        sort($ids);
        return $ids;
    }

    /** Volume each account gets, in bytes, for a plan of $total bytes (0 = unlimited). */
    public static function volumePerAccount(array $profile, int $total): int
    {
        if ($total <= 0) {
            return 0;
        }
        $n = max(1, intval($profile['accounts'] ?? 1));
        return ($profile['volume_mode'] ?? 'each') === 'split' ? intdiv($total, $n) : $total;
    }
}
