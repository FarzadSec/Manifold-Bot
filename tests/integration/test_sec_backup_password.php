<?php
// Review of BW-7/BW-8: the backup job ran mysqldump with "-p<password>" on its command line, which
// every account on the server can read from the process list while the dump runs. The password
// now goes in a private options file.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
$bin = mb_run() . '/.test/fakebin';
@mkdir($bin, 0777, true);
$argsLog = mb_run() . '/.test/mysqldump.args';
@unlink($argsLog);
file_put_contents("$bin/mysqldump", "#!/bin/sh\n"
    . "printf '%s\\n' \"\$@\" > " . escapeshellarg($argsLog) . "\n"
    . "for a in \"\$@\"; do case \"\$a\" in --defaults-extra-file=*) cat \"\${a#*=}\" >> " . escapeshellarg($argsLog . '.cnf') . ";; esac; done\n"
    . "echo '-- dump'\n");
chmod("$bin/mysqldump", 0755);
@unlink($argsLog . '.cnf');
putenv('PATH=' . $bin . ':' . getenv('PATH'));

$sent = array_values(array_filter(mb_cron('backupbot'), fn($c) => strtolower($c['method']) === 'senddocument'));
$args = (string) @file_get_contents($argsLog);
mb_check('mysqldump made the dump', $args !== '' && count($sent) >= 1, $args);
mb_check('the password is not on its command line', !str_contains($args, $GLOBALS['mb']['dbpass']), $args);
mb_check('it reads it from an options file', str_contains((string) @file_get_contents($argsLog . '.cnf'), 'password'), (string) @file_get_contents($argsLog . '.cnf'));

mb_done();
