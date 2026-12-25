<?php
// Manifold Bot: table.php changes the database and sets the webhook, so over the web it asks
// for the admin's secret, the bot token (the web installer asks for the same one). On the
// command line, where the installer runs it, nothing is asked.

final class ManifoldMaintenance
{
    public static function overWeb(): bool
    {
        return PHP_SAPI !== 'cli' && isset($_SERVER['REQUEST_METHOD']);
    }

    /** Ends the request unless it comes from the command line or carries the bot token. */
    public static function guard(string $token): void
    {
        if (!self::overWeb()) {
            return;
        }
        $given = $_POST['token'] ?? '';
        if (is_string($given) && $token !== '' && hash_equals($token, trim($given))) {
            return;
        }
        if ($given !== '') {
            usleep(700000);
        }
        self::page(403, $given !== '' ? 'wrong' : 'ask', true);
        exit;
    }

    public static function done(): void
    {
        if (self::overWeb()) {
            self::page(200, 'done', false);
        }
    }

    private static function page(int $status, string $message, bool $form): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
        }
        $h = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $blocks = '';
        $label = '';
        foreach (['fa' => 'rtl', 'en' => 'ltr'] as $lang => $dir) {
            $t = (include __DIR__ . '/../lang/' . $lang . '.php')['manifold']['maintenance'];
            $blocks .= '<p dir="' . $dir . '">' . $h($t[$message]) . '</p>';
            $label .= ($label === '' ? '' : ' / ') . $t['button'];
        }
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>Manifold Bot</title>'
            . '<body style="font-family:Tahoma,sans-serif;text-align:center;max-width:460px;margin:12vh auto;padding:0 20px">' . $blocks;
        if ($form) {
            echo '<form method="post"><input type="password" name="token" dir="ltr" autocomplete="off" required style="width:100%;padding:10px;box-sizing:border-box">'
                . '<p><button style="padding:10px 24px">' . $h($label) . '</button></p></form>';
        }
        echo '</body>';
    }
}
