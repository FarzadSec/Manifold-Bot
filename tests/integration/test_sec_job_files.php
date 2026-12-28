<?php
// P2-05: a broadcast or gift that an older version started keeps its job in cronbot/info or
// cronbot/gift (no extension, so served). The cron jobs take such a file over and finish the job.
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
$cron = mb_run() . '/cronbot';
foreach (['sendmessage' => ['info', 'users.json', 'messageBulk'], 'gift' => ['gift', 'username.json', 'gift']] as $job => [$legacy, $queue, $section]) {
    file_put_contents("$cron/$legacy", json_encode(['id_admin' => MB_ADMIN, 'id_message' => 5]));
    file_put_contents("$cron/$queue", '[]');
    $calls = mb_cron($job);
    $done = mb_php('echo $textbotlang["Admin"]["' . $section . '"]["done"];');
    mb_check("$job finishes a job an older version started", in_array($done, mb_texts($calls, MB_ADMIN), true), json_encode(mb_texts($calls), JSON_UNESCAPED_UNICODE));
    mb_check("and leaves no job file behind", !is_file("$cron/$legacy") && !is_file("$cron/$legacy.json") && !is_file("$cron/$queue"));
}

mb_done();
