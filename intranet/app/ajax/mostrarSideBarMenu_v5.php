<?php
declare(strict_types=1);
// Fixed private compatibility alias; menu.php owns all the behavior.
$legacyMenuEndpoint = 'mostrarSideBarMenu_v5.php';
$legacyMenuAction = 'nav';
$_GET['variant'] = 'v5'; // Force Bootstrap 5 rendering for this legacy alias.
require __DIR__ . '/menu.php';
