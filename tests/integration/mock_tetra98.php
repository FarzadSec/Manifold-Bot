<?php
// Manifold Bot: a stand-in for the tetra98 gateway's verify call. MB_T98_STATE names a JSON
// file with authority => answer; an authority that is not in it is "not paid". Like a gateway
// that does not tie them together, it takes any order id with a paid authority.

$answers = json_decode((string) @file_get_contents((string) getenv('MB_T98_STATE')), true) ?: [];
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
file_put_contents(getenv('MB_T98_STATE') . '.log', json_encode($body) . "\n", FILE_APPEND);
header('Content-Type: application/json');
echo json_encode($answers[(string) ($body['authority'] ?? '')] ?? ['status' => -1]);
