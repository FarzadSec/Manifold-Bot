<?php
// Manifold Bot: the panel driver for Manifold.
//
// One bot service is one or more panel accounts (see ManifoldBundle): every operation
// below applies to all of them. The figures a service reports follow its volume mode:
// with 'each' every account has the plan's whole volume and the service shows that
// volume and the busiest account's usage; with 'split' the plan's volume is shared out
// and the service shows the sums. Renewals and add-ons work on those same figures, so
// ManagePanel's arithmetic stays valid for both.

class ManifoldPanelDriver extends BasePanelDriver
{
    private function api(array $panel): ManifoldApi
    {
        return new ManifoldApi($panel);
    }

    private static function fail(string $msg): array
    {
        return ['status' => 'Unsuccessful', 'msg' => $msg];
    }

    private static function randomSecret(int $length = 16): string
    {
        $alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $out;
    }

    /** A WireGuard key pair (Curve25519), or null without libsodium. */
    private static function wireguardKeys(): ?array
    {
        if (!function_exists('sodium_crypto_scalarmult_base')) {
            return null;
        }
        $private = random_bytes(32);
        $private[0] = chr(ord($private[0]) & 248);
        $private[31] = chr((ord($private[31]) & 127) | 64);
        return ['privateKey' => base64_encode($private), 'publicKey' => base64_encode(sodium_crypto_scalarmult_base($private))];
    }

    /** Expiry in the panel's form: Unix ms, 0 = never, negative = that long from first use. */
    private static function expiryMs(int $expire, bool $fromFirstUse): int
    {
        if ($expire <= 0) {
            return 0;
        }
        if ($fromFirstUse) {
            // The panel counts this long from the first connection.
            return -max(3600, $expire - time()) * 1000;
        }
        return $expire * 1000;
    }

    private static function accountStatus(array $client, int $used): string
    {
        $expiry = intval($client['expiryTime'] ?? 0);
        $total = intval($client['totalGB'] ?? 0);
        if (empty($client['enable'])) {
            // The panel switches an account off when its volume or time runs out;
            // report the reason, which is what the bot offers a renewal for.
            if ($expiry > 0 && $expiry <= ManifoldClock::now() * 1000) {
                return 'expired';
            }
            if ($total > 0 && $used >= $total) {
                return 'limited';
            }
            return 'disabled';
        }
        if ($expiry < 0) {
            return 'on_hold';
        }
        if ($expiry > 0 && $expiry <= ManifoldClock::now() * 1000) {
            return 'expired';
        }
        if ($total > 0 && $used >= $total) {
            return 'limited';
        }
        return 'active';
    }

    /** The bot's own subscription address when the panel row asks for it (subvip). */
    private static function botSubscription($invoice, $domainhosts): ?string
    {
        if (is_array($invoice) && !empty($invoice['id_invoice'])) {
            return ManifoldSubAddress::url($invoice, $domainhosts);
        }
        return null;
    }

    /** Fills in the subscription address of accounts that do not have one yet. */
    private function subscriptionUrls(ManifoldApi $api, array $panel, array $accounts): array
    {
        $missing = [];
        foreach ($accounts as $account) {
            if (empty($account['sub_url'])) {
                $missing[] = $account['email'];
            }
        }
        if ($missing) {
            $urls = $api->subscriptionUrls($missing);
            foreach ($accounts as &$account) {
                if (empty($account['sub_url']) && !empty($urls[$account['email']])) {
                    $account['sub_url'] = $urls[$account['email']];
                    ManifoldBundle::setSubscription((string) $panel['code_panel'], $account['email'], $account['sub_id'] ?? null, $account['sub_url']);
                }
            }
            unset($account);
        }
        return $accounts;
    }

