<?php
// Manifold Bot: settings of the sales-growth features (reminders, win-back, test
// follow-up, referral, cashback, outage compensation, ad links and more). They live in
// the bot's config table under the scope "growth"; every key has a default here, so a
// feature works as soon as the bot is updated and the admin only changes what differs.

final class ManifoldGrowth
{
    public const SCOPE = 'growth';

    /** Every setting with its default. Lists are comma separated numbers. */
    public const DEFAULTS = [
        // Reminders and the end of a service.
        'rem_on' => '1',            // extra reminders, end message and "never connected" help
        'rem_volume' => '2,0.5',    // GB left: reminders besides the main warning (setting volumewarn)
        'rem_days' => '1,0.25',     // days left (0.25 = six hours), besides the main warning (setting daywarn)
        'end_on' => '1',            // a message with a renew button when a service runs out
        'end_again' => '24',        // hours after it ran out, while it is still there: reminded again
        'del_buy' => '1',           // the "deleted" message carries a buy button
        'del_on' => '1',            // services the bot sold, ended and not renewed, are deleted (ManifoldLifecycle)
        'del_days' => '3',          // days after the end; the customer is warned one day before
        'winback_days' => '3,10',   // days after a deletion: "come back" messages
        'winback_pct' => '0',       // personal discount (percent) in those messages, 0 = none
        'winback_hours' => '72',    // how long that code is valid
        'noconn_hours' => '24',     // hours after a purchase that never connected: "need help?" (0 = off)
        // Test accounts.
        'test_follow' => '24',      // hours after a test ends: follow-up messages
        'test_pct' => '10',         // personal discount (percent) in the follow-up, 0 = none
        'test_hours' => '48',       // how long that code is valid
        // Referral.
        'ref_mode' => 'purchase',   // "purchase": gift on the friend's first purchase; "join": upstream behaviour
        'ref_inviter' => '0',       // toman to the inviter on the friend's first purchase (0 = upstream's amount)
        'ref_both' => '1',          // the invited friend gets a gift on that purchase too
        'ref_friend' => '0',        // toman to the invited friend (0 = same as the inviter)
        'ref_renew_pct' => '0',     // commission (percent) to the inviter on each renewal of the friend
        // Renewal cashback by renewal count: "1:5,3:10" = 5% from the first renewal, 10% from the third.
        'cashback_tiers' => '',
        // Outage compensation.
        'outage_on' => '0',
        'outage_min' => '30',       // minutes a panel must be down before it is compensated
        'outage_extra' => '0',      // hours added on top of the outage time
        // Gateways.
        'gw_rules' => '{}',         // per gateway: {"min_pay":n,"min_days":n}
        // Membership gift: toman given once when a user joins the bot's channels.
        'join_gift' => '0',
        // Renewal threshold: renew only when at most this many days / GB are left (0 = any time).
        'renew_max_days' => '0',
        'renew_max_gb' => '0',
        // Happ: a button that adds the subscription to the Happ app.
        'happ_btn' => '1',
        // Telegram Business: answer people who write to the owner's own account.
        'biz_on' => '0',
        'biz_hours' => '12',
        // Proxy (socks5://… or http://…) for each Manifold panel's API: {"<code_panel>": "socks5://…"}.
        'panel_proxy' => '{}',
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = function_exists('config_all') ? config_all(self::SCOPE) : [];
            self::$cache = array_merge(self::DEFAULTS, array_intersect_key(is_array($stored) ? $stored : [], self::DEFAULTS));
        }
        return self::$cache;
    }

    public static function get(string $key): string
    {
        $all = self::all();
        return (string) ($all[$key] ?? '');
    }

    public static function set(string $key, string $value): void
    {
        config_set(self::SCOPE, $key, $value);
        self::$cache = null;
    }

    public static function reset(): void
    {
        self::$cache = null;
    }

    public static function on(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function int(string $key): int
    {
        return intval(self::get($key));
    }

    public static function float(string $key): float
    {
        return floatval(self::get($key));
    }

    /** A comma separated list of positive numbers, largest first, without repeats. */
    public static function numbers(string $key): array
    {
        return self::parseNumbers(self::get($key));
    }

    public static function parseNumbers(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,،]+/u', convertDigits($raw)) as $part) {
            if ($part === '' || !is_numeric($part)) {
                continue;
            }
            $n = (float) $part;
            if ($n < 0) {
                continue;
            }
            $out[(string) $n] = $n;
        }
        rsort($out);
        return array_values($out);
    }

    /** "1:5,3:10" -> [1 => 5.0, 3 => 10.0] (renewal number => percent), sorted by renewal number. */
    public static function tiers(string $key): array
    {
        $out = [];
        foreach (preg_split('/[\s,،]+/u', convertDigits(self::get($key))) as $part) {
            if (preg_match('/^(\d+):(\d+(?:\.\d+)?)$/', $part, $m) && (int) $m[1] > 0) {
                $out[(int) $m[1]] = (float) $m[2];
            }
        }
        ksort($out);
        return $out;
    }

    /** The text under manifold.growth.<key> in the bot's language, with {vars} replaced. */
    public static function t(string $key, array $vars = []): string
    {
        global $textbotlang;
        $node = $textbotlang['manifold']['growth'] ?? null;
        if (!is_array($node) && function_exists('languagechange')) {
            $node = languagechange()['manifold']['growth'] ?? [];
        }
        $text = is_array($node) && isset($node[$key]) && is_string($node[$key]) ? $node[$key] : $key;
        return strtr($text, $vars);
    }

    public static function money($amount): string
    {
        return number_format((float) $amount, 0);
    }
}

if (!function_exists('convertDigits')) {
    /** Persian and Arabic digits to Latin ones. */
    function convertDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }
}
