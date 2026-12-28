<?php
// Manifold Bot: broadcasts reach the right people and are previewed before they go.
// Included from manifold/admin.php (admin.php's scope, administrators only), before
// admin.php's own broadcast steps:
//
// - the audience list gains "live service", "stopped renewing", "tested but never bought"
//   and "never connected", and "customers" no longer counts test-only users;
// - after the text is typed the admin sees the message exactly as it will arrive (with
//   its button) and the number of people it will reach, then confirms or cancels;
// - the confirmed broadcast is queued for cronbot/sendmessage.php as upstream does.
//
// Returns true when it handled the update.

if (!isset($adminrulecheck) || ($adminrulecheck['rule'] ?? '') !== 'administrator') {
    return false;
}

$mbTypes = ['sendmessage', 'forwardmessage', 'xdaynotmessage'];

$mbButtons = function (string $btn) use ($textbotlang): ?string {
    $map = [
        'buy' => [$textbotlang['textbot']['sell'] ?? 'buy', 'buy'],
        'start' => [$textbotlang['keyboard']['start'] ?? 'start', 'start'],
        'usertestbtn' => [$textbotlang['textbot']['userTest'] ?? 'test', 'usertestbtn'],
        'helpbtn' => [$textbotlang['textbot']['help'] ?? 'help', 'helpbtn'],
        'affiliatesbtn' => [$textbotlang['textbot']['affiliates'] ?? 'affiliates', 'affiliatesbtn'],
        'addbalance' => [$textbotlang['textbot']['addBalance'] ?? 'wallet', 'Add_Balance'],
    ];
    if (!isset($map[$btn])) {
        return null;
    }
    return json_encode(['inline_keyboard' => [[['text' => $map[$btn][0], 'callback_data' => $map[$btn][1]]]]], JSON_UNESCAPED_UNICODE);
};

$mbSegmentLabel = function (string $segment) use ($textbotlang): string {
    $upstream = [
        'all' => $textbotlang['Admin']['messageBulk']['targetAllUsers'] ?? 'all',
        'customer' => ManifoldGrowth::t('segCustomer'),
        'nonecustomer' => $textbotlang['Admin']['messageBulk']['targetNoPurchase'] ?? 'nonecustomer',
    ];
    return $upstream[$segment] ?? ManifoldGrowth::t('seg_' . $segment);
};

$mbRecipients = function (array $data): array {
    $panel = null;
    if (($data['typeusermessage'] ?? '') === 'customer' && ($data['selectpanel'] ?? 'all') !== 'all') {
        $row = select('marzban_panel', '*', 'code_panel', $data['selectpanel'], 'select');
        $panel = is_array($row) ? (string) $row['name_panel'] : '';
    }
    $idle = ($data['typeservice'] ?? '') === 'xdaynotmessage' ? max(0, intval($data['daynoyuse'] ?? 0)) : 0;
    return ManifoldAudience::ids((string) ($data['typeusermessage'] ?? 'all'), (string) ($data['agent'] ?? 'all'), $panel, $idle);
};

// The audience list, with the new segments.
if (is_string($datain) && preg_match('/^typeservice-(\w+)$/', $datain, $mbm) && in_array($mbm[1], $mbTypes, true)) {
    savedata('clear', 'typeservice', $mbm[1]);
    $rows = [
        [['text' => $textbotlang['keyboard']['allUsers'], 'callback_data' => 'typeusermessage-all']],
        [['text' => ManifoldGrowth::t('segCustomer'), 'callback_data' => 'typeusermessage-customer']],
        [['text' => ManifoldGrowth::t('seg_active'), 'callback_data' => 'typeusermessage-active'], ['text' => ManifoldGrowth::t('seg_lapsed'), 'callback_data' => 'typeusermessage-lapsed']],
        [['text' => ManifoldGrowth::t('seg_testonly'), 'callback_data' => 'typeusermessage-testonly'], ['text' => ManifoldGrowth::t('seg_neverused'), 'callback_data' => 'typeusermessage-neverused']],
        [['text' => $textbotlang['keyboard']['usersNotBought'], 'callback_data' => 'typeusermessage-nonecustomer']],
        [['text' => $textbotlang['keyboard']['backToPrev'], 'callback_data' => 'systemsms']],
    ];
    Editmessagetext($from_id, $message_id, ManifoldGrowth::t('segAsk'), json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE));
    return true;
}

