<?php
// Manifold Bot: over the web the cron runs only with its key (P2-04), so a host whose cron line
// fetches run.php without it stops running every job after the update. When an admin opens the
// admin panel and the cron has not run for over 10 minutes since then, they are shown, once,
// the exact lines to use (the ones the cron status screen gives).

final class ManifoldCronNotice
{
    private const QUIET = 600;

    public static function onAdminPanel($chatId): void
    {
        global $pdo, $domainhosts, $textbotlang;
        $since = config_get('cron', 'key_since');
        if (!is_numeric($since) || config_get('cron', 'key_notice') !== null) {
            return;
        }
        $status = json_decode((string) @file_get_contents(dirname(__DIR__, 2) . '/storage/cron_status.json'), true);
        $last = is_array($status) && is_numeric($status['dispatcher'] ?? null) ? (int) $status['dispatcher'] : 0;
        if (time() - max($last, (int) $since) <= self::QUIET) {
            return;
        }
        $claim = $pdo->prepare("INSERT IGNORE INTO config (scope, name, value) VALUES ('cron', 'key_notice', ?)");
        $claim->execute([(string) time()]);
        config_all('cron', true);
        if ($claim->rowCount() !== 1) {
            return;
        }
        require_once dirname(__DIR__, 2) . '/cronbot/jobs.php';
        $curl = mirza_cron_dispatcher_curl_command('https://' . $domainhosts, mirza_cron_secret($pdo));
        $cli = mirza_cron_dispatcher_command((string) $domainhosts);
        $text = sprintf((string) $textbotlang['manifold']['security']['cronStopped'], htmlspecialchars($curl), htmlspecialchars($cli));
        $keyboard = json_encode(['inline_keyboard' => [[['text' => $textbotlang['keyboard']['cronStatus'] ?? '⏱', 'callback_data' => 'cronstatus_refresh']]]], JSON_UNESCAPED_UNICODE);
        sendmessage($chatId, $text, $keyboard, 'HTML');
    }
}
