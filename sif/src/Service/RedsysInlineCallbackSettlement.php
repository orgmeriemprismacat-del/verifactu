<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;

/**
 * Best-effort immediate settlement of a signed, already-durable Redsys callback.
 *
 * This uses the SAME queue claim, DS_ORDER lock, invoice/payment services and
 * idempotency rules as the existing private CLI worker. It never treats a
 * browser redirect as bank evidence. No scheduler or public replay endpoint.
 *
 * In DEV only: production remains on its existing asynchronous contract
 * until a separate release decision. A committed bank notification is never
 * rolled back when post-commit settlement fails.
 */
final class RedsysInlineCallbackSettlement
{
    /**
     * @return array{response: array, http_status: int}
     */
    public static function afterSignedIngress(PDO $db, array $config, array $response): array
    {
        if (($config['env'] ?? null) !== 'development'
            || ($response['status'] ?? null) !== 'VALIDATED'
            || !in_array($response['queue_status'] ?? null, ['QUEUED', 'RETRY'], true)
        ) {
            return ['response' => $response, 'http_status' => 200];
        }

        $dsOrder = $response['ds_order'] ?? null;
        if (!is_string($dsOrder)
            || preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1
        ) {
            return ['response' => $response, 'http_status' => 503];
        }

        try {
            // The POST ingress's DS_ORDER lock must be released BEFORE calling
            // this method; RedsysCallbackWorker reacquires it with fencing.
            $legacyDb = ConnectionFactory::makeLegacy($config);
            $worker = RedsysCallbackWorkerFactory::build($db, $legacyDb, $config);
            $processed = $worker->runOneForDsOrder(
                $db,
                $dsOrder,
                'redsys-callback-dev-inline',
                RedsysCallbackQueueClock::now($db)
            );

            if (is_array($processed) && ($processed['ok'] ?? null) === true
                && is_string($processed['uuid_factura'] ?? null)
                && $processed['uuid_factura'] !== ''
                && is_string($processed['uuid_payment'] ?? null)
                && $processed['uuid_payment'] !== ''
            ) {
                $response['queue_status'] = 'PROCESSED';
                return ['response' => $response, 'http_status' => 200];
            }

            if (($processed['status'] ?? null) === 'INCIDENT') {
                $response['queue_status'] = 'INCIDENT';
                $response['status'] = 'REVIEW';
                return ['response' => $response, 'http_status' => 200];
            }

            // RETRY (or unavailable job): keep the signed evidence durable
            // and allow Redsys to notice a transient HTTP failure.
            $response['queue_status'] = ($processed['status'] ?? null) === 'RETRY'
                ? 'RETRY' : ($response['queue_status'] ?? 'QUEUED');
            error_log('REDSYS_CALLBACK_INLINE_SETTLEMENT_PENDING stage=WORKER_RESULT');
            return ['response' => $response, 'http_status' => 503];
        } catch (\Throwable) {
            // Bank signatures, customer snapshots, financial details,
            // credentials and internal stack traces must not enter logs.
            error_log('REDSYS_CALLBACK_INLINE_SETTLEMENT_PENDING stage=BOOTSTRAP_OR_WORKER');
            return ['response' => $response, 'http_status' => 503];
        }
    }
}