    private function linksOf(ManifoldApi $api, array $accounts): array
    {
        $links = [];
        foreach ($accounts as $account) {
            if (empty($account['sub_id'])) {
                continue;
            }
            $r = $api->subLinks($account['sub_id']);
            if ($r['ok'] && is_array($r['obj'])) {
                foreach ($r['obj'] as $link) {
                    if (is_string($link) && $link !== '') {
                        $links[] = $link;
                    }
                }
            }
        }
        return $links;
    }

    /**
     * Reads every account of a service.
     *
     * @return array{ok: bool, msg?: string, notFound?: bool, accounts?: array}
     */
    private function load(ManifoldApi $api, array $panel, string $service): array
    {
        $accounts = ManifoldBundle::accounts((string) $panel['code_panel'], $service);
        foreach ($accounts as $i => &$account) {
            $r = $api->get($account['email']);
            if (!$r['ok'] || !is_array($r['obj'])) {
                if ($i === 0 && ($r['status'] ?? 0) === 200 && stripos($r['msg'], 'not found') !== false) {
                    return ['ok' => false, 'notFound' => true, 'msg' => 'User not found'];
                }
                if (($r['status'] ?? 0) === 200 && stripos($r['msg'], 'not found') !== false) {
                    // A second account deleted by hand on the panel: the service goes on.
                    $account['missing'] = true;
                    continue;
                }
                return ['ok' => false, 'msg' => $r['msg'] !== '' ? $r['msg'] : 'panel request failed'];
            }
            $client = $r['obj']['client'] ?? [];
            $account['client'] = $client;
            $account['inboundIds'] = array_map('intval', (array) ($r['obj']['inboundIds'] ?? []));
            $account['used'] = intval($r['obj']['usedTraffic'] ?? 0);
            if (($account['sub_id'] ?? '') !== ($client['subId'] ?? '')) {
                $account['sub_id'] = $client['subId'] ?? null;
                $account['sub_url'] = null;
            }
        }
        unset($account);
        return ['ok' => true, 'accounts' => array_values(array_filter($accounts, fn($a) => empty($a['missing'])))];
    }

    private function applyToAll(ManifoldApi $api, array $panel, string $service, callable $fields): array
    {
        $errors = [];
        foreach (ManifoldBundle::accounts((string) $panel['code_panel'], $service) as $index => $account) {
            $payload = $fields($account, $index);
            if (!$payload) {
                continue;
            }
            $r = $api->update($account['email'], $payload);
            if (!$r['ok']) {
                $errors[] = $account['email'] . ': ' . ($r['msg'] !== '' ? $r['msg'] : 'HTTP ' . $r['status']);
            }
        }
        if ($errors) {
            return ['status' => false, 'msg' => implode("\n", $errors)];
        }
        return ['status' => true];
    }

    /** Attaches accounts to inbounds the service's profile now selects (never detaches). */
    private function attachNewInbounds(ManifoldApi $api, array $panel, string $service, ?array $product): void
    {
        $profile = ManifoldProfile::effective($panel, $product);
        $inbounds = $api->inbounds();
        if (!$inbounds['ok'] || !is_array($inbounds['obj'])) {
            return;
        }
        $locations = [];
        if (!empty($profile['locations'])) {
            $r = $api->locations();
            $locations = $r['ok'] && is_array($r['obj']) ? $r['obj'] : [];
        }
        $wanted = ManifoldProfile::resolveInbounds($profile, $inbounds['obj'], $locations);
        if (!$wanted) {
            return;
        }
        foreach (ManifoldBundle::accounts((string) $panel['code_panel'], $service) as $account) {
            $r = $api->get($account['email']);
            if (!$r['ok'] || !is_array($r['obj'])) {
                continue;
            }
            $have = array_map('intval', (array) ($r['obj']['inboundIds'] ?? []));
            $add = array_values(array_diff($wanted, $have));
            if ($add) {
                $api->attach($account['email'], $add);
            }
        }
    }

