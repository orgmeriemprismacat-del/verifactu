<?php

declare(strict_types=1);

// Scope is selected by this server entrypoint, never by request data.
define('UC049_MAIL_SCOPE', 'CONFIRMED_FISCAL_CONTACT');
require __DIR__ . '/uc049-status-dev.php';
