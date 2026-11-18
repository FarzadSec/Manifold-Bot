<?php
// Manifold Bot: discount codes made for one person, each with its own expiry. Upstream
// codes share one expiry date and work for anyone who knows them; a personal code is an
// ordinary purchase code (table discountsell: one use, its own expiry) that the purchase
// and renewal steps accept only from its owner (table manifold_personal_code).

final class ManifoldPersonalCode
{
    /**
     * A code for $userId, or the one they already hold for the same reason while it is
     * still unused and valid. Returns null when no code could be made.
     *
     * @param string $type "all" (purchase and renewal), "buy" or "extend"
     */
    public static function issue(string $userId, int $pct, int $hours, string $reason, string $type = 'all'): ?string
    {
        global $pdo;
        if ($pct <= 0 || $pct > 100) {
            return null;
        }
        $hours = max(1, $hours);
        try {
            $st = $pdo->prepare('SELECT p.code FROM manifold_personal_code p JOIN discountsell d ON d.codeDiscount = p.code
                WHERE p.id_user = ? AND p.reason = ? AND p.expires_at > ? AND CAST(d.usedDiscount AS UNSIGNED) < CAST(d.limitDiscount AS UNSIGNED) LIMIT 1');
            $st->execute([$userId, $reason, time() + 3600]);
            $existing = $st->fetchColumn();
            if (is_string($existing) && $existing !== '') {
                return $existing;
            }
            $expires = time() + $hours * 3600;
            for ($try = 0; $try < 5; $try++) {
                $code = strtoupper(substr($reason, 0, 1)) . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
                if (rowExists('discountsell', 'codeDiscount', $code) || rowExists('discount', 'code', $code)) {
                    continue;
                }
                $pdo->prepare("INSERT INTO discountsell (codeDiscount, usedDiscount, price, limitDiscount, agent, usefirst, useuser, code_panel, code_product, time, type)
                    VALUES (?, '0', ?, '1', 'allusers', '0', '1', '/all', 'all', ?, ?)")->execute([$code, (string) $pct, (string) $expires, $type]);
                $pdo->prepare('INSERT INTO manifold_personal_code (code, id_user, reason, pct, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$code, $userId, $reason, $pct, time(), $expires]);
                return $code;
            }
        } catch (Throwable $e) {
            error_log('[manifold] personal code: ' . $e->getMessage());
        }
        return null;
    }

    /** False when $code is someone else's personal code. */
    public static function allowed(string $code, $userId): bool
    {
        $owner = self::owner($code);
        return $owner === null || $owner === (string) $userId;
    }

    public static function owner(string $code): ?string
    {
        global $pdo;
        try {
            $st = $pdo->prepare('SELECT id_user FROM manifold_personal_code WHERE code = ? LIMIT 1');
            $st->execute([trim($code)]);
            $owner = $st->fetchColumn();
            return $owner === false ? null : (string) $owner;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** The line that hands a code to its owner. */
    public static function line(string $code, int $pct, int $hours): string
    {
        $until = time() + max(1, $hours) * 3600;
        return ManifoldGrowth::t('codeLine', [
            '{code}' => $code,
            '{pct}' => (string) $pct,
            '{until}' => function_exists('jdate') ? jdate('Y/m/d H:i', $until) : date('Y-m-d H:i', $until),
        ]);
    }

    /** Removes expired personal codes that were never used (keeps the discount table small). */
    public static function cleanup(): void
    {
        global $pdo;
        try {
            $st = $pdo->prepare("SELECT p.code FROM manifold_personal_code p JOIN discountsell d ON d.codeDiscount = p.code WHERE p.expires_at < ? AND d.usedDiscount = '0' LIMIT 200");
            $st->execute([time() - 7 * 86400]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $code) {
                $pdo->prepare('DELETE FROM discountsell WHERE codeDiscount = ?')->execute([$code]);
                $pdo->prepare('DELETE FROM manifold_personal_code WHERE code = ?')->execute([$code]);
            }
        } catch (Throwable $e) {
            error_log('[manifold] personal code cleanup: ' . $e->getMessage());
        }
    }
}
