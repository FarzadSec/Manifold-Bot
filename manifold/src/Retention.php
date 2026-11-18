<?php
// Manifold Bot: reminders before a service runs out, a message with a renew button when
// it does, a buy button on the "deleted" message and "come back" messages afterwards.
//
// The notification cron (cronbot/NoticationsService.php) hands every live service to
// check(); deletions by the cron call removed(); winback() runs at the end of each cron
// pass. What was sent is kept per service and period in manifold_reminder.

final class ManifoldRetention
{
    private const GB = 1073741824;

    public static function enabled(): bool
    {
        return ManifoldGrowth::on('rem_on');
    }

    /**
     * @param array $invoice  the invoice row
     * @param array $user     the customer's user row
     * @param array $userData what the panel driver reports (status, data_limit, used_traffic, expire)
     * @param array $cron     the bot's cron switches (setting cron_status): volume, day, remove…
     */
    public static function check(array $invoice, array $user, array $userData, array $cron, array $setting = []): void
    {
        $state = self::state((string) $invoice['id_invoice'], (string) $invoice['id_user']);
        $limit = (int) ($userData['data_limit'] ?? 0);
        $used = (int) ($userData['used_traffic'] ?? 0);
        $expire = (int) ($userData['expire'] ?? 0);
        $status = (string) ($userData['status'] ?? '');
        $sent = $state['sent'];

        // A new period (renewal, extra volume or time) starts the count again.
        if ((int) $state['period_limit'] !== $limit) {
            $sent['v'] = [];
            if (($sent['why'] ?? '') === 'volume') {
                $state['ended_at'] = 0;
                $sent['again'] = [];
                $sent['why'] = '';
            }
            $state['period_limit'] = $limit;
        }
        if ((int) $state['period_expire'] !== $expire) {
            $sent['d'] = [];
            if (($sent['why'] ?? '') === 'time') {
                $state['ended_at'] = 0;
                $sent['again'] = [];
                $sent['why'] = '';
            }
            $state['period_expire'] = $expire;
        }

        $muted = intval($user['status_cron'] ?? 1) === 0;

        // Bought but never connected: offer the guide and support, once.
        $ncHours = ManifoldGrowth::int('noconn_hours');
        if (!$muted && $ncHours > 0 && empty($sent['nc']) && in_array($status, ['active', 'Unknown', 'on_hold'], true)
            && $used <= 0 && empty($userData['online_at']) && is_numeric($invoice['time_sell'] ?? null)
            && time() - (int) $invoice['time_sell'] >= $ncHours * 3600) {
            self::send($invoice, ManifoldGrowth::t('noConn', ['{service}' => self::h($invoice['username'])]), json_encode(['inline_keyboard' => [[
                ['text' => ManifoldGrowth::t('btnHelp'), 'callback_data' => 'helpbtn'],
                ['text' => ManifoldGrowth::t('btnSupport'), 'callback_data' => 'supportbtns'],
            ]]], JSON_UNESCAPED_UNICODE));
            $sent['nc'] = 1;
        }
        if (in_array($status, ['expired', 'limited'], true)) {
            $removeNow = !empty($cron['remove']) && intval($setting['removedayc'] ?? 0) <= 0;
            if (ManifoldGrowth::on('end_on') && !$muted && !$removeNow) {
                if ((int) $state['ended_at'] === 0) {
                    $why = $status === 'limited' ? 'volume' : 'time';
                    self::send($invoice, ManifoldGrowth::t($why === 'volume' ? 'endVolume' : 'endTime', ['{service}' => self::h($invoice['username'])]), self::renewKeyboard($invoice));
                    $state['ended_at'] = time();
                    $sent['why'] = $why;
                    $sent['again'] = [];
                } else {
                    foreach (array_reverse(ManifoldGrowth::numbers('end_again')) as $hours) {
                        $mark = (string) $hours;
                        if (in_array($mark, $sent['again'] ?? [], true)) {
                            continue;
                        }
                        if (time() - (int) $state['ended_at'] >= $hours * 3600) {
                            self::send($invoice, ManifoldGrowth::t('endAgain', ['{service}' => self::h($invoice['username'])]), self::renewKeyboard($invoice));
                            $sent['again'][] = $mark;
                        }
                        break;
                    }
                }
            }
        } elseif (in_array($status, ['active', 'Unknown'], true)) {
            if ((int) $state['ended_at'] !== 0) {
                $state['ended_at'] = 0;
                $sent['again'] = [];
                $sent['why'] = '';
            }
            if (!$muted && !empty($cron['volume']) && $limit > 0) {
                $left = $limit - $used;
                $steps = array_filter(ManifoldGrowth::numbers('rem_volume'), fn($gb) => $gb > 0 && $gb * self::GB < $limit);
                $hit = self::crossed($steps, $left > 0 ? $left / self::GB : -1, $sent['v'] ?? []);
                if ($hit !== null) {
                    self::send($invoice, ManifoldGrowth::t('remVolume', [
                        '{service}' => self::h($invoice['username']),
                        '{left}' => formatBytes($left),
                    ]), self::renewKeyboard($invoice));
                    $sent['v'] = self::markUpTo($steps, $hit, $sent['v'] ?? []);
                }
            }
            if (!$muted && !empty($cron['day']) && $expire > time()) {
                $left = $expire - time();
                $days = is_numeric($invoice['Service_time'] ?? null) ? (float) $invoice['Service_time'] : 0;
                $steps = array_filter(ManifoldGrowth::numbers('rem_days'), fn($d) => $d > 0 && ($days <= 0 || $d < $days));
                $hit = self::crossed($steps, $left / 86400, $sent['d'] ?? []);
                if ($hit !== null) {
                    $vars = ['{service}' => self::h($invoice['username']), '{days}' => (string) max(1, (int) floor($left / 86400)), '{hours}' => (string) max(1, (int) ceil($left / 3600))];
                    self::send($invoice, ManifoldGrowth::t($left >= 86400 ? 'remDays' : 'remHours', $vars), self::renewKeyboard($invoice));
                    $sent['d'] = self::markUpTo($steps, $hit, $sent['d'] ?? []);
                }
            }
        }

        $state['sent'] = $sent;
        self::save($state);
    }

