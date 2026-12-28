<?php
// Manifold Bot: shared by every Bot API client of the bot, the main bot's botapi.php and each
// reseller bot's vpnbot/<bot>/botapi.php.
require_once __DIR__ . '/EmojiTheme.php';
require_once __DIR__ . '/TelegramHtml.php';

/** The Bot API address; $telegram_api_base in config.php moves it to a self-hosted server. */
function telegramApiBase(): string
{
    global $telegram_api_base;
    $base = is_string($telegram_api_base ?? null) ? trim($telegram_api_base) : '';
    return $base !== '' ? rtrim($base, '/') : 'https://api.telegram.org';
}
