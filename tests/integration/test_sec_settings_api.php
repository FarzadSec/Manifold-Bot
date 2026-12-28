<?php
// P2-10: the admin API checked a general setting's name against the columns of the old "setting"
// table, which the move to the config table dropped: every name was refused, and on a database
// that still had the table, names were checked against the wrong list. It checks the bot's own
// settings now.
require __DIR__ . '/harness.php';

mb_setup();
mb_setting('api_token', 'test-api-token');
$save = function (string $name, string $value): string {
    $ch = curl_init('http://127.0.0.1:' . MB_PORT_BOT . '/api/settings.php');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Token: test-api-token'],
        CURLOPT_POSTFIELDS => json_encode(['actions' => 'save_setting_shop', 'data' => [['name_value' => $name, 'value' => $value, 'type' => 'setting']]]),
    ]);
    return (string) curl_exec($ch);
};
$stored = fn(string $name) => mb_one("SELECT value FROM config WHERE scope = 'setting' AND name = ?", [$name]);

$answer = $save('Bot_Status', 'botstatusoff');
mb_check('a setting the bot has is saved', $stored('Bot_Status') === 'botstatusoff', $answer);
$answer = $save('no_such_setting', 'x');
mb_check('a name the bot does not have is refused', $stored('no_such_setting') === null && str_contains($answer, 'invalid setting name'), $answer);

mb_done();
