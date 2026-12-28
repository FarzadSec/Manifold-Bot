<?php
chdir(__DIR__);
ini_set('error_log', 'error_log');
date_default_timezone_set('Asia/Tehran');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../botapi.php';
require_once __DIR__ . '/../panels.php';
require_once __DIR__ . '/../function.php';
$textbotlang = languagechange();
class ServiceMonitor
{
    private $Panel;
    private $pdo;
    private $setting;
    private $reportCron;
    private $text_Purchased_services;
    private $status_cron;
    const SECONDS_PER_DAY = 86400;
    private $textBotLang;

    public function __construct()
    {
        global $pdo;
        $this->pdo = $pdo;
        $this->Panel = new ManagePanel();
        $this->reportCron = config_get('topic', "reportcron");
        $this->setting = config_all('setting');
        $this->status_cron = json_decode($this->setting['cron_status'], true);
        $this->textBotLang = languagechange(dirname(__DIR__));
        $this->text_Purchased_services = $this->textBotLang['textbot']['purchasedServices'] ?? '';
    }

    public function RunNotifactions()
    {
        $invoices = $this->getActiveInvoices();
        if ($invoices == false)
            return;
        $stmtCron = $this->pdo->prepare("UPDATE invoice SET time_cron = ? WHERE id_invoice = ?");
        foreach ($invoices as $invoice) {
            // Manifold Bot: one cron run at a time per invoice, and only a service's current
            // invoice; warnings, the end of a service and its deletion: manifold/src/Retention.php
            // and Lifecycle.php, which replace the single warnings and removals below.
            $claim = ManifoldLifecycle::claim($invoice, 1600);
            if ($claim === null)
                continue;
            $stmtCron->execute([ManifoldClock::now(), $invoice['id_invoice']]);
            clearSelectCache('invoice');
            if (!ManifoldLifecycle::isCurrent($invoice))
                continue;
            $data = $this->processInvoice($invoice);
            if (!is_array($data)) {
                ManifoldLifecycle::readFailed($invoice);
                continue;
            }
            ManifoldRetention::check($data['invoice'], $data['user'], $data['userData'], (array) $this->status_cron, $this->setting);
            if (!ManifoldLifecycle::deletes()) {
                $data['invoice'] = select("invoice", "*", "id_invoice", $invoice['id_invoice'], "select", ['cache' => false]);
                if ($this->status_cron['remove'])
                    $this->shouldRemoveService($data['invoice'], $data['user'], $data['userData'], $invoice['username']);
                if ($this->status_cron['remove_volume'])
                    $this->shouldRemoveServiceـvolume($data['invoice'], $data['user'], $data['userData'], $invoice['username']);
            }
            if ($data['panel']['inboundstatus'] == "oninbounddisable" && $data['panel']['type'] == "marzban" && $data['panel']['version_panel'] != "1")
                $this->active_inbound_expire($data['invoice'], $data['userData'], $data['panel']);
        }
    }


