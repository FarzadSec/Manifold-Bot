<?php
// Manifold Bot: which invoices the notification cron (cronbot/NoticationsService.php) speaks
// for, and the deletion of services the bot sold that ended and were not renewed.
//
// A service that ended (its time or its volume) and is not renewed gets, after its end
// message and reminders (ManifoldRetention), one warning del_days - 1 days after the end
// and is deleted del_days days after it (never sooner than 24 hours after the warning): from
// the panel, every account through the driver, and from the customer's services. Its
// invoice stays for the accounts, marked removeTime or removevolume. A renewal before
// then cancels both. Clients made on the panel by hand have no invoice and are never seen.

final class ManifoldLifecycle
{
    /** Invoice statuses of a service the customer still holds (the bot's own lists use these). */
    public const LIVE = ['active', 'end_of_time', 'end_of_volume', 'sendedwarn', 'send_on_hold'];

    /** How long a renewal or top-up waits for a deletion in progress, in seconds. */
    public const HOLD_WAIT = 25;

    private static ?array $testNames = null;

    public static function deletes(): bool
    {
        return ManifoldGrowth::on('del_on');
    }

    public static function days(): int
    {
        return max(1, ManifoldGrowth::int('del_days'));
    }

    /** The names a test account's invoice carries, in every language of the bot. */
    public static function testNames(): array
    {
        if (self::$testNames === null) {
            $names = ['usertest'];
            foreach (glob(dirname(__DIR__, 2) . '/lang/*.php') ?: [] as $file) {
                $texts = include $file;
                foreach ((array) ($texts['common']['labels'] ?? []) as $key => $label) {
                    if (preg_match('/^testService(Name|Fn|\d+)$/', (string) $key) && is_string($label) && $label !== '') {
                        $names[] = $label;
                    }
                }
            }
            self::$testNames = array_values(array_unique($names));
        }
        return self::$testNames;
    }

    public static function isTest(array $invoice): bool
    {
        return in_array((string) ($invoice['name_product'] ?? ''), self::testNames(), true);
    }

    /**
     * Why a service is over by what its panel reports: 'time', 'volume', or null while it runs.
     * A plan the panel resets every period (data_limit_reset) is not over when one period's
     * volume is used up while paid time is left: the panel gives the volume back.
     */
    public static function endedBy(array $userData, int $now): ?string
    {
        $status = (string) ($userData['status'] ?? '');
        if ($status === 'expired') {
            return 'time';
        }
        if ($status !== 'limited') {
            return null;
        }
        $reset = strtolower(trim((string) ($userData['data_limit_reset'] ?? '')));
        $expire = (int) ($userData['expire'] ?? 0);
        if ($reset !== '' && $reset !== 'no_reset' && ($expire <= 0 || $expire > $now)) {
            return null;
        }
        return 'volume';
    }

