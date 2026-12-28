<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../request.php';
// Manifold Bot: ids are encoded where they go into an address (P1-06).
#-----------------------------#
function getdatauser($username, $location)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $url = $marzban_list_get['url_panel'] . '/api/v2/admin/user/';
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_TIMEOUT_MS, ($GLOBALS['request_exec_timeout'] ?? null) ?: 4000);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $headers = array(
        'Authorization: Basic ' . base64_encode("{$marzban_list_get['secret_code']}:")
    );
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $output = ManifoldTls::exec($ch, $url, $headers);
    $data_useer = json_decode($output, true);
    if (isset($data_useer['message']))
        return $data_useer;
    if (!isset($data_useer) || count($data_useer) == 0)
        return [];
    foreach ($data_useer as $data) {
        if (!isset($data['name']))
            continue;
        if ($data['name'] == $username) {
            return $data;
        }
    }
    return null;
}
function serverstatus($location)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $url = $marzban_list_get['url_panel'] . '/api/v2/admin/server_status/';
    $headers = array(
        'Authorization: Basic ' . base64_encode("{$marzban_list_get['secret_code']}:")
    );
    $req = new CurlRequest($url);
    $req->setHeaders($headers);
    $response = $req->get();
    return $response;
}
// #-----------------------------#
function adduserhi($location, array $data)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $url = $marzban_list_get['url_panel'] . '/api/v2/admin/user/';
    $payload = json_encode($data, true);
    $headers = array(
        'Accept: application/json',
        'Content-Type: application/json',
        'Hiddify-API-Key: ' . $marzban_list_get['secret_code']
    );
    $req = new CurlRequest($url);
    $req->setHeaders($headers);
    $response = $req->post($payload);
    return $response;
}
// #-----------------------------#
function updateuserhi($username, $location, array $data)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $paneldata = getdatauser($username, $location);
    if (!is_array($paneldata) || empty($paneldata['uuid'])) {
        return ['status' => null, 'body' => null, 'error' => 'user not found on panel'];
    }
    $url = $marzban_list_get['url_panel'] . '/api/v2/admin/user/' . rawurlencode($paneldata['uuid']) . "/";
    $payload = json_encode($data, true);
    $headers = array(
        'Accept: application/json',
        'Content-Type: application/json',
        'Hiddify-API-Key: ' . $marzban_list_get['secret_code']
    );
    $req = new CurlRequest($url);
    $req->setHeaders($headers);
    $response = $req->PATCH($payload);
    return $response;
}
//----------------------------------
function removeuserhi($location, $uuid)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $url = $marzban_list_get['url_panel'] . '/api/v2/admin/user/' . rawurlencode($uuid) . '/';
    $headers = array(
        'Accept: application/json',
        'Content-Type: application/json',
        'Hiddify-API-Key: ' . $marzban_list_get['secret_code']
    );
    $req = new CurlRequest($url);
    $req->setHeaders($headers);
    $response = $req->delete();
    return $response;
}
