<?php

return [
    'create' => <<<SQL
        id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code varchar(2000) NULL,
        id_user varchar(200) NULL,
        scope varchar(10) NULL
        SQL,
    'columns' => [
        // Manifold Bot: which kind of code a use is of, 'gift' (discount) or 'sell' (discountsell);
        // NULL for uses recorded before, which count for both (P2-06).
        ['scope', null, 'VARCHAR(10) NULL'],
    ],
];
