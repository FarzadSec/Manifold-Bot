<?php
// Manifold Bot: warnings before a service runs out, a message with a renew button when
// it does, a buy button on the "deleted" message and "come back" messages afterwards.
//
// The notification cron (cronbot/NoticationsService.php) hands every live service to
// check(), only its current invoice (ManifoldLifecycle). A warning goes once when the time
// or volume left crosses one of its thresholds: the admin's own (cron settings daywarn and
// volumewarn) and, with multi-step reminders on, the growth centre's extra steps. What was
// sent is kept per service in manifold_reminder, so a late or skipped run still sends it;
// a threshold is armed again once the value is back above it (a renewal or top-up).
// Ended services go on to ManifoldLifecycle::ended(); winback() runs after each cron pass.

final class ManifoldRetention
{
    private const GB = 1073741824;

    /** What a service's state holds about the messages it got (manifold_reminder.sent). */
    private const FRESH = ['v' => [], 'd' => [], 'again' => [], 'why' => '', 'end' => 0, 'delwarn' => 0, 'del' => '', 'delfail' => 0, 'r' => 2];

    public static function enabled(): bool
    {
        return ManifoldGrowth::on('rem_on');
    }

    /**
     * @param array $invoice  the invoice row
     * @param array $user     the customer's user row
     * @param array $userData what the panel driver reports (status, data_limit, used_traffic, expire)
     * @param array $cron     the bot's cron switches (setting cron_status): volume, day, remove…
     * @param array $setting  the bot's settings (daywarn, volumewarn, removedayc…)
     */
    public static function check(array $invoice, array $user, array $userData, array $cron, array $setting = []): void
    {
        $now = ManifoldClock::now();
        $state = self::state((string) $invoice['id_invoice'], (string) $invoice['id_user']);
        $limit = (int) ($userData['data_limit'] ?? 0);
        $used = (int) ($userData['used_traffic'] ?? 0);
        $expire = (int) ($userData['expire'] ?? 0);
        $status = (string) ($userData['status'] ?? '');
        $state['period_limit'] = $limit;
        $state['period_expire'] = $expire;
        $muted = intval($user['status_cron'] ?? 1) === 0;
        $steps = self::enabled();

        $endedBy = ManifoldLifecycle::endedBy($userData, $now);
        if ($endedBy !== null) {
            if ((int) $state['ended_at'] === 0) {
                $state['ended_at'] = $endedBy === 'time' && $expire > 0 && $expire <= $now ? $expire : $now;
                $state['sent']['why'] = $endedBy;
                $state['sent']['again'] = [];
                $state['sent']['end'] = 0;
            }
            $lastDays = ManifoldLifecycle::ended($invoice, $user, $state, $muted);
            $removeNow = !ManifoldLifecycle::deletes() && !empty($cron['remove']) && intval($setting['removedayc'] ?? 0) <= 0;
            if (!$lastDays && $steps && ManifoldGrowth::on('end_on') && !$muted && !$removeNow) {
                self::endMessages($invoice, $state, $now);
            }
            self::save($state);
            return;
        }

        if ((int) $state['ended_at'] !== 0 && in_array($status, ['active', 'Unknown', 'limited'], true)) {
            // Live again (renewed or topped up), or waiting for its period's volume: not over.
            $state['ended_at'] = 0;
            $state['sent'] = array_merge($state['sent'], ['again' => [], 'why' => '', 'end' => 0, 'delwarn' => 0, 'del' => '', 'delfail' => 0]);
        }
        if ($status === 'active' || $status === 'Unknown') {
            $left = $limit - $used;
            $state['sent']['v'] = $limit > 0 ? self::rearm($state['sent']['v'], $left / self::GB) : [];
            $before15 = self::warnedBefore15($state, $invoice, $setting);
            if (!$muted && !empty($cron['volume']) && $limit > 0 && $left > 0) {
                $volumeSteps = self::steps((float) ($setting['volumewarn'] ?? 0), $steps ? 'rem_volume' : null, fn($gb) => $gb * self::GB < $limit);
                $state['sent']['v'] = self::takeOver($volumeSteps, $before15['v'], $left / self::GB, $state['sent']['v']);
                $hit = self::crossed($volumeSteps, $left / self::GB, $state['sent']['v']);
                if ($hit !== null && self::warn($invoice, 'volume', $left, $steps)) {
                    $state['sent']['v'] = self::markUpTo($volumeSteps, $hit, $state['sent']['v']);
                }
            }
            $timeLeft = $expire - $now;
            $state['sent']['d'] = $expire > 0 ? self::rearm($state['sent']['d'], $timeLeft / 86400) : [];
            if (!$muted && !empty($cron['day']) && $expire > $now) {
                $planDays = is_numeric($invoice['Service_time'] ?? null) ? (float) $invoice['Service_time'] : 0;
                $daySteps = self::steps((float) ($setting['daywarn'] ?? 0), $steps ? 'rem_days' : null, fn($d) => $planDays <= 0 || $d < $planDays);
                $state['sent']['d'] = self::takeOver($daySteps, $before15['d'], $timeLeft / 86400, $state['sent']['d']);
                $hit = self::crossed($daySteps, $timeLeft / 86400, $state['sent']['d']);
                if ($hit !== null && self::warn($invoice, 'time', $timeLeft, $steps)) {
                    $state['sent']['d'] = self::markUpTo($daySteps, $hit, $state['sent']['d']);
                }
            }
        }

        // Bought but never connected: offer the guide and support, once.
        $ncHours = ManifoldGrowth::int('noconn_hours');
        if ($steps && !$muted && $ncHours > 0 && empty($state['sent']['nc']) && in_array($status, ['active', 'Unknown', 'on_hold'], true)
            && $used <= 0 && empty($userData['online_at']) && is_numeric($invoice['time_sell'] ?? null)
            && $now - (int) $invoice['time_sell'] >= $ncHours * 3600) {
            $sentNc = self::send($invoice, ManifoldGrowth::t('noConn', ['{service}' => self::h($invoice['username'])]), json_encode(['inline_keyboard' => [[
                ['text' => ManifoldGrowth::t('btnHelp'), 'callback_data' => 'helpbtn'],
                ['text' => ManifoldGrowth::t('btnSupport'), 'callback_data' => 'supportbtns'],
            ]]], JSON_UNESCAPED_UNICODE));
            $state['sent']['nc'] = $sentNc ? 1 : 0;
        }
        self::save($state);
    }