    public function create(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $product = is_array($vars['Get_Data_Product'] ?? null) ? $vars['Get_Data_Product'] : [];
        $code = (string) ($vars['code_product'] ?? '');
        $service = (string) $vars['usernameC'];
        $isTest = $code === 'usertest';
        $profileProduct = $code !== '' ? array_merge($product, ['code_product' => $code]) : null;
        if ($isTest) {
            // The bot also creates with "usertest" when it moves a sold service to another
            // location; the service's invoice tells the two apart and names its product,
            // so a two-person plan stays two accounts in its new location.
            $invoiceRow = select('invoice', '*', 'username', $service, 'select');
            if (is_array($invoiceRow) && !ManifoldDelivery::isTest($invoiceRow)) {
                $isTest = false;
                $profileProduct = ManifoldDelivery::productOf($invoiceRow);
            }
        }
        $profile = ManifoldProfile::effective($panel, $profileProduct, $isTest);
        $api = $this->api($panel);

        $inbounds = $api->inbounds();
        if (!$inbounds['ok'] || !is_array($inbounds['obj'])) {
            return self::fail('Manifold: ' . ($inbounds['msg'] !== '' ? $inbounds['msg'] : 'panel unreachable'));
        }
        $locations = [];
        if (!empty($profile['locations'])) {
            $r = $api->locations();
            $locations = $r['ok'] && is_array($r['obj']) ? $r['obj'] : [];
        }
        $inboundIds = ManifoldProfile::resolveInbounds($profile, $inbounds['obj'], $locations);
        if (!$inboundIds) {
            return self::fail('Manifold: no enabled inbound matches this plan (check its locations and protocols)');
        }

        $firstUse = $isTest ? ($panel['on_hold_test'] ?? '') === '1' : ($panel['conecton'] ?? '') === 'onconecton';
        $expiry = self::expiryMs(intval($vars['expire'] ?? 0), $firstUse);
        $volume = ManifoldProfile::volumePerAccount($profile, intval($vars['data_limit'] ?? 0));
        $count = intval($profile['accounts']);
        $tgId = intval($vars['Data_Config']['from_id'] ?? 0);
        $note = (string) ($vars['note'] ?? '');

        $emails = [$service];
        for ($i = 2; $i <= $count; $i++) {
            $candidate = $service . '_' . $i;
            while ($api->exists($candidate)) {
                $candidate = $service . '_' . $i . substr(bin2hex(random_bytes(2)), 0, 3);
            }
            $emails[] = $candidate;
        }

        $created = [];
        foreach ($emails as $index => $email) {
            $client = [
                'email' => $email,
                'totalGB' => $volume,
                'expiryTime' => $expiry,
                'enable' => true,
                'limitIp' => $profile['ip_limit'],
                'userLimit' => $profile['user_limit'],
                'limitHwid' => $profile['device_limit'],
                'speedLimit' => $profile['speed_limit'],
                'tgId' => $tgId,
                'comment' => trim($note . ($count > 1 ? ' | ' . ($index + 1) . '/' . $count : '')),
            ];
            if ($profile['group'] !== '') {
                $client['group'] = $profile['group'];
            }
            $r = $api->add($client, $inboundIds);
            if (!$r['ok']) {
                // The panel applies inbounds one by one, so a refused call may still have
                // made the account somewhere: take back this one and those made before it.
                foreach (array_merge($created, [$email]) as $undo) {
                    $api->delete($undo);
                }
                return self::fail('Manifold: ' . ($r['msg'] !== '' ? $r['msg'] : 'HTTP ' . $r['status']));
            }
            $created[] = $email;
        }

        $accounts = [];
        foreach ($created as $email) {
            $r = $api->get($email);
            $accounts[] = ['email' => $email, 'sub_id' => $r['ok'] ? ($r['obj']['client']['subId'] ?? null) : null, 'sub_url' => null];
        }
        $urls = $api->subscriptionUrls($created);
        foreach ($accounts as &$account) {
            $account['sub_url'] = $urls[$account['email']] ?? null;
        }
        unset($account);
        ManifoldBundle::save((string) $panel['code_panel'], $service, $accounts, $profile['volume_mode']);

        $links = $this->linksOf($api, $accounts);
        $grouped = ManifoldLinks::group($links);
        $subscription = self::botSubscription($vars['invoice'] ?? false, $vars['domainhosts'] ?? '') ?? ($accounts[0]['sub_url'] ?? '');
        return [
            'status' => 'successful',
            'username' => $service,
            'subscription_url' => $subscription,
            'configs' => $grouped[ManifoldLinks::KIND_XRAY],
            'manifold' => ['accounts' => $accounts, 'inbounds' => $inboundIds],
        ];
    }

