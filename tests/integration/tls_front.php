<?php
// Manifold Bot: puts TLS in front of a plain test server, for the certificate tests.
// php tls_front.php LISTEN_PORT BACKEND_PORT PEM_FILE
// The certificate and key are read from PEM_FILE for every connection, so a test changes the
// panel's certificate by writing that file.

[, $listen, $backend, $pem] = $argv;
$server = stream_socket_server("tcp://127.0.0.1:$listen", $errno, $errstr) ?: exit("listen: $errstr\n");
while (true) {
    $client = @stream_socket_accept($server, -1);
    if (!$client) {
        continue;
    }
    stream_set_timeout($client, 5);
    stream_context_set_option($client, ['ssl' => ['local_cert' => $pem, 'verify_peer' => false]]);
    if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
        fclose($client);
        continue;
    }
    $target = @stream_socket_client("tcp://127.0.0.1:$backend", $errno, $errstr, 5);
    stream_set_blocking($client, false);
    if ($target) {
        stream_set_blocking($target, false);
    }
    $until = time() + 30;
    while ($target && time() < $until) {
        $read = [$client, $target];
        $write = $except = null;
        if (!stream_select($read, $write, $except, 1)) {
            continue;
        }
        $data = fread($client, 65536);
        if (is_string($data) && $data !== '') {
            fwrite($target, $data);
        } elseif (feof($client)) {
            break;
        }
        $data = fread($target, 65536);
        if (is_string($data) && $data !== '') {
            stream_set_blocking($client, true);
            fwrite($client, $data);
            stream_set_blocking($client, false);
        } elseif (feof($target)) {
            break;
        }
    }
    if ($target) {
        fclose($target);
    }
    fclose($client);
}
