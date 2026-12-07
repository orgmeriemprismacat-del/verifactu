<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualRefundActionService
{
    public function __construct(
        private PaymentActionGateway $gateway,
        private ManualRefundService $refunds
    ) {
    }

    public function registerByUuid(
        array $auditContext,
        string $uuidFactura,
        array $input
    ): array {
        return $this->run(
            $auditContext,
            $input,
            fn (\PDO $db): array => $this->refunds->registerByUuid(
                $db,
                $uuidFactura,
                $input
            )
        );
    }

    public function registerByNumVisible(
        array $auditContext,
        string $numVisible,
        array $input
    ): array {
        return $this->run(
            $auditContext,
            $input,
            fn (\PDO $db): array => $this->refunds->registerByNumVisible(
                $db,
                $numVisible,
                $input
            )
        );
    }

    private function run(
        array $auditContext,
        array $input,
        callable $operation
    ): array {
        $context = array_merge($auditContext, [
            'action' => 'LINK_REFUND',
            'payment_idempotency_key' => $this->auditKey(
                $input['idempotency_key'] ?? null
            ),
        ]);

        return $this->gateway->run(
            $context,
            static function (\PDO $db) use ($input, $operation): array {
                // This manual entry point has no authoritative Redsys
                // evidence reader. A method/reference or caller boolean is
                // not provider confirmation, including on an attempted replay.
                // Keep the generic builder/service available to consumers
                // that verify provider evidence before invoking them.
                $method = $input['method'] ?? null;
                if ($method !== null && !is_string($method)) {
                    throw SifException::validation('Manual refund method must be a string');
                }
                if ($method !== null && strtoupper(trim($method)) === 'REDSYS') {
                    throw SifException::conflict(
                        'Manual Redsys refund requires authoritative provider evidence; this manual entry point cannot verify it'
                    );
                }

                // An audited refund without a source enrollment would
                // create payment_transaction without REFUND_EXIT/provenance.
                // Reject inside the gateway so REQUESTED/REJECTED is audited.
                $hasSource = false;
                foreach (['source_enrollment_id', 'id_insc_origin', 'id_insc_origen'] as $key) {
                    if (array_key_exists($key, $input)) {
                        $hasSource = true;
                        break;
                    }
                }
                if (!$hasSource) {
                    throw SifException::validation(
                        'Audited manual refund requires an enrollment source for REFUND_EXIT provenance'
                    );
                }

                return $operation($db);
            }
        );
    }

    private function auditKey(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (mb_strlen($value, 'UTF-8') <= 120) {
            return $value;
        }

        return 'REFUNDKEY|SHA256:' . hash('sha256', $value);
    }
}