    private function getActiveInvoices()
    {
        $time_hours = ManifoldClock::now() - 3600;
        // Manifold Bot: test accounts are left out whatever language they were taken in.
        $tests = ManifoldLifecycle::testNames();
        $testMarks = implode(',', array_fill(0, count($tests), '?'));
        $QUERY = "SELECT * FROM invoice WHERE (Status = 'active' OR Status = 'end_of_time' OR Status = 'end_of_volume' OR Status = 'sendedwarn' OR Status = 'send_on_hold') AND name_product NOT IN ($testMarks) AND (time_cron <= ? OR time_cron IS NULL) ORDER BY time_cron  LIMIT 30";
        $stmt = $this->pdo->prepare($QUERY);
        $stmt->execute(array_merge($tests, [$time_hours]));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function processInvoice($invoice)
    {
        $username = $invoice['username'];

        // Get panel information
        $panelInfo = select("marzban_panel", "*", "name_panel", $invoice['Service_location'], "select");
        if (!$panelInfo)
            return false;

        if ($panelInfo['status'] == "disabled")
            return false;
        // Get user information
        $user = select("user", "*", "id", $invoice['id_user'], "select");
        if ($user == false)
            return false;

        // Get username data from panel
        $userData = $this->Panel->DataUser($invoice['Service_location'], $username);
        if (!$userData || $userData['status'] == "Unsuccessful")
            return;
        return [
            'invoice' => $invoice,
            'panel' => $panelInfo,
            'user' => $user,
            'userData' => $userData
        ];
    }

    private function shouldRemoveService($invoice, $user, $userData, $username)
    {
        if (!in_array($userData['status'], ['limited', 'expired']))
            return false;
        if (empty($userData['expire']))
            return false;
        $timeService = $userData['expire'] - ManifoldClock::now();
        $daysRemaining = intval($timeService / 86400);
        $removalThreshold = intval("-" . $this->setting['removedayc']);
        $result = $daysRemaining <= $removalThreshold;
        $statusText = [
            'active' => $this->textBotLang['users']['status']['active'],
            'limited' => $this->textBotLang['users']['status']['limited'],
            'disabled' => $this->textBotLang['users']['status']['disabled'],
            'expired' => $this->textBotLang['users']['status']['expired'],
            'on_hold' => $this->textBotLang['users']['status']['on_hold'],
            'Unknown' => $this->textBotLang['users']['status']['unknown']
        ][$userData['status']];
        $remainingVolume = formatBytes($userData['data_limit'] - $userData['used_traffic']);
        if ($result) {
            update("invoice", "status", "removeTime", "username", $username);
            $this->Panel->RemoveUser($invoice['Service_location'], $username);
            $message = sprintf($this->textBotLang['users']['notify']['serviceDeleted'], $invoice['username']);
            $reportMessage = sprintf($this->textBotLang['users']['notify']['deleteInfo'], $invoice['username'], $statusText, $daysRemaining, $remainingVolume);
            $this->send_notifactions($invoice, $user, $message, 'deleted', $invoice['bottype']);
            ManifoldRetention::removed($invoice);
            $this->sendReportNotification($reportMessage);
        }
    }
    private function shouldRemoveServiceـvolume($invoice, $user, $userData, $username)
    {
        if (!in_array($userData['status'], ['limited', 'expired']))
            return false;
        $panel = select("marzban_panel", "*", "name_panel", $invoice['Service_location'], "select");
        if ($panel['type'] != "marzban")
            return;
        if ($userData['data_limit_reset'] != "no_reset")
            return;
        if ($userData['status'] == "Unsuccessful")
            return;
        if (in_array($userData['status'], ['Unknown', 'active', 'on_hold', 'disabled', 'expired']))
            return;
        if (empty($userData['online_at']) or $userData['online_at'] == null) {
            $timelastconect = 0;
        } else {
            $time = strtotime($userData['online_at']);
            $timelastconect = (ManifoldClock::now() - $time) / 86400;
        }
        if ($timelastconect == 0)
            return;
        $timeService = $userData['expire'] - ManifoldClock::now();
        $daysRemaining = intval($timeService / 86400);
        $removalThreshold = intval($this->setting['cronvolumere']);
        $result = $timelastconect >= $removalThreshold;
        $statusText = [
            'active' => $this->textBotLang['users']['status']['active'],
            'limited' => $this->textBotLang['users']['status']['limited'],
            'disabled' => $this->textBotLang['users']['status']['disabled'],
            'expired' => $this->textBotLang['users']['status']['expired'],
            'on_hold' => $this->textBotLang['users']['status']['on_hold'],
            'Unknown' => $this->textBotLang['users']['status']['unknown']
        ][$userData['status']];
        $remainingVolume = formatBytes($userData['data_limit'] - $userData['used_traffic']);
        if ($result) {
            update("invoice", "status", "removevolume", "username", $username);
            $this->Panel->RemoveUser($invoice['Service_location'], $username);
            $message = sprintf($this->textBotLang['users']['notify']['serviceDeleted2'], $username);
            $reportMessage = sprintf($this->textBotLang['users']['notify']['volumeDeleteInfo'], $username, $statusText, $daysRemaining, $remainingVolume, $userData['online_at']);
            $this->send_notifactions($invoice, $user, $message, 'deleted', $invoice['bottype']);
            ManifoldRetention::removed($invoice);
            $this->sendReportNotification($reportMessage);
        }
    }
    private function active_inbound_expire($invoice, $userData, $panel_info)
    {
        if ($invoice['uuid'] != null || $userData['data_limit_reset'] != "no_reset" || !in_array($userData['status'], ['expired', 'limited']))
            return;
        $inbound = explode("*", $panel_info['inbound_deactive']);
        $proxies = [];
        $proxies[$inbound[0]] = new stdClass();
        ;
        $inbounds[$inbound[0]][] = $inbound[1];
        $configs = array(
            "proxies" => $proxies,
            "inbounds" => $inbounds
        );
        $modify = $this->Panel->Modifyuser($invoice['username'], $panel_info['name_panel'], $configs);
        if (!empty($modify['status']))
            update("invoice", "uuid", json_encode($userData['uuid']), "id_invoice", $invoice['id_invoice']);
    }
    private function send_notifactions($invoice, $status_cron_user, $message, $keyboard_active, $bot_token)
    {
        if (is_array($status_cron_user)) {
            $status_cron_user = $status_cron_user['status_cron'] ?? 1;
        }
        if (intval($status_cron_user) == 0)
            return;
        $keyboard = $this->createExtendServiceKeyboard($invoice['id_invoice']);
        $keyboard = $keyboard_active ? $keyboard : null;
        // Manifold Bot: the "deleted" message carries a buy button.
        if ($keyboard_active === 'deleted') {
            $keyboard = ManifoldRetention::deletedKeyboard();
        }
        sendmessage($invoice['id_user'], $message, $keyboard, 'HTML', $bot_token);
    }

    public function createExtendServiceKeyboard($invoiceId)
    {
        return json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $this->textBotLang['keyboard']['renewService'], 'callback_data' => 'extend_' . $invoiceId],
                ],
            ]
        ]);
    }

    private function sendReportNotification($reportMessage)
    {
        if (empty($this->setting['Channel_Report']))
            return;


        telegram('sendmessage', [
            'chat_id' => $this->setting['Channel_Report'],
            'message_thread_id' => $this->reportCron,
            'text' => $reportMessage,
            'parse_mode' => "HTML"
        ]);
    }
}

// Execute the volume monitoring
// Manifold Bot: automatic deletion counts from its first run; the admin hears of it after the first pass.
ManifoldLifecycle::begin();
$volumeMonitor = new ServiceMonitor();
$volumeMonitor->RunNotifactions();
ManifoldLifecycle::reportStart();
// Manifold Bot: "come back" messages after a deletion.
ManifoldRetention::winback();