    /** The cron deleted this service: "come back" messages may follow. */
    public static function removed(array $invoice): void
    {
        $state = self::state((string) $invoice['id_invoice'], (string) $invoice['id_user']);
        $state['removed_at'] = time();
        $state['winback'] = [];
        $state['done'] = 0;
        self::save($state);
    }

    /** The keyboard of the "deleted" message. */
    public static function deletedKeyboard(): ?string
    {
        if (!ManifoldGrowth::on('del_buy')) {
            return null;
        }
        return json_encode(['inline_keyboard' => [[['text' => ManifoldGrowth::t('btnBuyNew'), 'callback_data' => 'buy']]]], JSON_UNESCAPED_UNICODE);
    }

    /** Sends the "come back" messages that are due. */
    public static function winback(int $limit = 40): void
    {
        global $pdo;
        $steps = array_reverse(array_filter(ManifoldGrowth::numbers('winback_days'), fn($d) => $d > 0));
        if (!$steps) {
            return;
        }
        $st = $pdo->prepare("SELECT * FROM manifold_reminder WHERE kind = 'service' AND removed_at > 0 AND done = 0 ORDER BY updated_at LIMIT " . intval($limit));
        $st->execute();
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $state = self::decode($row);
            $state['updated_at'] = time();
            $user = select('user', '*', 'id', $row['id_user'], 'select', ['cache' => false]);
            // Only the latest deleted service of a customer speaks, and only while they
            // have no live service; a blocked or muted customer gets nothing.
            $newer = $pdo->prepare("SELECT COUNT(*) FROM manifold_reminder WHERE kind = 'service' AND id_user = ? AND removed_at > ?");
            $newer->execute([$row['id_user'], $row['removed_at']]);
            if (!is_array($user) || ($user['User_Status'] ?? '') === 'block' || intval($user['status_cron'] ?? 1) === 0
                || (int) $newer->fetchColumn() > 0 || self::hasLiveService((string) $row['id_user'])) {
                $state['done'] = 1;
                self::save($state);
                continue;
            }
            $daysGone = (time() - (int) $row['removed_at']) / 86400;
            $due = null;
            foreach ($steps as $d) {
                if (!in_array((string) $d, $state['winback'], true) && $daysGone >= $d) {
                    $due = $d;
                }
            }
            if ($due !== null) {
                $invoice = select('invoice', '*', 'id_invoice', $row['id_invoice'], 'select');
                $invoice = is_array($invoice) ? $invoice : ['id_invoice' => $row['id_invoice'], 'id_user' => $row['id_user'], 'username' => '', 'bottype' => null];
                $text = ManifoldGrowth::t('winback', ['{name}' => self::h((string) ($user['namecustom'] !== 'none' ? $user['namecustom'] : ''))]);
                $pct = ManifoldGrowth::int('winback_pct');
                if ($pct > 0 && class_exists('ManifoldPersonalCode')) {
                    $code = ManifoldPersonalCode::issue((string) $row['id_user'], $pct, ManifoldGrowth::int('winback_hours'), 'winback');
                    if ($code !== null) {
                        $text .= "\n\n" . ManifoldPersonalCode::line($code, $pct, ManifoldGrowth::int('winback_hours'));
                    }
                }
                self::send($invoice, $text, json_encode(['inline_keyboard' => [[['text' => ManifoldGrowth::t('btnBuyNew'), 'callback_data' => 'buy']]]], JSON_UNESCAPED_UNICODE));
                foreach ($steps as $d) {
                    if ($d <= $due && !in_array((string) $d, $state['winback'], true)) {
                        $state['winback'][] = (string) $d;
                    }
                }
            }
            if (count($state['winback']) >= count($steps)) {
                $state['done'] = 1;
            }
            self::save($state);
        }
    }

    /** The test-account cron ended this test: follow-ups may follow. */
    public static function testEnded(array $invoice): void
    {
        $state = self::state((string) $invoice['id_invoice'], (string) $invoice['id_user']);
        if ((int) $state['removed_at'] > 0) {
            return;
        }
        $state['kind'] = 'test';
        $state['removed_at'] = time();
        $state['winback'] = [];
        $state['done'] = 0;
        self::save($state);
    }

    /** Follow-ups after a test ended, for people who have not bought anything. */
    public static function testFollowUps(int $limit = 40): void
    {
        global $pdo;
        $steps = array_reverse(array_filter(ManifoldGrowth::numbers('test_follow'), fn($h) => $h > 0));
        if (!$steps) {
            return;
        }
        $st = $pdo->prepare("SELECT * FROM manifold_reminder WHERE kind = 'test' AND removed_at > 0 AND done = 0 ORDER BY updated_at LIMIT " . intval($limit));
        $st->execute();
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $state = self::decode($row);
            $user = select('user', '*', 'id', $row['id_user'], 'select', ['cache' => false]);
            if (!is_array($user) || ($user['User_Status'] ?? '') === 'block' || intval($user['status_cron'] ?? 1) === 0 || self::hasPaid((string) $row['id_user'])) {
                $state['done'] = 1;
                self::save($state);
                continue;
            }
            $hoursGone = (time() - (int) $row['removed_at']) / 3600;
            $due = null;
            foreach ($steps as $h) {
                if (!in_array((string) $h, $state['winback'], true) && $hoursGone >= $h) {
                    $due = $h;
                }
            }
            if ($due !== null) {
                $text = ManifoldGrowth::t('testFollow');
                $pct = ManifoldGrowth::int('test_pct');
                if ($pct > 0) {
                    $code = ManifoldPersonalCode::issue((string) $row['id_user'], $pct, ManifoldGrowth::int('test_hours'), 'test', 'buy');
                    if ($code !== null) {
                        $text .= "\n\n" . ManifoldPersonalCode::line($code, $pct, ManifoldGrowth::int('test_hours'));
                    }
                }
                self::send(['id_user' => $row['id_user'], 'bottype' => null], $text, json_encode(['inline_keyboard' => [[['text' => ManifoldGrowth::t('btnBuyNew'), 'callback_data' => 'buy']]]], JSON_UNESCAPED_UNICODE));
                foreach ($steps as $h) {
                    if ($h <= $due && !in_array((string) $h, $state['winback'], true)) {
                        $state['winback'][] = (string) $h;
                    }
                }
            }
            if (count($state['winback']) >= count($steps)) {
                $state['done'] = 1;
            }
            self::save($state);
        }
    }

    /** Has this user ever paid for a service? */
    public static function hasPaid(string $userId): bool
    {
        global $pdo;
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND name_product != ? AND Status NOT IN ('unpaid', 'Unsuccessful')");
        $st->execute([$userId, ManifoldAudience::testName()]);
        return (int) $st->fetchColumn() > 0;
    }

    public static function hasLiveService(string $userId): bool
    {
        global $pdo, $textbotlang;
        $test = $textbotlang['common']['labels']['testServiceName'] ?? '';
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND Status IN ('active','end_of_time','end_of_volume','sendedwarn','send_on_hold') AND name_product != ?");
        $st->execute([$userId, $test]);
        return (int) $st->fetchColumn() > 0;
    }

    // --- internals ------------------------------------------------------------------

    /** The smallest threshold in $steps that $value has reached and that was not sent yet. */
    public static function crossed(array $steps, float $value, array $sent): ?float
    {
        if ($value < 0) {
            return null;
        }
        $hit = null;
        foreach ($steps as $s) {
            if ($value <= $s && !in_array((string) $s, $sent, true)) {
                $hit = $hit === null ? $s : min($hit, $s);
            }
        }
        return $hit;
    }

    /** Marks $hit and every larger threshold as sent: one message covers them all. */
    public static function markUpTo(array $steps, float $hit, array $sent): array
    {
        foreach ($steps as $s) {
            if ($s >= $hit && !in_array((string) $s, $sent, true)) {
                $sent[] = (string) $s;
            }
        }
        return $sent;
    }

    private static function renewKeyboard(array $invoice): string
    {
        return json_encode(['inline_keyboard' => [[['text' => ManifoldGrowth::t('btnRenew'), 'callback_data' => 'extend_' . $invoice['id_invoice']]]]], JSON_UNESCAPED_UNICODE);
    }

    private static function send(array $invoice, string $text, ?string $keyboard): void
    {
        $token = $invoice['bottype'] ?? null;
        sendmessage($invoice['id_user'], $text, $keyboard, 'HTML', is_string($token) && $token !== '' ? $token : null);
    }

    private static function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_NOQUOTES, 'UTF-8');
    }

    private static function state(string $invoiceId, string $userId): array
    {
        $row = select('manifold_reminder', '*', 'id_invoice', $invoiceId, 'select', ['cache' => false]);
        if (is_array($row)) {
            return self::decode($row);
        }
        return [
            'id_invoice' => $invoiceId,
            'id_user' => $userId,
            'kind' => 'service',
            'period_limit' => -1,
            'period_expire' => -1,
            'sent' => ['v' => [], 'd' => [], 'again' => [], 'why' => ''],
            'ended_at' => 0,
            'removed_at' => 0,
            'winback' => [],
            'done' => 0,
            'new' => true,
        ];
    }

    private static function decode(array $row): array
    {
        $sent = json_decode((string) ($row['sent'] ?? ''), true);
        $winback = json_decode((string) ($row['winback'] ?? ''), true);
        $row['sent'] = array_merge(['v' => [], 'd' => [], 'again' => [], 'why' => ''], is_array($sent) ? $sent : []);
        $row['winback'] = is_array($winback) ? array_map('strval', $winback) : [];
        return $row;
    }

    private static function save(array $state): void
    {
        global $pdo;
        $pdo->prepare('INSERT INTO manifold_reminder (id_invoice, id_user, kind, period_limit, period_expire, sent, ended_at, removed_at, winback, done, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE kind = VALUES(kind), period_limit = VALUES(period_limit), period_expire = VALUES(period_expire), sent = VALUES(sent),
            ended_at = VALUES(ended_at), removed_at = VALUES(removed_at), winback = VALUES(winback), done = VALUES(done), updated_at = VALUES(updated_at)')
            ->execute([
                $state['id_invoice'],
                $state['id_user'],
                (string) ($state['kind'] ?? 'service'),
                (int) $state['period_limit'],
                (int) $state['period_expire'],
                json_encode($state['sent'], JSON_UNESCAPED_UNICODE),
                (int) $state['ended_at'],
                (int) $state['removed_at'],
                json_encode(array_values($state['winback'])),
                (int) $state['done'],
                time(),
            ]);
        if (function_exists('clearSelectCache')) {
            clearSelectCache('manifold_reminder');
        }
    }
}
