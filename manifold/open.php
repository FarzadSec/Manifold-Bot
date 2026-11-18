<?php
// Manifold Bot: opens a subscription in a client app. Telegram links and buttons can only
// carry http(s) addresses, so they point here and this page hands the subscription to the
// app through the app's own link scheme. Only the apps below, only http(s) subscription
// addresses and only plain usernames are accepted, so the page cannot send people elsewhere.
//
// DT Connect signs in with the subscription link and the username together:
// open.php?app=dtconnect&u=<subscription>&n=<username>, both base64url.

$b64 = function (string $raw): string {
    $decoded = base64_decode(strtr($raw, '-_', '+/'), true);
    return is_string($decoded) ? trim($decoded) : '';
};
$apps = [
    'happ' => ['Happ', fn(string $u, string $n) => 'happ://add/' . $u],
    'hiddify' => ['Hiddify', fn(string $u, string $n) => 'hiddify://import/' . $u],
    'v2rayng' => ['v2rayNG', fn(string $u, string $n) => 'v2rayng://install-sub?url=' . rawurlencode($u)],
    'streisand' => ['Streisand', fn(string $u, string $n) => 'streisand://import/' . $u],
    'dtconnect' => ['DT Connect', fn(string $u, string $n) => 'dtconnect://login?sub=' . rawurlencode($u) . '&user=' . rawurlencode($n)],
];
$app = (string) ($_GET['app'] ?? '');
$url = $b64((string) ($_GET['u'] ?? ''));
$name = $b64((string) ($_GET['n'] ?? ''));
$valid = isset($apps[$app])
    && preg_match('~^https?://[^\s"\'<>]+$~i', $url) && strlen($url) <= 2000
    // The app's sign-in needs the account's username: one word, at most 128 characters.
    && ($app !== 'dtconnect' || preg_match('~^[^\s<>"\'\\\\]{1,128}$~u', $name));
if (!$valid) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad link';
    exit;
}
[$label, $build] = $apps[$app];
$target = $build($url, $name);
$t = htmlspecialchars($target, ENT_QUOTES, 'UTF-8');
$s = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
$l = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex');
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta http-equiv="refresh" content="0;url=<?= $t ?>">
<title>Open in <?= $l ?></title>
<style>body{font-family:system-ui,Tahoma,sans-serif;max-width:32rem;margin:3rem auto;padding:0 1rem;line-height:1.8;text-align:center}a.btn{display:inline-block;padding:.8rem 1.4rem;border-radius:.6rem;background:#0f9d8a;color:#fff;text-decoration:none}code{direction:ltr;display:block;word-break:break-all;background:#f1f5f9;padding:.6rem;border-radius:.4rem;margin-top:1rem}</style>
</head>
<body>
<p>اگر برنامه خودکار باز نشد، دکمه‌ی زیر را بزنید:</p>
<p><a class="btn" href="<?= $t ?>">Open in <?= $l ?></a></p>
<?php if ($app === 'dtconnect'): ?>
<p>اگر <?= $l ?> نصب نیست، اول آن را نصب کنید و دوباره همین لینک را بزنید.</p>
<code><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></code>
<?php endif; ?>
<code><?= $s ?></code>
<script>location.href = <?= json_encode($target, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
</body>
</html>
