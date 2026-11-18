<?php
// Manifold Bot: Telegram Business. When the owner connects the bot to their Telegram
// Business account (Settings → Telegram Business → Chatbots), people who write to the
// owner's personal account get a short answer pointing them to the bot, at most once
// every few hours per person. The owner's own messages are never answered.

final class ManifoldBusiness
{
    public static function handle(array $update): void
    {
        if (isset($update['business_connection'])) {
            $c = $update['business_connection'];
            if (!empty($c['id']) && !empty($c['user']['id'])) {
                config_set('bizconn', (string) $c['id'], (string) $c['user']['id']);
            }
            return;
        }
        $m = $update['business_message'] ?? null;
        if (!is_array($m) || !ManifoldGrowth::on('biz_on')) {
            return;
        }
        $conn = (string) ($m['business_connection_id'] ?? '');
        $chat = (string) ($m['chat']['id'] ?? '');
        $from = (string) ($m['from']['id'] ?? '');
        if ($conn === '' || $chat === '' || $from === '' || !empty($m['from']['is_bot'])) {
            return;
        }
        $owner = self::owner($conn);
        if ($owner === null || $from === $owner) {
            return;
        }
        $key = $conn . ':' . $chat;
        $last = (int) config_get('bizseen', substr(sha1($key), 0, 40), 0);
        $hours = max(1, ManifoldGrowth::int('biz_hours'));
        if ($last > 0 && time() - $last < $hours * 3600) {
            return;
        }
        config_set('bizseen', substr(sha1($key), 0, 40), (string) time());
        global $usernamebot;
        $bot = ltrim((string) $usernamebot, '@');
        telegram('sendMessage', [
            'business_connection_id' => $conn,
            'chat_id' => $chat,
            'text' => ManifoldGrowth::t('bizReply', ['{bot}' => '@' . $bot]),
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode(['inline_keyboard' => [[['text' => ManifoldGrowth::t('btnBizOpen'), 'url' => 'https://t.me/' . $bot . '?start=start']]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private static function owner(string $conn): ?string
    {
        $known = config_get('bizconn', $conn);
        if (is_string($known) && $known !== '') {
            return $known;
        }
        $r = telegram('getBusinessConnection', ['business_connection_id' => $conn]);
        $id = $r['result']['user']['id'] ?? null;
        if ($id === null) {
            return null;
        }
        config_set('bizconn', $conn, (string) $id);
        return (string) $id;
    }
}
