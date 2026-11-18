<?php

// Manifold Bot: payment gateways the admin defines (manifold/src/Gateways.php).
return [
    'create' => <<<SQL
        id INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        instructions TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
        media_type varchar(10) NOT NULL DEFAULT 'none',
        media_id varchar(300) NOT NULL DEFAULT '',
        min_amount BIGINT NOT NULL DEFAULT 0,
        max_amount BIGINT NOT NULL DEFAULT 0,
        cashback INT(4) NOT NULL DEFAULT 0,
        min_pay INT(6) NOT NULL DEFAULT 0,
        min_days INT(6) NOT NULL DEFAULT 0,
        enabled TINYINT(1) NOT NULL DEFAULT 0,
        sort INT(6) NOT NULL DEFAULT 0,
        created_at INT(11) NOT NULL DEFAULT 0
        SQL,
];
