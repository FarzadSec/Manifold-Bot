<?php

// Manifold Bot: a service name belongs to one invoice (P1-03). Where an older database holds a
// name twice, every row but one is marked shared so the unique index can be built; all are kept.
return static function (PDO $pdo, Schema $schema): void {
    if (!$schema->hasColumn('invoice', 'username_shared')) {
        return;
    }
    $marked = $pdo->exec(
        "UPDATE invoice dup_row
         JOIN (
             SELECT username, MIN(id_invoice) AS keep_id
             FROM invoice
             WHERE username_shared = 0 AND username <> ''
             GROUP BY username
             HAVING COUNT(*) > 1
         ) keep_row
         ON dup_row.username = keep_row.username
         AND dup_row.username_shared = 0
         AND dup_row.id_invoice <> keep_row.keep_id
         SET dup_row.username_shared = 1"
    );
    if ($marked) {
        error_log("[db:migration:invoice_username_unique] marked $marked invoices of names held twice");
    }
};
