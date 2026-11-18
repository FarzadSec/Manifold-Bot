<?php
// Manifold Bot: opens a subscription in a client app. Telegram buttons can only carry
// http(s) links, so a button points here and this page hands the subscription to the app
// through the app's own link scheme. Only the apps below, and only http(s) subscription
// addresses, are accepted, so the page cannot be used to send people elsewhere.

$apps = [
    'happ' => fn(string $u) => 'happ://add/' . $u,
    'hiddify' => fn(string $u) => 'hiddify://import/' . $u,
    'v2rayng' => fn(string $u) => 'v2rayng://install-sub?url=' . rawurlencode($u),
    'streisand' => fn(string $u) => 'streisand://import/' . $u,
];
$app = (string) ($_GET['app'] ?? '');
$raw = (string) ($_GET['u'] ?? '');
$decoded = base64_decode(strtr($raw, '-_', '+/'), true);
$url = is_string($decoded) ? trim($decoded) : '';
if (!isset($apps[$app]) || !preg_match('~^https?://[^\s"\'<>]+$~i', $url) || strlen($url) > 2000) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad link';
    exit;
}
$target = $apps[$app]($url);
$t = htmlspecialchars($target, ENT_QUOTES, 'UTF-8');
$s = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="0;url=<?= $t ?>">
<title>Open in <?= htmlspecialchars(ucfirst($app), ENT_QUOTES, 'UTF-8') ?></title>
<style>body{font-family:system-ui,Tahoma,sans-serif;max-width:32rem;margin:3rem auto;padding:0 1rem;line-height:1.8;text-align:center}a.btn{display:inline-block;padding:.8rem 1.4rem;border-radius:.6rem;background:#2563eb;color:#fff;text-decoration:none}code{direction:ltr;display:block;word-break:break-all;background:#f1f5f9;padding:.6rem;border-radius:.4rem;margin-top:1rem}</style>
</head>
<body>
<p>اگر برنامه خودکار باز نشد، دکمه‌ی زیر را بزنید:</p>
<p><a class="btn" href="<?= $t ?>">Open in <?= htmlspecialchars(ucfirst($app), ENT_QUOTES, 'UTF-8') ?></a></p>
<code><?= $s ?></code>
<script>location.href = <?= json_encode($target, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
</body>
</html>
