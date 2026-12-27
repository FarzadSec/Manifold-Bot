<?php
// Manifold Bot: automatic compensation for panel outages (weakness 8 of the sales review:
// the bulk gift existed but had to be run by hand).
//
// cronbot/outage.php calls run() every few minutes. A panel that does not answer is
// marked down; when it answers again after being down at least "outage_min" minutes,
// every live service on it gets the time it lost (plus "outage_extra" hours) and its
// customer is told. Manifold accounts get the exact time; other panel types get whole
// days (rounded) through the bot's usual "extra time" call. The work is queued and done
// in small batches so a large panel does not time the cron out.

final class ManifoldOutage
{
    private const SCOPE = 'outage';
    private const BATCH = 25;

    public static function run(): void
    {
        global $pdo;
        $panels = $pdo->query("SELECT * FROM marzban_panel WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($panels as $panel) {
            self::watch($panel);
        }
        self::work();
    }

    /** Is the panel answering? */
    public static function reachable(array $panel): bool
    {
        if (($panel['type'] ?? '') === 'manifold') {
            // A certificate the bot refuses is no outage: the customers' services go on.
            $r = (new ManifoldApi($panel))->status();
            return $r['ok'] || !empty($r['refused']);
        }
        if (($panel['type'] ?? '') === 'Manualsale') {
            return true;
        }
        $url = parse_url((string) ($panel['url_panel'] ?? ''));
        if (!$url || empty($url['host'])) {
            return true;
        }
        $port = !empty($url['port']) ? (int) $url['port'] : ((($url['scheme'] ?? 'https') === 'http') ? 80 : 443);
        return function_exists('checkConnection') ? (bool) checkConnection($url['host'], $port) : true;
    }

    private static function watch(array $panel): void
    {
        $key = 'p_' . $panel['code_panel'];
        $state = self::get($key) ?? ['down_since' => 0, 'fails' => 0];
        $up = self::reachable($panel);
        if (!$up) {
            if ((int) $state['down_since'] === 0) {
                $state['down_since'] = time();
            }
            $state['fails'] = (int) ($state['fails'] ?? 0) + 1;
            self::put($key, $state);
            return;
        }
        if ((int) $state['down_since'] === 0) {
            return;
        }
        $lost = time() - (int) $state['down_since'];
        self::put($key, ['down_since' => 0, 'fails' => 0]);
        if (!ManifoldGrowth::on('outage_on') || $lost < max(1, ManifoldGrowth::int('outage_min')) * 60 || (int) ($state['fails'] ?? 0) < 2) {
            return;
        }
        $seconds = $lost + max(0, ManifoldGrowth::int('outage_extra')) * 3600;
        self::queue($panel, $seconds, $lost);
    }

    /** Queues every live service of the panel for $seconds more time. */
    public static function queue(array $panel, int $seconds, int $lost): void
    {
        global $pdo;
        $st = $pdo->prepare("SELECT id_invoice FROM invoice WHERE Service_location = ? AND name_product != ? AND Status IN ('active','end_of_time','end_of_volume','sendedwarn')");
        $st->execute([$panel['name_panel'], ManifoldAudience::testName()]);
        $ids = $st->fetchAll(PDO::FETCH_COLUMN);
        $job = [
            'panel' => (string) $panel['code_panel'],
            'seconds' => $seconds,
            'lost' => $lost,
            'items' => array_values(array_map('strval', $ids)),
            'done' => 0,
            'failed' => 0,
            'started' => time(),
        ];
        self::put('job_' . $panel['code_panel'] . '_' . time(), $job);
        self::report(ManifoldGrowth::t('outageStart', [
            '{panel}' => htmlspecialchars((string) $panel['name_panel'], ENT_NOQUOTES),
            '{lost}' => self::duration($lost),
            '{given}' => self::duration($seconds),
            '{count}' => count($ids),
        ]));
    }

