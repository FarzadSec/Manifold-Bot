<?php
// P1-06: the Marzban, Rebecca, Marzneshin, 3x-ui (single), Hiddify and MikroTik drivers pasted the
// service name into the API's address, so "/", "?", "#" or ".." in a name sent the call (with the
// panel's token) to another path of the panel. P1-05: qrTempPath() kept "../" in a file name.
require __DIR__ . '/harness.php';

mb_setup();
$port = MB_PORT_BASE + 8;
$log = mb_run() . '/.test/capture.log';
@unlink($log);
mb_serve($port, mb_run(), __DIR__ . '/capture.php', ['MB_CAPTURE_LOG' => $log]);
foreach (['marzban', 'Rebecca', 'marzneshin', 'x-ui_single', 'hiddify', 'mikrotik'] as $type) {
    mb_add_manifold_panel('P-' . $type, ['type' => $type, 'url_panel' => 'http://127.0.0.1:' . $port, 'datelogin' => null]);
}

$name = 'a/../b?c#d';
$encoded = rawurlencode($name);
$calls = [
    'Marzban getuser' => "getuser(\$n, 'P-marzban');",
    'Marzban reset' => "ResetUserDataUsage(\$n, 'P-marzban');",
    'Marzban revoke' => "revoke_sub(\$n, 'P-marzban');",
    'Marzban remove' => "removeuser('P-marzban', \$n);",
    'Marzban modify' => "Modifyuser('P-marzban', \$n, []);",
    'Marzban updates' => "get_list_update('P-marzban', \$n);",
    'Rebecca getuser' => "getuser_rebecca(\$n, 'P-Rebecca');",
    'Rebecca reset' => "ResetUserDataUsage_rebecca(\$n, 'P-Rebecca');",
    'Rebecca revoke' => "revoke_sub_rebecca(\$n, 'P-Rebecca');",
    'Rebecca remove' => "removeuser_rebecca('P-Rebecca', \$n);",
    'Rebecca modify' => "Modifyuser_rebecca('P-Rebecca', \$n, []);",
    'Marzneshin getuser' => "getuserm(\$n, 'P-marzneshin');",
    'Marzneshin reset' => "ResetUserDataUsagem(\$n, 'P-marzneshin');",
    'Marzneshin revoke' => "revoke_subm(\$n, 'P-marzneshin');",
    'Marzneshin remove' => "removeuserm('P-marzneshin', \$n);",
    'Marzneshin modify' => "Modifyuserm('P-marzneshin', \$n, []);",
    'Marzneshin enable' => "enableuser('P-marzneshin', \$n);",
    'Marzneshin disable' => "disableduser('P-marzneshin', \$n);",
    '3x-ui get' => "get_clinets(\$n, select('marzban_panel', '*', 'name_panel', 'P-x-ui_single', 'select'));",
    '3x-ui reset' => "ResetUserDataUsagex_uisin(\$n, select('marzban_panel', '*', 'name_panel', 'P-x-ui_single', 'select'));",
    '3x-ui remove' => "removeClient(select('marzban_panel', '*', 'name_panel', 'P-x-ui_single', 'select'), \$n);",
    '3x-ui attach' => "attach_service(select('marzban_panel', '*', 'name_panel', 'P-x-ui_single', 'select'), \$n, []);",
    '3x-ui traffic' => "used_data_3xui(select('marzban_panel', '*', 'name_panel', 'P-x-ui_single', 'select'), \$n);",
    'Hiddify remove' => "removeuserhi('P-hiddify', \$n);",
    'MikroTik get' => "GetUsermikrotik('P-mikrotik', \$n);",
];
foreach ($calls as $what => $code) {
    file_put_contents($log, '');
    mb_php("\$n = " . var_export($name, true) . ";\n" . $code);
    $paths = array_filter(file($log, FILE_IGNORE_NEW_LINES), fn($p) => !str_contains($p, '/token'));
    $carried = array_filter($paths, fn($p) => str_contains($p, $encoded));
    mb_check("$what puts the name into the address encoded", $paths !== [] && count($carried) === count($paths), implode(' | ', $paths));
}

$tmp = mb_php("echo qrTempPath('../../../tmp/evil.png');");
mb_check('a QR file stays in its folder', dirname($tmp) === sys_get_temp_dir() . '/mirzabot_qr' && basename($tmp) === 'evil.png', $tmp);

mb_done();
