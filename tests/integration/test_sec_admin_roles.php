<?php
// P2-03: the support role ("user services and support replies") reached the buttons that give a
// customer time and volume for free, take a service off the panel and delete its invoice. Those
// need an administrator or the Seller role, as refunding a service already did.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');

$support = 7001;
$seller = 7002;
$customer = 7101;
foreach ([[$support, 'support'], [$seller, 'Seller']] as [$id, $rule]) {
    mb_q("INSERT INTO admin (id_admin, username, password, rule) VALUES (?, ?, '', ?)", [(string) $id, 'a' . $id, $rule]);
    mb_text($id, '/start');
}
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE', 'Plan 30GB', 100000, 30, 30);
$inv = mb_buy($customer, $product);
$id = $inv['id_invoice'];
$freeExtensions = fn() => (int) mb_one("SELECT COUNT(*) FROM service_other WHERE username = ? AND type = 'extend_user_by_admin'", [$inv['username']]);
$extend = function (int $admin, bool $byCommand = false) use ($id, $inv): array {
    $calls = $byCommand ? mb_text($admin, '/extend ' . $inv['username']) : mb_cb($admin, 'extendadmin_' . $id);
    $calls = array_merge($calls, mb_text($admin, '50'), mb_text($admin, '60'));
    return array_merge($calls, mb_cb($admin, 'confirmserivceadmin-' . $id));
};

$extend($support);
mb_check('support cannot give a free extension', $freeExtensions() === 0);
$extend($support, true);
mb_check('support cannot give one through /extend either', $freeExtensions() === 0);
mb_q("UPDATE user SET step = 'getvolumecustomuserforextendadmin', Processing_value = ? WHERE id = ?", [json_encode(['id_invoice' => $id, 'volume' => '50']), $support]);
$calls = array_merge(mb_text($support, '60'), mb_cb($support, 'confirmserivceadmin-' . $id));
mb_check('nor from a step left over', $freeExtensions() === 0);

mb_cb($support, 'removeservice-' . $id);
mb_check("support cannot take a service off the panel", mb_one('SELECT Status FROM invoice WHERE id_invoice = ?', [$id]) === 'active' && mb_mf_client($inv['username']) !== null);
$calls = array_merge(mb_cb($support, 'removefull-' . $id), mb_cb($support, 'confirmremovefulls-' . $id));
mb_check("support cannot delete an invoice", mb_one('SELECT COUNT(*) FROM invoice WHERE id_invoice = ?', [$id]) == 1);
mb_check('support is told why', (bool) array_filter($calls, fn($c) => strtolower($c['method']) === 'answercallbackquery' && ($c['params']['text'] ?? '') !== ''));

// The roles that have it keep it.
$extend($seller);
mb_check('a Seller still gives a free extension', $freeExtensions() === 1);
mb_cb(MB_ADMIN, 'confirmremovefulls-' . $id);
mb_check('an administrator still deletes an invoice', mb_one('SELECT COUNT(*) FROM invoice WHERE id_invoice = ?', [$id]) == 0);

mb_done();
