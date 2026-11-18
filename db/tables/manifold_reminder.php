<?php

// Manifold Bot: what the reminder engine has told a customer about one service in its
// current period (the volume and expiry the panel reports), so each reminder goes once
// and a renewal starts the count again; and, after a deletion, the "come back" messages.
return [
    'create' => <<<SQL
        id_invoice varchar(200) NOT NULL PRIMARY KEY,
        id_user varchar(200) NOT NULL,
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
];
