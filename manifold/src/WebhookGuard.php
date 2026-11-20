<?php
// Manifold Bot: a webhook request refused by the Telegram address check or by the webhook
// secret is answered with 403 instead of a 200 "Unauthorized access". Telegram then keeps
// the update, retries it and reports the error in getWebhookInfo, which the installer's
// status screen shows. When the request carries an update, the reason goes to error_log.

final class ManifoldWebhookGuard
{
    /** @param string $reason 'ip' or 'secret' */
    public static function reject(string $reason): void
    {
        if (!headers_sent()) {
            http_response_code(403);
        }
        if (self::carriesUpdate()) {
            error_log('[webhook] update refused: ' . self::explain($reason, $_SERVER));
        }
        exit('Unauthorized access');
    }

    /** @param array<string, mixed> $server */
    public static function explain(string $reason, array $server): string
    {
        if ($reason === 'secret') {
            return 'the secret in the webhook address does not match the one in the database; '
                . 'run option 2 (Update) in the installer to set the webhook again';
        }
        $ip = (string) ($server['REMOTE_ADDR'] ?? '');
        if (!empty($server['HTTP_CF_CONNECTING_IP'])) {
            return "the request came through Cloudflare ($ip), not straight from Telegram; "
                . "set the bot domain's DNS record to DNS only (grey cloud)";
        }
        return "the request came from $ip, which is not a Telegram address";
    }

    private static function carriesUpdate(): bool
    {
        global $update;
        return is_array($update) && isset($update['update_id']);
    }
}
