<?php

// Manifold Bot: panels that are here when the certificate check arrives keep working; their
// own certificates are saved on the first connection (manifold/src/Tls.php). Runs once.
return static function (PDO $pdo, Schema $schema): void {
    if ($schema->tableExists('config') && $schema->tableExists('marzban_panel')) {
        ManifoldTls::startGrace();
    }
};
