<?php
declare(strict_types=1);
/**
 * Preserve the command introduced by concurrent commit b14d89297. The compiler
 * prototype is superseded; exercise the single canonical real-source suite.
 * No HTTP, MySQL, SMTP or transaction is executed by that suite.
 */
require __DIR__ . '/public-runtime-paths-no-db.php';
