<?php
declare(strict_types=1);

// Compatibility entry point for private CLI callers and older deployments.
// The single administrative writer implementation lives with the existing
// consultation editor, so all four UI editors load exactly the same owner.
require_once __DIR__.'/IntranetConsultaInformacioEdit.php';
