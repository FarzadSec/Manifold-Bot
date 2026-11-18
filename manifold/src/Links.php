<?php
// Manifold Bot: reading the share links a Manifold panel hands out, and turning them
// into the files and values the apps need. The rendering follows the panel's own
// (internal/web/service/client_export.go) so a file from the bot and one downloaded
// from the panel are the same.

class ManifoldLinks
{
    public const KIND_XRAY = 'xray';
    public const KIND_WIREGUARD = 'wireguard';
    public const KIND_OPENVPN = 'openvpn';
    public const KIND_L2TP = 'l2tp';

    public static function kind(string $link): string
    {
        $scheme = strtolower((string) strstr(trim($link), '://', true));
        return match ($scheme) {
            'wireguard' => self::KIND_WIREGUARD,
            'openvpn' => self::KIND_OPENVPN,
            'l2tp' => self::KIND_L2TP,
            default => self::KIND_XRAY,
        };
    }

    /** @return array<string, string[]> kind => links */
    public static function group(array $links): array
    {
        $out = [self::KIND_XRAY => [], self::KIND_WIREGUARD => [], self::KIND_OPENVPN => [], self::KIND_L2TP => []];
        foreach ($links as $link) {
            if (!is_string($link) || trim($link) === '') {
                continue;
            }
            $out[self::kind($link)][] = trim($link);
        }
        return $out;
    }

    /** The name a link carries after '#', or vmess's "ps". */
    public static function remark(string $link): string
    {
        $link = trim($link);
        if (stripos($link, 'vmess://') === 0) {
            $json = json_decode((string) base64_decode(substr($link, 8)), true);
            if (is_array($json) && isset($json['ps'])) {
                return (string) $json['ps'];
            }
        }
        $hash = strrpos($link, '#');
        return $hash === false ? '' : rawurldecode(substr($link, $hash + 1));
    }

    /** Same as the panel's packName(): a safe file name. */
    public static function fileName(string $name, string $fallback = 'config'): string
    {
        $name = trim(preg_replace('/[^A-Za-z0-9._@-]+/', '_', $name), '_.');
        return $name === '' ? $fallback : $name;
    }

    private static function query(string $raw): array
    {
        // '+' is literal inside base64 keys; parse_str would turn it into a space.
        parse_str(str_replace('+', '%2B', $raw), $q);
        $out = [];
        foreach ($q as $key => $value) {
            $out[strtolower((string) $key)] = is_array($value) ? (string) reset($value) : (string) $value;
        }
        return $out;
    }

    /** @return array{conf: string, remark: string}|null */
    public static function wireguardConf(string $link): ?array
    {
        $link = trim($link);
        if (stripos($link, 'wireguard://') !== 0) {
            return null;
        }
        $rest = substr($link, strlen('wireguard://'));
        $remark = '';
        if (($hash = strpos($rest, '#')) !== false) {
            $remark = rawurldecode(substr($rest, $hash + 1));
            $rest = substr($rest, 0, $hash);
        }
        $query = '';
        if (($qm = strpos($rest, '?')) !== false) {
            $query = substr($rest, $qm + 1);
            $rest = substr($rest, 0, $qm);
        }
        $at = strrpos($rest, '@');
        if ($at === false) {
            return null;
        }
        $privateKey = rawurldecode(substr($rest, 0, $at));
        $endpoint = rtrim(substr($rest, $at + 1), '/');
        if ($privateKey === '' || $endpoint === '') {
            return null;
        }
        $q = self::query($query);
        $conf = "[Interface]\nPrivateKey = {$privateKey}\n";
        if (($q['address'] ?? '') !== '') {
            $conf .= "Address = {$q['address']}\n";
        }
        // A link carries the inbound's DNS when it has one. Without it the panel's own
        // client page writes 1.1.1.1, 1.0.0.1, and so does the bot: a full tunnel with no
        // DNS line leaves Windows and Android resolving outside it.
        $conf .= 'DNS = ' . (($q['dns'] ?? '') !== '' ? $q['dns'] : '1.1.1.1, 1.0.0.1') . "\n";
        if (($q['mtu'] ?? '') !== '') {
            $conf .= "MTU = {$q['mtu']}\n";
        }
        $conf .= "\n[Peer]\nPublicKey = " . ($q['publickey'] ?? '') . "\n";
        if (($q['presharedkey'] ?? '') !== '') {
            $conf .= "PresharedKey = {$q['presharedkey']}\n";
        }
        $conf .= "Endpoint = {$endpoint}\n";
        $conf .= "AllowedIPs = 0.0.0.0/0, ::/0\n";
        if (($q['keepalive'] ?? '') !== '') {
            $conf .= "PersistentKeepalive = {$q['keepalive']}\n";
        }
        return ['conf' => $conf, 'remark' => $remark];
    }

