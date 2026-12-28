<?php
// Manifold Bot: renewing a service into a plan for a different number of people.
//
// A purchase makes as many panel accounts as its plan's profile says (one per person, each
// with its own WireGuard key, OpenVPN/L2TP login and subscription) with the profile's limits.
// A renewal into another plan brings the service to that same shape, so it cannot be told from
// a fresh purchase of the plan: the panel's accounts route (Manifold 0.30) makes or removes
// accounts and sets the limits, an older panel gets the same through add, update and del. The
// new people's connection details are then sent the way a purchase sends them.

class ManifoldUpgrade
{
    private const CUSTOM = ['', 'custom_volume', 'customvolume', 'usertest'];

    /**
     * The profile a renewal into $product brings the service to, or null when the service keeps
     * its shape: no product (a custom volume) or the product it already has.
     */
    public static function target(array $panel, $product, array $invoice): ?array
    {
        if (!is_array($product) || in_array((string) ($product['code_product'] ?? ''), self::CUSTOM, true)) {
            return null;
        }
        $current = ManifoldDelivery::productOf($invoice);
        if ($current !== null && (string) $current['code_product'] === (string) $product['code_product']) {
            return null;
        }
        return ManifoldProfile::effective($panel, $product);
    }

    private const LIMITS = ['userLimit', 'limitIp', 'limitHwid', 'speedLimit'];

    /**
     * For the renewal's confirmation, before the customer pays: which accounts a renewal into
     * $product removes (a plan for fewer people), as a paragraph; '' when none.
     */
    public static function removalNotice($panel, $product, $invoice): string
    {
        global $textbotlang;
        if (!is_array($panel) || ($panel['type'] ?? '') !== 'manifold' || !is_array($invoice) || empty($invoice['username'])) {
            return '';
        }
        $target = self::target($panel, $product, $invoice);
        if ($target === null) {
            return '';
        }
        $count = max(1, intval($target['accounts'] ?? 1));
        $gone = array_slice(array_column(ManifoldBundle::accounts((string) $panel['code_panel'], (string) $invoice['username']), 'email'), $count);
        if (!$gone) {
            return '';
        }
        $list = implode("\n", array_map(fn($e) => '<code>' . htmlspecialchars((string) $e, ENT_NOQUOTES, 'UTF-8') . '</code>', $gone));
        $text = (string) ($textbotlang['manifold']['delivery'][count($gone) > 1 ? 'accountsWillGoMany' : 'accountsWillGo'] ?? '{list}');
        return "\n\n" . strtr($text, ['{count}' => (string) $count, '{list}' => $list]);
    }

