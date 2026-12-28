<?php

// Manifold Bot: uses recorded before codes had a scope get the one their code clearly has;
// a code that is both a gift code and a sell discount, or neither now, stays NULL (P2-06).
return static function (PDO $pdo, Schema $schema): void {
    if (!$schema->hasColumn('giftcodeconsumed', 'scope') || !$schema->tableExists('discount') || !$schema->tableExists('discountsell')) {
        return;
    }
    $pdo->exec("UPDATE giftcodeconsumed SET scope = 'sell' WHERE scope IS NULL
        AND code IN (SELECT codeDiscount FROM discountsell) AND code NOT IN (SELECT code FROM discount WHERE code IS NOT NULL)");
    $pdo->exec("UPDATE giftcodeconsumed SET scope = 'gift' WHERE scope IS NULL
        AND code IN (SELECT code FROM discount) AND code NOT IN (SELECT codeDiscount FROM discountsell)");
};
