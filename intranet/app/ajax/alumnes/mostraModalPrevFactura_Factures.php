<?php
declare(strict_types=1);

// UC-001/007 historical GESTIO metadata, read only (never render a fiscal PDF).
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/Uc001LegacyInvoiceDetail.php';
Uc001LegacyInvoiceDetail::serve('summary');
