<?php
chdir(__DIR__);
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../botapi.php';
require_once __DIR__ . '/../panels.php';
require_once __DIR__ . '/../function.php';
$ManagePanel = new ManagePanel();
$textbotlang = languagechange();
        // Manifold Bot: test accounts taken in any of the bot's languages.
        $testNames = ManifoldLifecycle::testNames();
        $stmt = $pdo->prepare("SELECT * FROM invoice WHERE status != 'disabled' AND name_product IN (" . implode(',', array_fill(0, count($testNames), '?')) . ") ORDER BY RAND() LIMIT 15");
        $stmt->execute($testNames);
        while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $resultt  = trim($result['username']);
        $marzban_list_get = select("marzban_panel","*","name_panel",$result['Service_location'],"select");
        if($marzban_list_get == false)continue;
        $user = select("user","*","id",$result['id_user'],"select");
        // Manifold Bot: a test being renewed is held; it is read (and ended) only when it is not.
        $renewalHold = ManifoldLifecycle::hold($resultt, 0);
        if (!$renewalHold->ok) continue;
        $get_username_Check = $ManagePanel->DataUser($result['Service_location'],$result['username']);
    if (!in_array($get_username_Check['status'],['active','on_hold',"Unsuccessful","disabled"])) {
            $ManagePanel->RemoveUser($result['Service_location'],$resultt);
        update("invoice","status","disabled","username",$resultt);
        // Manifold Bot: follow-ups for people who tested and did not buy.
        ManifoldRetention::testEnded($result);
        if(intval($user['status_cron']) != 0){
         $Response = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['keyboard']['buyService'], 'callback_data' => 'buy'],
            ],
        ]
    ]);
        $textexpire = str_replace('{username}', $resultt, $textbotlang['textbot']['testExpired']);
        sendmessage($result['id_user'], $textexpire, $Response, 'HTML');
        }
    }
}
// Manifold Bot: follow-ups after a test, and old unused personal codes.
ManifoldRetention::testFollowUps();
ManifoldPersonalCode::cleanup();
