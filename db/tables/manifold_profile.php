<?php

// Manifold Bot: what a Manifold panel hands out by default, and what a product changes.
// scope is 'panel' (ref = code_panel) or 'product' (ref = code_product); settings is JSON
// read by ManifoldProfile.
return [
    'create' => <<<SQL
        id INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        scope varchar(20) NOT NULL,
        ref varchar(200) NOT NULL,
        settings TEXT NOT NULL,
        updated_at INT(11) NOT NULL DEFAULT 0,
        UNIQUE KEY scope_ref (scope, ref)
        SQL,
];
