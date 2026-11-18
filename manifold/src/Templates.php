<?php
// Manifold Bot: the delivery's texts as templates the admin edits from the bot.
//
// A delivery is made of blocks: the OpenVPN file's caption, the WireGuard file's caption,
// the L2TP values, the subscription link, the username, the app's sign-in link... Each
// block is one template with {placeholders}. The texts in manifold/lang are the defaults;
// an admin's edit is kept per language in config scope "mftpl" and wins over them. A
// template saved empty hides its block.

final class ManifoldTemplates
{
    public const SCOPE = 'mftpl';

    /** Block => the placeholders it understands, in the order the editor lists them. */
    public const BLOCKS = [
        'header' => ['{title}', '{product}', '{days}', '{volume}', '{location}'],
        'account' => ['{n}', '{count}', '{username}'],
        'openvpn' => ['{location}', '{username}', '{password}', '{remark}'],
        'wireguard' => ['{location}', '{remark}'],
        'more' => ['{protocol}', '{count}'],
        'wireguard_qr' => ['{remark}'],
        'l2tp' => ['{server}', '{username}', '{password}', '{psk}', '{remark}'],
        'l2tp_noipsec' => ['{server}', '{username}', '{password}', '{remark}'],
        'sub' => ['{url}'],
        'username' => ['{username}'],
        'app_button' => ['{app}'],
        'app' => ['{link}', '{app}', '{signin}'],
        'app_qr' => ['{app}', '{username}', '{n}'],
        'links' => ['{links}'],
    ];

    /** The language the loaded texts are in (each language layer names itself). */
    public static function lang(): string
    {
        global $textbotlang;
        $lang = $textbotlang['manifold']['templates']['lang'] ?? 'fa';
        return is_string($lang) && preg_match('/^[a-z]{2}$/', $lang) ? $lang : 'fa';
    }

    public static function defaultText(string $block): string
    {
        global $textbotlang;
        $node = $textbotlang['manifold']['templates']['defaults'] ?? [];
        return is_array($node) && isset($node[$block]) && is_string($node[$block]) ? $node[$block] : '';
    }

    /** The admin's own text for a block, or null when the block uses the default. */
    public static function custom(string $block): ?string
    {
        if (!isset(self::BLOCKS[$block]) || !function_exists('config_get')) {
            return null;
        }
        $value = config_get(self::SCOPE, self::lang() . '.' . $block);
        return is_string($value) ? $value : null;
    }

    public static function text(string $block): string
    {
        return self::custom($block) ?? self::defaultText($block);
    }

    /** Stores a block's text; null goes back to the default, '' hides the block. */
    public static function save(string $block, ?string $text): void
    {
        if (isset(self::BLOCKS[$block])) {
            config_set(self::SCOPE, self::lang() . '.' . $block, $text);
        }
    }

    public static function resetAll(): void
    {
        foreach (array_keys(self::BLOCKS) as $block) {
            if (self::custom($block) !== null) {
                self::save($block, null);
            }
        }
    }

    /**
     * Fills a block with values the caller has already escaped (and put in <code> where
     * they are meant to be copied). '' when the block is hidden or comes out empty.
     */
    public static function render(string $block, array $vars): string
    {
        $text = self::text($block);
        if (trim($text) === '') {
            return '';
        }
        $out = strtr($text, $vars);
        $out = preg_replace("/[ \t]+\n/u", "\n", $out);
        return trim((string) preg_replace("/\n{3,}/u", "\n\n", (string) $out));
    }

    /** Placeholders in a text that its block does not fill, such as a typo. */
    public static function unknownPlaceholders(string $block, string $text): array
    {
        preg_match_all('/\{[A-Za-z_]+\}/', $text, $m);
        return array_values(array_diff(array_unique($m[0]), self::BLOCKS[$block] ?? []));
    }
}
