<?php

declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyReconciliationInvestigationService;
use Prisma\Sif\Service\LegacyReconciliationWorkflow;

/** Shared identity boundary for the UC-053 panel and its POST adapter. */
final class LegacyDivergencePanel
{
    public static function authorize(array $config, IncidentPanelSession $session, bool $csrf = false): array
    {
        if (!in_array($config['env'] ?? '', ['test', 'development', 'preproduction'], true)) {
            throw SifException::forbidden('Investigation environment disabled');
        }
        $session->start();
        $actor = $session->actor();
        $authenticated = $actor['authenticated_at'] ?? null;
        if (!is_int($authenticated) || $authenticated < time() - 1800 || $authenticated > time() + 30) {
            throw SifException::unauthorized('Panel session expired');
        }
        if ($csrf) $session->assertCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        return $actor;
    }

    public static function capabilities(array $config, array $actor): array
    {
        $roles = $config['legacy_reconciliation'] ?? [];
        $read = LegacyReconciliationInvestigationService::allowed($actor, $roles['read_roles'] ?? []);
        $manage = LegacyReconciliationInvestigationService::allowed($actor, $roles['manage_roles'] ?? []);
        return ['read' => $read, 'manage' => $manage, 'refer' => $manage
            && LegacyReconciliationInvestigationService::allowed($actor, $config['incidents']['open_roles'] ?? [])];
    }

    public static function service(array $config, string $channel = 'SIF_PANEL'): LegacyReconciliationInvestigationService
    {
        $sif = ConnectionFactory::make($config);
        $roles = $config['legacy_reconciliation'] ?? [];
        $read = $channel === 'CLI' ? ['CLI_PROCESS'] : ($roles['read_roles'] ?? []);
        $manage = $channel === 'CLI' ? ['CLI_PROCESS'] : ($roles['manage_roles'] ?? []);
        $open = $channel === 'CLI' ? ['CLI_PROCESS'] : ($config['incidents']['open_roles'] ?? []);
        // Frozen reads/referrals need only SIF. No WEB reader or writer is opened here.
        $frozen = new LegacyReconciliationWorkflow($sif, $sif, $read, $manage, $config['env'], null, $channel);
        $live = static function () use ($sif, $config, $read, $manage, $channel): LegacyReconciliationWorkflow {
            $reader = ConnectionFactory::makeLegacy($config);
            return new LegacyReconciliationWorkflow($sif, $reader, $read, $manage, $config['env'],
                static fn(): \PDO => Uc047LegacyWebWriterConnection::open($config, $reader), $channel);
        };
        return new LegacyReconciliationInvestigationService($sif, $frozen, $live,
            $read, $manage, $open, $config['env'], $channel);
    }
}
