<?php

// Manifold Bot: advertising links (t.me/<bot>?start=ad_<code>) and how often they were used.
return [
    'create' => <<<SQL
        code varchar(20) NOT NULL PRIMARY KEY,
        title varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
        created_at INT(11) NOT NULL DEFAULT 0,
        starts INT(11) NOT NULL DEFAULT 0
        SQL,
];
