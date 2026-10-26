<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;

/** Composition of the common UC-074 service; no second classification endpoint. */
final class FiscalCorrectionCaseRuntime
{
    public static function make(PDO $db, array $config): FiscalCorrectionCaseService
    {
        $cfg = $config['fiscal_correction'] ?? [];
        if (($cfg['enabled'] ?? false) !== true || ($cfg['workflow_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-074 case workflow is disabled');
        }
        return new FiscalCorrectionCaseService(
            new FiscalCorrectionCaseRepository($db),
            new FiscalCorrectionCaseSource($db, $config),
            new FiscalCorrectionCaseExecutor($db, $config),
            (string) ($config['env'] ?? ''), (string) ($cfg['policy_version'] ?? '')
        );
    }
}
