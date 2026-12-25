<?php
// What the web server gives away: table.php asks for the bot token, the schema files answer
// nobody.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();

/** @return array{0: int, 1: string, 2: array} status, body and the Bot API calls it caused */
function web(string $path, ?array $post = null): array
{
    $at = mb_log_size();
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60] + ($post !== null ? [CURLOPT_POSTFIELDS => $post] : []));
    $body = (string) curl_exec($ch);
    return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body, mb_calls_since($at)];
}

// --- table.php ----------------------------------------------------------------------------
[$code, $body, $calls] = web('/table.php');
mb_check('table.php does nothing for a visitor', $code === 403 && $calls === [], $code . ' ' . json_encode(array_column($calls, 'method')));
mb_check('it asks for the token, in both languages', str_contains($body, 'name="token"') && str_contains($body, 'BotFather') && str_contains($body, 'توکن ربات'));
[$code, , $calls] = web('/table.php', ['token' => '123456:WRONG']);
mb_check('a wrong token is refused', $code === 403 && $calls === []);
[$code, , $calls] = web('/table.php?token=' . urlencode('123456:TEST-TOKEN'));
mb_check('the token is not taken from the address', $code === 403 && $calls === []);
mb_q('DROP TABLE manifold_sub_guess');
[$code, $body, $calls] = web('/table.php', ['token' => '123456:TEST-TOKEN']);
mb_check('with the token it runs', $code === 200 && in_array('setWebhook', array_column($calls, 'method'), true) && str_contains($body, '✅'), $code . ' ' . $body);
mb_check('and brings the tables up to date', (int) mb_one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'manifold_sub_guess'") === 1);
$at = mb_log_size();
$out = mb_sh('cd ' . escapeshellarg(mb_run()) . ' && php table.php');
mb_check('the command line needs no token', in_array('setWebhook', array_column(mb_calls_since($at), 'method'), true) && $out === '', $out);
[$code, $body, $calls] = web('/db/bootstrap.php');
mb_check('the schema is not run over the web', $code === 403 && $body === '' && $calls === [], (string) $code);

mb_done();
