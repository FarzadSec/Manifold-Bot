<?php
// The bot's own subscription addresses: a random token for every service, the short invoice id
// only for services from before the token, and a limit on wrong ids that customers behind one
// address do not meet.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_add_manifold_panel('Manifold DE', ['subvip' => 'onsubvip']);
$plan = mb_add_product('Manifold DE');

/** @return array{0: int, 1: string} status and body of the bot's /sub/<token> */
function sub_get(string $token): array
{
    // PHP's built-in server has no .htaccess: sub/index.php reads the address from the URI.
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . '/sub/' . $token);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $body = (string) curl_exec($ch);
    return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body];
}
function sub_token_in(array $texts): string
{
    foreach ($texts as $t) {
        if (preg_match('~https://127\.0\.0\.1:' . MB_PORT_BOT . '/sub/([0-9a-f]+)~', $t, $m)) {
            return $m[1];
        }
    }
    return '';
}

// A new service: its address carries a token, not its id.
$offset = mb_log_size();
$new = mb_buy(9101, $plan);
$token = sub_token_in(mb_texts(mb_calls_since($offset), 9101));
mb_check('the address has 128 random bits', strlen($token) === 32 && $token !== $new['id_invoice'], $token . ' ' . $new['id_invoice']);
mb_check('kept on the invoice', $token !== '' && mb_one('SELECT sub_token FROM invoice WHERE id_invoice = ?', [$new['id_invoice']]) === $token);
[$code, $body] = sub_get($token);
mb_check('the token opens the service', $code === 200 && str_contains($body, 'vless://'), $code . ' ' . substr($body, 0, 80));
[$code, $body] = sub_get($new['id_invoice']);
mb_check('the id of a new service does not', !str_contains($body, '://'), substr($body, 0, 80));

// A database from before the update: the columns are gone, the services are there.
mb_q('DELETE FROM manifold_sub_guess');
$old = mb_buy(9102, $plan);
mb_q('ALTER TABLE invoice DROP COLUMN sub_token, DROP COLUMN sub_by_id');
mb_q('DROP TABLE manifold_sub_guess');
[$code, $body] = sub_get($old['id_invoice']);
mb_check('addresses work between the update and table.php', str_contains($body, 'vless://'), $code . ' ' . substr($body, 0, 80));
file_put_contents(mb_run() . '/error_log', '');
mb_sh('cd ' . escapeshellarg(mb_run()) . ' && php table.php');
[$code, $body] = sub_get($old['id_invoice']);
mb_check('the short id of an older service stays good', $code === 200 && str_contains($body, 'vless://'), $code . ' ' . substr($body, 0, 80));
$again = sub_token_in(mb_texts(mb_cb(9102, 'subscriptionurl_' . $old['id_invoice']), 9102));
[$code, $body] = sub_get($again);
mb_check('asked again, it is handed a token that works', strlen($again) === 32 && $code === 200 && str_contains($body, 'vless://'), $again . ' ' . substr($body, 0, 80));
$later = mb_buy(9103, $plan);
[, $body] = sub_get($later['id_invoice']);
mb_check('a service sold after the update has no short address', !str_contains($body, '://'));
mb_check('only older services keep the id', (int) mb_one('SELECT sub_by_id FROM invoice WHERE id_invoice = ?', [$old['id_invoice']]) === 1 && (int) mb_one('SELECT sub_by_id FROM invoice WHERE id_invoice = ?', [$later['id_invoice']]) === 0);
mb_sh('cd ' . escapeshellarg(mb_run()) . ' && php table.php');
mb_check('running table.php again changes nothing', (int) mb_one('SELECT sub_by_id FROM invoice WHERE id_invoice = ?', [$later['id_invoice']]) === 0);

// Customers behind one address: ids that exist and a dead address that is polled do not count.
mb_q('DELETE FROM manifold_sub_guess');
for ($i = 0; $i < 80; $i++) {
    sub_get('dead0001');
}
[$code, $body] = sub_get($old['id_invoice']);
mb_check('one dead address asked for 80 times is one', $code === 200 && str_contains($body, 'vless://') && (int) mb_one('SELECT COUNT(*) FROM manifold_sub_guess') === 1, (string) $code);
mb_q("UPDATE invoice SET Status = 'removebyuser' WHERE id_invoice = ?", [$later['id_invoice']]);
sub_get(str_repeat('ab', 16));
mb_check('long unknown tokens are not counted', (int) mb_one('SELECT COUNT(*) FROM manifold_sub_guess') === 1);

// Someone trying ids: refused after the limit, right ones too; tokens still work.
for ($i = 0; $i < 60; $i++) {
    sub_get(sprintf('f0%06x', $i));
}
[$code, $body] = sub_get($old['id_invoice']);
mb_check('ids are refused after too many wrong ones', $code === 429 && !str_contains($body, '://'), $code . ' ' . substr($body, 0, 60));
[$code, $body] = sub_get($again);
mb_check('a token is not', $code === 200 && str_contains($body, 'vless://'), (string) $code);
mb_q('UPDATE manifold_sub_guess SET at = at - 3600');
[$code, $body] = sub_get($old['id_invoice']);
mb_check('and an hour later ids work again', $code === 200 && str_contains($body, 'vless://'), (string) $code);

mb_done();
