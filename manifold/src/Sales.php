<?php
// Manifold Bot: smaller sales rules from the changelog: renewal only when little is
// left, a one-time gift for joining the bot's channels, and a button that adds the
// subscription to the Happ app.

final class ManifoldSales
{
    /**
     * The message to show instead of the renewal steps, or null when the service may be
     * renewed now. With "renew_max_days" / "renew_max_gb" set, a service may be renewed
     * once it has at most that many days or GB left (either is enough), or has run out.
     */
    public static function renewBlocked(array $dataUser): ?string
    {
        $maxDays = ManifoldGrowth::float('renew_max_days');
        $maxGb = ManifoldGrowth::float('renew_max_gb');
        if ($maxDays <= 0 && $maxGb <= 0) {
            return null;
        }
        if (in_array($dataUser['status'] ?? '', ['expired', 'limited', 'disabled'], true)) {
            return null;
        }
        $expire = (int) ($dataUser['expire'] ?? 0);
        $limit = (int) ($dataUser['data_limit'] ?? 0);
        $used = (int) ($dataUser['used_traffic'] ?? 0);
        $daysLeft = $expire > 0 ? max(0, ($expire - time()) / 86400) : null;
        $gbLeft = $limit > 0 ? max(0, ($limit - $used) / 1073741824) : null;
        $applies = false;
        if ($maxDays > 0 && $daysLeft !== null) {
            $applies = true;
            if ($daysLeft <= $maxDays) {
                return null;
            }
        }
        if ($maxGb > 0 && $gbLeft !== null) {
            $applies = true;
            if ($gbLeft <= $maxGb) {
                return null;
            }
        }
        if (!$applies) {
            return null;
        }
        $rule = [];
        if ($maxDays > 0) {
            $rule[] = ManifoldGrowth::t('renewRuleDays', ['{n}' => self::num($maxDays)]);
        }
        if ($maxGb > 0) {
            $rule[] = ManifoldGrowth::t('renewRuleGb', ['{n}' => self::num($maxGb)]);
        }
        $left = [];
        if ($daysLeft !== null) {
            $left[] = ManifoldGrowth::t('renewRuleDays', ['{n}' => (string) (int) floor($daysLeft)]);
        }
        if ($gbLeft !== null) {
            $left[] = ManifoldGrowth::t('renewRuleGb', ['{n}' => self::num(round($gbLeft, 1))]);
        }
        return ManifoldGrowth::t('renewTooEarly', [
            '{rule}' => implode(ManifoldGrowth::t('renewOr'), $rule),
            '{left}' => implode(ManifoldGrowth::t('durJoin'), $left),
        ]);
    }

    /** A one-time wallet gift when a user has joined the bot's channels. */
    public static function joinGift(string $userId): void
    {
        global $pdo;
        $amount = ManifoldGrowth::int('join_gift');
        if ($amount <= 0) {
            return;
        }
        try {
            $claim = $pdo->prepare("INSERT IGNORE INTO config (scope, name, value) VALUES ('joingift', ?, ?)");
            $claim->execute([$userId, (string) time()]);
            if ($claim->rowCount() !== 1) {
                return;
            }
        } catch (Throwable $e) {
            error_log('[manifold] join gift: ' . $e->getMessage());
            return;
        }
        addBalance($userId, $amount);
        sendmessage($userId, ManifoldGrowth::t('joinGift', ['{amount}' => ManifoldGrowth::money($amount)]), null, 'HTML');
    }

    /** The "add to Happ" button for a subscription address, or null when switched off. */
    public static function appKeyboard(string $subUrl): ?string
    {
        global $domainhosts;
        if (!ManifoldGrowth::on('happ_btn') || !preg_match('~^https?://~i', $subUrl) || empty($domainhosts)) {
            return null;
        }
        $u = rtrim(strtr(base64_encode($subUrl), '+/', '-_'), '=');
        return json_encode(['inline_keyboard' => [[
            ['text' => ManifoldGrowth::t('btnHapp'), 'url' => 'https://' . $domainhosts . '/manifold/open.php?app=happ&u=' . $u, 'style' => 'primary'],
        ]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * What a Manifold plan gives, for its pre-invoice: locations, protocol families and
     * simultaneous users, each line after a newline; '' for other panels.
     */
    public static function planSummary($panel, $product): string
    {
        global $textbotlang;
        if (!is_array($panel) || ($panel['type'] ?? '') !== 'manifold' || !is_array($product)) {
            return '';
        }
        $t = $textbotlang['manifold']['plan'] ?? [];
        $profile = ManifoldProfile::effective($panel, $product);
        $api = new ManifoldApi($panel);
        $inbounds = $api->inbounds();
        if (!$inbounds['ok'] || !is_array($inbounds['obj'])) {
            return '';
        }
        $r = $api->locations();
        $locations = $r['ok'] && is_array($r['obj']) ? $r['obj'] : [];
        $ids = ManifoldProfile::resolveInbounds($profile, $inbounds['obj'], $locations);
        if (!$ids) {
            return '';
        }
        $places = [];
        foreach ($locations as $loc) {
            if (array_intersect(array_map('intval', (array) ($loc['inboundIds'] ?? [])), $ids)) {
                $places[] = ['flag' => ManifoldDelivery::flag((string) ($loc['countryCode'] ?? '')), 'name' => (string) ($loc['name'] ?? ''), 'order' => intval($loc['sortOrder'] ?? 0)];
            }
        }
        usort($places, fn($a, $b) => $a['order'] <=> $b['order']);
        $lines = [];
        if ($places) {
            $shown = count($places) <= 4
                ? implode('، ', array_map(fn($p) => trim($p['flag'] . ' ' . htmlspecialchars($p['name'], ENT_NOQUOTES, 'UTF-8')), $places))
                : implode(' ', array_filter(array_column($places, 'flag'))) . ' ' . strtr((string) ($t['count'] ?? '({n})'), ['{n}' => count($places)]);
            $lines[] = strtr((string) ($t['locations'] ?? '🌍 {v}'), ['{v}' => $shown]);
        }
        $kinds = [];
        foreach (ManifoldProfile::countByKind($ids, $inbounds['obj']) as $kind => $n) {
            if ($n > 0) {
                $kinds[] = ['xray' => 'V2Ray', 'wireguard' => 'WireGuard', 'openvpn' => 'OpenVPN', 'l2tp' => 'L2TP'][$kind];
            }
        }
        if ($kinds) {
            $lines[] = strtr((string) ($t['protocols'] ?? '🔌 {v}'), ['{v}' => implode(' · ', $kinds)]);
        }
        $users = intval($profile['user_limit'] ?? 0) ?: intval($profile['ip_limit'] ?? 0);
        $lines[] = strtr((string) ($t['users'] ?? '👥 {v}'), ['{v}' => $users > 0 ? (string) $users : (string) ($t['unlimited'] ?? '∞')]);
        return "\n" . implode("\n", $lines);
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }
}
