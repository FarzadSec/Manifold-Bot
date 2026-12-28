<?php
// P1-01: a support ticket is answered only by its department's support account or an admin, and
// a customer answers only their own ticket. Before, anyone holding the button (or its tracking
// id in their step) answered or closed another customer's ticket as "message from support".
require __DIR__ . '/harness.php';

mb_setup();
mb_admin_ready();
mb_setting('roll_Status', 'rolleoff');

$owner = 5001;
$other = 5002;
$support = 5100;
foreach ([$owner, $other, $support] as $uid) {
    mb_text($uid, '/start');
}
mb_q("INSERT INTO departman (idsupport, name_departman) VALUES (?, 'فروش')", [(string) $support]);
$dep = mb_one('SELECT id FROM departman WHERE idsupport = ?', [(string) $support]);

mb_cb($owner, 'departman_' . $dep);
$calls = mb_text($owner, 'سرویسم وصل نمی‌شود');
$ticket = mb_one('SELECT Tracking FROM support_message WHERE iduser = ?', [(string) $owner]);
mb_check('the ticket reaches its department with an answer button', mb_has_button($calls, 'Responsesupport_' . $ticket, $support), json_encode(mb_buttons($calls)));

// Another customer presses the department's button (a forwarded ticket, a crafted callback).
$calls = mb_cb($other, 'Responsesupport_' . $ticket);
$calls = array_merge($calls, mb_text($other, 'این پیام از پشتیبانی نیست'));
mb_check('another customer cannot answer the ticket', mb_texts($calls, $owner) === [], json_encode(mb_texts($calls, $owner), JSON_UNESCAPED_UNICODE));
mb_check('the ticket stays unanswered', mb_one('SELECT status FROM support_message WHERE Tracking = ?', [$ticket]) === 'Unseen');

// The step alone (Processing_value left by another flow) does not answer it either.
mb_q("UPDATE user SET step = 'getextsupport', Processing_value = ? WHERE id = ?", [$ticket, $other]);
$calls = mb_text($other, 'از طریق مرحله');
mb_check('a stale step does not answer a ticket of another department', mb_texts($calls, $owner) === [] && mb_one('SELECT status FROM support_message WHERE Tracking = ?', [$ticket]) === 'Unseen');

// The department's support answers.
mb_cb($support, 'Responsesupport_' . $ticket);
$calls = mb_text($support, 'لطفاً برنامه را به‌روز کنید');
mb_check("the department's support answers the customer", mb_contains(mb_texts($calls, $owner), 'لطفاً برنامه را به‌روز کنید'), json_encode(mb_texts($calls), JSON_UNESCAPED_UNICODE));
mb_check('the customer can reply to the answer', mb_has_button($calls, 'Responsesusera_' . $ticket, $owner));

// Another customer cannot reply in the ticket owner's name.
$before = (int) mb_one('SELECT COUNT(*) FROM support_message');
$calls = mb_cb($other, 'Responsesusera_' . $ticket);
$calls = array_merge($calls, mb_text($other, 'به نام صاحب تیکت'));
mb_check("another customer cannot reply in the owner's ticket", mb_texts($calls, $support) === [] && (int) mb_one('SELECT COUNT(*) FROM support_message') === $before, json_encode(mb_texts($calls), JSON_UNESCAPED_UNICODE));
mb_q("UPDATE user SET step = 'getextuserfors', Processing_value = ? WHERE id = ?", [$ticket, $other]);
$calls = mb_text($other, 'از طریق مرحله');
mb_check("a stale step does not reply in the owner's ticket", mb_texts($calls, $support) === [] && (int) mb_one('SELECT COUNT(*) FROM support_message') === $before);

// The owner replies, and an admin may answer that reply too.
mb_cb($owner, 'Responsesusera_' . $ticket);
$calls = mb_text($owner, 'باز هم وصل نشد');
mb_check('the owner replies to the support', mb_contains(mb_texts($calls, $support), 'باز هم وصل نشد'));
$reply = mb_one("SELECT Tracking FROM support_message WHERE iduser = ? AND status = 'Customerresponse'", [(string) $owner]);
mb_cb(MB_ADMIN, 'Responsesupport_' . $reply);
$calls = mb_text(MB_ADMIN, 'پاسخ مدیر');
mb_check('an admin may answer a ticket', mb_contains(mb_texts($calls, $owner), 'پاسخ مدیر'), json_encode(mb_texts($calls), JSON_UNESCAPED_UNICODE));

mb_done();
