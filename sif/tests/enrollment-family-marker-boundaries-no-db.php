<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once dirname(__DIR__).'/src/Repository/EnrollmentFamilyHistoryEvidenceReader.php';
use Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader as Family;

foreach (['PACK|10','Notes;pack|10,','(PACK|10)','PACK|10;PACK|10','BACKPACK|99 PACK_ORDINAL|99',''] as $markers) {
    Family::assertPackMarkers([['MARKERS'=>'PACK|10'],['MARKERS'=>$markers]],10);
}
foreach (['Notes;PACK|99,','(pack|99)','PACK|10;PACK|99','PACK|2147483648','PACK|0'] as $markers) {
    try {
        Family::assertPackMarkers([['MARKERS'=>'PACK|10'],['MARKERS'=>$markers]],10);
        throw new RuntimeException('Contradictory PACK marker accepted');
    } catch (DomainException $expected) {
        // The signed reader maps this to reconciliation, not VERIFIED.
    }
}
echo "ENROLLMENT_FAMILY_MARKER_BOUNDARIES PASS (no DB)\n";
