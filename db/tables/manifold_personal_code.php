<?php

// Manifold Bot: discount codes made for one person (test follow-up, win-back). The code
// itself is a row of discountsell; this table says whose it is.
return [
    'create' => <<<SQL
        code varchar(50) NOT NULL PRIMARY KEY,
        id_user varchar(200) NOT NULL,
        reason varchar(30) NOT NULL DEFAULT '',
        pct INT(4) NOT NULL DEFAULT 0,
        created_at INT(11) NOT NULL DEFAULT 0,
        expires_at INT(11) NOT NULL DEFAULT 0,
        KEY user_reason (id_user(100), reason)
        SQL,
];
