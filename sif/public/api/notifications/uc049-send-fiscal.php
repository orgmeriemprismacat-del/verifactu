<?php
declare(strict_types=1);

// This fixed route cannot select an arbitrary recipient or notification type.
define('UC049_MAIL_SCOPE', 'CONFIRMED_FISCAL_CONTACT');
require __DIR__ . '/uc049-send-dev.php';
