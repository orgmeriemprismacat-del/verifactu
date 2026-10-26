<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Exception\SifException;

/** Adapter to #946 only. Missing dependency fails closed; no fallback writer. */
final class LegacyDivergenceSummaryRecovery
{
    public function __construct(private PDO $sif, private PDO $web) {}

    public function __invoke(array $diagnostic, array $actor): array
    {
        if (!class_exists(LegacySummaryRecoveryService::class)
            || !class_exists(LegacySummaryProjectionJournal::class)
            || !class_exists(LegacySyncPostCommitVerifier::class)) {
            throw SifException::unavailable('UC-047 durable summary recovery dependency is not integrated');
        }
        $o = $diagnostic['observed'];
        if (!in_array(($diagnostic['comparison_codes'] ?? null),
            [['SUMMARY_MARKER_MISSING'], ['SUMMARY_VERSIONED_MISSING']], true)) {
            throw SifException::conflict('UC-053 cannot repair this discrepancy through summary recovery');
        }
        $service = new LegacySummaryRecoveryService(
            new LegacySyncPostCommitVerifier(new LegacySyncRepository()), new LegacySummaryProjectionJournal());
        return $service->project($this->sif, $this->web,
            [['source_type' => 'INSCRIPCIO', 'source_id' => $diagnostic['source_id'],
              'factura_relacionada' => $o['relation']['factura_relacionada']]],
            $diagnostic['uuid_factura'], $o['sif']['num_visible'], $o['sif']['estat_cobrament']);
    }
}
