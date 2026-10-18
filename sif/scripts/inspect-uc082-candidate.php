<?php
declare(strict_types=1);

/** Static-only UC-082 candidate inspection; exit 3 means NO-GO, not success. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if ($argc !== 1) {
    fwrite(STDERR, "Usage: php sif/scripts/inspect-uc082-candidate.php\n");
    exit(2);
}
require_once dirname(__DIR__) . '/src/Service/Uc082CandidateInventoryGate.php';

try {
    $inventory = \Prisma\Sif\Service\Uc082CandidateInventoryGate::inspect(dirname(__DIR__, 2));
    echo json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    exit(3); // Never signal GO from file presence.
} catch (\Throwable) {
    fwrite(STDERR, "UC082_STATIC_INSPECTION_FAILED\n");
    exit(2);
}
