<?php
// Manifold Bot: what payment/iranpay1.php (tetra98) checks before it settles an order. The
// callback names an order and an authority; the authority counts only for the order it was
// issued for (index.php stores it in payment_report.dec_not_confirmed), and the gateway's
// answer must speak of that order and its amount whenever it names them.

final class ManifoldIranpay1
{
    /** Where the gateway is; $tetra98_api_base in config.php moves it (used by the tests). */
    public static function base(): string
    {
        $base = $GLOBALS['tetra98_api_base'] ?? null;
        return is_string($base) && $base !== '' ? rtrim($base, '/') : 'https://tetra98.com';
    }

    /**
     * The authority to verify an order with, or null when the callback is refused.
     *
     * An order without a stored authority (its row was written, the authority was not) can
     * still finish with the one the callback gives, unless that belongs to another order.
     *
     * @param array<string, mixed> $order the payment_report row
     */
    public static function authority(array $order, $given, callable $usedElsewhere): ?string
    {
        $given = is_scalar($given) ? trim((string) $given) : '';
        if ($given === '') {
            return null;
        }
        $stored = trim((string) ($order['dec_not_confirmed'] ?? ''));
        if ($stored !== '') {
            return hash_equals($stored, $given) ? $stored : null;
        }
        return $usedElsewhere($given, (string) $order['id_order']) ? null : $given;
    }

    /** Is this authority stored for another order of this gateway? */
    public static function usedElsewhere(string $authority, string $orderId): bool
    {
        global $pdo;
        $stmt = $pdo->prepare("SELECT 1 FROM payment_report WHERE dec_not_confirmed = ? AND Payment_Method = 'Currency Rial 1' AND id_order <> ? LIMIT 1");
        $stmt->execute([$authority, $orderId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Stores the authority for an order that has none, then looks again: of two orders that
     * finish at the same time with one authority, neither is settled.
     */
    public static function bind(string $authority, string $orderId): bool
    {
        global $pdo;
        $pdo->prepare("UPDATE payment_report SET dec_not_confirmed = ? WHERE id_order = ? AND (dec_not_confirmed IS NULL OR dec_not_confirmed = '')")
            ->execute([$authority, $orderId]);
        clearSelectCache('payment_report');
        return !self::usedElsewhere($authority, $orderId);
    }

    /**
     * Why the gateway's answer does not fit the order, or '' when it does. The bot sends the
     * amount in rials (the price in tomans times ten); an answer in either unit is taken.
     */
    public static function mismatch(array $answer, string $orderId, $price): string
    {
        $price = intval($price);
        foreach ([$answer, $answer['data'] ?? null] as $part) {
            if (!is_array($part)) {
                continue;
            }
            foreach ($part as $key => $value) {
                if (!is_scalar($value) || (string) $value === '') {
                    continue;
                }
                $name = str_replace('_', '', strtolower((string) $key));
                if ($name === 'hashid' && !hash_equals($orderId, (string) $value)) {
                    return 'the answer is for order ' . self::loggable($value);
                }
                if ($name === 'amount') {
                    $amount = str_replace(',', '', (string) $value);
                    if (!is_numeric($amount) || ((float) $amount !== (float) $price && (float) $amount < $price * 10)) {
                        return 'the answer is for amount ' . self::loggable($value) . ', the order is ' . $price . ' tomans';
                    }
                }
            }
        }
        return '';
    }

    public static function logRefusal(string $orderId, string $reason): void
    {
        error_log('[iranpay1] payment of order ' . self::loggable($orderId) . ' refused: ' . $reason);
    }

    private static function loggable($value): string
    {
        return substr((string) preg_replace('/[^\w.,:-]/', '?', (string) $value), 0, 60);
    }
}