    /**
     * Gives the service $profile's number of accounts and limits. Accounts a smaller plan no
     * longer has stay on the panel (pending) until finish(), after the renewal itself was
     * written: a renewal that fails then leaves the customer exactly what they had.
     *
     * @return array{ok: bool, msg?: string, added?: string[], pending?: string[], before?: array, limits?: array, oldLimits?: array, note?: string}
     */
    public static function reshape(ManifoldApi $api, array $panel, string $service, array $profile): array
    {
        $code = (string) $panel['code_panel'];
        $before = ManifoldBundle::accounts($code, $service);
        $base = $api->get($service);
        if (!$base['ok'] || !is_array($base['obj']['client'] ?? null)) {
            return ['ok' => false, 'msg' => 'Manifold: ' . ($base['msg'] !== '' ? $base['msg'] : 'HTTP ' . $base['status'])];
        }
        $count = max(1, intval($profile['accounts'] ?? 1));
        $others = array_column(array_slice($before, 1), 'email');
        $limits = [
            'userLimit' => intval($profile['user_limit'] ?? 0),
            'limitIp' => intval($profile['ip_limit'] ?? 0),
            'limitHwid' => intval($profile['device_limit'] ?? 0),
            'speedLimit' => intval($profile['speed_limit'] ?? 0),
        ];
        $oldLimits = [$service => array_intersect_key($base['obj']['client'], array_flip(self::LIMITS))];
        foreach ($others as $email) {
            $g = $api->get($email);
            if ($g['ok'] && is_array($g['obj']['client'] ?? null)) {
                $oldLimits[$email] = array_intersect_key($g['obj']['client'], array_flip(self::LIMITS));
            }
        }
        // Never fewer accounts than now: the ones to remove go in finish().
        $keepAll = max($count, count($others) + 1);
        $r = $api->setAccounts($service, $keepAll, $others, $limits);
        if (($r['status'] ?? 0) === 404) {
            $r = self::reshapeOnOlderPanel($api, $service, $base['obj'], $keepAll, $others, $limits, (string) ($profile['group'] ?? ''));
        }
        if (!$r['ok'] || !is_array($r['obj']['accounts'] ?? null)) {
            return ['ok' => false, 'msg' => 'Manifold: ' . ($r['msg'] !== '' ? $r['msg'] : 'HTTP ' . $r['status'])];
        }

        $known = array_column($before, null, 'email');
        $accounts = [];
        $added = [];
        foreach ($r['obj']['accounts'] as $a) {
            $email = (string) ($a['email'] ?? '');
            if ($email === '') {
                continue;
            }
            $subId = (string) ($a['subId'] ?? '');
            $old = $known[$email] ?? null;
            $accounts[] = ['email' => $email, 'sub_id' => $subId !== '' ? $subId : ($old['sub_id'] ?? null), 'sub_url' => $old !== null && ($old['sub_id'] ?? null) === $subId ? ($old['sub_url'] ?? null) : null];
            if (!empty($a['created'])) {
                $added[] = $email;
            }
        }
        $urls = $added ? $api->subscriptionUrls($added) : [];
        foreach ($accounts as &$account) {
            if (empty($account['sub_url']) && !empty($urls[$account['email']])) {
                $account['sub_url'] = $urls[$account['email']];
            }
        }
        unset($account);
        // The renewal writes only the accounts the plan keeps; the rest wait for finish().
        $pending = array_column(array_slice($accounts, $count), 'email');
        ManifoldBundle::save($code, $service, array_slice($accounts, 0, $count), (string) ($profile['volume_mode'] ?? 'each'));
        // The purchase's comment, without the "| 1/2" a multi-account purchase adds.
        $note = trim((string) preg_replace('~\s*\|\s*\d+/\d+$~', '', (string) ($base['obj']['client']['comment'] ?? '')));
        return [
            'ok' => true,
            'added' => $added,
            'pending' => $pending,
            'before' => $before,
            'limits' => $limits,
            'oldLimits' => $oldLimits,
            'note' => $note,
        ];
    }

    /**
     * After the renewal was written: removes the accounts the new plan does not have.
     * Returns those removed; one the panel would not remove stays in the service.
     */
    public static function finish(ManifoldApi $api, array $panel, string $service, array $reshaped): array
    {
        $pending = $reshaped['pending'] ?? [];
        if (!$pending) {
            return [];
        }
        $code = (string) $panel['code_panel'];
        $kept = ManifoldBundle::accounts($code, $service);
        $others = array_merge(array_column(array_slice($kept, 1), 'email'), $pending);
        $r = $api->setAccounts($service, count($kept), $others, $reshaped['limits'] ?? []);
        if (($r['status'] ?? 0) === 404) {
            $r = ['ok' => true, 'obj' => ['removed' => []]];
            foreach ($pending as $email) {
                $d = $api->delete($email);
                if ($d['ok'] || stripos($d['msg'], 'not found') !== false) {
                    $r['obj']['removed'][] = $email;
                }
            }
        }
        $removed = $r['ok'] ? array_values(array_intersect($pending, array_map('strval', (array) ($r['obj']['removed'] ?? [])))) : [];
        $left = array_values(array_diff($pending, $removed));
        if ($left) {
            error_log('[manifold] renewal of ' . $service . ': the panel kept ' . implode(', ', $left) . ': ' . ($r['msg'] ?? ''));
            $byEmail = array_column($reshaped['before'] ?? [], null, 'email');
            $stay = array_map(fn($e) => $byEmail[$e] ?? ['email' => $e, 'sub_id' => null, 'sub_url' => null], $left);
            ManifoldBundle::save($code, $service, array_merge($kept, $stay), (string) ($kept[0]['volume_mode'] ?? 'each'));
        }
        return $removed;
    }

