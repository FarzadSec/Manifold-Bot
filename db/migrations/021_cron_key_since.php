<?php

// Manifold Bot: when the cron key (P2-04) arrived here. A host whose cron fetches run.php without
// it stops running jobs from then on; ManifoldCronNotice tells the admin once. Stored once.
return static function (PDO $pdo, Schema $schema): void {
    if ($schema->tableExists('config')) {
        $pdo->prepare("INSERT IGNORE INTO config (scope, name, value) VALUES ('cron', 'key_since', ?)")->execute([(string) time()]);
    }
};
