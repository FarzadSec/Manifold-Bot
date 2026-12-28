<?php
// Manifold Bot: messages in Telegram's HTML parse mode (P1-02). Text a customer typed is
// escaped where it is put into one; a message the API still cannot parse is sent again as
// plain text instead of being lost; long messages are cut without breaking their tags.

/** A customer's text, safe inside an HTML message. */
function tgHtml($text): string
{
    return htmlspecialchars((string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

final class ManifoldTelegramHtml
{
    private const TAG = '~<(/?)([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~';
    private const TAGS = ['b', 'strong', 'i', 'em', 'u', 'ins', 's', 'strike', 'del', 'a', 'code', 'pre', 'tg-spoiler', 'span', 'tg-emoji', 'blockquote'];
    // Room left in each piece for the tags closed at its end and opened again in the next.
    private const TAG_ROOM = 512;

    public static function units(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** What the reader of an HTML message sees, as plain text. */
    public static function toPlain(string $html): string
    {
        $plain = preg_replace_callback(self::TAG, fn($m) => in_array(strtolower($m[2]), self::TAGS, true) ? '' : $m[0], $html);
        return html_entity_decode((string) $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** The same request without HTML, or null when it has none to drop. */
    public static function plainRetry(array $datas): ?array
    {
        if (strtolower((string) ($datas['parse_mode'] ?? '')) !== 'html') {
            return null;
        }
        $changed = false;
        foreach (['text', 'caption'] as $field) {
            if (isset($datas[$field]) && is_string($datas[$field])) {
                $datas[$field] = self::toPlain($datas[$field]);
                $changed = true;
            }
        }
        if (!$changed) {
            return null;
        }
        unset($datas['parse_mode']);
        return $datas;
    }

    public static function isParseError(array $response): bool
    {
        return ($response['ok'] ?? true) === false && (int) ($response['error_code'] ?? 0) === 400
            && stripos((string) ($response['description'] ?? ''), "can't parse entities") !== false;
    }

    /**
     * Cuts an HTML message into pieces of at most $limit, at line ends where it can; every
     * tag open at a cut is closed there and opened again at the start of the next piece.
     */
    public static function split(string $text, int $limit = 4096): array
    {
        if (self::units($text) <= $limit) {
            return [$text];
        }
        $budget = max(64, $limit - self::TAG_ROOM);
        $pieces = [];
        $current = '';
        foreach (explode("\n", $text) as $line) {
            while (self::units($line) > $budget) {
                if ($current !== '') {
                    $pieces[] = $current;
                    $current = '';
                }
                $cut = self::cutPoint($line, $budget);
                $pieces[] = substr($line, 0, $cut);
                $line = substr($line, $cut);
            }
            $candidate = $current === '' ? $line : $current . "\n" . $line;
            if (self::units($candidate) > $budget) {
                $pieces[] = $current;
                $current = $line;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $pieces[] = $current;
        }
        return self::balance($pieces);
    }

    /** Bytes of $line that fit $budget and end neither inside a tag nor inside an entity. */
    private static function cutPoint(string $line, int $budget): int
    {
        $part = mb_substr($line, 0, $budget);
        while (self::units($part) > $budget) {
            $part = mb_substr($part, 0, -1);
        }
        $lt = strrpos($part, '<');
        if ($lt !== false && strpos($part, '>', $lt) === false && $lt > 0) {
            $part = substr($part, 0, $lt);
        }
        if (preg_match('/&[#a-zA-Z0-9]*$/', $part, $m, PREG_OFFSET_CAPTURE) && $m[0][1] > 0) {
            $part = substr($part, 0, $m[0][1]);
        }
        return max(1, strlen($part));
    }

    /** @param string[] $pieces */
    private static function balance(array $pieces): array
    {
        $out = [];
        $open = [];
        foreach ($pieces as $piece) {
            $prefix = implode('', array_column($open, 1));
            preg_match_all(self::TAG, $piece, $tags, PREG_SET_ORDER);
            foreach ($tags as $tag) {
                $name = strtolower($tag[2]);
                if (!in_array($name, self::TAGS, true)) {
                    continue;
                }
                if ($tag[1] === '') {
                    $open[] = [$name, $tag[0]];
                    continue;
                }
                for ($i = count($open) - 1; $i >= 0; $i--) {
                    if ($open[$i][0] === $name) {
                        array_splice($open, $i);
                        break;
                    }
                }
            }
            $suffix = implode('', array_map(fn($t) => '</' . $t[0] . '>', array_reverse($open)));
            $whole = $prefix . $piece . $suffix;
            if (trim(self::toPlain($whole)) !== '') {
                $out[] = $whole;
            }
        }
        return $out;
    }
}
