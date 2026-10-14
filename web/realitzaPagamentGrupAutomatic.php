<?php
declare(strict_types=1);

/**
 * GROUP callback for orders created before the SIF cutover.
 * New Redsys intents must callback through SIF, not through WEB legacy.
 */
require_once __DIR__ . '/inc/LegacyRedsysCallbackHandler.php';
LegacyRedsysCallbackHandler::run('GROUP_PACK');