    public function read(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $service = (string) $vars['username'];
        $api = $this->api($panel);
        $loaded = $this->load($api, $panel, $service);
        if (!$loaded['ok']) {
            return self::fail($loaded['msg']);
        }
        $accounts = $this->subscriptionUrls($api, $panel, $loaded['accounts']);
        $mode = ManifoldBundle::volumeMode((string) $panel['code_panel'], $service);
        $primary = $accounts[0];
        $client = $primary['client'];

        $online = [];
        $r = $api->onlines();
        if ($r['ok'] && is_array($r['obj'])) {
            $online = array_flip(array_map('strval', $r['obj']));
        }
        $lastSeen = 0;
        $r = $api->lastOnline();
        $lastMap = $r['ok'] && is_array($r['obj']) ? $r['obj'] : [];

        $limit = 0;
        $used = 0;
        $states = [];
        $details = [];
        foreach ($accounts as $account) {
            $c = $account['client'];
            $state = self::accountStatus($c, $account['used']);
            $states[] = $state;
            if ($mode === 'split') {
                $limit += intval($c['totalGB'] ?? 0);
                $used += $account['used'];
            } else {
                $limit = max($limit, intval($c['totalGB'] ?? 0));
                $used = max($used, $account['used']);
            }
            $seen = intval($lastMap[$account['email']] ?? 0);
            $lastSeen = max($lastSeen, $seen);
            $details[] = [
                'email' => $account['email'],
                'status' => $state,
                'used' => $account['used'],
                'total' => intval($c['totalGB'] ?? 0),
                'sub_url' => $account['sub_url'] ?? '',
                'online' => isset($online[$account['email']]),
            ];
        }
        if ($mode === 'split' && in_array(0, array_map(fn($a) => intval($a['client']['totalGB'] ?? 0), $accounts), true)) {
            $limit = 0;
        }

        $expiryMs = intval($client['expiryTime'] ?? 0);
        $expire = $expiryMs > 0 ? intdiv($expiryMs, 1000) : 0;
        if (in_array('expired', $states, true) && $expiryMs > 0 && $expiryMs <= ManifoldClock::now() * 1000) {
            $status = 'expired';
        } elseif ($expiryMs < 0) {
            $status = 'on_hold';
        } elseif (!array_diff($states, ['disabled'])) {
            $status = 'disabled';
        } elseif ($mode === 'split' ? ($limit > 0 && $used >= $limit) : !array_diff($states, ['limited'])) {
            $status = 'limited';
        } else {
            $status = 'active';
        }

        $onlineAt = array_intersect_key($online, array_flip(array_column($accounts, 'email'))) ? 'online'
            : ($lastSeen > 0 ? gmdate('Y-m-d H:i:s', intdiv($lastSeen, 1000)) : null);
        $subscription = self::botSubscription($vars['invoice'] ?? false, $vars['domainhosts'] ?? '') ?? ($primary['sub_url'] ?? '');

        $allLinks = $this->linksOf($api, $accounts);
        return [
            'status' => $status,
            'username' => $service,
            'data_limit' => $limit,
            'expire' => $expire,
            'expiry_time' => $expiryMs,
            'online_at' => $onlineAt,
            'used_traffic' => $used,
            // What proxy apps import, as in the panel's own subscription: the bot's /sub/
            // address and its config buttons serve this list. WireGuard, OpenVPN and L2TP
            // are handed out as files and values by ManifoldDelivery.
            'links' => ManifoldLinks::group($allLinks)[ManifoldLinks::KIND_XRAY],
            'manifold_links' => $allLinks,
            'subscription_url' => $subscription,
            'sub_updated_at' => null,
            'sub_last_user_agent' => null,
            'manifold_accounts' => $details,
            'manifold_volume_mode' => $mode,
        ];
    }

