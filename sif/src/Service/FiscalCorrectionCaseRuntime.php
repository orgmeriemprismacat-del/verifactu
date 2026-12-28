<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;

/** Composition of the common UC-074 service; no second classification endpoint. */
final class FiscalCorrectionCaseRuntime
{
    public static function make(PDO $db, array $config, bool $exclusiveCancellation=false): FiscalCorrectionCaseService
    {
        $cfg = $config['fiscal_correction'] ?? [];
        if (($cfg['enabled'] ?? false) !== true || ($cfg['workflow_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-074 case workflow is disabled');
        }
        // The common consumer uses the same independently configured record
        // gates/roles/causes as the dedicated UC075/076 API.
        $config['fiscal_record_correction'] ??= require dirname(__DIR__, 2) . '/config/uc074-fiscal-record.php';
        return new FiscalCorrectionCaseService(
            new FiscalCorrectionCaseRepository($db),
            new FiscalCorrectionCaseSource($db, $config),
            new FiscalCorrectionCaseExecutor($db, $config,$exclusiveCancellation),
            (string) ($config['env'] ?? ''), (string) ($cfg['policy_version'] ?? '')
        );
    }
}
