<?php
// Manifold Bot: a stand-in for any upstream panel's API in the tests. It records the path and
// query of every request (MB_CAPTURE_LOG, one per line) and answers with a token-shaped JSON.
file_put_contents(getenv('MB_CAPTURE_LOG') ?: sys_get_temp_dir() . '/mb_capture.log', ($_SERVER['REQUEST_URI'] ?? '') . "\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
echo json_encode(['access_token' => 'tok', 'token_type' => 'bearer', 'success' => true, 'obj' => null]);
