<?php
// Manifold Bot: test_upgrade.php's first case against a real Manifold panel instead of the fake
// one. Not part of run.sh: start a panel with a VLESS and a WireGuard inbound, then run
//   MB_LIVE_MANIFOLD_URL=http://127.0.0.1:2053/base MB_LIVE_MANIFOLD_TOKEN=... php live_upgrade.php
require __DIR__ . '/harness.php';

$url = getenv('MB_LIVE_MANIFOLD_URL') ?: '';
$token = getenv('MB_LIVE_MANIFOLD_TOKEN') ?: '';
if ($url === '' || $token === '') {
    echo "skipped: set MB_LIVE_MANIFOLD_URL and MB_LIVE_MANIFOLD_TOKEN\n";
    exit(0);
}

/** One call to the live panel's API. */
function live(string $method, string $path, ?array $body = null): array
{
    $ch = curl_init(rtrim((string) getenv('MB_LIVE_MANIFOLD_URL'), '/') . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . getenv('MB_LIVE_MANIFOLD_TOKEN'), 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
        CURLOPT_PROXY => '',
    ]);
    $r = json_decode((string) curl_exec($ch), true);
    return is_array($r) ? $r : [];
}

mb_setup();
mb_admin_ready();
mb_add_manifold_panel('Manifold DE', ['url_panel' => $url, 'linksubx' => $url, 'password_panel' => $token]);
mb_setting('roll_Status', 'rolleoff');
$profile = function (string $code, array $settings): void {
    mb_q("INSERT INTO manifold_profile (scope, ref, settings, updated_at) VALUES ('product', ?, ?, ?)", [$code, json_encode($settings), time()]);
};
$one = mb_add_product('Manifold DE', 'One user', 100000);
$profile($one, ['accounts' => 1, 'user_limit' => 1, 'device_limit' => 1]);
$two = mb_add_product('Manifold DE', 'WireGuard for two', 180000);
$profile($two, ['accounts' => 2, 'user_limit' => 1, 'device_limit' => 2]);

$u = 7001;
$inv = mb_buy($u, $one);
$svc = (string) ($inv['username'] ?? '');
$before = live('GET', '/panel/api/clients/get?email=' . rawurlencode($svc))['obj'] ?? [];
mb_check('bought on the live panel', $svc !== '' && ($before['client']['email'] ?? '') === $svc, json_encode($before));

mb_q('UPDATE user SET Balance = 1000000 WHERE id = ?', [$u]);
mb_cb($u, 'extend_' . $inv['id_invoice']);
mb_cb($u, 'serviceextendselect_' . $two);
$c = mb_cb($u, 'confirmserivce');

$first = live('GET', '/panel/api/clients/get?email=' . rawurlencode($svc))['obj'] ?? [];
$second = live('GET', '/panel/api/clients/get?email=' . rawurlencode($svc . '_2'))['obj'] ?? [];
mb_check('live: second account on the same inbounds', ($second['client']['email'] ?? '') === $svc . '_2' && ($second['inboundIds'] ?? null) === ($first['inboundIds'] ?? []), json_encode($second));
mb_check('live: first account untouched', ($first['client']['privateKey'] ?? '') === ($before['client']['privateKey'] ?? '-') && ($first['client']['subId'] ?? '') === ($before['client']['subId'] ?? '-'));
mb_check('live: own WireGuard key and subscription', ($second['client']['privateKey'] ?? '') !== '' && $second['client']['privateKey'] !== $first['client']['privateKey']
    && ($second['client']['subId'] ?? '') !== $first['client']['subId']);
mb_check('live: plan limits on both', ($first['client']['limitHwid'] ?? null) === 2 && ($second['client']['limitHwid'] ?? null) === 2 && ($second['client']['userLimit'] ?? null) === 1);
mb_check('live: renewed volume and time on both', ($second['client']['expiryTime'] ?? 0) === ($first['client']['expiryTime'] ?? -1) && ($second['client']['totalGB'] ?? 0) === 30 * MB_GB);
mb_check('live: comments as a two-person purchase', str_ends_with((string) ($first['client']['comment'] ?? ''), ' | 1/2') && str_ends_with((string) ($second['client']['comment'] ?? ''), ' | 2/2'), ($first['client']['comment'] ?? '') . ' / ' . ($second['client']['comment'] ?? ''));

$docs = array_values(array_filter($c, fn($x) => strtolower($x['method']) === 'senddocument' && (string) ($x['params']['chat_id'] ?? '') === (string) $u));
$bodies = implode("\n", array_map(fn($d) => (string) ($d['params']['document_body'] ?? ''), $docs));
mb_check('live: the second person\'s WireGuard file is sent', $docs !== [] && str_contains($bodies, 'PrivateKey = ' . ($second['client']['privateKey'] ?? '-')) && !str_contains($bodies, (string) $first['client']['privateKey']), $bodies);
mb_check('live: their subscription link', mb_contains(mb_texts($c, $u), '/' . ($second['client']['subId'] ?? '-')) && mb_contains(mb_texts($c, $u), 'کاربر 2 از 2'), implode("\n", mb_texts($c, $u)));

mb_done();
