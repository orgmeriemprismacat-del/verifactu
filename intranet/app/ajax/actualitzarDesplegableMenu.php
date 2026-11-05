<?php
declare(strict_types=1);
// Fixed private compatibility alias; menu.php owns all the behavior.
$legacyMenuEndpoint = 'actualitzarDesplegableMenu.php';
$legacyMenuAction = 'save_state';
require __DIR__ . '/menu.php';
