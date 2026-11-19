<?php
// Manifold Bot: payment gateways the admin defines (any number: another card, a crypto
// wallet, a payment ID, a mobile wallet…) and rules for when any gateway is shown.
//
// A custom gateway shows the admin's instructions (text, photo or file) with the amount;
// the customer pays outside the bot and sends the receipt (a photo, or a file). From there
// it is the card-to-card flow upstream already has: the receipt goes to the admins with
// confirm/reject buttons and a confirmed receipt tops up the wallet or completes the
// purchase or renewal it belongs to. The payment is recorded as "cart to cart" so every
// part of that flow applies; manifold_gateway_payment says which gateway it came from, so
// the gateway's own cashback is paid and the card-to-card auto-confirm leaves it alone.
//
// Display rules ("gw_rules" in the growth settings, and each custom gateway's own) hide a
// gateway until the customer has made N successful payments and/or has been a member for
// N days.

final class ManifoldGateways
{
    /** Built-in gateways (their callback data) that display rules can be set for. */
    public const BUILTIN = ['cart_to_offline', 'plisio', 'nowpayment', 'digitaltron', 'iranpay1', 'iranpay2', 'iranpay3', 'iranpay4', 'aqayepardakht', 'zarinpal', 'variza', 'paymentnotverify', 'startelegrams'];

