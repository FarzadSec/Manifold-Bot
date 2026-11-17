<?php
// Manifold Bot: the panel accounts behind one bot service.
//
// The service's username (invoice.username) is the first account's name on the panel;
// further accounts of the same purchase are stored here. A service with no rows (sold
// before this table existed, or imported) is one account named like the service.

class ManifoldBundle
{
    /**
     * @return array<int, array{email: string, position: int, sub_id: ?string, sub_url: ?string, volume_mode: string}>
     */
    public static function accounts(string $codePanel, string $service): array
    {
        global $pdo;
        $rows = [];
        try {
            $st = $pdo->prepare('SELECT email, position, sub_id, sub_url, volume_mode FROM manifold_account WHERE code_panel = ? AND service = ? ORDER BY position, id');
            $st->execute([$codePanel, $service]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('[manifold] bundle read: ' . $e->getMessage());
        }
        if (!$rows) {
            return [['email' => $service, 'position' => 1, 'sub_id' => null, 'sub_url' => null, 'volume_mode' => 'each']];
        }
        foreach ($rows as &$row) {
            $row['position'] = intval($row['position']);
        }
        return $rows;
    }

    public static function emails(string $codePanel, string $service): array
    {
        return array_column(self::accounts($codePanel, $service), 'email');
    }

    public static function volumeMode(string $codePanel, string $service): string
    {
        return self::accounts($codePanel, $service)[0]['volume_mode'] ?? 'each';
    }

    /** @param array<int, array{email: string, sub_id?: string, sub_url?: string}> $accounts */
    public static function save(string $codePanel, string $service, array $accounts, string $volumeMode): void
    {
        global $pdo;
        self::remove($codePanel, $service);
        $st = $pdo->prepare('INSERT INTO manifold_account (code_panel, service, email, position, sub_id, sub_url, volume_mode, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $position = 1;
        foreach ($accounts as $account) {
            $st->execute([$codePanel, $service, $account['email'], $position++, $account['sub_id'] ?? null, $account['sub_url'] ?? null, $volumeMode, time()]);
        }
    }

    public static function setSubscription(string $codePanel, string $email, ?string $subId, ?string $subUrl): void
    {
        global $pdo;
        try {
            $pdo->prepare('UPDATE manifold_account SET sub_id = ?, sub_url = ? WHERE code_panel = ? AND email = ?')
                ->execute([$subId, $subUrl, $codePanel, $email]);
        } catch (Throwable $e) {
            error_log('[manifold] bundle update: ' . $e->getMessage());
        }
    }

    public static function remove(string $codePanel, string $service): void
    {
        global $pdo;
        try {
            $pdo->prepare('DELETE FROM manifold_account WHERE code_panel = ? AND service = ?')->execute([$codePanel, $service]);
        } catch (Throwable $e) {
            error_log('[manifold] bundle delete: ' . $e->getMessage());
        }
    }

    /** The service an account belongs to, for events that name an account. */
    public static function serviceOf(string $codePanel, string $email): ?string
    {
        global $pdo;
        try {
            $st = $pdo->prepare('SELECT service FROM manifold_account WHERE code_panel = ? AND email = ? LIMIT 1');
            $st->execute([$codePanel, $email]);
            $service = $st->fetchColumn();
            return is_string($service) ? $service : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