// The typed message: saved as upstream does, then previewed with its audience size.
if (($user['step'] ?? '') === 'gettextSystemMessage') {
    $data = json_decode((string) $user['Processing_value'], true);
    if (!is_array($data) || !in_array($data['typeservice'] ?? '', $mbTypes, true)) {
        return false;
    }
    if ($data['typeservice'] === 'forwardmessage') {
        savedata('save', 'message', $message_id);
    } elseif ($text) {
        savedata('save', 'message', $text);
    } else {
        sendmessage($from_id, $textbotlang['Admin']['messageBulk'][$data['typeservice'] === 'xdaynotmessage' ? 'textOnlyInactive' : 'textOnlyBroadcast'], $backadmin, 'HTML');
        return true;
    }
    $data = json_decode((string) select('user', 'Processing_value', 'id', $from_id, 'select', ['cache' => false])['Processing_value'], true);
    step('home', $from_id);
    if ($data['typeservice'] !== 'forwardmessage') {
        sendmessage($from_id, ManifoldGrowth::t('previewHead'), $keyboardadmin, 'HTML');
        $preview = sendmessage($from_id, (string) $data['message'], $mbButtons((string) ($data['btntypemessage'] ?? 'none')), 'HTML');
        if (empty($preview['ok'])) {
            sendmessage($from_id, ManifoldGrowth::t('previewBroken', ['{msg}' => htmlspecialchars((string) ($preview['description'] ?? ''), ENT_NOQUOTES)]), null, 'HTML');
            return true;
        }
    } else {
        sendmessage($from_id, ManifoldGrowth::t('previewForward'), $keyboardadmin, 'HTML');
    }
    $count = count($mbRecipients($data));
    $typeLabel = [
        'xdaynotmessage' => $textbotlang['Admin']['messageBulk']['targetInactiveUsers'] ?? '',
        'sendmessage' => $textbotlang['keyboard']['broadcastSend'] ?? '',
        'forwardmessage' => $textbotlang['keyboard']['broadcastForward'] ?? '',
    ][$data['typeservice']];
    $summary = ManifoldGrowth::t('previewSummary', [
        '{type}' => $typeLabel,
        '{segment}' => $mbSegmentLabel((string) ($data['typeusermessage'] ?? 'all')),
        '{group}' => ($data['agent'] ?? 'all') === 'all' ? ManifoldGrowth::t('groupAll') : htmlspecialchars((string) $data['agent']),
        '{count}' => number_format($count),
        '{pin}' => ($data['typepinmessage'] ?? 'no') === 'yes' ? ManifoldGrowth::t('on') : ManifoldGrowth::t('off'),
    ]);
    if ($data['typeservice'] === 'xdaynotmessage') {
        $summary .= "\n" . ManifoldGrowth::t('previewIdle', ['{days}' => intval($data['daynoyuse'] ?? 0)]);
    }
    $kb = $count > 0
        ? [[['text' => $textbotlang['keyboard']['confirmAndStart'], 'callback_data' => 'startaction']], [['text' => ManifoldGrowth::t('btnCancel'), 'callback_data' => 'mgb:cancel']]]
        : [[['text' => ManifoldGrowth::t('btnCancel'), 'callback_data' => 'mgb:cancel']]];
    sendmessage($from_id, $summary . ($count > 0 ? '' : "\n\n" . ManifoldGrowth::t('previewNobody')), json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE), 'HTML');
    return true;
}

if ($datain === 'mgb:cancel') {
    savedata('clear', 'typeservice', '');
    deletemessage($from_id, $message_id);
    sendmessage($from_id, $textbotlang['Admin']['messageBulk']['canceled'], $keyboardadmin, 'HTML');
    return true;
}

// Starting: the recipients are worked out here for every segment, so they match the count.
if ($datain === 'startaction') {
    $data = json_decode((string) $user['Processing_value'], true);
    if (!is_array($data) || !in_array($data['typeservice'] ?? '', $mbTypes, true) || !isset($data['message'])) {
        return false;
    }
    if (is_file('cronbot/info.json') && is_file('cronbot/users.json')) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id ?? '', 'text' => ManifoldGrowth::t('broadcastBusy'), 'show_alert' => true]);
        return true;
    }
    $ids = $mbRecipients($data);
    $cancel = json_encode(['inline_keyboard' => [[['text' => $textbotlang['keyboard']['cancelOperation'], 'callback_data' => 'cancel_sendmessage']]]]);
    $sent = Editmessagetext($from_id, $message_id, $textbotlang['Admin']['messageBulk']['started'], $cancel);
    $info = [
        'id_admin' => $from_id,
        'type' => $data['typeservice'],
        'id_message' => $sent['result']['message_id'] ?? $message_id,
        'message' => $data['message'],
        'pingmessage' => $data['typepinmessage'] ?? 'no',
    ];
    if ($data['typeservice'] !== 'forwardmessage') {
        $info['btnmessage'] = $data['btntypemessage'] ?? 'none';
    }
    file_put_contents('cronbot/users.json', json_encode($ids));
    file_put_contents('cronbot/info.json', json_encode($info, JSON_UNESCAPED_UNICODE));
    return true;
}

return false;
