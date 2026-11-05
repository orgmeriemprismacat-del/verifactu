<?php
declare(strict_types=1);
// Fixed private compatibility alias; menu.php owns all the behavior.
$legacyMenuEndpoint = 'mostrarSideBarMenu_v5.php';
$legacyMenuAction = 'nav';
require __DIR__ . '/menu.php';
