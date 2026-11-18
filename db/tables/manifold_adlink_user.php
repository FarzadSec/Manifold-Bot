<?php

// Manifold Bot: which advertising link brought a new user.
return [
    'create' => <<<SQL
        id_user varchar(200) NOT NULL PRIMARY KEY,
        code varchar(20) NOT NULL,
        joined_at INT(11) NOT NULL DEFAULT 0,
        KEY code_idx (code)
        SQL,
];
