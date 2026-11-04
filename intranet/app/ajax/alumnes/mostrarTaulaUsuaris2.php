<?php
declare(strict_types=1);
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/Uc001LegacyLookupEndpoint.php';
Uc001LegacyLookupEndpoint::serve('candidates');
