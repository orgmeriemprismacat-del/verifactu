<?php
require_once __DIR__ . '/../app/inc/Uc118GroupCurrentPriceGuard.php';
foreach ([[5,'70','56','350','280'],[10,'70','53','700','530']] as [$count,$base,$unit,$wantBase,$wantDiscount]) {
    if (Uc118GroupCurrentPriceGuard::formatGroupTotal($base,$count) !== $wantBase
        || Uc118GroupCurrentPriceGuard::formatGroupTotal($unit,$count) !== $wantDiscount) {
        throw new RuntimeException('Unexpected total for '.$count);
    }
}
echo "PASS totals with observed DEV tariff inputs: 5=280; 10=530\n";
