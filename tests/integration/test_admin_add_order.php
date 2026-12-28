<?php
// The admin's "add order" puts a panel account under a customer with an invoice. A service name
// belongs to one invoice, compared without case (uniq_invoice_username_claim, P1-03). The name
// check must compare the same way, and an invoice that could not be stored must not leave a
// panel account the bot does not know, nor send the customer a config.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');
mb_add_manifold_panel('Manifold DE');
mb_add_product('Manifold DE', 'Plan 30GB');
mb_text(MB_ADMIN, '/start');
$customer = 9402;
mb_text($customer, '/start');
$order = function (string $name) use ($customer): array {
    mb_cb(MB_ADMIN, 'addordermanualـ' . $customer);
    return mb_text(MB_ADMIN, $name);
};
$finish = function () use ($customer): array {
    mb_text(MB_ADMIN, 'Manifold DE');
    return mb_text(MB_ADMIN, 'Plan 30GB');
};
$invoicesOf = fn(int $uid) => (int) mb_one('SELECT COUNT(*) FROM invoice WHERE id_user = ?', [(string) $uid]);

// An older install's service "Ali": the admin types "ali" for another customer.
mb_q("INSERT INTO invoice (id_invoice, id_user, username, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions) VALUES ('legacyali', '9401', 'Ali', 'Manifold DE', ?, 'Plan 30GB', '100000', '30', '30', 'active', '{}')", [(string) time()]);
$c = $order('ali');
mb_check('a name held in another case is refused at once', mb_contains(mb_texts($c, MB_ADMIN), 'وجود دارد'), json_encode(mb_texts($c, MB_ADMIN), JSON_UNESCAPED_UNICODE));
$c = $finish();
mb_check('and nothing is made for it', mb_mf_client('ali') === null && $invoicesOf($customer) === 0 && mb_texts($c, $customer) === [], json_encode(mb_texts($c, $customer), JSON_UNESCAPED_UNICODE));

// The name was free when typed, and taken (by another case) before the order was finished.
$order('bob');
mb_q("INSERT INTO invoice (id_invoice, id_user, username, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions) VALUES ('racebob', '9403', 'Bob', 'Manifold DE', ?, 'Plan 30GB', '100000', '30', '30', 'active', '{}')", [(string) time()]);
$c = $finish();
mb_check('an order whose invoice could not be stored takes back the panel account', mb_mf_client('bob') === null && $invoicesOf($customer) === 0, json_encode(array_keys(json_decode((string) file_get_contents(mb_mf_state()), true)['clients'] ?? [])));
mb_check('the customer gets no config for it', mb_texts($c, $customer) === [], json_encode(mb_texts($c, $customer), JSON_UNESCAPED_UNICODE));
mb_check('the admin is told', mb_contains(mb_texts($c, MB_ADMIN), 'وجود دارد'), json_encode(mb_texts($c, MB_ADMIN), JSON_UNESCAPED_UNICODE));

// A free name still works.
$order('carol');
$c = $finish();
mb_check('a free name: account, invoice and config', mb_mf_client('carol') !== null && $invoicesOf($customer) === 1 && mb_texts($c, $customer) !== [], json_encode(mb_texts($c, $customer), JSON_UNESCAPED_UNICODE));

// The admin API's invoice_add: the same name taken while the panel account is being made.
mb_setting('api_token', 'test-api-token');
$code = (string) mb_one('SELECT code_panel FROM marzban_panel LIMIT 1');
$plan = (string) mb_one('SELECT code_product FROM product LIMIT 1');
$ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . '/api/invoice.php');
curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Token: test-api-token'],
    CURLOPT_POSTFIELDS => json_encode(['actions' => 'invoice_add', 'chat_id' => (string) $customer, 'username' => 'dave', 'code_product' => $plan, 'location_code' => $code]),
]);
mb_mf_slow(1500);
$multi = curl_multi_init();
curl_multi_add_handle($multi, $ch);
$started = microtime(true);
do {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 0.1);
} while ($running && microtime(true) - $started < 1.0);
mb_q("INSERT INTO invoice (id_invoice, id_user, username, Service_location, time_sell, name_product, price_product, Volume, Service_time, Status, notifctions) VALUES ('racedave', '9404', 'Dave', 'Manifold DE', ?, 'Plan 30GB', '100000', '30', '30', 'active', '{}')", [(string) time()]);
do {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 0.2);
} while ($running);
$answer = json_decode((string) curl_multi_getcontent($ch), true);
mb_mf_slow(0);
mb_check('the API refuses an order whose invoice could not be stored', ($answer['status'] ?? null) === false, json_encode($answer, JSON_UNESCAPED_UNICODE));
mb_check('and takes the panel account back', mb_mf_client('dave') === null && (int) mb_one("SELECT COUNT(*) FROM invoice WHERE username = 'dave' AND id_user = ?", [(string) $customer]) === 0);

mb_done();
