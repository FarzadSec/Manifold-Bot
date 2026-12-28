<?php

// Manifold Bot: ids asked for at /sub/ that no service has, per address, for an hour
// (manifold/src/SubAddress.php).
return [
    'create' => <<<SQL
        address VARCHAR(64) NOT NULL,
        guess VARCHAR(64) NOT NULL,
        at INT UNSIGNED NOT NULL,
        PRIMARY KEY (address, guess),
        KEY idx_sub_guess_at (at)
        SQL,
];
