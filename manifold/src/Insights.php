<?php
// Manifold Bot: advertising links that show what each ad brought (people who started the
// bot, new users, buyers and sales), and the admin's customer lists (top buyers, top
// wallet chargers, largest balances) with a short sales summary.

final class ManifoldAdLinks
{
    /** A /start ad_<code>: counts the visit and, for a new user, remembers where they came from. */
    public static function hit(string $code, string $userId, $user): void
    {
        global $pdo;
        $code = preg_replace('/[^a-z0-9]/i', '', $code);
        if ($code === '' || !self::find($code)) {
            return;
        }
        try {
            $pdo->prepare('UPDATE manifold_adlink SET starts = starts + 1 WHERE code = ?')->execute([$code]);
            $isNew = is_array($user) && (time() - intval($user['register'] ?? 0)) < 120
                && (int) select('invoice', '*', 'id_user', $userId, 'count') === 0;
            if ($isNew) {
                $pdo->prepare('INSERT IGNORE INTO manifold_adlink_user (id_user, code, joined_at) VALUES (?, ?, ?)')->execute([$userId, $code, time()]);
            }
        } catch (Throwable $e) {
            error_log('[manifold] ad link: ' . $e->getMessage());
        }
    }

    public static function find(string $code): ?array
    {
        global $pdo;
        $st = $pdo->prepare('SELECT * FROM manifold_adlink WHERE code = ?');
        $st->execute([$code]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(string $title): string
    {
        global $pdo;
        do {
            $code = substr(bin2hex(random_bytes(4)), 0, 6);
        } while (self::find($code));
        $pdo->prepare('INSERT INTO manifold_adlink (code, title, created_at, starts) VALUES (?, ?, ?, 0)')->execute([$code, mb_substr($title, 0, 190), time()]);
        return $code;
    }

    public static function delete(string $code): void
    {
        global $pdo;
        $pdo->prepare('DELETE FROM manifold_adlink WHERE code = ?')->execute([$code]);
    }

    /** @return array<int, array{code: string, title: string, starts: int, users: int, buyers: int, sales: int, revenue: int}> */
    public static function stats(): array
    {
        global $pdo;
        $test = ManifoldAudience::testName();
        $st = $pdo->prepare("SELECT a.code, a.title, a.starts, a.created_at,
                (SELECT COUNT(*) FROM manifold_adlink_user u WHERE u.code = a.code) AS users,
                (SELECT COUNT(DISTINCT i.id_user) FROM invoice i JOIN manifold_adlink_user u ON u.id_user = i.id_user WHERE u.code = a.code AND i.name_product != ? AND i.Status NOT IN ('unpaid','Unsuccessful','Unpaid')) AS buyers,
                (SELECT COUNT(*) FROM invoice i JOIN manifold_adlink_user u ON u.id_user = i.id_user WHERE u.code = a.code AND i.name_product != ? AND i.Status NOT IN ('unpaid','Unsuccessful','Unpaid')) AS sales,
                (SELECT COALESCE(SUM(CAST(i.price_product AS UNSIGNED)), 0) FROM invoice i JOIN manifold_adlink_user u ON u.id_user = i.id_user WHERE u.code = a.code AND i.name_product != ? AND i.Status NOT IN ('unpaid','Unsuccessful','Unpaid')) AS revenue
            FROM manifold_adlink a ORDER BY a.created_at DESC LIMIT 30");
        $st->execute([$test, $test, $test]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function url(string $code): string
    {
        global $usernamebot;
        return 'https://t.me/' . ltrim((string) $usernamebot, '@') . '?start=ad_' . $code;
    }
}

final class ManifoldStats
{
    /** Top users by what they paid for services, by what they charged, or by balance. */
    public static function top(string $by, int $limit = 10): array
    {
        global $pdo;
        $test = ManifoldAudience::testName();
        if ($by === 'buy') {
            $st = $pdo->prepare("SELECT i.id_user AS id, u.username, COUNT(*) AS n, COALESCE(SUM(CAST(i.price_product AS UNSIGNED)), 0) AS total
                FROM invoice i LEFT JOIN user u ON u.id = i.id_user
                WHERE i.name_product != ? AND i.Status NOT IN ('unpaid','Unsuccessful','Unpaid')
                GROUP BY i.id_user, u.username ORDER BY total DESC LIMIT " . intval($limit));
            $st->execute([$test]);
        } elseif ($by === 'charge') {
            $st = $pdo->prepare("SELECT p.id_user AS id, u.username, COUNT(*) AS n, COALESCE(SUM(CAST(p.price AS UNSIGNED)), 0) AS total
                FROM payment_report p LEFT JOIN user u ON u.id = p.id_user
                WHERE p.payment_Status = 'paid'
                GROUP BY p.id_user, u.username ORDER BY total DESC LIMIT " . intval($limit));
            $st->execute();
        } else {
            $st = $pdo->prepare('SELECT id, username, 0 AS n, Balance AS total FROM user WHERE Balance > 0 ORDER BY Balance DESC LIMIT ' . intval($limit));
            $st->execute();
        }
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Counts for the summary: since $from (a timestamp). */
    public static function summary(int $from): array
    {
        global $pdo;
        $test = ManifoldAudience::testName();
        $one = function (string $sql, array $p) use ($pdo) {
            $st = $pdo->prepare($sql);
            $st->execute($p);
            return (int) $st->fetchColumn();
        };
        return [
            'users' => $one('SELECT COUNT(*) FROM user WHERE CAST(register AS UNSIGNED) >= ?', [$from]),
            'sales' => $one("SELECT COUNT(*) FROM invoice WHERE name_product != ? AND Status NOT IN ('unpaid','Unsuccessful','Unpaid') AND CAST(time_sell AS UNSIGNED) >= ?", [$test, $from]),
            'revenue' => $one("SELECT COALESCE(SUM(CAST(price_product AS UNSIGNED)), 0) FROM invoice WHERE name_product != ? AND Status NOT IN ('unpaid','Unsuccessful','Unpaid') AND CAST(time_sell AS UNSIGNED) >= ?", [$test, $from]),
            'renewals' => $one("SELECT COUNT(*) FROM service_other WHERE type = 'extend_user' AND status = 'paid' AND STR_TO_DATE(time, '%Y/%m/%d %H:%i:%s') >= FROM_UNIXTIME(?)", [$from]),
            'tests' => $one('SELECT COUNT(*) FROM invoice WHERE name_product = ? AND CAST(time_sell AS UNSIGNED) >= ?', [$test, $from]),
            'testBuyers' => $one("SELECT COUNT(DISTINCT t.id_user) FROM invoice t WHERE t.name_product = ? AND CAST(t.time_sell AS UNSIGNED) >= ?
                AND EXISTS (SELECT 1 FROM invoice i WHERE i.id_user = t.id_user AND i.name_product != ? AND i.Status NOT IN ('unpaid','Unsuccessful','Unpaid'))", [$test, $from, $test]),
        ];
    }
}
