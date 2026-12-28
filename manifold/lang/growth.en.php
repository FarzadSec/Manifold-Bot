<?php
// Manifold Bot: English texts of the sales-growth features. Merged into
// manifold/lang/en.php under manifold.growth.

return [
    'textbot' => [
        'mfDeleteSoon' => "⚠️ <b>Your service will be deleted tomorrow</b>\n\nService <code>{service}</code> has ended and has not been renewed.\nIf you do not renew it within 24 hours, it is deleted completely, and after that you need to buy a new service to continue.",
    ],
    'bottext' => [
        'items' => [
            9001 => ['label' => 'Message: deletion warning for an unrenewed service', 'key' => 'textbot.mfDeleteSoon'],
        ],
    ],
    'keyboard' => [
        'mgCenter' => '🚀 Growth centre',
    ],
    'manifold' => [
        'growth' => [
            'remVolume' => "⏳ <b>Your data is running low</b>\n\nService <code>{service}</code> has only <b>{left}</b> left.\nRenew now so your connection is not cut.",
            'remDays' => "⏳ <b>Your service ends soon</b>\n\nService <code>{service}</code> is valid for <b>{days} more day(s)</b>.\nRenew in time and you stay connected.",
            'remHours' => "⏰ <b>Today is the last day of your service</b>\n\nService <code>{service}</code> ends in less than <b>{hours} hour(s)</b>.\nRenew it now.",
            'endTime' => "🔴 <b>Your service has expired</b>\n\nService <code>{service}</code> is now off.\nRenew it and you are back online right away; your link and settings stay the same.",
            'endVolume' => "🔴 <b>Your data is used up</b>\n\nService <code>{service}</code> is now off.\nRenew it and you are back online right away; your link and settings stay the same.",
            'endAgain' => "🔔 <b>Your service is still off</b>\n\nService <code>{service}</code> has not been renewed and will be deleted soon.\nIf you still need it, renew it with one tap.",
            'winback' => "👋 Hello {name}\n\nYou have had no active service for a while and we miss you.\nWhenever you like, get back online in under a minute with the button below.",
            'btnRenew' => '♻️ Renew this service',
            'btnBuyNew' => '🛒 Buy a new service',
            'endDeleteNote' => "\n\n🗓 If it is not renewed within {days} days of the end, it is deleted completely.",
            'delReport' => "🗑 <b>Unrenewed service deleted</b>\n\nService: <code>{service}</code>\nUser: <code>{user}</code>\nPanel: {panel}",
            'delFailReport' => "⚠️ <b>Automatic deletion failed</b>\n\nService: <code>{service}</code>\nPanel: {panel}\nError: <code>{error}</code>\n\nThe next cron run tries again; the customer keeps the service until then.",
            'delStartReport' => "🗑 <b>Automatic deletion of unrenewed services is on</b>\n\n<b>{count}</b> services the bot sold have ended and were not renewed. Their time counts from this update: the end message, the deletion warning {warn} day(s) later, and complete deletion from the panel {days} days later unless renewed.\n\n🗓 First deletions from about: <b>{date}</b>{muted}\n\nTo switch it off: {path}",
            'delStartMuted' => "\n🔕 {muted} of them belong to customers whose messages you turned off: they get no message but are deleted on schedule.",
            'btnDelSetting' => '⚙️ Automatic deletion settings',

            'codeLine' => "🎁 Your personal discount code: <code>{code}</code>\n<b>{pct}%</b> off, for you only, until <b>{until}</b>",
            'codeNotYours' => '⛔️ This discount code is personal and not for your account.',
            'codeExpired' => '⌛️ This discount code has expired.',

            'adminBtn' => '🚀 Growth centre',
            'adminTitle' => "🚀 <b>Growth centre</b>\n\nOpen a section to set it up. Everything is switched on and off from here.",
            'pageSaved' => '✅ Saved',
            'askValue' => "✍️ Send the new value of “{label}”.\n\n{hint}\n\nCurrent value: <code>{value}</code>",
            'badValue' => '⛔️ That value is not valid. Send it again.',
            'btnBack' => '🔙 Back',
            'on' => '✅ On',
            'off' => '⬜️ Off',
            'empty' => '—',

            'page_rem' => '⏰ Reminders, end of service and win-back',
            'page_test' => '🎁 Test account follow-up',
            'page_ref' => '👥 Referrals and commission',
            'page_cash' => '💸 Tiered renewal cashback',
            'page_outage' => '🛠 Automatic outage compensation',

            'f_rem_on' => 'Multi-step reminders',
            'h_rem_on' => 'The main warning (the time and volume cron values in the cron settings) always goes once. This adds the extra reminders below, the end-of-service message and the "not connected yet" help.',
            'f_rem_volume' => 'Data reminders (GB)',
            'h_rem_volume' => 'Extra reminders besides the main volume warning. Comma separated. Example: <code>1,0.5</code>.',
            'f_rem_days' => 'Time reminders (days)',
            'h_rem_days' => 'Extra reminders besides the main time warning. Comma separated. Example: <code>1,0.25</code> (0.25 = six hours).',
            'f_end_on' => 'End-of-service message with renew button',
            'h_end_on' => 'Sent the moment data or time runs out.',
            'f_end_again' => 'Reminder after the end (hours)',
            'h_end_again' => 'Hours after the end, while not renewed. Example: <code>24,72</code>. Empty = none. With automatic deletion on, only those before the deletion warning are sent.',
            'f_del_on' => 'Delete services that were not renewed',
            'h_del_on' => 'Only services the bot (or a reseller bot) sold; clients made by hand on the panel and test accounts are never touched. The customer is warned one day before. When on, the bot\'s own delete crons step aside.',
            'f_del_days' => 'Delete this many days after the end',
            'h_del_days' => 'Days after the time or volume ran out before an unrenewed service is deleted from the panel and from the customer\'s services. The warning goes a day earlier. At least 1.',
            'f_del_buy' => 'Buy button on the deletion message',
            'h_del_buy' => 'The "service deleted" message carries a buy button.',
            'f_winback_days' => 'Win-back after deletion (days)',
            'h_winback_days' => 'Days after a deletion, while the customer has no service. Example: <code>3,10</code>. Empty = none.',
            'f_winback_pct' => 'Personal discount in win-back (%)',
            'h_winback_pct' => 'Each person gets their own code. 0 = no code.',
            'f_winback_hours' => 'Win-back code validity (hours)',
            'h_winback_hours' => 'Each code is valid this long from the moment it is sent.',
        ],
    ],
];
