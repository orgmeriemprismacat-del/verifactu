<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/**
 * Optional post-COMMIT projection for UC-023's dedicated signed payment API.
 * Neither a WEB failure nor a replay may create a second payment or F1.
 */
final class Uc023WebPaymentProjectionRuntime
{
    public function __construct(private ?\Closure $connectWeb = null, private ?\Closure $project = null)
    {
    }

    public function afterCommit(PDO $sif, array $config, array $envelope, array $receipt): array
    {
        if (($receipt['ok'] ?? null) !== true
            || !is_string($receipt['uuid_payment'] ?? null)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $receipt['uuid_payment']) !== 1) {
            return ['status' => 'NOT_APPLICABLE'];
        }
        $payment = $envelope['payment_payload'] ?? $envelope['input'] ?? null;
        $id = is_array($payment) ? ($payment['inscription_id'] ?? $payment['id_insc'] ?? null) : null;
        $invoice = $receipt['uuid_factura'] ?? $envelope['uuid_factura'] ?? null;
        if (is_string($envelope['uuid_factura'] ?? null)
            && is_string($receipt['uuid_factura'] ?? null)
            && strtolower($envelope['uuid_factura']) !== strtolower($receipt['uuid_factura'])) {
            return ['status' => 'PENDING', 'retry_payment' => false, 'code' => 'UC023_INVOICE_IDENTITY_MISMATCH'];
        }
        if (!is_array($payment) || !is_string($invoice)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $invoice) !== 1
            || (!is_int($id) && !is_string($id)) || !ctype_digit((string) $id)
            || (int) $id < 1 || (string) (int) $id !== (string) $id) {
            return ['status' => 'PENDING', 'retry_payment' => false, 'code' => 'UC023_UNRESOLVED_ENROLLMENT'];
        }
        $pending = ['status' => 'PENDING', 'uuid_factura' => strtolower($invoice),
            'inscription_id' => (int) $id, 'retry_payment' => false];
        if (getenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED') !== '1') {
            return $pending;
        }
        try {
            if ($sif->inTransaction()) {
                throw SifException::conflict('UC023 WEB projection must run only after SIF COMMIT');
            }
            if ($this->connectWeb===null&&ConnectionFactory::sharedUc023Projection($config)) {
                $web=ConnectionFactory::makeUc023Projection($config,'payment');
            } else {
                $writer=Uc002WebPaymentProjectionRuntime::writerConfig($config);
                $web=$this->connectWeb!==null?($this->connectWeb)($writer):ConnectionFactory::makeLegacy($writer);
            }
            $apply = $this->project ?? static fn (PDO $s, PDO $w, int $i): array =>
                (new CourseInstallmentFamilyWebProjection())->sync($s, $w, $i);
            $result = $apply($sif, $web, (int) $id);
            if (($result['ok'] ?? null) !== true
                || ($result['inscription_id'] ?? null) !== (int) $id
                || !in_array(strtolower($invoice), $result['invoice_uuids'] ?? [], true)) {
                throw SifException::conflict('UC023 projected WEB family does not include the confirmed invoice');
            }
            return ['status' => 'PROJECTED', 'uuid_factura' => strtolower($invoice),
                'inscription_id' => (int) $id, 'retry_payment' => false,
                'projected_payment' => $result['projected_payment']];
        } catch (\Throwable) {
            // Never turn an already confirmed CHARGE into an HTTP failure.
            return $pending + ['code' => 'UC023_WEB_FAMILY_PROJECTION_PENDING_OR_REVIEW'];
        }
    }
}
