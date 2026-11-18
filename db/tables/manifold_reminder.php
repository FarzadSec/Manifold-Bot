<?php

// Manifold Bot: what the reminder engine has told a customer about one service in its
// current period (the volume and expiry the panel reports), so each reminder goes once
// and a renewal starts the count again; after a deletion, the "come back" messages; and
// (kind "test") the follow-ups after a test account ends.
return [
    'create' => <<<SQL
        id_invoice varchar(200) NOT NULL PRIMARY KEY,
        id_user varchar(200) NOT NULL,
        kind varchar(20) NOT NULL DEFAULT 'service',
        period_limit BIGINT NOT NULL DEFAULT 0,
        period_expire BIGINT NOT NULL DEFAULT 0,
        sent TEXT NULL,
        ended_at INT(11) NOT NULL DEFAULT 0,
        removed_at INT(11) NOT NULL DEFAULT 0,
        winback TEXT NULL,
        done TINYINT(1) NOT NULL DEFAULT 0,
        updated_at INT(11) NOT NULL DEFAULT 0,
        KEY user_idx (id_user(100)),
        KEY winback_idx (removed_at, done)
        SQL,
    'columns' => [
        ['kind', 'service', "VARCHAR(20) NOT NULL DEFAULT 'service'"],
    ],
];
