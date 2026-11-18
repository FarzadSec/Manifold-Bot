<?php
// Manifold Bot: English texts of the sales-growth features. Merged into
// manifold/lang/en.php under manifold.growth.

return [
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
            'h_rem_on' => 'Reminds in several steps instead of one warning.',
            'f_rem_volume' => 'Data reminders (GB)',
            'h_rem_volume' => 'Comma separated. Example: <code>3,1,0.5</code>.',
            'f_rem_days' => 'Time reminders (days)',
            'h_rem_days' => 'Comma separated. Example: <code>3,1,0.25</code> (0.25 = six hours).',
            'f_end_on' => 'End-of-service message with renew button',
            'h_end_on' => 'Sent the moment data or time runs out.',
            'f_end_again' => 'Reminder after the end (hours)',
            'h_end_again' => 'Hours after the end, while not renewed. Example: <code>24,72</code>. Empty = none.',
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
