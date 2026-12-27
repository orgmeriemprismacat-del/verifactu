<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Repository\LegacySyncRepository;

/**
 * UC-047 versioned invoice summaries AFTER a SIF F1+CHARGE COMMIT.
 * Reads the ORIGINAL UUID_PAYMENT and its confirmed allocations, never
 * issues an invoice, payment or SMTP delivery. WEB needs an independently
 * configured least-privilege writer, never the shared WEB reader account.
 */
final class Uc047PostcommitInvoiceSummaryRuntime
{
    /**
     * UC-023 remains the default. UC-002 ordinary manual receipts may reuse
     * the SAME versioned UC-047 writer with their own independent OFF-by-default
     * release fence. Never accept a browser-selected environment variable.
     */
    public function __construct(
        private ?\Closure $apply = null,
        private string $flowGate = 'SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED'
    ) {
        if (!in_array($this->flowGate, [
            'SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED',
            'SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED',
        ], true)) {
            throw new \InvalidArgumentException('Unsupported UC-047 postcommit flow gate');
        }
    }

    public function afterCommit(
        PDO $sif, array $config, string $uuidPayment, array $family
    ): array {
        $pending=[
            'status'=>'PENDING',
            'uuid_payment'=>$uuidPayment,
            'retry_payment'=>false,
            'invoice_issued'=>false,
            'payment_created'=>false
        ];
        if (($family['status'] ?? null) !== 'PROJECTED'
            || getenv('SIF_UC047_WEB_WRITE_ENABLED') !== '1'
            || getenv($this->flowGate) !== '1') {
            return $pending;
        }
        try {
            if ($sif->inTransaction()
                || (!in_array(strtolower(trim((string) (getenv('SIF_ENV')?:''))),
                    ['development','test','preproduction'],true)&&!ManualLinkedRuntime::active(null,true))) {
                throw new \LogicException('UC047 summary cannot run inside fiscal transaction');
            }
            if ($this->apply !== null) {
                $result=($this->apply)($sif,$config,$uuidPayment);
            } else {
                if ($this->flowGate==='SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED'
                    &&ConnectionFactory::sharedUc023Projection($config)) {
                    $writer=ConnectionFactory::makeUc023Projection($config,'summary');
                } else {
                    $reader=ConnectionFactory::makeLegacy($config);
                    $writer=Uc047LegacyWebWriterConnection::open($config,$reader);
                }
                $result=(new LegacySyncService(
                    new LegacySyncRepository()
                ))->refreshPaymentSummaries($sif,$writer,$uuidPayment);
            }
            if (!is_array($result) || ($result['status'] ?? null) !== 'VERIFIED'
                || ($result['uuid_payment'] ?? null) !== $uuidPayment
                || !is_array($result['invoices'] ?? null)
                || ($result['invoices'] ?? []) === []) {
                throw new \LogicException('UC047 summary journal has no verified original receipt');
            }
            foreach ($result['invoices'] as $item) {
                if (!is_array($item) || ($item['status'] ?? null) !== 'VERIFIED'
                    || !is_string($item['projection_key'] ?? null)
                    || preg_match('/^[a-f0-9]{64}$/D',$item['projection_key']) !== 1) {
                    throw new \LogicException('UC047 summary returned an unverified journal item');
                }
            }
            return [
                'status'=>'VERIFIED',
                'uuid_payment'=>$uuidPayment,
                'invoice_count'=>count($result['invoices']),
                'retry_payment'=>false,
                'invoice_issued'=>false,
                'payment_created'=>false
            ];
        } catch (\Throwable) {
            // The SIF charge already COMMITTED and may not be retried.
            // Keep the original receipt UUID for journal review/recovery.
            return $pending+['code'=>'UC047_MANUAL_SUMMARY_PENDING_OR_REVIEW'];
        }
    }
}
