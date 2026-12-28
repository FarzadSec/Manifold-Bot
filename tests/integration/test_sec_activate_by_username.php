<?php
// P1-03: a wallet purchase activated its invoice with "WHERE username = ...". Two customers
// buying the same service name at once both passed the name check and both got an invoice; the
// panel made the account for one, and activating "by username" handed it to the other as well.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);

$a = 8001;
$b = 8002;
foreach ([$a, $b] as $uid) {
    mb_text($uid, '/start');
    mb_q("UPDATE user SET Balance = 500000, step = 'payment', Processing_value = ?, Processing_value_one = ?, Processing_value_tow = 'samename', Processing_value_four = '' WHERE id = ?", [json_encode(['name_panel' => 'Manifold DE']), $product, $uid]);
}

// The test holds the name's gap in the invoice index: both requests find the name free, then
// both wait to insert it.
$hold = new PDO('mysql:host=127.0.0.1;dbname=' . $GLOBALS['mb']['db'] . ';charset=utf8mb4', $GLOBALS['mb']['dbuser'], $GLOBALS['mb']['dbpass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$hold->beginTransaction();
$hold->query("SELECT * FROM invoice WHERE username = 'samename' FOR UPDATE")->fetchAll();
$first = mb_post_start(mb_update_cb($a, 'confirmandgetservice'), '/index.php', null, 1500);
$second = mb_post_start(mb_update_cb($b, 'confirmandgetservice'), '/index.php', null, 1500);
$hold->commit();
mb_post_finish($first);
mb_post_finish($second);

$active = mb_q("SELECT id_user FROM invoice WHERE username = 'samename' AND Status = 'active'");
mb_check('one service name gives one active invoice', count($active) === 1, json_encode($active));
mb_check('only one invoice holds the name', (int) mb_one("SELECT COUNT(*) FROM invoice WHERE username = 'samename'") === 1);
$winner = (int) ($active[0]['id_user'] ?? 0);
$loser = $winner === $a ? $b : $a;
mb_check("the other customer keeps their money", (int) mb_one('SELECT Balance FROM user WHERE id = ?', [$loser]) === 500000);

// An older database may hold a name twice: table.php keeps both rows and still makes the
// name unique from then on.
mb_q('ALTER TABLE invoice DROP INDEX uniq_invoice_username_claim');
mb_q("INSERT INTO invoice (id_invoice, id_user, username, Status, notifctions) VALUES ('legacy1', '1', 'oldname', 'active', '{}'), ('legacy2', '2', 'oldname', 'active', '{}')");
mb_sh('cd ' . escapeshellarg(mb_run()) . ' && php table.php');
mb_check('both old invoices of a name are kept', (int) mb_one("SELECT COUNT(*) FROM invoice WHERE username = 'oldname'") === 2);
mb_check('the name is unique again', (int) mb_one("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoice' AND INDEX_NAME = 'uniq_invoice_username_claim'") > 0);
foreach (['samename', 'oldname'] as $name) {
    $code = null;
    try {
        mb_q("INSERT INTO invoice (id_invoice, id_user, username, Status, notifctions) VALUES (?, '3', ?, 'unpaid', '{}')", ['new-' . $name, $name]);
    } catch (PDOException $e) {
        $code = $e->getCode();
    }
    mb_check("the database refuses another invoice for $name", $code === '23000', var_export($code, true));
}

mb_done();
