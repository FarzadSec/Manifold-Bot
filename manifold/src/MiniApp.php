<?php
// Manifold Bot: the customer's subscription page on the panel, with every config and the
// connection guide, opened from a button. Telegram opens an https page inside itself (a Mini
// App, web_app button) and refuses any other address there, so an http page opens in the browser.

final class ManifoldMiniApp
{
    private static function t(string $key, array $vars = []): string
    {
        global $textbotlang;
        $text = $textbotlang['manifold']['miniApp'][$key] ?? null;
        return strtr(is_string($text) ? $text : '📱', $vars);
    }

    /**
     * One row per account of a service with an address, numbered when there are several.
     * An account's panel address (panel_sub_url) wins over the one handed to the customer.
     * None when the admin hides the panel's address (subvip): the bot's own /sub/ serves the
     * links only, not this page, and the panel's page would show its host.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function rows(array $panel, array $accounts): array
    {
        if (($panel['subvip'] ?? '') === 'onsubvip') {
            return [];
        }
        $urls = [];
        foreach ($accounts as $account) {
            $url = trim((string) ($account['panel_sub_url'] ?? $account['sub_url'] ?? ''));
            if (preg_match('~^https?://[^\s"<>]+$~i', $url)) {
                $urls[] = $url;
            }
        }
        $rows = [];
        foreach ($urls as $i => $url) {
            $label = count($urls) > 1 ? self::t('openNumbered', ['{n}' => (string) ($i + 1)]) : self::t('open');
            $button = stripos($url, 'https://') === 0
                ? ['text' => $label, 'web_app' => ['url' => $url]]
                : ['text' => $label, 'url' => $url];
            $rows[] = [$button + ['style' => 'primary']];
        }
        return $rows;
    }

    /** A service view's keyboard (JSON) with the pages first; any other panel's stays as it is. */
    public static function onTop($keyboard, $panel, $dataUser)
    {
        if (!is_string($keyboard) || !is_array($panel) || ($panel['type'] ?? '') !== 'manifold' || !is_array($dataUser)) {
            return $keyboard;
        }
        $rows = self::rows($panel, (array) ($dataUser['manifold_accounts'] ?? []));
        $markup = json_decode($keyboard, true);
        if (!$rows || !is_array($markup) || !is_array($markup['inline_keyboard'] ?? null)) {
            return $keyboard;
        }
        $markup['inline_keyboard'] = array_merge($rows, $markup['inline_keyboard']);
        return json_encode($markup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * After a delivery that carries no keyboard of its own (resellers' bots), one short
     * message with the pages of the service just made; nothing for other panels.
     */
    public static function sendAfter($chatId, $panel, $created): void
    {
        if (!is_array($panel) || ($panel['type'] ?? '') !== 'manifold' || !is_array($created)) {
            return;
        }
        $rows = self::rows($panel, (array) ($created['manifold']['accounts'] ?? []));
        if ($rows) {
            sendmessage($chatId, self::t('intro'), json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'HTML');
        }
    }
}