    /**
     * A profile carries its login inline (<auth-user-pass> with the username and password
     * on two lines) unless the panel asks the app to prompt for it; then both are ''.
     *
     * @return array{profile: string, remark: string, username: string, password: string}|null
     */
    public static function openvpnProfile(string $link): ?array
    {
        $link = trim($link);
        if (stripos($link, 'openvpn://') !== 0) {
            return null;
        }
        $payload = substr($link, strlen('openvpn://'));
        $payload = strtr($payload, '-_', '+/');
        $payload .= str_repeat('=', (4 - strlen($payload) % 4) % 4);
        $profile = base64_decode($payload, true);
        if (!is_string($profile) || stripos($profile, 'client') === false) {
            return null;
        }
        $remark = '';
        if (preg_match('/^#\s*(.+)$/m', $profile, $m)) {
            $remark = trim($m[1]);
        }
        $username = '';
        $password = '';
        if (preg_match('~<auth-user-pass>\r?\n([^\r\n]*)\r?\n([^\r\n]*)\r?\n?</auth-user-pass>~', $profile, $m)) {
            $username = trim($m[1]);
            $password = trim($m[2]);
        }
        return ['profile' => $profile, 'remark' => $remark, 'username' => $username, 'password' => $password];
    }

    /** @return array{server: string, username: string, password: string, psk: string, ipsec: bool, remark: string}|null */
    public static function l2tp(string $link): ?array
    {
        $link = trim($link);
        if (stripos($link, 'l2tp://') !== 0) {
            return null;
        }
        $rest = substr($link, strlen('l2tp://'));
        $remark = '';
        if (($hash = strpos($rest, '#')) !== false) {
            $remark = rawurldecode(substr($rest, $hash + 1));
            $rest = substr($rest, 0, $hash);
        }
        $query = '';
        if (($qm = strpos($rest, '?')) !== false) {
            $query = substr($rest, $qm + 1);
            $rest = substr($rest, 0, $qm);
        }
        $at = strrpos($rest, '@');
        if ($at === false) {
            return null;
        }
        $auth = substr($rest, 0, $at);
        $server = rtrim(substr($rest, $at + 1), '/');
        $colon = strpos($auth, ':');
        $username = rawurldecode($colon === false ? $auth : substr($auth, 0, $colon));
        $password = $colon === false ? '' : rawurldecode(substr($auth, $colon + 1));
        $q = self::query($query);
        $ipsec = !in_array(strtolower($q['ipsec'] ?? '1'), ['0', 'false', 'off', 'no'], true);
        return ['server' => $server, 'username' => $username, 'password' => $password, 'psk' => $q['psk'] ?? '', 'ipsec' => $ipsec, 'remark' => $remark];
    }

    /**
     * The DT Connect app's sign-in link: the app's QR scanner, a tap on it and a paste into the
     * app all read it, and sign in with both values at once.
     */
    public static function appSignIn(string $subUrl, string $username): string
    {
        return 'dtconnect://login?sub=' . rawurlencode($subUrl) . '&user=' . rawurlencode($username);
    }
}
