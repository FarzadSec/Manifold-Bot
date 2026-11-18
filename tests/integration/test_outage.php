<?php
// A panel that is down long enough: its live services get the lost time back and their
// customers are told; a short blip is ignored.
require __DIR__ . '/harness.php';

mb_setup();
mb_add_manifold_panel();
$product = mb_add_product('Manifold DE');
mb_setting('roll_Status', 'rolleoff');
mb_setting('outage_on', '1', 'growth');
mb_setting('outage_extra', '1', 'growth');

$a = mb_buy(6001, $product);
$b = mb_buy(6002, $product);
$expA = (int) mb_mf_client($a['username'])['client']['expiryTime'];

// A short blip: one failed check.
mb_mf_down(true);
mb_cron('outage');
mb_mf_down(false);
$c = mb_cron('outage');
mb_check('blip ignored', (int) mb_mf_client($a['username'])['client']['expiryTime'] === $expA && count(mb_texts($c, 6001)) === 0);

// Down for two hours (two failed checks).
mb_mf_down(true);
mb_cron('outage');
mb_cron('outage');
$row = mb_one("SELECT value FROM config WHERE scope = 'outage' AND name LIKE 'p\\_%'");
$state = json_decode((string) $row, true);
mb_check('down recorded', ($state['down_since'] ?? 0) > 0 && ($state['fails'] ?? 0) >= 2, (string) $row);
$state['down_since'] = time() - 7200;
mb_q("UPDATE config SET value = ? WHERE scope = 'outage' AND name LIKE 'p\\_%'", [json_encode($state)]);
mb_mf_down(false);
$c = mb_cron('outage');
$newA = (int) mb_mf_client($a['username'])['client']['expiryTime'];
$added = ($newA - $expA) / 1000;
mb_check('time given back (+1h extra)', abs($added - 3 * 3600) < 120, (string) $added);
mb_check('customer told', mb_contains(mb_texts($c, 6001), 'بابت قطعی') && mb_contains(mb_texts($c, 6002), 'بابت قطعی'), json_encode(mb_texts($c, 6001), JSON_UNESCAPED_UNICODE));
mb_check('report', mb_contains(mb_texts($c, -1001234567890), 'جبران') || count(mb_texts($c, MB_ADMIN)) >= 1);
mb_check('job finished', (int) mb_one("SELECT COUNT(*) FROM config WHERE scope = 'outage' AND name LIKE 'job\\_%'") === 0);
mb_check('logged as gift time', (int) mb_one("SELECT COUNT(*) FROM service_other WHERE type = 'gift_time'") === 2);
$c = mb_cron('outage');
mb_check('once', count(mb_texts($c, 6001)) === 0);

// Switched off: nothing.
mb_setting('outage_on', '0', 'growth');
mb_mf_down(true);
mb_cron('outage');
mb_cron('outage');
mb_q("UPDATE config SET value = ? WHERE scope = 'outage' AND name LIKE 'p\\_%'", [json_encode(['down_since' => time() - 7200, 'fails' => 3])]);
mb_mf_down(false);
$c = mb_cron('outage');
mb_check('off: nothing', count(mb_texts($c, 6001)) === 0);

mb_done();