    /** The end message, then the reminders while the service is still there. */
    private static function endMessages(array $invoice, array &$state, int $now): void
    {
        $sent = &$state['sent'];
        $service = ['{service}' => self::h($invoice['username'])];
        if (empty($sent['end'])) {
            $text = ManifoldGrowth::t(($sent['why'] ?? '') === 'volume' ? 'endVolume' : 'endTime', $service);
            if (ManifoldLifecycle::deletes()) {
                $text .= ManifoldGrowth::t('endDeleteNote', ['{days}' => (string) ManifoldLifecycle::days()]);
            }
            if (self::send($invoice, $text, self::renewKeyboard($invoice))) {
                $sent['end'] = $now;
            }
            return;
        }
        // Counted from the end message; they stop where the deletion warning takes over.
        $until = ManifoldLifecycle::deletes() ? (ManifoldLifecycle::days() - 1) * 24 : PHP_INT_MAX;
        foreach (array_reverse(ManifoldGrowth::numbers('end_again')) as $hours) {
            $mark = (string) $hours;
            if (in_array($mark, $sent['again'] ?? [], true) || $hours >= $until) {
                continue;
            }
            if ($now - (int) $sent['end'] >= $hours * 3600 && self::send($invoice, ManifoldGrowth::t('endAgain', $service), self::renewKeyboard($invoice))) {
                $sent['again'][] = $mark;
            }
            break;
        }
    }