    public function revokeSub(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $service = (string) $vars['username'];
        $api = $this->api($panel);
        $result = $this->applyToAll($api, $panel, $service, function () {
            $fields = [
                'subId' => bin2hex(random_bytes(10)),
                'id' => generateUUID(),
                'password' => self::randomSecret(16),
                'auth' => self::randomSecret(16),
            ];
            $keys = self::wireguardKeys();
            if ($keys !== null) {
                $fields += $keys;
            }
            return $fields;
        });
        if (!$result['status']) {
            return self::fail($result['msg']);
        }
        $accounts = [];
        foreach (ManifoldBundle::accounts((string) $panel['code_panel'], $service) as $account) {
            $r = $api->get($account['email']);
            $account['sub_id'] = $r['ok'] ? ($r['obj']['client']['subId'] ?? null) : null;
            $account['sub_url'] = null;
            $accounts[] = $account;
        }
        $urls = $api->subscriptionUrls(array_column($accounts, 'email'));
        foreach ($accounts as &$account) {
            $account['sub_url'] = $urls[$account['email']] ?? null;
            ManifoldBundle::setSubscription((string) $panel['code_panel'], $account['email'], $account['sub_id'], $account['sub_url']);
        }
        unset($account);
        $grouped = ManifoldLinks::group($this->linksOf($api, $accounts));
        return [
            'status' => 'successful',
            'configs' => $grouped[ManifoldLinks::KIND_XRAY],
            'subscription_url' => $accounts[0]['sub_url'] ?? '',
        ];
    }

    public function remove(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $service = (string) $vars['username'];
        $api = $this->api($panel);
        $errors = [];
        foreach (ManifoldBundle::accounts((string) $panel['code_panel'], $service) as $account) {
            $r = $api->delete($account['email']);
            if (!$r['ok'] && stripos($r['msg'], 'not found') === false) {
                $errors[] = $account['email'] . ': ' . ($r['msg'] !== '' ? $r['msg'] : 'HTTP ' . $r['status']);
            }
        }
        if ($errors) {
            return self::fail(implode("\n", $errors));
        }
        ManifoldBundle::remove((string) $panel['code_panel'], $service);
        return ['status' => 'successful', 'username' => $service];
    }

    public function modify(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $config = is_array($vars['config'] ?? null) ? $vars['config'] : [];
        $allowed = ['totalGB', 'expiryTime', 'enable', 'comment', 'limitIp', 'userLimit', 'limitHwid', 'speedLimit', 'tgId', 'group', 'subId', 'id'];
        $fields = array_intersect_key($config, array_flip($allowed));
        if (!$fields) {
            return ['status' => true];
        }
        return $this->applyToAll($this->api($panel), $panel, (string) $vars['username'], fn() => $fields);
    }

    public function changeStatus(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $enable = ($vars['DataUserOut']['status'] ?? '') !== 'active';
        $r = $this->applyToAll($this->api($panel), $panel, (string) $vars['username'], fn() => ['enable' => $enable]);
        if (!$r['status']) {
            return self::fail($r['msg']);
        }
        return ['status' => 'successful', 'msg' => null];
    }

