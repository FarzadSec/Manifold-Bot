<?php
// Manifold Bot: who a broadcast goes to. Upstream counts anyone with an invoice as a
// customer, and test accounts are invoices too, so "customers" included people who only
// took a test. Here a customer is someone who paid, and the admin can also reach those
// with a live service, those who stopped renewing, those who tested but never bought and
// those whose service has never connected (Manifold panels).

final class ManifoldAudience
{
    public const SEGMENTS = ['all', 'customer', 'nonecustomer', 'active', 'lapsed', 'testonly', 'neverused'];
    public const NEW_SEGMENTS = ['active', 'lapsed', 'testonly', 'neverused'];
    private const LIVE = "('active','end_of_time','end_of_volume','sendedwarn','send_on_hold')";

    /**
     * User ids of a segment.
     *
     * @param string      $segment one of SEGMENTS
     * @param string      $agent   "all" or a user group (f, n, n2)
     * @param string|null $panel   a panel's name to narrow "customer" to it
     * @param int         $idleDays only users who have not written to the bot for this many days (0 = everyone)
     * @return array<int, array{id: string}>
     */
    public static function ids(string $segment, string $agent = 'all', ?string $panel = null, int $idleDays = 0): array
    {
        global $pdo;
        $test = self::testName();
        $where = ["u.User_Status = 'Active'"];
        $params = [];
        if ($agent !== 'all') {
            $where[] = 'u.agent = :agent';
            $params[':agent'] = $agent;
        }
        if ($idleDays > 0) {
            $where[] = 'u.last_message_time < :idle';
            $params[':idle'] = time() - $idleDays * 86400;
        }
        $paid = 'SELECT 1 FROM invoice i WHERE i.id_user = u.id AND i.name_product != :test';
        $live = $paid . ' AND i.Status IN ' . self::LIVE;
        switch ($segment) {
            case 'all':
                break;
            case 'customer':
                if ($panel !== null && $panel !== '') {
                    $where[] = "EXISTS ($paid AND i.Service_location = :panel)";
                    $params[':panel'] = $panel;
                } else {
                    $where[] = "EXISTS ($paid)";
                }
                $params[':test'] = $test;
                break;
            case 'nonecustomer':
                $where[] = 'NOT EXISTS (SELECT 1 FROM invoice i WHERE i.id_user = u.id)';
                break;
            case 'active':
                $where[] = "EXISTS ($live)";
                $params[':test'] = $test;
                break;
            case 'lapsed':
                $where[] = "EXISTS ($paid)";
                $where[] = 'NOT EXISTS (SELECT 1 FROM invoice i2 WHERE i2.id_user = u.id AND i2.name_product != :test2 AND i2.Status IN ' . self::LIVE . ')';
                $params[':test'] = $test;
                $params[':test2'] = $test;
                break;
            case 'testonly':
                $where[] = 'EXISTS (SELECT 1 FROM invoice i WHERE i.id_user = u.id AND i.name_product = :test)';
                $where[] = 'NOT EXISTS (SELECT 1 FROM invoice i2 WHERE i2.id_user = u.id AND i2.name_product != :test2)';
                $params[':test'] = $test;
                $params[':test2'] = $test;
                break;
            case 'neverused':
                $ids = self::neverConnected();
                if (!$ids) {
                    return [];
                }
                $marks = [];
                foreach (array_values($ids) as $n => $id) {
                    $marks[] = ':n' . $n;
                    $params[':n' . $n] = $id;
                }
                $where[] = 'u.id IN (' . implode(',', $marks) . ')';
                break;
            default:
                return [];
        }
        $st = $pdo->prepare('SELECT u.id FROM user u WHERE ' . implode(' AND ', $where));
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Users with a live paid service on a Manifold panel that has never connected. */
    public static function neverConnected(): array
    {
        global $pdo;
        $users = [];
        $panels = $pdo->query("SELECT * FROM marzban_panel WHERE type = 'manifold' AND status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($panels as $panel) {
            $api = new ManifoldApi($panel);
            $r = $api->lastOnline();
            if (!$r['ok']) {
                continue;
            }
            $seen = is_array($r['obj']) ? $r['obj'] : [];
            $st = $pdo->prepare('SELECT id_user, username, time_sell FROM invoice WHERE Service_location = ? AND name_product != ? AND Status IN ' . self::LIVE);
            $st->execute([$panel['name_panel'], self::testName()]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $inv) {
                if (is_numeric($inv['time_sell']) && time() - (int) $inv['time_sell'] < 3600) {
                    continue;
                }
                $used = false;
                foreach (ManifoldBundle::accounts((string) $panel['code_panel'], (string) $inv['username']) as $account) {
                    if (!empty($seen[$account['email']])) {
                        $used = true;
                        break;
                    }
                }
                if (!$used) {
                    $users[(string) $inv['id_user']] = (string) $inv['id_user'];
                }
            }
        }
        return array_values($users);
    }

    public static function testName(): string
    {
        global $textbotlang;
        return (string) ($textbotlang['common']['labels']['testServiceName'] ?? (languagechange()['common']['labels']['testServiceName'] ?? ''));
    }
}
