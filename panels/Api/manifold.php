<?php
// Manifold Bot: HTTP client for the Manifold panel API (github.com/FarzadSec/Manifold).
//
// A Manifold panel row keeps the panel address (with its web base path) in url_panel and
// an API token in password_panel. Every call answers the panel's envelope
// {"success": bool, "msg": string, "obj": any}; ManifoldApi::call() turns transport
// errors, HTTP errors and success:false into one shape so callers check one thing.

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../manifold/src/Tls.php';

class ManifoldApi
{
    private string $base;
    private string $token;
    private int $timeoutMs;
    private string $proxy = '';

    public function __construct(array $panel)
    {
        global $request_exec_timeout;
        $this->base = rtrim(normalizeManifoldUrl((string) ($panel['url_panel'] ?? '')), '/');
        $this->token = trim((string) ($panel['password_panel'] ?? ''));
        // Manifold Bot: a panel can be reached through a SOCKS5 / HTTP proxy (growth centre).
        $proxies = function_exists('config_get') ? json_decode((string) config_get('growth', 'panel_proxy', '{}'), true) : [];
        $this->proxy = is_array($proxies) ? trim((string) ($proxies[(string) ($panel['code_panel'] ?? '')] ?? '')) : '';
        $this->timeoutMs = intval($request_exec_timeout ?? 0) > 0 ? intval($request_exec_timeout) : 20000;
    }