    /** Works through the queued compensations, a batch at a time. */
    public static function work(): void
    {
        $budget = self::BATCH;
        foreach (config_all(self::SCOPE, true) as $name => $raw) {
            if (strpos($name, 'job_') !== 0 || $budget <= 0) {
                continue;
            }
            $job = json_decode((string) $raw, true);
            if (!is_array($job)) {
                continue;
            }
            $panel = select('marzban_panel', '*', 'code_panel', $job['panel'], 'select', ['cache' => false]);
            while ($job['items'] && $budget > 0) {
                $id = array_shift($job['items']);
                $budget--;
                $invoice = select('invoice', '*', 'id_invoice', $id, 'select', ['cache' => false]);
                if (!is_array($panel) || !is_array($invoice)) {
                    $job['failed']++;
                    continue;
                }
                self::compensate($panel, $invoice, (int) $job['seconds']) ? $job['done']++ : $job['failed']++;
            }
            if (!$job['items']) {
                global $pdo;
                $pdo->prepare('DELETE FROM config WHERE scope = ? AND name = ?')->execute([self::SCOPE, $name]);
                config_all(self::SCOPE, true);
                self::report(ManifoldGrowth::t('outageDone', [
                    '{panel}' => htmlspecialchars((string) ($panel['name_panel'] ?? $job['panel']), ENT_NOQUOTES),
                    '{done}' => (int) $job['done'],
                    '{failed}' => (int) $job['failed'],
                ]));
            } else {
                self::put($name, $job);
            }
        }
    }

    /** Adds the time to one service and tells its customer. */
    public static function compensate(array $panel, array $invoice, int $seconds): bool
    {
        global $pdo;
        $username = (string) $invoice['username'];
        $given = $seconds;
        if (($panel['type'] ?? '') === 'manifold') {
            $api = new ManifoldApi($panel);
            $ok = false;
            foreach (ManifoldBundle::accounts((string) $panel['code_panel'], $username) as $account) {
                $r = $api->get($account['email']);
                if (!$r['ok']) {
                    continue;
                }
                $expiry = intval($r['obj']['client']['expiryTime'] ?? 0);
                if ($expiry <= 0) {
                    // Unlimited or not started yet: nothing was lost.
                    $ok = true;
                    continue;
                }
                $fields = ['expiryTime' => $expiry + $seconds * 1000];
                if ($expiry + $seconds * 1000 > time() * 1000) {
                    $fields['enable'] = true;
                }
                $ok = $api->update($account['email'], $fields)['ok'] || $ok;
            }
            if (!$ok) {
                return false;
            }
        } else {
            $days = (int) round($seconds / 86400);
            if ($days < 1) {
                return true;
            }
            $given = $days * 86400;
            $r = (new ManagePanel())->extra_time($username, (string) $panel['code_panel'], $days);
            if (empty($r['status'])) {
                return false;
            }
        }
        $pdo->prepare("INSERT INTO service_other (id_user, username, value, type, time, price, output, status) VALUES (?, ?, ?, 'gift_time', ?, '0', ?, 'paid')")
            ->execute([$invoice['id_user'], $username, json_encode(['outage_seconds' => $given]), date('Y/m/d H:i:s'), '{}']);
        $user = select('user', '*', 'id', $invoice['id_user'], 'select', ['cache' => false]);
        if (is_array($user) && intval($user['status_cron'] ?? 1) !== 0) {
            $token = $invoice['bottype'] ?? null;
            sendmessage($invoice['id_user'], ManifoldGrowth::t('outageUser', [
                '{service}' => htmlspecialchars($username, ENT_NOQUOTES),
                '{given}' => self::duration($given),
            ]), null, 'HTML', is_string($token) && $token !== '' ? $token : null);
        }
        return true;
    }

    public static function duration(int $seconds): string
    {
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $parts = [];
        if ($days > 0) {
            $parts[] = ManifoldGrowth::t('durDays', ['{n}' => $days]);
        }
        if ($hours > 0) {
            $parts[] = ManifoldGrowth::t('durHours', ['{n}' => $hours]);
        }
        if ($minutes > 0 && $days === 0) {
            $parts[] = ManifoldGrowth::t('durMinutes', ['{n}' => $minutes]);
        }
        return $parts ? implode(ManifoldGrowth::t('durJoin'), $parts) : ManifoldGrowth::t('durMinutes', ['{n}' => 1]);
    }

    private static function get(string $key): ?array
    {
        $raw = config_get(self::SCOPE, $key);
        $v = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($v) ? $v : null;
    }

    private static function put(string $key, array $value): void
    {
        config_set(self::SCOPE, $key, json_encode($value, JSON_UNESCAPED_UNICODE));
    }

    private static function report(string $text): void
    {
        $setting = config_all('setting');
        if (strlen((string) ($setting['Channel_Report'] ?? '')) > 0) {
            telegram('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'message_thread_id' => config_get('topic', 'otherreport'),
                'text' => $text,
                'parse_mode' => 'HTML',
            ]);
            return;
        }
        foreach ((array) select('admin', 'id_admin', null, null, 'FETCH_COLUMN') as $admin) {
            sendmessage($admin, $text, null, 'HTML');
        }
    }
}
