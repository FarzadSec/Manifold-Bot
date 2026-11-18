<?php

// Manifold Bot: which custom gateway a payment (payment_report.id_order) came from.
return [
    'create' => <<<SQL
        id_order varchar(80) NOT NULL PRIMARY KEY,
        gateway_id INT(10) UNSIGNED NOT NULL,
        created_at INT(11) NOT NULL DEFAULT 0
        SQL,
];