    /**
     * @return array{ok: bool, status: int, obj: mixed, msg: string, raw: string, refused?: bool} refused: by the certificate check
     */
    public function call(string $method, string $path, $body = null, array $query = []): array
    {
        $url = $this->base . $path;
        if ($query) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'obj' => null, 'msg' => 'curl init failed', 'raw' => ''];
        }
        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $this->token];
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, $this->timeoutMs);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, min(8000, $this->timeoutMs));
        $proxy = [];
        if ($this->proxy !== '') {
            // The panel's proxy is used even when the environment lists hosts to reach directly.
            $proxy = [CURLOPT_PROXY => $this->proxy, CURLOPT_NOPROXY => ''];
            if (stripos($this->proxy, 'socks5') === 0) {
                $proxy[CURLOPT_PROXYTYPE] = stripos($this->proxy, 'socks5h') === 0 ? CURLPROXY_SOCKS5_HOSTNAME : CURLPROXY_SOCKS5;
            }
            curl_setopt_array($ch, $proxy);
        }
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } elseif (strtoupper($method) === 'POST') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, '{}');
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw = ManifoldTls::exec($ch, $url, $headers, ['proxy' => $proxy]);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) {
            if (ManifoldTls::refusal() !== '') {
                return ['ok' => false, 'status' => 0, 'obj' => null, 'msg' => ManifoldTls::refusal(), 'raw' => '', 'refused' => true];
            }
            $error = curl_error($ch);
            return ['ok' => false, 'status' => 0, 'obj' => null, 'msg' => $error !== '' ? $error : 'request failed', 'raw' => ''];
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            $msg = $status === 401 || $status === 403
                ? 'token rejected (HTTP ' . $status . ')'
                : ($status === 404 ? 'API not found at this address (HTTP 404): check the panel address and its base path' : 'unexpected answer (HTTP ' . $status . ')');
            return ['ok' => false, 'status' => $status, 'obj' => null, 'msg' => $msg, 'raw' => substr((string) $raw, 0, 300)];
        }
        $ok = $status >= 200 && $status < 300 && !empty($json['success']);
        return [
            'ok' => $ok,
            'status' => $status,
            'obj' => $json['obj'] ?? null,
            'msg' => (string) ($json['msg'] ?? ''),
            'raw' => '',
        ];
    }

    // --- panel ---------------------------------------------------------------

    public function status(): array
    {
        return $this->call('GET', '/panel/api/server/status');
    }

    public function defaultSettings(): array
    {
        return $this->call('POST', '/panel/api/setting/defaultSettings');
    }

    /** Inbounds that hold accounts, with protocol, port, remark and hosting node. */
    public function inbounds(): array
    {
        return $this->call('GET', '/panel/api/inbounds/options');
    }

    /** App locations: a name and country with the inbounds that serve it. */
    public function locations(): array
    {
        return $this->call('GET', '/panel/api/app/locations');
    }

    public function nodes(): array
    {
        return $this->call('GET', '/panel/api/nodes/list');
    }

    // --- accounts ------------------------------------------------------------

    public function get(string $email): array
    {
        // The query alias keeps names with dots or slashes intact.
        return $this->call('GET', '/panel/api/clients/get', null, ['email' => $email]);
    }

    public function exists(string $email): bool
    {
        $r = $this->get($email);
        return $r['ok'] && is_array($r['obj']);
    }

    public function add(array $client, array $inboundIds): array
    {
        return $this->call('POST', '/panel/api/clients/add', ['client' => $client, 'inboundIds' => array_values(array_map('intval', $inboundIds))]);
    }

    public function update(string $email, array $fields): array
    {
        return $this->call('POST', '/panel/api/clients/update', $fields, ['email' => $email]);
    }

    public function delete(string $email): array
    {
        return $this->call('POST', '/panel/api/clients/del', null, ['email' => $email]);
    }

    public function attach(string $email, array $inboundIds): array
    {
        return $this->call('POST', '/panel/api/clients/' . rawurlencode($email) . '/attach', ['inboundIds' => array_values(array_map('intval', $inboundIds))]);
    }

    /**
     * Gives the service whose first account is $email $count accounts (Manifold 0.30+): new ones
     * copy the first account's plan with keys and logins of their own, a smaller count removes
     * the last of $others. $limits (userLimit, limitIp, limitHwid, speedLimit) go on every account.
     * An older panel answers 404.
     */
    public function setAccounts(string $email, int $count, array $others, array $limits = []): array
    {
        $body = ['count' => $count, 'accounts' => array_values(array_map('strval', $others))];
        foreach (['userLimit', 'limitIp', 'limitHwid', 'speedLimit'] as $key) {
            if (isset($limits[$key])) {
                $body[$key] = intval($limits[$key]);
            }
        }
        return $this->call('POST', '/panel/api/clients/' . rawurlencode($email) . '/accounts', $body);
    }

    public function resetTraffic(string $email): array
    {
        return $this->call('POST', '/panel/api/clients/resetTraffic/' . rawurlencode($email));
    }

    /** Every share link of one subscription: Xray links, wireguard://, openvpn://, l2tp://. */
    public function subLinks(string $subId): array
    {
        return $this->call('GET', '/panel/api/clients/subLinks/' . rawurlencode($subId));
    }

    /**
     * The same links as subLinks() with the inbound and app location of each (Manifold
     * 0.21+). ok is false on an older panel, which has no such call.
     *
     * @return array{ok: bool, entries: array<int, array{link: string, inboundId: int, protocol: string, locationId: int, location: string, countryCode: string, city: string, sortOrder: int}>}
     */
    public function subEntries(string $subId): array
    {
        $r = $this->call('GET', '/panel/api/clients/subEntries/' . rawurlencode($subId));
        if (!$r['ok'] || !is_array($r['obj'])) {
            return ['ok' => false, 'entries' => []];
        }
        $entries = [];
        foreach ($r['obj'] as $e) {
            if (!is_array($e) || !is_string($e['link'] ?? null) || trim($e['link']) === '') {
                continue;
            }
            $entries[] = [
                'link' => trim($e['link']),
                'inboundId' => intval($e['inboundId'] ?? 0),
                'protocol' => (string) ($e['protocol'] ?? ''),
                'locationId' => intval($e['locationId'] ?? 0),
                'location' => (string) ($e['location'] ?? ''),
                'countryCode' => strtoupper((string) ($e['countryCode'] ?? '')),
                'city' => (string) ($e['city'] ?? ''),
                'sortOrder' => intval($e['sortOrder'] ?? 0),
            ];
        }
        return ['ok' => true, 'entries' => $entries];
    }

    /** email => last time online in Unix milliseconds (0 = never). */
    public function lastOnline(): array
    {
        return $this->call('POST', '/panel/api/clients/lastOnline');
    }

    /** Emails online right now. */
    public function onlines(): array
    {
        return $this->call('POST', '/panel/api/clients/onlines');
    }

    /**
     * The subscription address the panel itself hands out for each email: it honours
     * the panel's domain plan (a reseller's own domain, a host per user), which the
     * bot cannot work out from the settings alone.
     *
     * @return array<string, string> email => subscription URL
     */
    public function subscriptionUrls(array $emails): array
    {
        $r = $this->call('POST', '/panel/api/clients/exportCsv', ['emails' => array_values($emails)]);
        if (!$r['ok'] || !is_string($r['obj'])) {
            return [];
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $r['obj']);
        $lines = preg_split('/\r?\n/', trim((string) $csv));
        $header = str_getcsv(array_shift($lines) ?? '', ',', '"', '');
        $nameAt = array_search('name', $header, true);
        $subAt = array_search('subscription', $header, true);
        if ($nameAt === false || $subAt === false) {
            return [];
        }
        $out = [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $row = str_getcsv($line, ',', '"', '');
            if (isset($row[$nameAt], $row[$subAt]) && $row[$subAt] !== '') {
                $out[$row[$nameAt]] = $row[$subAt];
            }
        }
        return $out;
    }
}

/** Accepts a bare host, a host:port or a full address with the panel's base path. */
function normalizeManifoldUrl(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . $url;
    }
    // People paste the address of a page they had open in the panel.
    $url = preg_replace('#/panel(/.*)?$#', '', $url);
    return rtrim($url, '/');
}

/** Called by the bot's generic panel pages; same shape as status_server_xui(). */
function status_server_manifold(array $panel): array
{
    $r = (new ManifoldApi($panel))->status();
    if (!$r['ok']) {
        return ['error' => $r['msg'] !== '' ? $r['msg'] : 'HTTP ' . $r['status']];
    }
    return ['status' => 200, 'body' => json_encode(['success' => true, 'obj' => $r['obj']])];
}
