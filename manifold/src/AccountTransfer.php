<?php
// Manifold Bot: moves a customer's account to another Telegram id, for the admin menu and the
// admin API alike (P2-07). The target's balance is kept and the source's added to it; services,
// payments, tickets, code uses and pending follow-ups follow; a reseller bot follows with its folder and webhook.

final class ManifoldAccountTransfer
{
    private const OWNED = [
        'payment_report' => 'id_user',
        'invoice' => 'id_user',
        'support_message' => 'iduser',
        'service_other' => 'id_user',
        'giftcodeconsumed' => 'id_user',
        // Follow-ups still to come (after a test, win-back) and the personal codes they carry.
        'manifold_reminder' => 'id_user',
        'manifold_personal_code' => 'id_user',
    ];

    /** False when an id is not a Telegram id, both are the same, or there is no account $from. */
    public static function transfer($from, $to): bool
    {
        global $pdo;
        $from = (string) $from;
        $to = (string) $to;
        if (!ctype_digit($from) || !ctype_digit($to) || $from === $to) {
            return false;
        }
        $pdo->beginTransaction();
        try {
            $source = $pdo->prepare('SELECT id FROM user WHERE id = ? FOR UPDATE');
            $source->execute([$from]);
            if ($source->fetchColumn() === false) {
                $pdo->rollBack();
                return false;
            }
            $target = $pdo->prepare('SELECT Balance FROM user WHERE id = ? FOR UPDATE');
            $target->execute([$to]);
            $targetBalance = (int) $target->fetchColumn();
            $pdo->prepare('DELETE FROM user WHERE id = ?')->execute([$to]);
            $pdo->prepare('UPDATE user SET id = ?, Balance = Balance + ?, token = NULL, token_expire = NULL WHERE id = ?')
                ->execute([$to, $targetBalance, $from]);
            foreach (self::OWNED as $table => $column) {
                $pdo->prepare("UPDATE `$table` SET `$column` = ? WHERE `$column` = ?")->execute([$to, $from]);
            }
            $bots = $pdo->prepare('SELECT * FROM botsaz WHERE id_user = ?');
            $bots->execute([$from]);
            $bots = $bots->fetchAll(PDO::FETCH_ASSOC);
            foreach ($bots as $bot) {
                $admins = json_decode((string) $bot['admin_ids'], true);
                $admins = array_values(array_unique(array_map(fn($id) => (string) $id === $from ? $to : (string) $id, is_array($admins) ? $admins : [])));
                $pdo->prepare('UPDATE botsaz SET id_user = ?, admin_ids = ? WHERE bot_token = ?')->execute([$to, json_encode($admins), $bot['bot_token']]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        foreach (['user', 'botsaz', 'invoice', 'payment_report', 'service_other', 'manifold_reminder'] as $table) {
            clearSelectCache($table);
        }
        foreach ($bots as $bot) {
            self::moveResellerBot($bot, $from, $to);
        }
        return true;
    }

    /** The reseller bot's folder is named after its owner's id, and so is its webhook. */
    private static function moveResellerBot(array $bot, string $from, string $to): void
    {
        $root = dirname(__DIR__, 2) . '/vpnbot/';
        $old = $root . $from . $bot['username'];
        $new = $root . $to . $bot['username'];
        if (is_dir($old) && !file_exists($new) && !@rename($old, $new)) {
            error_log("transfer: reseller bot folder $old could not be moved to $new");
            return;
        }
        $secret = ensureAgentWebhookSecret($bot)['secret'];
        setAgentWebhook($bot['bot_token'], $to, $bot['username'], $secret);
    }
}