    public function resetUsage(array $vars)
    {
        $panel = $vars['panel'];
        $api = $this->api($panel);
        $errors = [];
        foreach (ManifoldBundle::accounts((string) $panel['code_panel'], (string) $vars['username']) as $account) {
            $r = $api->resetTraffic($account['email']);
            if (!$r['ok']) {
                $errors[] = $account['email'] . ': ' . ($r['msg'] !== '' ? $r['msg'] : 'HTTP ' . $r['status']);
            }
        }
        return $errors ? ['status' => false, 'msg' => implode("\n", $errors)] : ['status' => true];
    }

    /** Service-level volume (bytes) to each account's volume, by the service's mode. */
    private static function perAccount(array $panel, string $service, int $serviceVolume): int
    {
        if ($serviceVolume <= 0) {
            return 0;
        }
        $accounts = ManifoldBundle::accounts((string) $panel['code_panel'], $service);
        return ManifoldBundle::volumeMode((string) $panel['code_panel'], $service) === 'split'
            ? intdiv($serviceVolume, max(1, count($accounts)))
            : $serviceVolume;
    }

    public function extendService(array $vars)
    {
        $panel = $vars['panel'];
        $service = (string) $vars['username'];
        $api = $this->api($panel);
        $product = is_array($vars['product'] ?? null) ? $vars['product'] : null;
        // Renewed into a plan for another number of people: first the accounts that plan has.
        $invoice = is_array($vars['invoice'] ?? null) ? $vars['invoice'] : ['username' => $service];
        $target = ManifoldUpgrade::target($panel, $product, $invoice);
        $reshaped = null;
        if ($target !== null) {
            $reshaped = ManifoldUpgrade::reshape($api, $panel, $service, $target);
            if (!$reshaped['ok']) {
                return ['status' => false, 'msg' => $reshaped['msg']];
            }
        }
        // A renewal also brings the service onto inbounds added to its plan since it was sold.
        $this->attachNewInbounds($api, $panel, $service, $product);
        $volume = self::perAccount($panel, $service, intval($vars['data_limit_new'] ?? 0));
        $expiry = intval($vars['time_new'] ?? 0) * 1000;
        $count = count(ManifoldBundle::accounts((string) $panel['code_panel'], $service));
        $resized = $reshaped !== null && ($reshaped['added'] || $reshaped['pending']);
        $result = $this->applyToAll($api, $panel, $service, function ($account, $index) use ($volume, $expiry, $reshaped, $resized, $target, $count) {
            $fields = ['totalGB' => $volume, 'expiryTime' => $expiry, 'enable' => true];
            if ($resized) {
                // As a purchase writes them: "<note> | 2/2" on each account of several.
                $fields['comment'] = trim($reshaped['note'] . ($count > 1 ? ' | ' . ($index + 1) . '/' . $count : ''));
            }
            if ($reshaped !== null && ($target['group'] ?? '') !== '') {
                $fields['group'] = $target['group'];
            }
            return $fields;
        });
        if (!$result['status']) {
            if ($reshaped !== null) {
                ManifoldUpgrade::undo($api, $panel, $service, $reshaped);
            }
            return $result;
        }
        if ($resized) {
            $removed = ManifoldUpgrade::finish($api, $panel, $service, $reshaped);
            $result['manifold'] = ['added' => $reshaped['added'], 'removed' => $removed, 'count' => $count, 'product' => (string) $product['code_product']];
        }
        return $result;
    }

    public function extraVolume(array $vars)
    {
        $panel = $vars['panel'];
        $service = (string) $vars['username_account'];
        $volume = self::perAccount($panel, $service, intval($vars['new_limit'] ?? 0));
        return $this->applyToAll($this->api($panel), $panel, $service, fn() => ['totalGB' => $volume, 'enable' => true]);
    }

    public function extraTime(array $vars)
    {
        $panel = $vars['panel'];
        $service = (string) $vars['username_account'];
        $expiry = intval($vars['new_limit'] ?? 0) * 1000;
        return $this->applyToAll($this->api($panel), $panel, $service, fn() => ['expiryTime' => $expiry, 'enable' => true]);
    }
}