    public static function all(bool $enabledOnly = false): array
    {
        global $pdo;
        try {
            $rows = $pdo->query('SELECT * FROM manifold_gateway' . ($enabledOnly ? ' WHERE enabled = 1' : '') . ' ORDER BY sort, id')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return $rows ?: [];
    }

    public static function find(int $id): ?array
    {
        global $pdo;
        $st = $pdo->prepare('SELECT * FROM manifold_gateway WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(string $name): int
    {
        global $pdo;
        $pdo->prepare('INSERT INTO manifold_gateway (name, instructions, media_type, media_id, min_amount, max_amount, cashback, min_pay, min_days, enabled, sort, created_at)
            VALUES (?, \'\', \'none\', \'\', 0, 0, 0, 0, 0, 0, 0, ?)')->execute([mb_substr($name, 0, 100), time()]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(int $id, array $fields): void
    {
        global $pdo;
        $allowed = ['name', 'instructions', 'media_type', 'media_id', 'min_amount', 'max_amount', 'cashback', 'min_pay', 'min_days', 'enabled', 'sort'];
        $set = [];
        $params = [];
        foreach ($fields as $k => $v) {
            if (in_array($k, $allowed, true)) {
                $set[] = "`$k` = ?";
                $params[] = $v;
            }
        }
        if (!$set) {
            return;
        }
        $params[] = $id;
        $pdo->prepare('UPDATE manifold_gateway SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($params);
    }

    public static function delete(int $id): void
    {
        global $pdo;
        $pdo->prepare('DELETE FROM manifold_gateway WHERE id = ?')->execute([$id]);
    }

    /** The custom gateway a payment came from, or null. */
    public static function forOrder(string $orderId): ?array
    {
        global $pdo;
        try {
            $st = $pdo->prepare('SELECT g.* FROM manifold_gateway_payment p JOIN manifold_gateway g ON g.id = p.gateway_id WHERE p.id_order = ?');
            $st->execute([$orderId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** Rules of a built-in gateway: [successful payments needed, membership days needed]. */
    public static function rule(string $key): array
    {
        $rules = json_decode(ManifoldGrowth::get('gw_rules'), true);
        $r = is_array($rules) ? ($rules[$key] ?? []) : [];
        return [max(0, intval($r['min_pay'] ?? 0)), max(0, intval($r['min_days'] ?? 0))];
    }

    public static function setRule(string $key, int $minPay, int $minDays): void
    {
        $rules = json_decode(ManifoldGrowth::get('gw_rules'), true);
        $rules = is_array($rules) ? $rules : [];
        if ($minPay <= 0 && $minDays <= 0) {
            unset($rules[$key]);
        } else {
            $rules[$key] = ['min_pay' => $minPay, 'min_days' => $minDays];
        }
        ManifoldGrowth::set('gw_rules', json_encode((object) $rules));
    }

    /** Whether $user may see a gateway needing $minPay successful payments and $minDays of membership. */
    public static function allowed(array $user, int $minPay, int $minDays, ?int $paid = null): bool
    {
        if ($minPay > 0) {
            $paid = $paid ?? self::paidCount((string) ($user['id'] ?? ''));
            if ($paid < $minPay) {
                return false;
            }
        }
        if ($minDays > 0) {
            $since = intval($user['register'] ?? 0);
            if ($since <= 0 || time() - $since < $minDays * 86400) {
                return false;
            }
        }
        return true;
    }

    public static function paidCount(string $userId): int
    {
        global $pdo;
        $st = $pdo->prepare("SELECT COUNT(*) FROM payment_report WHERE id_user = ? AND payment_Status = 'paid'");
        $st->execute([$userId]);
        return (int) $st->fetchColumn();
    }

    /**
     * Applies the display rules to the gateway keyboard keyboard.php built, and adds the
     * custom gateways before its last row (the close button).
     */
    public static function filterKeyboard(array $markup, $user): array
    {
        if (!is_array($user) || !isset($markup['inline_keyboard']) || !is_array($markup['inline_keyboard'])) {
            return $markup;
        }
        $paid = null;
        $paidOf = function () use (&$paid, $user) {
            // keyboard.php runs before a new user's row exists: such a user has paid nothing.
            return $paid ??= isset($user['id']) ? self::paidCount((string) $user['id']) : 0;
        };
        $rows = [];
        foreach ($markup['inline_keyboard'] as $row) {
            $keep = [];
            foreach ((array) $row as $button) {
                $key = $button['callback_data'] ?? null;
                if (is_string($key) && in_array($key, self::BUILTIN, true)) {
                    [$minPay, $minDays] = self::rule($key);
                    if (($minPay > 0 || $minDays > 0) && !self::allowed($user, $minPay, $minDays, $minPay > 0 ? $paidOf() : null)) {
                        continue;
                    }
                }
                $keep[] = $button;
            }
            if ($keep) {
                $rows[] = $keep;
            }
        }
        $custom = [];
        foreach (self::all(true) as $g) {
            if (self::allowed($user, (int) $g['min_pay'], (int) $g['min_days'], (int) $g['min_pay'] > 0 ? $paidOf() : null)) {
                $custom[] = [['text' => (string) $g['name'], 'callback_data' => 'mgw_' . $g['id']]];
            }
        }
        if ($custom) {
            $last = array_pop($rows);
            $rows = array_merge($rows, $custom);
            if ($last !== null) {
                $rows[] = $last;
            }
        }
        $markup['inline_keyboard'] = $rows;
        return $markup;
    }

    /**
     * A customer chose a custom gateway at a payment step. Returns true when handled.
     * Uses index.php's globals ($user, $from_id, $message_id…).
     */
    public static function choose(int $id): bool
    {
        global $pdo, $user, $from_id, $message_id, $keyboard, $textbotlang;
        if (!in_array($user['step'] ?? '', ['get_step_payment', 'get_step_payment_buy', 'get_step_payment_service'], true)) {
            return false;
        }
        $g = self::find($id);
        if ($g === null || (int) $g['enabled'] !== 1 || !self::allowed($user, (int) $g['min_pay'], (int) $g['min_days'])) {
            sendmessage($from_id, ManifoldGrowth::t('gwUnavailable'), null, 'HTML');
            return true;
        }
        $amount = (int) ($user['Processing_value'] ?? 0);
        if ($user['step'] === 'get_step_payment_buy') {
            $order = select('invoice', '*', 'id_invoice', $user['Processing_value_one'], 'select');
            if (!is_array($order) || $order['Status'] !== 'unpaid') {
                sendmessage($from_id, $textbotlang['users']['sell']['restartFromStart'], $keyboard, 'HTML');
                step('home', $from_id);
                return true;
            }
            $amount = (int) $order['payable_amount'];
        } elseif ($user['step'] === 'get_step_payment_service') {
            $order = select('service_other', '*', 'id', $user['Processing_value_one'], 'select');
            if (!is_array($order) || $order['status'] !== 'unpaid') {
                sendmessage($from_id, $textbotlang['users']['sell']['restartFromStart'], $keyboard, 'HTML');
                step('home', $from_id);
                return true;
            }
            $amount = (int) $order['payable_amount'];
        }
        if ($amount <= 0) {
            sendmessage($from_id, $textbotlang['users']['sell']['restartFromStart'], $keyboard, 'HTML');
            step('home', $from_id);
            return true;
        }
        if (((int) $g['min_amount'] > 0 && $amount < (int) $g['min_amount']) || ((int) $g['max_amount'] > 0 && $amount > (int) $g['max_amount'])) {
            sendmessage($from_id, ManifoldGrowth::t('gwRange', [
                '{min}' => ManifoldGrowth::money((int) $g['min_amount']),
                '{max}' => (int) $g['max_amount'] > 0 ? ManifoldGrowth::money((int) $g['max_amount']) : '∞',
            ]), null, 'HTML');
            return true;
        }
        $orderId = bin2hex(random_bytes(5));
        $user['Processing_value'] = (string) $amount;
        $pdo->prepare("INSERT INTO payment_report (id_user, id_order, time, price, payment_Status, Payment_Method) VALUES (?, ?, ?, ?, 'Unpaid', 'cart to cart')")
            ->execute([$from_id, $orderId, date('Y/m/d H:i:s'), (string) $amount]);
        $pdo->prepare('INSERT INTO manifold_gateway_payment (id_order, gateway_id, created_at) VALUES (?, ?, ?)')->execute([$orderId, $id, time()]);
        linkPaymentToOrder($orderId, $user);
        deletemessage($from_id, $message_id);
        $text = ManifoldGrowth::t('gwPay', [
            '{name}' => htmlspecialchars((string) $g['name'], ENT_NOQUOTES),
            '{amount}' => ManifoldGrowth::money($amount),
            '{order}' => $orderId,
        ]);
        if (trim((string) $g['instructions']) !== '') {
            $text .= "\n\n" . $g['instructions'];
        }
        $kb = json_encode(['inline_keyboard' => [
            [['text' => $textbotlang['keyboard']['copyAmount'] ?? '📋', 'copy_text' => ['text' => (string) $amount]]],
            [['text' => $textbotlang['keyboard']['paidSendReceipt'] ?? '✅', 'callback_data' => 'sendresidcart-' . $orderId]],
        ]], JSON_UNESCAPED_UNICODE);
        if ($g['media_type'] === 'photo' && $g['media_id'] !== '' && mb_strlen($text) <= 1000) {
            $r = telegram('sendphoto', ['chat_id' => $from_id, 'photo' => $g['media_id'], 'caption' => $text, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        } else {
            if ($g['media_type'] === 'photo' && $g['media_id'] !== '') {
                telegram('sendphoto', ['chat_id' => $from_id, 'photo' => $g['media_id']]);
            } elseif ($g['media_type'] === 'document' && $g['media_id'] !== '') {
                telegram('senddocument', ['chat_id' => $from_id, 'document' => $g['media_id']]);
            }
            $r = telegram('sendmessage', ['chat_id' => $from_id, 'text' => $text, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        }
        updatePaymentMessageId($r, $orderId);
        return true;
    }

    /** The line the admins see on a receipt from a custom gateway. */
    public static function adminNote(string $orderId): string
    {
        $g = self::forOrder($orderId);
        return $g === null ? '' : "\n" . ManifoldGrowth::t('gwAdminNote', ['{name}' => htmlspecialchars((string) $g['name'], ENT_NOQUOTES)]);
    }
}
