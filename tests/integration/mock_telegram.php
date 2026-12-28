<?php
// Manifold Bot: a stand-in for the Telegram Bot API used by the integration tests.
// Serve it with: php -S 127.0.0.1:8081 tests/integration/mock_telegram.php
// Every call is appended to the log file named by MB_TG_LOG (one JSON object per line)
// and answered with a plausible result, so the bot runs as it would against Telegram.

$log = getenv('MB_TG_LOG') ?: sys_get_temp_dir() . '/mb_telegram.jsonl';
$counterFile = $log . '.counter';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (!preg_match('~^/(?:file/)?bot([^/]+)/([A-Za-z]+)~', $path, $m)) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error_code' => 404, 'description' => 'Not Found']);
    return;
}
$token = $m[1];
$method = $m[2];

$params = $_POST;
if ($params === [] && $_GET !== []) {
    $params = $_GET;
}
$raw = file_get_contents('php://input');
if ($params === [] && is_string($raw) && $raw !== '') {
    $json = json_decode($raw, true);
    if (is_array($json)) {
        $params = $json;
    }
}
foreach ($_FILES as $field => $file) {
    $params[$field] = '@file:' . ($file['name'] ?? 'upload');
    // Text files (configs) are kept, so a test can tell whose config was sent.
    $body = is_file($file['tmp_name'] ?? '') ? (string) file_get_contents($file['tmp_name'], false, null, 0, 16384) : '';
    if ($body !== '' && mb_check_encoding($body, 'UTF-8')) {
        $params[$field . '_body'] = $body;
    }
}

$fp = fopen($counterFile, 'c+');
flock($fp, LOCK_EX);
$messageId = (int) stream_get_contents($fp) + 1;
ftruncate($fp, 0);
rewind($fp);
fwrite($fp, (string) $messageId);
flock($fp, LOCK_UN);
fclose($fp);

file_put_contents($log, json_encode(['token' => $token, 'method' => $method, 'params' => $params], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

$chatId = $params['chat_id'] ?? 0;
$message = [
    'message_id' => $messageId,
    'date' => time(),
    'chat' => ['id' => is_numeric($chatId) ? (int) $chatId : $chatId, 'type' => 'private'],
    'text' => $params['text'] ?? ($params['caption'] ?? ''),
];

$lower = strtolower($method);
$failFor = getenv('MB_TG_FAIL_CHAT') ?: '';
if ($failFor !== '' && (string) $chatId === $failFor) {
    echo json_encode(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user']);
    return;
}

switch ($lower) {
    case 'getme':
        $result = ['id' => 100000001, 'is_bot' => true, 'first_name' => 'Test Bot', 'username' => 'manifold_test_bot', 'can_join_groups' => true];
        break;
    case 'getchatmember':
        $result = ['status' => 'member', 'user' => ['id' => (int) ($params['user_id'] ?? 0), 'is_bot' => false, 'first_name' => 'u']];
        break;
    case 'getchat':
        $result = ['id' => is_numeric($chatId) ? (int) $chatId : 0, 'type' => 'supergroup', 'title' => 'test', 'is_forum' => true];
        break;
    case 'getfile':
        $result = ['file_id' => $params['file_id'] ?? 'f', 'file_unique_id' => 'u', 'file_size' => 10, 'file_path' => 'documents/file.bin'];
        break;
    case 'createforumtopic':
        $result = ['message_thread_id' => $messageId, 'name' => $params['name'] ?? 'topic', 'icon_color' => 0];
        break;
    case 'sendmessage':
    case 'sendphoto':
    case 'senddocument':
    case 'sendvideo':
    case 'sendanimation':
    case 'sendsticker':
    case 'sendinvoice':
    case 'editmessagetext':
    case 'editmessagecaption':
    case 'editmessagereplymarkup':
    case 'forwardmessage':
        $result = $message;
        break;
    case 'copymessage':
        $result = ['message_id' => $messageId];
        break;
    case 'getwebhookinfo':
        $result = ['url' => '', 'pending_update_count' => 0];
        break;
    case 'getcustomemojistickers':
        $result = [];
        break;
    case 'getstickerset':
        $result = ['name' => $params['name'] ?? 'set', 'title' => 'set', 'stickers' => []];
        break;
    default:
        $result = true;
}

header('Content-Type: application/json');
echo json_encode(['ok' => true, 'result' => $result], JSON_UNESCAPED_UNICODE);
