<?php
// Manifold Bot: animated (custom) emoji and coloured buttons across the whole bot.
//
// The admin imports a custom emoji pack once (or picks emoji one by one); from then on
// every plain emoji in the bot's HTML messages and at the start of its buttons is sent
// as the pack's animated version. Nothing in the bot's texts needs editing, and texts the
// admin has already given a premium emoji keep it.
//
// Telegram shows custom emoji from a bot only when the bot's owner has Telegram Premium
// (or the bot has a Fragment username). telegram() in botapi.php already falls back to
// the plain emoji when Telegram refuses them, so a theme never breaks a message.

class ManifoldEmojiTheme
{
    private const MAX_PER_MESSAGE = 80;

    /** Strips variation selectors so 🛍 and 🛍️ are one key. */
    public static function key(string $emoji): string
    {
        return preg_replace('/[\x{FE0E}\x{FE0F}]/u', '', trim($emoji)) ?? $emoji;
    }

    public static function settings(): array
    {
        if (!function_exists('config_all')) {
            return [];
        }
        try {
            return config_all('emoji');
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array<string, string> emoji => custom emoji id */
    public static function map(?array $settings = null): array
    {
        $settings = $settings ?? self::settings();
        $map = json_decode((string) ($settings['map'] ?? ''), true);
        return is_array($map) ? $map : [];
    }

    public static function saveMap(array $map): void
    {
        config_set('emoji', 'map', json_encode($map, JSON_UNESCAPED_UNICODE));
    }

    public static function enabled(string $what, ?array $settings = null): bool
    {
        $settings = $settings ?? self::settings();
        // Buttons and messages are on once a pack exists; colours are on by default.
        return ($settings[$what] ?? '1') === '1';
    }

    /** Applies the theme to a Bot API call's parameters. */
    public static function apply(array $datas): array
    {
        $settings = self::settings();
        $map = self::map($settings);
        $styles = self::enabled('styles', $settings);
        if (!$map && !$styles) {
            return $datas;
        }
        if ($map && self::enabled('messages', $settings) && self::isHtml($datas)) {
            foreach (['text', 'caption'] as $key) {
                if (isset($datas[$key]) && is_string($datas[$key])) {
                    $datas[$key] = self::themeHtml($datas[$key], $map);
                }
            }
        }
        if (isset($datas['reply_markup']) && is_string($datas['reply_markup']) && $datas['reply_markup'] !== '') {
            $datas['reply_markup'] = self::themeMarkup($datas['reply_markup'], self::enabled('buttons', $settings) ? $map : [], $styles);
        }
        return $datas;
    }

    /**
     * Colours a call's buttons only. For another bot's token (a reseller's): its owner is not
     * this bot's, so custom emoji may be refused, while colours need no Premium.
     */
    public static function applyStyles(array $datas): array
    {
        if (!isset($datas['reply_markup']) || !is_string($datas['reply_markup']) || $datas['reply_markup'] === '' || !self::enabled('styles')) {
            return $datas;
        }
        $datas['reply_markup'] = self::themeMarkup($datas['reply_markup'], [], true);
        return $datas;
    }

    private static function isHtml(array $datas): bool
    {
        return strtolower((string) ($datas['parse_mode'] ?? '')) === 'html';
    }

    private static function pattern(array $map): ?string
    {
        static $cache = [];
        $id = md5(implode("\0", array_keys($map)));
        if (!array_key_exists($id, $cache)) {
            $keys = array_keys($map);
            usort($keys, fn($a, $b) => strlen($b) <=> strlen($a));
            $parts = array_map(fn($k) => preg_quote($k, '/') . '[\x{FE0E}\x{FE0F}]?', array_filter($keys, fn($k) => $k !== ''));
            $cache[$id] = $parts ? '/(?:' . implode('|', $parts) . ')/u' : null;
        }
        return $cache[$id];
    }

    /** Wraps mapped emoji in <tg-emoji>, outside tags, code, pre and existing tg-emoji. */
    public static function themeHtml(string $html, array $map): string
    {
        $pattern = self::pattern($map);
        if ($pattern === null || $html === '') {
            return $html;
        }
        $pieces = preg_split('/(<[^>]*>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($pieces)) {
            return $html;
        }
        $skip = 0;
        $count = 0;
        foreach ($pieces as $i => $piece) {
            if ($piece === '') {
                continue;
            }
            if ($piece[0] === '<') {
                if (preg_match('#^<\s*(code|pre|tg-emoji)\b#i', $piece)) {
                    $skip++;
                } elseif (preg_match('#^<\s*/\s*(code|pre|tg-emoji)\s*>#i', $piece)) {
                    $skip = max(0, $skip - 1);
                }
                continue;
            }
            if ($skip > 0 || $count >= self::MAX_PER_MESSAGE) {
                continue;
            }
            $pieces[$i] = preg_replace_callback($pattern, function ($m) use ($map, &$count) {
                $id = $map[self::key($m[0])] ?? null;
                if ($id === null || $count >= self::MAX_PER_MESSAGE) {
                    return $m[0];
                }
                $count++;
                return '<tg-emoji emoji-id="' . $id . '">' . $m[0] . '</tg-emoji>';
            }, $piece) ?? $piece;
        }
        return implode('', $pieces);
    }

    /** Leading emoji that say what a button does, for its colour. */
    private const SUCCESS_EMOJI = ['✅', '💳', '💰', '🛒', '🛍', '♻', '📲', '📥', '⬇', '🎁', '➕', '🔐'];
    private const DANGER_EMOJI = ['❌', '🗑', '✖', '⛔', '🚫', '🔴', '⭕', '🛑', '❎'];

    /**
     * Button colours by what a button does (Bot API 9.4 "style", inline and reply
     * keyboards alike): pay, confirm, buy, renew and the app green; delete and cancel red;
     * everything else blue.
     */
    public static function styleFor(array $button): string
    {
        $data = (string) ($button['callback_data'] ?? '');
        if ($data !== '') {
            if (preg_match('/^(confirmandgetservice|confirmandgetserviceDiscount|Confirm_pay_|confirmpay|startaction|confirmserivces-|confirmextend|confirmbuy|paywallet|getconfirm)/i', $data)) {
                return 'success';
            }
            if (preg_match('/^(removeserviceuser_|confirmremoveservices-|removeauto-|reject_pay_|removefull-|removeservice-|confirmremove|deleteuser|cancelbuy)/i', $data)) {
                return 'danger';
            }
        }
        $text = trim((string) preg_replace('#</?tg-emoji[^>]*>#u', '', (string) ($button['text'] ?? '')));
        foreach (self::DANGER_EMOJI as $emoji) {
            if (str_starts_with($text, $emoji)) {
                return 'danger';
            }
        }
        foreach (self::SUCCESS_EMOJI as $emoji) {
            if (str_starts_with($text, $emoji)) {
                return 'success';
            }
        }
        return 'primary';
    }

    private static function themeMarkup(string $markupJson, array $map, bool $styles): string
    {
        $markup = json_decode($markupJson, true);
        if (!is_array($markup)) {
            return $markupJson;
        }
        $pattern = $map ? self::pattern($map) : null;
        $changed = false;
        foreach (['keyboard', 'inline_keyboard'] as $kind) {
            if (!isset($markup[$kind]) || !is_array($markup[$kind])) {
                continue;
            }
            foreach ($markup[$kind] as $r => $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach ($row as $c => $button) {
                    if (!is_array($button) || !isset($button['text']) || !is_string($button['text'])) {
                        continue;
                    }
                    if ($pattern !== null && !isset($button['icon_custom_emoji_id']) && stripos($button['text'], '<tg-emoji') === false) {
                        $text = ltrim($button['text']);
                        if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE) && $m[0][1] === 0) {
                            $id = $map[self::key($m[0][0])] ?? null;
                            if ($id !== null) {
                                // botapi.php turns a leading tg-emoji into icon_custom_emoji_id,
                                // or back into the plain emoji when Telegram refuses it.
                                $markup[$kind][$r][$c]['text'] = '<tg-emoji emoji-id="' . $id . '">' . $m[0][0] . '</tg-emoji>' . substr($text, strlen($m[0][0]));
                                $changed = true;
                            }
                        }
                    }
                    if ($styles && !isset($button['style'])) {
                        $markup[$kind][$r][$c]['style'] = self::styleFor($button);
                        $changed = true;
                    }
                }
            }
        }
        if (!$changed) {
            return $markupJson;
        }
        $encoded = json_encode($markup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded === false ? $markupJson : $encoded;
    }

    /**
     * A reply-keyboard button shown with its leading emoji as an icon sends its text
     * without that emoji; this finds the label it came from, among the bot's texts.
     */
    public static function restoreLabel(string $text): string
    {
        global $textbotlang;
        $map = self::map();
        $pattern = $map ? self::pattern($map) : null;
        if ($pattern === null || !is_array($textbotlang) || mb_strlen($text) > 80) {
            return $text;
        }
        if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE) && $m[0][1] === 0) {
            return $text;
        }
        static $labels = null;
        if ($labels === null) {
            $labels = [];
            array_walk_recursive($textbotlang, function ($label) use (&$labels, $pattern) {
                if (!is_string($label) || $label === '' || strlen($label) > 160 || strpos($label, "\n") !== false) {
                    return;
                }
                $trimmed = ltrim($label);
                if (preg_match($pattern, $trimmed, $mm, PREG_OFFSET_CAPTURE) && $mm[0][1] === 0) {
                    $plain = trim(substr($trimmed, strlen($mm[0][0])));
                    if ($plain !== '' && !isset($labels[$plain])) {
                        $labels[$plain] = $label;
                    }
                }
            });
        }
        return $labels[trim($text)] ?? $text;
    }

    /**
     * Imports a custom emoji pack: every sticker's emoji gets that sticker's animation.
     *
     * @return array{ok: bool, added?: int, total?: int, title?: string, msg?: string}
     */
    public static function importPack(string $nameOrLink, bool $replace): array
    {
        $name = trim($nameOrLink);
        if (preg_match('#(?:t\.me|telegram\.me)/(?:addemoji|addstickers)/([A-Za-z0-9_]+)#i', $name, $m)) {
            $name = $m[1];
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            return ['ok' => false, 'msg' => 'bad name'];
        }
        $r = telegram('getStickerSet', ['name' => $name]);
        if (!is_array($r) || empty($r['ok']) || empty($r['result']['stickers'])) {
            return ['ok' => false, 'msg' => (string) ($r['description'] ?? 'not found')];
        }
        $added = self::mapStickers($r['result']['stickers'], $replace);
        config_set('emoji', 'pack', $name);
        return ['ok' => true, 'added' => $added, 'total' => count(self::map()), 'title' => (string) ($r['result']['title'] ?? $name)];
    }

    /** Telegram's own animated topic icons, available to every bot. */
    public static function importTelegramIcons(bool $replace): array
    {
        $r = telegram('getForumTopicIconStickers', []);
        if (!is_array($r) || empty($r['ok']) || !is_array($r['result'] ?? null)) {
            return ['ok' => false, 'msg' => (string) ($r['description'] ?? 'unavailable')];
        }
        $added = self::mapStickers($r['result'], $replace);
        config_set('emoji', 'pack', 'telegram');
        return ['ok' => true, 'added' => $added, 'total' => count(self::map()), 'title' => 'Telegram'];
    }

    private static function mapStickers(array $stickers, bool $replace): int
    {
        $map = $replace ? [] : self::map();
        $added = 0;
        foreach ($stickers as $sticker) {
            $id = (string) ($sticker['custom_emoji_id'] ?? '');
            $emoji = self::key((string) ($sticker['emoji'] ?? ''));
            if ($id === '' || $emoji === '' || !preg_match('/^\d+$/', $id)) {
                continue;
            }
            if (!isset($map[$emoji]) || $replace) {
                if (!isset($map[$emoji])) {
                    $added++;
                }
                $map[$emoji] = $id;
            }
        }
        self::saveMap($map);
        return $added;
    }

    /**
     * Takes the premium emoji out of a message the admin sent: each becomes the animated
     * version of the plain emoji it stands for.
     *
     * @return array<string, string> emoji => id that were added
     */
    public static function captureFromMessage(array $message): array
    {
        $text = (string) ($message['text'] ?? $message['caption'] ?? '');
        $entities = $message['entities'] ?? $message['caption_entities'] ?? [];
        if ($text === '' || !is_array($entities)) {
            return [];
        }
        $utf16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $map = self::map();
        $added = [];
        foreach ($entities as $entity) {
            if (($entity['type'] ?? '') !== 'custom_emoji' || empty($entity['custom_emoji_id'])) {
                continue;
            }
            $chunk = substr($utf16, intval($entity['offset']) * 2, intval($entity['length']) * 2);
            $emoji = self::key((string) mb_convert_encoding($chunk, 'UTF-8', 'UTF-16LE'));
            if ($emoji === '') {
                continue;
            }
            $map[$emoji] = (string) $entity['custom_emoji_id'];
            $added[$emoji] = (string) $entity['custom_emoji_id'];
        }
        if ($added) {
            self::saveMap($map);
        }
        return $added;
    }
}
