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

    /**
     * The protocol families a plan is made of. A plan for OpenVPN, L2TP and WireGuard only
     * leaves the V2Ray family out, so its accounts are never put on an Xray inbound.
     */
    public const KINDS = [
        'xray' => ['vless', 'vmess', 'trojan', 'shadowsocks', 'hysteria', 'tuic', 'mtproto'],
        'wireguard' => ['wireguard', 'amneziawg'],
        'openvpn' => ['openvpn'],
        'l2tp' => ['l2tp'],
    ];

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
        'user_limit' => 0,     // simultaneous users on OpenVPN, L2TP and WireGuard together (userLimit)
        'device_limit' => 0,   // devices that may fetch the subscription or sign in to the app (limitHwid)
        'speed_limit' => 0,    // Mbps in each direction
        'group' => '',         // group name on the panel, to find these accounts there
        // A short delivery by default: files, L2TP values, the subscription link, the
        // username and the app's sign-in link. QR codes and V2Ray links are opt-in.
        'deliver' => [
            'sub' => true,       // subscription link
            'qr' => false,       // QR code of the subscription link
            'app' => true,       // the VPN app's one-tap sign-in link (subscription link + username)
            'app_qr' => false,   // the app's sign-in QR code (dtconnect://login), scanned in the app
            'links' => false,    // V2Ray/Xray share links as text
            'wireguard' => true, // WireGuard .conf files
            'wg_qr' => false,    // a QR code of each WireGuard config, for the phone app
            'openvpn' => true,   // .ovpn profiles
            'l2tp' => true,      // L2TP/IPsec server, username, password and key
        ],
        // With several locations one OpenVPN and one WireGuard file is sent, from this app
        // location (0 = the first), with a button to the panel's page of every location.
        'primary_location' => 0,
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

    /**
     * A product just made by the admin: the limits asked during its creation ($data is the
     * creation flow's saved answers, 'mf_limits') become its own settings.
     */
    public static function fromNewProduct(string $code, $data): void
    {
        $limits = is_array($data) && is_array($data['mf_limits'] ?? null) ? $data['mf_limits'] : [];
        $limits = array_intersect_key($limits, array_flip(['ip_limit', 'user_limit', 'device_limit', 'speed_limit']));
        if ($code === '' || !$limits) {
            return;
        }
        try {
            self::save('product', $code, $limits);
        } catch (Throwable $e) {
            error_log('[manifold] new product limits: ' . $e->getMessage());
        }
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
                case 'primary_location':
                    $out[$key] = max(0, intval($value));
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

    /** The family of a protocol: xray, wireguard, openvpn or l2tp. */
    public static function kindOf(string $protocol): string
    {
        foreach (self::KINDS as $kind => $protocols) {
            if (in_array($protocol, $protocols, true)) {
                return $kind;
            }
        }
        return 'xray';
    }

    /** The protocols a profile takes: its own list, or every protocol when the list is empty. */
    public static function selectedProtocols(array $profile): array
    {
        return !empty($profile['protocols']) ? array_values($profile['protocols']) : self::PROTOCOLS;
    }

    /** Whether a profile takes at least one protocol of a family. */
    public static function hasKind(array $profile, string $kind): bool
    {
        return (bool) array_intersect(self::selectedProtocols($profile), self::KINDS[$kind] ?? []);
    }

    /** The stored form of a selection: [] stands for every protocol. */
    private static function storedProtocols(array $selected): array
    {
        $selected = array_values(array_intersect(self::PROTOCOLS, $selected));
        return count($selected) === count(self::PROTOCOLS) ? [] : $selected;
    }

    /**
     * The protocol list after switching one protocol on or off. Starting from "all", a tap
     * takes that protocol out; null when nothing would be left.
     */
    public static function toggleProtocol(array $profile, string $protocol, array $present = []): ?array
    {
        if (!in_array($protocol, self::PROTOCOLS, true)) {
            return null;
        }
        $selected = self::selectedProtocols($profile);
        if (in_array($protocol, $selected, true)) {
            $selected = array_diff($selected, [$protocol]);
            // The last protocol of a family the panel has: the family is off, so the
            // plan does not count it in for protocols the panel has no inbound of.
            $family = self::KINDS[self::kindOf($protocol)];
            if ($present && !array_intersect($selected, $family, $present)) {
                $selected = array_diff($selected, $family);
            }
        } else {
            $selected[] = $protocol;
        }
        return $selected ? self::storedProtocols($selected) : null;
    }

    /** The protocol list after switching a whole family on or off; null when nothing would be left. */
    public static function toggleKind(array $profile, string $kind): ?array
    {
        if (!isset(self::KINDS[$kind])) {
            return null;
        }
        $selected = self::selectedProtocols($profile);
        $selected = self::hasKind($profile, $kind) ? array_diff($selected, self::KINDS[$kind]) : array_merge($selected, self::KINDS[$kind]);
        return $selected ? self::storedProtocols($selected) : null;
    }

    /** The protocol list of a plan made of these families only. */
    public static function onlyKinds(array $kinds): array
    {
        $selected = [];
        foreach ($kinds as $kind) {
            $selected = array_merge($selected, self::KINDS[$kind] ?? []);
        }
        return self::storedProtocols($selected);
    }

    /**
     * How many of the given inbounds each family has.
     *
     * @return array<string, int> kind => count
     */
    public static function countByKind(array $inboundIds, array $inbounds): array
    {
        $protocolOf = [];
        foreach ($inbounds as $inbound) {
            if (is_array($inbound) && isset($inbound['id'])) {
                $protocolOf[intval($inbound['id'])] = (string) ($inbound['protocol'] ?? '');
            }
        }
        $out = array_fill_keys(array_keys(self::KINDS), 0);
        foreach ($inboundIds as $id) {
            if (isset($protocolOf[$id])) {
                $out[self::kindOf($protocolOf[$id])]++;
            }
        }
        return $out;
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
