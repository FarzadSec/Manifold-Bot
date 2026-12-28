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
    $out = [];
    foreach ($inboundIds as $id) {
        switch (intval($id)) {
            case 1:
                $out[] = 'vless://' . $c['id'] . '@de.example.com:443?type=tcp&security=reality#DE-VLESS-' . $e;
                break;
            case 2:
                $out[] = 'wireguard://ULaQxD24QGq6XBdI9Y4owI9UR9RloDIioN0KJlE3PXE%3D@de.example.com:51820?address=10.0.0.2%2F32&publickey=LLwo23Tdppkf6qAY9oxUfxlvrDyyfu%2FasBIvbgEDNE8%3D#DE-WG-' . $e;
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
                $out[] = 'wireguard://ULaQxD24QGq6XBdI9Y4owI9UR9RloDIioN0KJlE3PXE%3D@nl.example.com:51820?address=10.0.1.2%2F32&publickey=LLwo23Tdppkf6qAY9oxUfxlvrDyyfu%2FasBIvbgEDNE8%3D#NL-WG-' . $e;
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
        $client['id'] = $client['id'] ?? sprintf('%08x-0000-4000-8000-%012x', crc32($email), mt_rand());
        $client['subId'] = $client['subId'] ?? substr(md5($email), 0, 16);
        $state['clients'][$email] = ['client' => $client, 'inboundIds' => $body['inboundIds'] ?? [], 'used' => 0, 'lastOnline' => 0];
        mf_reply(true, null, 'added');
        break;
    case $path === '/panel/api/clients/update':
        $email = (string) ($_GET['email'] ?? '');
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
