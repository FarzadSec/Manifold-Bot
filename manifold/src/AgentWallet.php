<?php
// Manifold Bot: the wallet a reseller bot keeps for each of its customers, in
// vpnbot/<bot>/data/<id>/<id>.json. Requests of the customer, the bot's admins and its
// payment approvals change it at the same time, so every read and change holds a lock on
// the file and a charge is refused, not made, when the money is not there.

final class ManifoldAgentWallet
{
    public static function file(string $botDir, $userId): string
    {
        $id = (string) $userId;
        if (!preg_match('/^\d{1,20}$/', $id)) {
            throw new InvalidArgumentException('wallet owner must be a Telegram user id');
        }
        return rtrim($botDir, '/') . "/data/$id/$id.json";
    }

    /** Makes an empty wallet unless the customer has one. */
    public static function open(string $botDir, $userId): void
    {
        $file = self::file($botDir, $userId);
        if (is_file($file)) {
            return;
        }
        @mkdir(dirname($file), 0777, true);
        $fp = @fopen($file, 'x');
        if ($fp !== false) {
            fwrite($fp, json_encode(['Balance' => 0]));
            fclose($fp);
        }
    }

    public static function balance(string $botDir, $userId): int
    {
        $result = self::locked($botDir, $userId, LOCK_SH, fn(int $balance) => [$balance, null]);
        return $result === false ? 0 : $result;
    }

    /**
     * Adds $delta (negative to charge). A charge that would leave less than $floor is refused
     * with false; $floor null lets the balance go below zero. Returns the new balance.
     */
    public static function change(string $botDir, $userId, int $delta, ?int $floor = 0): int|false
    {
        return self::locked($botDir, $userId, LOCK_EX, function (int $balance) use ($delta, $floor) {
            $after = $balance + $delta;
            if ($delta < 0 && $floor !== null && $after < $floor) {
                return [false, null];
            }
            return [$after, $delta === 0 ? null : $after];
        });
    }

    /** What a sale costs the bot's owner: the main bot's price less the owner's discount. */
    public static function agentCharge(array $agent, $price): float|int
    {
        $price = $price + 0;
        $discount = intval($agent['pricediscount'] ?? 0);
        return $discount !== 0 ? $price - ($price * $discount) / 100 : $price;
    }

    /**
     * Charges the customer's wallet and then the owner's balance in the main bot, each only
     * if the money is there (the owner may go to -maxbuyagent as an n2 agent). On refusal
     * nothing stays charged and the customer and the bot's admins are told.
     */
    public static function chargeSale(string $botDir, array $agent, $agentCharge, $customerId, int $customerCharge, array $adminIds, $keyboard): bool
    {
        if ($customerCharge > 0 && self::change($botDir, $customerId, -$customerCharge) === false) {
            sendmessage($customerId, "❌ موجودی شما برای خرید سرویس کافی نمی باشد.", $keyboard, 'HTML');
            return false;
        }
        if (deductBalance($agent, $agentCharge)) {
            return true;
        }
        if ($customerCharge > 0) {
            self::change($botDir, $customerId, $customerCharge, null);
        }
        sendmessage($customerId, "❌ خطایی در خرید رخ داده است برای رفع مشکل با پشتیبانی در ارتباط باشید", $keyboard, 'HTML');
        $notice = ($agent['agent'] ?? '') === 'n2'
            ? "❌ ادمین عزیز شما به حداکثر سقف خرید خود رسیده اید برای ادامه فروش ابتدا حساب خود را در ربات اصلی شارژ نمایید."
            : "❌ ادمین عزیز موجودی شما به پایان رسید برای فعالسازی به ربات اصلی مراجعه و ربات خود را شارژ نمایید.";
        foreach ($adminIds as $admin) {
            sendmessage($admin, $notice, null, 'HTML');
        }
        return false;
    }

    /** Gives back what chargeSale() took, when the panel did not make the sale. */
    public static function refundSale(string $botDir, array $agent, $agentCharge, $customerId, int $customerCharge): void
    {
        addBalance($agent['id'], $agentCharge);
        if ($customerCharge > 0) {
            self::change($botDir, $customerId, $customerCharge, null);
        }
    }

    /** @param callable(int): array{0: int|false, 1: int|null} $apply result, balance to write */
    private static function locked(string $botDir, $userId, int $mode, callable $apply): int|false
    {
        $file = self::file($botDir, $userId);
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0777, true);
        }
        $fp = @fopen($file, $mode === LOCK_EX ? 'c+' : 'r');
        if ($fp === false) {
            return $mode === LOCK_EX ? false : 0;
        }
        if (!flock($fp, $mode)) {
            fclose($fp);
            return false;
        }
        $data = json_decode((string) stream_get_contents($fp), true);
        $data = is_array($data) ? $data : [];
        [$result, $write] = $apply(intval($data['Balance'] ?? 0));
        if ($write !== null) {
            $data['Balance'] = $write;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
        fclose($fp);
        return $result;
    }
}