    /** Whether this is the invoice the customer holds the service by: its newest live one. */
    public static function isCurrent(array $invoice): bool
    {
        global $pdo;
        $marks = implode(',', array_fill(0, count(self::LIVE), '?'));
        $st = $pdo->prepare("SELECT id_invoice FROM invoice WHERE username = ? AND Service_location = ? AND Status IN ($marks)
            ORDER BY CAST(time_sell AS UNSIGNED) DESC, id_invoice DESC LIMIT 1");
        $st->execute(array_merge([(string) $invoice['username'], (string) $invoice['Service_location']], self::LIVE));
        return (string) $st->fetchColumn() === (string) $invoice['id_invoice'];
    }

    /**
     * Takes one invoice for this cron pass, or null when another pass is on it or has just
     * been: cron runs may overlap, and each message must go once.
     */
    public static function claim(array $invoice, int $minGap): ?ManifoldLock
    {
        global $pdo;
        $lock = ManifoldLock::take('mb_inv_' . sha1((string) $invoice['id_invoice']), 0);
        if (!$lock->ok) {
            return null;
        }
        $st = $pdo->prepare('SELECT time_cron FROM invoice WHERE id_invoice = ?');
        $st->execute([(string) $invoice['id_invoice']]);
        $last = $st->fetchColumn();
        if (is_numeric($last) && ManifoldClock::now() - (int) $last < $minGap) {
            return null;
        }
        return $lock;
    }

    public static function lockName(string $username): string
    {
        return 'mb_svc_' . sha1(strtolower($username));
    }

    /** Holds a service against deletion while it is renewed or topped up. */
    public static function hold(string $username, int $wait = self::HOLD_WAIT): ManifoldLock
    {
        return ManifoldLock::take(self::lockName($username), $wait, true);
    }

    /**
     * An ended service's last days. Called by ManifoldRetention::check() with the service's
     * state ($state['ended_at'] = when it ended). Returns true once the service is in its
     * deletion phase (warned or deleted), when the end reminders stop.
     */
    public static function ended(array $invoice, array $user, array &$state, bool $muted): bool
    {
        if (!self::deletes() || self::isTest($invoice) || (int) $state['ended_at'] <= 0) {
            return false;
        }
        $now = ManifoldClock::now();
        $endedAt = (int) $state['ended_at'];
        $days = self::days();
        if ($now < $endedAt + ($days - 1) * 86400) {
            return false;
        }
        $warned = (int) ($state['sent']['delwarn'] ?? 0);
        if ($warned === 0) {
            if ($muted || ManifoldRetention::send($invoice, self::text('mfDeleteSoon', ['{service}' => self::h($invoice['username'])]), self::warningKeyboard($invoice))) {
                $state['sent']['delwarn'] = $now;
            }
            return true;
        }
        if ($now >= max($endedAt + $days * 86400, $warned + 86400)) {
            self::delete($invoice, $state, $muted, true);
        }
        return true;
    }

    /** The panel could not be read: a deletion the panel already did is finished here. */
    public static function readFailed(array $invoice): void
    {
        $row = select('manifold_reminder', '*', 'id_invoice', (string) $invoice['id_invoice'], 'select', ['cache' => false]);
        if (!is_array($row)) {
            return;
        }
        $state = ManifoldRetention::decode($row);
        if (($state['sent']['del'] ?? '') !== 'deleting' || (int) $state['removed_at'] > 0) {
            return;
        }
        $user = select('user', '*', 'id', $invoice['id_user'], 'select');
        self::delete($invoice, $state, intval(is_array($user) ? ($user['status_cron'] ?? 1) : 1) === 0, false);
        ManifoldRetention::save($state);
    }

    /**
     * Deletes the service from the panel and then from the customer's services. Under the
     * service's lock, so a renewal is either done before (the service is live again) or after.
     */
    private static function delete(array $invoice, array &$state, bool $muted, bool $panelRead): void
    {
        $lock = self::hold((string) $invoice['username'], 0);
        if (!$lock->ok) {
            return;
        }
        $panel = new ManagePanel();
        $location = (string) $invoice['Service_location'];
        $service = (string) $invoice['username'];
        if ($panelRead) {
            $data = $panel->DataUser($location, $service);
            if (!is_array($data) || ($data['status'] ?? '') === 'Unsuccessful') {
                if (($state['sent']['del'] ?? '') !== 'deleting') {
                    return;
                }
            } elseif (self::endedBy($data, ManifoldClock::now()) === null) {
                return;
            }
        }
        // Kept before the call: if this run dies after the panel deleted it, the next finishes.
        $state['sent']['del'] = 'deleting';
        ManifoldRetention::save($state);
        $result = $panel->RemoveUser($location, $service);
        if (!is_array($result) || ($result['status'] ?? '') !== 'successful') {
            $state['sent']['delfail'] = (int) ($state['sent']['delfail'] ?? 0) + 1;
            if ($state['sent']['delfail'] === 1) {
                self::report(ManifoldGrowth::t('delFailReport', [
                    '{service}' => self::h($service),
                    '{panel}' => self::h($location),
                    '{error}' => self::h(mb_substr(is_array($result) ? (string) ($result['msg'] ?? '') : '', 0, 300)),
                ]));
            }
            return;
        }

        global $pdo;
        $marks = implode(',', array_fill(0, count(self::LIVE), '?'));
        $status = ($state['sent']['why'] ?? '') === 'volume' ? 'removevolume' : 'removeTime';
        // Every live invoice of the service: none may be left pointing at a deleted client.
        $pdo->prepare("UPDATE invoice SET Status = ? WHERE username = ? AND Service_location = ? AND Status IN ($marks)")
            ->execute(array_merge([$status, $service, $location], self::LIVE));
        if (function_exists('clearSelectCache')) {
            clearSelectCache('invoice');
        }
        $now = ManifoldClock::now();
        $state['sent']['del'] = 'done';
        $state['removed_at'] = $now;
        $state['winback'] = [];
        $state['done'] = 0;
        ManifoldRetention::save($state);

        if (!$muted) {
            ManifoldRetention::send($invoice, sprintf(self::text('serviceDeleted', [], 'users.notify'), self::h($service)), self::isResellerBot($invoice) ? null : ManifoldRetention::deletedKeyboard());
        }
        self::report(ManifoldGrowth::t('delReport', [
            '{service}' => self::h($service),
            '{user}' => self::h($invoice['id_user']),
            '{panel}' => self::h($location),
        ]));
    }

    private static function warningKeyboard(array $invoice): string
    {
        $rows = [[['text' => ManifoldGrowth::t('btnRenew'), 'callback_data' => 'extend_' . $invoice['id_invoice']]]];
        // A reseller's bot has no inline buy button; its customers buy from its menu.
        if (!self::isResellerBot($invoice)) {
            $rows[] = [['text' => ManifoldGrowth::t('btnBuyNew'), 'callback_data' => 'buy']];
        }
        return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
    }

    private static function isResellerBot(array $invoice): bool
    {
        return is_string($invoice['bottype'] ?? null) && $invoice['bottype'] !== '';
    }

    /** A customer text from the bot's language files (which the admin may have edited). */
    private static function text(string $key, array $vars = [], string $group = 'textbot'): string
    {
        global $textbotlang;
        $texts = is_array($textbotlang) ? $textbotlang : languagechange();
        $node = $texts;
        foreach (explode('.', $group) as $part) {
            $node = is_array($node) ? ($node[$part] ?? null) : null;
        }
        $text = is_array($node) && is_string($node[$key] ?? null) ? $node[$key] : $key;
        return strtr($text, $vars);
    }

    private static function report(string $text): void
    {
        $chat = function_exists('config_get') ? config_get('setting', 'Channel_Report') : null;
        if (empty($chat)) {
            return;
        }
        telegram('sendmessage', [
            'chat_id' => $chat,
            'message_thread_id' => config_get('topic', 'reportcron'),
            'text' => $text,
            'parse_mode' => 'HTML',
        ]);
    }

    private static function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_NOQUOTES, 'UTF-8');
    }
}

/** A MySQL named lock, released when the object goes away. */
final class ManifoldLock
{
    public bool $ok = false;
    private string $name;

    private function __construct(string $name)
    {
        $this->name = $name;
    }

    /** $openOnError: a database that cannot lock does not stop the caller (renewals). */
    public static function take(string $name, int $wait, bool $openOnError = false): self
    {
        global $pdo;
        $lock = new self($name);
        try {
            $st = $pdo->prepare('SELECT GET_LOCK(?, ?)');
            $st->execute([$name, $wait]);
            $got = $st->fetchColumn();
            $lock->ok = (string) $got === '1';
            if ($got === null && $openOnError) {
                $lock->ok = true;
                $lock->name = '';
            }
        } catch (Throwable $e) {
            error_log('[manifold] lock ' . $name . ': ' . $e->getMessage());
            $lock->ok = $openOnError;
            $lock->name = '';
        }
        return $lock;
    }

    public function __destruct()
    {
        if (!$this->ok || $this->name === '') {
            return;
        }
        global $pdo;
        try {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$this->name]);
        } catch (Throwable $e) {
            error_log('[manifold] unlock ' . $this->name . ': ' . $e->getMessage());
        }
    }
}