    /** Puts the service back as it was when the renewal after a reshape failed. */
    public static function undo(ManifoldApi $api, array $panel, string $service, array $reshaped): void
    {
        foreach ($reshaped['added'] ?? [] as $email) {
            $api->delete($email);
        }
        foreach ($reshaped['oldLimits'] ?? [] as $email => $limits) {
            if ($limits) {
                $api->update((string) $email, $limits);
            }
        }
        $before = $reshaped['before'] ?? [];
        if ($before) {
            ManifoldBundle::save((string) $panel['code_panel'], $service, $before, (string) ($before[0]['volume_mode'] ?? 'each'));
        }
    }

    /**
     * The same as the accounts route, for a panel without it: accounts are made as a purchase
     * makes them, on the first account's inbounds. Answers in the route's shape.
     */
    private static function reshapeOnOlderPanel(ManifoldApi $api, string $service, array $base, int $count, array $others, array $limits, string $group): array
    {
        $keep = array_slice($others, 0, $count - 1);
        $remove = array_slice($others, $count - 1);
        foreach (array_merge([$service], $keep) as $email) {
            $r = $api->update($email, $limits);
            if (!$r['ok']) {
                return $r;
            }
        }
        $client = $base['client'];
        $created = [];
        for ($n = count($keep) + 2; $n <= $count; $n++) {
            $email = $service . '_' . $n;
            while ($api->exists($email)) {
                $email = $service . '_' . $n . substr(bin2hex(random_bytes(2)), 0, 3);
            }
            $new = [
                'email' => $email,
                'totalGB' => intval($client['totalGB'] ?? 0),
                'expiryTime' => intval($client['expiryTime'] ?? 0),
                'enable' => (bool) ($client['enable'] ?? true),
                'tgId' => intval($client['tgId'] ?? 0),
                'comment' => (string) ($client['comment'] ?? ''),
            ] + $limits;
            if ($group !== '' || !empty($client['group'])) {
                $new['group'] = $group !== '' ? $group : (string) $client['group'];
            }
            $r = $api->add($new, (array) ($base['inboundIds'] ?? []));
            if (!$r['ok']) {
                foreach (array_merge($created, [$email]) as $undo) {
                    $api->delete($undo);
                }
                return $r;
            }
            $created[] = $email;
        }
        foreach ($remove as $email) {
            $r = $api->delete($email);
            if (!$r['ok'] && stripos($r['msg'], 'not found') === false) {
                return $r;
            }
        }
        $accounts = [];
        foreach (array_merge([$service], $keep, $created) as $email) {
            $g = $api->get($email);
            $accounts[] = ['email' => $email, 'subId' => $g['ok'] ? (string) ($g['obj']['client']['subId'] ?? '') : '', 'created' => in_array($email, $created, true)];
        }
        return ['ok' => true, 'status' => 200, 'msg' => '', 'raw' => '', 'obj' => ['accounts' => $accounts, 'removed' => $remove]];
    }

    /**
     * After a renewal's message: the connection details of the people it added, and the names
     * of those it took away. $extend is what ManagePanel::extend answered.
     */
    public static function notify($panel, string $service, $extend, $userId, ?string $token = null): void
    {
        global $textbotlang;
        if (!is_array($panel) || ($panel['type'] ?? '') !== 'manifold' || !is_array($extend['manifold'] ?? null)) {
            return;
        }
        $change = $extend['manifold'];
        if (!empty($change['added'])) {
            $product = null;
            if (!empty($change['product'])) {
                $product = select('product', '*', 'code_product', (string) $change['product'], 'select') ?: null;
            }
            ManifoldDelivery::sendAccounts($panel, $service, (array) $change['added'], $userId, $product, $token);
        }
        if (!empty($change['removed']) && !isTelegramChatIdEmpty($userId)) {
            $names = implode('، ', array_map(fn($e) => '<code>' . htmlspecialchars((string) $e, ENT_NOQUOTES, 'UTF-8') . '</code>', $change['removed']));
            $text = strtr((string) ($textbotlang['manifold']['delivery']['accountsRemoved'] ?? '{list}'), ['{count}' => (string) intval($change['count'] ?? 1), '{list}' => $names]);
            telegram('sendmessage', ['chat_id' => $userId, 'text' => $text, 'parse_mode' => 'HTML'], $token);
        }
    }
}
