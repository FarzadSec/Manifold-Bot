<?php
// Manifold Bot: watches the panels and compensates their services after an outage
// (manifold/src/Outage.php). Run by cronbot/run.php every five minutes.
chdir(__DIR__);
ini_set('error_log', 'error_log');
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../botapi.php';
require_once __DIR__ . '/../panels.php';
require_once __DIR__ . '/../function.php';
$textbotlang = languagechange();

ManifoldOutage::run();