    /**
     * The thresholds of one kind: the admin's main value and, with multi-step reminders,
     * the growth centre's list; $fits drops those that make no sense for the plan.
     */
    private static function steps(float $main, ?string $extra, callable $fits): array
    {
        $all = $main > 0 ? [(string) $main => $main] : [];
        foreach ($extra !== null ? ManifoldGrowth::numbers($extra) : [] as $n) {
            $all[(string) $n] = $n;
        }
        return array_values(array_filter($all, fn($n) => $n > 0 && $fits($n)));
    }

    /** One warning, in the multi-step texts or the bot's own single-warning texts. */
    private static function warn(array $invoice, string $kind, int $left, bool $steps): bool
    {
        global $textbotlang;
        $service = self::h($invoice['username']);
        if ($steps) {
            $text = $kind === 'volume'
                ? ManifoldGrowth::t('remVolume', ['{service}' => $service, '{left}' => formatBytes($left)])
                : ManifoldGrowth::t($left >= 86400 ? 'remDays' : 'remHours', [
                    '{service}' => $service,
                    '{days}' => (string) max(1, (int) round($left / 86400)),
                    '{hours}' => (string) max(1, (int) ceil($left / 3600)),
                ]);
            return self::send($invoice, $text, self::renewKeyboard($invoice));
        }
        $texts = is_array($textbotlang) ? $textbotlang : languagechange();
        $notify = $texts['users']['notify'];
        $menu = $texts['textbot']['purchasedServices'] ?? '';
        if ($kind === 'volume') {
            $text = $notify['greeting'] . sprintf($notify['volumeRemaining'], $service, formatBytes($left)) . sprintf($notify['volumeActionHint'], $menu);
            $report = $notify['volumeTitle'] . sprintf($notify['serviceUsername'], $service) . sprintf($notify['remainingVolume'], formatBytes($left));
        } else {
            $days = max(0, intdiv($left, 86400));
            $text = $notify['greeting2'] . sprintf($notify['timeRemaining'], $service, $days) . sprintf($notify['timeActionHint'], $menu) . $notify['thanks'];
            $report = $notify['timeTitle'] . sprintf($notify['serviceUsername2'], $service) . sprintf($notify['remainingDays'], $days);
        }
        $keyboard = json_encode(['inline_keyboard' => [[['text' => $texts['keyboard']['renewService'], 'callback_data' => 'extend_' . $invoice['id_invoice']]]]], JSON_UNESCAPED_UNICODE);
        if (!self::send($invoice, $text, $keyboard)) {
            return false;
        }
        $chat = config_get('setting', 'Channel_Report');
        if (!empty($chat)) {
            telegram('sendmessage', ['chat_id' => $chat, 'message_thread_id' => config_get('topic', 'reportcron'), 'text' => $report, 'parse_mode' => 'HTML']);
        }
        return true;
    }

