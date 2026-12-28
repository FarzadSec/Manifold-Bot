<?php
// Manifold Bot: a small stateful stand-in for the Manifold panel API, for the integration
// tests. Serve it with: php -S 127.0.0.1:8082 tests/integration/mock_manifold.php
// State lives in the JSON file named by MB_MF_STATE. Only the calls the bot's driver makes
// are implemented; the token is "test-token". MB_MF_DOWN=1 makes every call fail.

$stateFile = getenv('MB_MF_STATE') ?: sys_get_temp_dir() . '/mb_manifold.json';

function mf_reply(bool $ok, $obj = null, string $msg = '', int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode(['success' => $ok, 'msg' => $msg, 'obj' => $obj], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

if (getenv('MB_MF_DOWN') === '1' || is_file($stateFile . '.down')) {
    http_response_code(502);
    echo 'Bad Gateway';
    return;
}

// Marzban (/api/admin/token, /api/user/<name>) and Marzneshin (/api/admins/token, /api/users/<name>,
// its subscription at /mzsub/<name>): the reads and deletions the cron makes, for panels that
// report a periodic volume reset. Their users are "others" in the state file (mb_other_add).
$otherPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (preg_match('~^/(api/|mzsub/)~', $otherPath)) {
    $fp = fopen($stateFile, 'c+');
    flock($fp, LOCK_EX);
    $state = json_decode((string) stream_get_contents($fp), true) ?: ['clients' => [], 'calls' => []];
    $state['calls'][] = ['path' => $otherPath, 'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET'];
    header('Content-Type: application/json');
    if (preg_match('~^/api/admins?/token$~', $otherPath)) {
        echo json_encode(['access_token' => 'other-token', 'token_type' => 'bearer']);
    } elseif (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer other-token' && !str_starts_with($otherPath, '/mzsub/')) {
        http_response_code(401);
        echo json_encode(['detail' => 'Not authenticated']);
    } elseif (preg_match('~^/mzsub/(.+)$~', $otherPath, $m)) {
        header('Content-Type: text/plain');
        echo 'vless://00000000-0000-4000-8000-000000000000@203.0.113.7:443#' . rawurldecode($m[1]) . "\n";
    } elseif (preg_match('~^/api/users?/([^/]+)$~', $otherPath, $m) && isset($state['others'][rawurldecode($m[1])])) {
        $name = rawurldecode($m[1]);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'DELETE') {
            unset($state['others'][$name]);
            echo json_encode(['detail' => 'User successfully deleted']);
        } else {
            echo json_encode($state['others'][$name] + ['username' => $name], JSON_UNESCAPED_SLASHES);
        }
    } else {
        http_response_code(404);
        echo json_encode(['detail' => 'User not found']);
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return;
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($auth !== 'Bearer test-token') {
    http_response_code(401);
    echo 'unauthorized';
    return;
}

// A file <state>.slow holding milliseconds makes every call that slow, outside the state lock.
if (is_file($stateFile . '.slow')) {
    usleep(1000 * (int) file_get_contents($stateFile . '.slow'));
}

$fp = fopen($stateFile, 'c+');
flock($fp, LOCK_EX);
$state = json_decode((string) stream_get_contents($fp), true);
if (!is_array($state)) {
    $state = ['clients' => [], 'calls' => []];
}
$save = function () use (&$state, $fp) {
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    fflush($fp);
};

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
$state['calls'][] = ['path' => $path, 'query' => $_GET, 'body' => $body];

$inbounds = [
    ['id' => 1, 'remark' => 'DE-VLESS', 'protocol' => 'vless', 'port' => 443, 'enable' => true],
    ['id' => 2, 'remark' => 'DE-WG', 'protocol' => 'wireguard', 'port' => 51820, 'enable' => true],
    ['id' => 3, 'remark' => 'NL-VLESS', 'protocol' => 'vless', 'port' => 8443, 'enable' => true],
    ['id' => 4, 'remark' => 'DE-OVPN', 'protocol' => 'openvpn', 'port' => 1194, 'enable' => true],
    ['id' => 5, 'remark' => 'DE-L2TP', 'protocol' => 'l2tp', 'port' => 1701, 'enable' => true],
    ['id' => 6, 'remark' => 'NL-OVPN', 'protocol' => 'openvpn', 'port' => 1194, 'enable' => true],
    ['id' => 7, 'remark' => 'NL-WG', 'protocol' => 'wireguard', 'port' => 51820, 'enable' => true],
];
$locations = [
    ['id' => 1, 'name' => 'Germany', 'countryCode' => 'DE', 'city' => 'Frankfurt', 'sortOrder' => 1, 'inboundIds' => [1, 2, 4, 5]],
    ['id' => 2, 'name' => 'Netherlands', 'countryCode' => 'NL', 'city' => '', 'sortOrder' => 2, 'inboundIds' => [3, 6, 7]],
];

// Like the panel: one link per inbound the account is on, in the panel's link forms.
$links = function (array $c, array $inboundIds): array {
    $e = rawurlencode($c['email']);
    $password = (string) ($c['password'] ?? 'pw-' . substr(md5($c['email']), 0, 10));
    // Like the panel, every account has a WireGuard key and address of its own.
    $wgKey = (string) ($c['privateKey'] ?? 'ULaQxD24QGq6XBdI9Y4owI9UR9RloDIioN0KJlE3PXE=');
    $wgHost = intval($c['wgHost'] ?? 2);
    $out = [];
    foreach ($inboundIds as $id) {
        switch (intval($id)) {
            case 1:
                $out[] = 'vless://' . $c['id'] . '@de.example.com:443?type=tcp&security=reality#DE-VLESS-' . $e;
                break;
            case 2:
                $out[] = 'wireguard://' . rawurlencode($wgKey) . '@de.example.com:51820?address=10.0.0.' . $wgHost . '%2F32&publickey=LLwo23Tdppkf6qAY9oxUfxlvrDyyfu%2FasBIvbgEDNE8%3D#DE-WG-' . $e;
                break;
            case 3:
                $out[] = 'vless://' . $c['id'] . '@nl.example.com:8443?type=tcp#NL-VLESS-' . $e;
                break;
            case 4:
                $profile = "# DE-OVPN-{$c['email']}\nclient\ndev tun\nremote de.example.com 1194\n<auth-user-pass>\n{$c['email']}\n{$password}\n</auth-user-pass>\n";
                $out[] = 'openvpn://' . rtrim(strtr(base64_encode($profile), '+/', '-_'), '=');
                break;
            case 5:
                $out[] = 'l2tp://' . $e . ':' . rawurlencode($password) . '@de.example.com?ipsec=1&psk=SharedKey123#DE-L2TP-' . $e;
                break;
            case 6:
                $profile = "# NL-OVPN-{$c['email']}\nclient\ndev tun\nremote nl.example.com 1194\n<auth-user-pass>\n{$c['email']}\n{$password}\n</auth-user-pass>\n";
                $out[] = 'openvpn://' . rtrim(strtr(base64_encode($profile), '+/', '-_'), '=');
                break;
            case 7:
                $out[] = 'wireguard://' . rawurlencode($wgKey) . '@nl.example.com:51820?address=10.0.1.' . $wgHost . '%2F32&publickey=LLwo23Tdppkf6qAY9oxUfxlvrDyyfu%2FasBIvbgEDNE8%3D#NL-WG-' . $e;
                break;
        }
    }
    return $out;
};
// The same links with the inbound and app location of each (Manifold 0.21 subEntries).
$entries = function (array $c, array $inboundIds) use ($links, $locations, $inbounds): array {
    $out = [];
    foreach ($inboundIds as $id) {
        $loc = null;
        foreach ($locations as $l) {
            if (in_array(intval($id), $l['inboundIds'], true)) {
                $loc = $l;
            }
        }
        $protocol = '';
        foreach ($inbounds as $i) {
            if ($i['id'] === intval($id)) {
                $protocol = $i['protocol'];
            }
        }
        foreach ($links($c, [$id]) as $link) {
            $out[] = ['link' => $link, 'inboundId' => intval($id), 'protocol' => $protocol, 'locationId' => $loc['id'] ?? 0, 'location' => $loc['name'] ?? '', 'countryCode' => $loc['countryCode'] ?? '', 'city' => $loc['city'] ?? '', 'sortOrder' => $loc['sortOrder'] ?? 0];
        }
    }
    return $out;
};

$newAccount = function (array $client, array $inboundIds) use (&$state): array {
    $email = (string) $client['email'];
    $client['id'] = $client['id'] ?? sprintf('%08x-0000-4000-8000-%012x', crc32($email), mt_rand());
    $client['subId'] = $client['subId'] ?? substr(md5($email . random_bytes(4)), 0, 16);
    $client['password'] = $client['password'] ?? 'pw-' . bin2hex(random_bytes(5));
    $client['privateKey'] = $client['privateKey'] ?? base64_encode(random_bytes(32));
    $client['wgHost'] = $client['wgHost'] ?? 2 + count($state['clients']);
    return ['client' => $client, 'inboundIds' => $inboundIds, 'used' => 0, 'lastOnline' => 0];
};

switch (true) {
    case $path === '/panel/api/server/status':
        mf_reply(true, ['cpu' => 3.5, 'mem' => ['current' => 1, 'total' => 4], 'uptime' => 100, 'xray' => ['state' => 'running', 'version' => '25.1']]);
        break;
    case $path === '/panel/api/setting/defaultSettings':
        mf_reply(true, ['subURI' => 'https://sub.example.com/sub/', 'webDomain' => 'panel.example.com']);
        break;
    case $path === '/panel/api/inbounds/options':
        mf_reply(true, $inbounds);
        break;
    case $path === '/panel/api/app/locations':
        mf_reply(true, $locations);
        break;
    case $path === '/panel/api/nodes/list':
        mf_reply(true, []);
        break;
    case $path === '/panel/api/clients/get':
        $email = (string) ($_GET['email'] ?? '');
        if (!isset($state['clients'][$email])) {
            mf_reply(false, null, 'client not found');
            break;
        }
        $c = $state['clients'][$email];
        mf_reply(true, ['client' => $c['client'], 'inboundIds' => $c['inboundIds'], 'usedTraffic' => $c['used'] ?? 0]);
        break;
    case $path === '/panel/api/clients/add':
        $client = $body['client'] ?? [];
        $email = (string) ($client['email'] ?? '');
        if ($email === '' || isset($state['clients'][$email])) {
            mf_reply(false, null, $email === '' ? 'email required' : 'duplicate email');
            break;
        }
        $state['clients'][$email] = $newAccount($client, $body['inboundIds'] ?? []);
        mf_reply(true, null, 'added');
        break;
    case (bool) preg_match('~^/panel/api/clients/([^/]+)/accounts$~', $path, $m):
        // Manifold 0.30: the accounts of a service, as the panel's SetAccounts makes them.
        if (is_file($stateFile . '.noaccounts')) {
            mf_reply(false, null, 'not found', 404);
            break;
        }
        if (is_file($stateFile . '.accountsfail')) {
            mf_reply(false, null, 'account 2: inbound 2: wireguard: no free address');
            break;
        }
        $base = rawurldecode($m[1]);
        $count = intval($body['count'] ?? 0);
        $others = array_values((array) ($body['accounts'] ?? []));
        if (!isset($state['clients'][$base]) || $count < 1 || $count > 20) {
            mf_reply(false, null, 'user not found: ' . $base);
            break;
        }
        foreach ($others as $o) {
            if (!isset($state['clients'][$o]) || $o === $base) {
                mf_reply(false, null, 'user not found: ' . $o);
                break 2;
            }
        }
        $limits = array_intersect_key($body, array_flip(['userLimit', 'limitIp', 'limitHwid', 'speedLimit']));
        $keep = array_slice($others, 0, $count - 1);
        $removed = array_slice($others, $count - 1);
        foreach (array_merge([$base], $keep) as $e) {
            $state['clients'][$e]['client'] = array_merge($state['clients'][$e]['client'], $limits);
        }
        $out = [['email' => $base, 'subId' => $state['clients'][$base]['client']['subId'], 'created' => false]];
        foreach ($keep as $e) {
            $out[] = ['email' => $e, 'subId' => $state['clients'][$e]['client']['subId'], 'created' => false];
        }
        for ($n = count($keep) + 2; $n <= $count; $n++) {
            $name = $base . '_' . $n;
            while (isset($state['clients'][$name])) {
                $name = $base . '_' . $n . substr(bin2hex(random_bytes(2)), 0, 3);
            }
            $copy = array_diff_key($state['clients'][$base]['client'], array_flip(['id', 'subId', 'password', 'privateKey', 'wgHost']));
            $copy['email'] = $name;
            $state['clients'][$name] = $newAccount($copy, $state['clients'][$base]['inboundIds']);
            $out[] = ['email' => $name, 'subId' => $state['clients'][$name]['client']['subId'], 'created' => true];
        }
        foreach ($removed as $e) {
            unset($state['clients'][$e]);
        }
        mf_reply(true, ['accounts' => $out, 'removed' => $removed]);
        break;
    case $path === '/panel/api/clients/update':
        $email = (string) ($_GET['email'] ?? '');
        if (is_file($stateFile . '.updatefail') && isset($body['expiryTime'])) {
            mf_reply(false, null, 'inbound 2: node unreachable');
            break;
        }
        if (!isset($state['clients'][$email])) {
            mf_reply(false, null, 'client not found');
            break;
        }
        $state['clients'][$email]['client'] = array_merge($state['clients'][$email]['client'], $body);
        mf_reply(true, null, 'updated');
        break;
    case $path === '/panel/api/clients/del':
        $email = (string) ($_GET['email'] ?? '');
        if (is_file($stateFile . '.delfail')) {
            mf_reply(false, null, 'something went wrong (inbound 2: wg set failed)');
            break;
        }
        if (!isset($state['clients'][$email])) {
            // As the panel answers: the deletion is a no-op, reported as an error.
            mf_reply(false, null, "something went wrong (client \"$email\" not found in any inbound or client record)");
            break;
        }
        unset($state['clients'][$email]);
        mf_reply(true, null, 'deleted');
        break;
    case (bool) preg_match('~^/panel/api/clients/([^/]+)/attach$~', $path, $m):
        $email = rawurldecode($m[1]);
        if (!isset($state['clients'][$email])) {
            mf_reply(false, null, 'client not found');
            break;
        }
        $state['clients'][$email]['inboundIds'] = array_values(array_unique(array_merge($state['clients'][$email]['inboundIds'], $body['inboundIds'] ?? [])));
        mf_reply(true);
        break;
    case (bool) preg_match('~^/panel/api/clients/resetTraffic/(.+)$~', $path, $m):
        $email = rawurldecode($m[1]);
        if (isset($state['clients'][$email])) {
            $state['clients'][$email]['used'] = 0;
        }
        mf_reply(true);
        break;
    case (bool) preg_match('~^/panel/api/clients/subLinks/(.+)$~', $path, $m):
        $subId = rawurldecode($m[1]);
        $found = null;
        foreach ($state['clients'] as $c) {
            if (($c['client']['subId'] ?? '') === $subId) {
                $found = $c;
            }
        }
        $found ? mf_reply(true, $links($found['client'], $found['inboundIds'] ?? [])) : mf_reply(false, null, 'not found');
        break;
    case (bool) preg_match('~^/panel/api/clients/subEntries/(.+)$~', $path, $m):
        if (getenv('MB_MF_OLD') === '1' || is_file($stateFile . '.old')) {
            mf_reply(false, null, 'not found', 404);
            break;
        }
        $subId = rawurldecode($m[1]);
        $found = null;
        foreach ($state['clients'] as $c) {
            if (($c['client']['subId'] ?? '') === $subId) {
                $found = $c;
            }
        }
        $found ? mf_reply(true, $entries($found['client'], $found['inboundIds'] ?? [])) : mf_reply(false, null, 'not found');
        break;
    case $path === '/panel/api/clients/lastOnline':
        $map = [];
        foreach ($state['clients'] as $email => $c) {
            if (!empty($c['lastOnline'])) {
                $map[$email] = $c['lastOnline'];
            }
        }
        mf_reply(true, (object) $map);
        break;
    case $path === '/panel/api/clients/onlines':
        mf_reply(true, $state['online'] ?? []);
        break;
    case $path === '/panel/api/clients/exportCsv':
        $rows = ["name,subscription"];
        foreach ((array) ($body['emails'] ?? []) as $email) {
            if (isset($state['clients'][$email])) {
                $rows[] = $email . ',https://sub.example.com/sub/' . $state['clients'][$email]['client']['subId'];
            }
        }
        mf_reply(true, implode("\n", $rows));
        break;
    default:
        mf_reply(false, null, 'not found', 404);
}

$save();
flock($fp, LOCK_UN);
fclose($fp);
