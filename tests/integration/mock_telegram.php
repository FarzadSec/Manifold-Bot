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

/**
 * Telegram's HTML parse mode, as the Bot API applies it: only its tags, each closed in order,
 * and no "<" that does not start one. Returns the API's error, or null when the text parses.
 */
function tg_html_error(string $text): ?string
{
    $tags = ['b', 'strong', 'i', 'em', 'u', 'ins', 's', 'strike', 'del', 'a', 'code', 'pre', 'tg-spoiler', 'span', 'tg-emoji', 'blockquote'];
    $stack = [];
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        if ($text[$i] !== '<') {
            continue;
        }
        $begin = $i;
        if ($i + 1 < $len && $text[$i + 1] === '/') {
            $end = strpos($text, '>', $i);
            if ($end === false) {
                return "Unclosed end tag at byte offset $begin";
            }
            $name = strtolower(trim(substr($text, $i + 2, $end - $i - 2)));
            $open = array_pop($stack);
            if ($open === null) {
                return "Unexpected end tag at byte offset $begin";
            }
            if ($open !== $name) {
                return "Unmatched end tag at byte offset $begin, expected \"</$open>\", found \"</$name>\"";
            }
            $i = $end;
            continue;
        }
        $j = $i + 1;
        while ($j < $len && (ctype_alnum($text[$j]) || $text[$j] === '-')) {
            $j++;
        }
        $name = strtolower(substr($text, $i + 1, $j - $i - 1));
        if (!in_array($name, $tags, true)) {
            return "Unsupported start tag \"$name\" at byte offset $begin";
        }
        for ($quote = null; $j < $len; $j++) {
            if ($quote !== null) {
                $quote = $text[$j] === $quote ? null : $quote;
            } elseif ($text[$j] === '"' || $text[$j] === "'") {
                $quote = $text[$j];
            } elseif ($text[$j] === '>') {
                break;
            }
        }
        if ($j >= $len) {
            return "Unclosed start tag at byte offset $begin";
        }
        $stack[] = $name;
        $i = $j;
    }
    return $stack ? "Can't find end tag corresponding to start tag \"" . end($stack) . "\"" : null;
}

/** Length the API counts: UTF-16 code units of the text a user sees. */
function tg_visible_length(string $text, bool $html): int
{
    if ($html) {
        $text = html_entity_decode(preg_replace('~<[^>]*>~', '', $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
}

$apiError = null;
$html = strtolower((string) ($params['parse_mode'] ?? '')) === 'html';
foreach (['text', 'caption'] as $field) {
    if ($html && isset($params[$field]) && ($e = tg_html_error((string) $params[$field])) !== null) {
        $apiError = "Bad Request: can't parse entities: $e";
    }
}
if ($apiError === null && in_array(strtolower($method), ['sendmessage', 'editmessagetext'], true) && tg_visible_length((string) ($params['text'] ?? ''), $html) > 4096) {
    $apiError = 'Bad Request: message is too long';
}
$entry = ['token' => $token, 'method' => $method, 'params' => $params];
if ($apiError !== null) {
    $entry['error'] = $apiError;
}
file_put_contents($log, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
if ($apiError !== null) {
    header('Content-Type: application/json');
    http_response_code(400);
    echo json_encode(['ok' => false, 'error_code' => 400, 'description' => $apiError], JSON_UNESCAPED_UNICODE);
    return;
}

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
        // <log>.left lists user ids (one per line) that have not joined any chat.
        $left = is_file($log . '.left') && in_array((string) ($params['user_id'] ?? ''), file($log . '.left', FILE_IGNORE_NEW_LINES), true);
        $result = ['status' => $left ? 'left' : 'member', 'user' => ['id' => (int) ($params['user_id'] ?? 0), 'is_bot' => false, 'first_name' => 'u']];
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