    /** The cron deleted this service: "come back" messages may follow. */
    public static function removed(array $invoice): void
    {
        $state = self::state((string) $invoice['id_invoice'], (string) $invoice['id_user']);
        $state['removed_at'] = ManifoldClock::now();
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
            $state['updated_at'] = ManifoldClock::now();
            $invoice = select('invoice', '*', 'id_invoice', $row['id_invoice'], 'select');
            // A reseller bot's customer belongs to the reseller: the main bot's offer, code and
            // buy button are not for them, and that bot has no buy button to answer.
            if (is_array($invoice) && is_string($invoice['bottype'] ?? null) && $invoice['bottype'] !== '') {
                $state['done'] = 1;
                self::save($state);
                continue;
            }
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
            $daysGone = (ManifoldClock::now() - (int) $row['removed_at']) / 86400;
            $due = null;
            foreach ($steps as $d) {
                if (!in_array((string) $d, $state['winback'], true) && $daysGone >= $d) {
                    $due = $d;
                }
            }
            if ($due !== null) {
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
        $state['removed_at'] = ManifoldClock::now();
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
            $hoursGone = (ManifoldClock::now() - (int) $row['removed_at']) / 3600;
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

    /** Keeps the marks of the thresholds $value is still at or below; the rest may fire again. */
    public static function rearm(array $sent, float $value): array
    {
        return array_values(array_filter($sent, fn($mark) => $value <= (float) $mark));
    }

    /**
     * The smallest threshold (GB 'v', days 'd') a bot before 1.5 already warned this service at in
     * its current period: its reminder marks (rem_volume / rem_days), or its single warning's flag
     * on the invoice (notifctions, at the admin's volumewarn / daywarn). Null where there is none.
     *
     * @return array{v: ?float, d: ?float}
     */
    private static function warnedBefore15(array $state, array $invoice, array $setting): array
    {
        $out = ['v' => null, 'd' => null];
        if (empty($state['legacy']) && empty($state['new'])) {
            return $out;
        }
        $flags = json_decode((string) ($invoice['notifctions'] ?? ''), true);
        $flags = is_array($flags) ? $flags : [];
        foreach (['v' => ['volume', 'volumewarn'], 'd' => ['time', 'daywarn']] as $kind => [$flag, $settingKey]) {
            $marks = !empty($state['legacy']) ? array_map('floatval', array_filter((array) $state['sent'][$kind], 'is_numeric')) : [];
            if (!empty($flags[$flag]) && is_numeric($setting[$settingKey] ?? null) && (float) $setting[$settingKey] > 0) {
                $marks[] = (float) $setting[$settingKey];
            }
            $out[$kind] = $marks ? min($marks) : null;
        }
        return $out;
    }

    /**
     * A warning sent before 1.5 at $warnedAt stands for the next of today's thresholds at or below
     * it and every larger one, while the value is still at or below it (the same period).
     */
    private static function takeOver(array $steps, ?float $warnedAt, float $value, array $sent): array
    {
        if ($warnedAt === null || $value > $warnedAt || !$steps) {
            return $sent;
        }
        $covered = array_filter($steps, fn($s) => $s <= $warnedAt);
        return self::markUpTo($steps, $covered ? max($covered) : $warnedAt, $sent);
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

    /**
     * Sends to the service's customer, through the bot that sold it. True when Telegram took
     * it or refused it for good (blocked bot, no such chat); false means try again later.
     */
    public static function send(array $invoice, string $text, ?string $keyboard): bool
    {
        $token = $invoice['bottype'] ?? null;
        $r = sendmessage($invoice['id_user'], $text, $keyboard, 'HTML', is_string($token) && $token !== '' ? $token : null);
        return !empty($r['ok']) || in_array(intval($r['error_code'] ?? 0), [400, 403], true);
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
            'sent' => self::FRESH,
            'ended_at' => 0,
            'removed_at' => 0,
            'winback' => [],
            'done' => 0,
            'new' => true,
        ];
    }

    public static function decode(array $row): array
    {
        $sent = json_decode((string) ($row['sent'] ?? ''), true);
        $winback = json_decode((string) ($row['winback'] ?? ''), true);
        $sent = is_array($sent) ? $sent : [];
        // Saved before 1.5 (no format mark): its warnings are taken over once (warnedBefore15).
        $row['legacy'] = !array_key_exists('r', $sent);
        if (!array_key_exists('end', $sent) && (int) ($row['ended_at'] ?? 0) > 0) {
            // Kept before 1.5: ended_at was set by the end message itself.
            $sent['end'] = (int) $row['ended_at'];
        }
        $row['sent'] = array_merge(self::FRESH, $sent);
        $row['winback'] = is_array($winback) ? array_map('strval', $winback) : [];
        return $row;
    }

    public static function save(array $state): void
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
                ManifoldClock::now(),
            ]);
        if (function_exists('clearSelectCache')) {
            clearSelectCache('manifold_reminder');
        }
    }
}
