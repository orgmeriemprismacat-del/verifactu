<?php

declare(strict_types=1);

/**
 * Backward-compatible UC009 Comvive launcher test entrypoint.
 *
 * The launcher now dispatches four environments; its original DEV-only
 * fixture would fail before configuration because the production-safe
 * selector intentionally requires a private runtime environment.
 * The replacement suite also tests the unchanged DEV delegation and CLI
 * no-argument contract, with mocked transport and NO external I/O.
 */
require __DIR__ . '/run-aeat-comvive-multi-env-launcher-no-db.php';
