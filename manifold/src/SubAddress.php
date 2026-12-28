<?php
// Manifold Bot: the bot's own subscription address, https://<bot>/sub/<token>. The token is 128
// random bits kept on the invoice (sub_token). Services made before the token existed were
// handed the short invoice id; it stays good for them (sub_by_id), and an address that keeps
// naming ids nobody has is turned away for a while.

final class ManifoldSubAddress
{
    /**
     * Wrong ids one address may name in an hour, each id counted once. Phones behind one
     * operator address ask for ids that exist, and a removed service's id still does.
     */
    public const WRONG_PER_HOUR = 60;
    private const WINDOW = 3600;

    public static function url(array $invoice, $domain): string
    {
        return "https://$domain/sub/" . self::token($invoice);
    }

    /** The service's token, made on first use. */
    public static function token(array $invoice): string
    {
        global $pdo;
        $token = (string) ($invoice['sub_token'] ?? '');
        if ($token !== '') {
            return $token;
        }
        $id = (string) $invoice['id_invoice'];
        try {
            $pdo->prepare("UPDATE invoice SET sub_token = ? WHERE id_invoice = ? AND (sub_token IS NULL OR sub_token = '')")
                ->execute([bin2hex(random_bytes(16)), $id]);
            clearSelectCache('invoice');
            $stmt = $pdo->prepare('SELECT sub_token FROM invoice WHERE id_invoice = ?');
            $stmt->execute([$id]);
            $token = (string) $stmt->fetchColumn();
        } catch (PDOException $e) {
            // The columns are not there until table.php has run; every service it finds then
            // keeps its id as an address, so the id is right to hand out here.
            error_log('sub token: ' . $e->getMessage());
        }
        return $token !== '' ? $token : $id;
    }

    /**
     * The invoice an address stands for.
     *
     * @return array{invoice: ?array, limited: bool}
     */
    public static function find(string $token, string $address): array
    {
        global $pdo;
        try {
            $stmt = $pdo->prepare('SELECT * FROM invoice WHERE sub_token = ? LIMIT 1');
            $stmt->execute([$token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                return ['invoice' => $row, 'limited' => false];
            }
            // A long unknown token is no guess at an id: nothing to count.
            $isGuess = strlen($token) < 32;
            $address = self::network($address);
            if ($isGuess && self::wrongGuesses($address) >= self::WRONG_PER_HOUR) {
                return ['invoice' => null, 'limited' => true];
            }
            $stmt = $pdo->prepare('SELECT * FROM invoice WHERE id_invoice = ? AND sub_by_id = 1 LIMIT 1');
            $stmt->execute([$token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($isGuess && !is_array($row)) {
                self::countWrong($address, $token);
            }
            return ['invoice' => is_array($row) ? $row : null, 'limited' => false];
        } catch (PDOException $e) {
            // Before table.php has run after an update: addresses work as they did.
            error_log('sub address: ' . $e->getMessage());
            $row = select('invoice', '*', 'id_invoice', $token, 'select');
            return ['invoice' => is_array($row) ? $row : null, 'limited' => false];
        }
    }

    /** An IPv4 address as it is, an IPv6 address by its /64. */
    public static function network(string $address): string
    {
        $packed = @inet_pton($address);
        if ($packed !== false && strlen($packed) === 16) {
            if (substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
                return (string) inet_ntop(substr($packed, 12));
            }
            return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
        }
        return substr($address, 0, 64);
    }

    private static function wrongGuesses(string $address): int
    {
        global $pdo;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM manifold_sub_guess WHERE address = ? AND at > ?');
        $stmt->execute([$address, time() - self::WINDOW]);
        return (int) $stmt->fetchColumn();
    }

    private static function countWrong(string $address, string $guess): void
    {
        global $pdo;
        $pdo->prepare('INSERT INTO manifold_sub_guess (address, guess, at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE at = VALUES(at)')
            ->execute([$address, strtolower($guess), time()]);
        if (random_int(1, 50) === 1) {
            $pdo->prepare('DELETE FROM manifold_sub_guess WHERE at <= ? LIMIT 5000')->execute([time() - self::WINDOW]);
        }
    }
}
