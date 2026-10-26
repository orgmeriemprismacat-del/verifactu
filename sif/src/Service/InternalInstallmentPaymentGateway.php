<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class InternalInstallmentPaymentGateway
{
    public function __construct(
        private ManualInstallmentPaymentService $installments,
        private array $allowedRoles,
        private InstallmentPaymentAuditTrail $audit
    ) {
        $this->allowedRoles = $this->normalizeRoles($this->allowedRoles);
    }

    public function register(\PDO $db, array $actor, array $payload): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $roles = $actor['roles'] ?? [];
        if ($actorId === '' || !is_array($roles)) {
            throw SifException::forbidden('Authenticated installment actor is required');
        }

        $roles = $this->normalizeRoles($roles);
        $actor['roles'] = $roles;

        $rawInput = $payload['input'] ?? [];
        $workspace = array_key_exists('payment_payload', $payload);
        if ($workspace && is_array($payload['payment_payload'])) {
            $prepared = $payload['payment_payload'];
            $rawInput = [
                'id_insc' => $prepared['inscription_id'] ?? null,
                'amount' => $prepared['amount'] ?? null,
                'operation_id' => is_string($prepared['idempotency_key'] ?? null)
                    ? substr($prepared['idempotency_key'], strlen('INTRANET|PAGAMENT|COMMAND:')) : '',
                'reference' => $prepared['reference'] ?? null,
            ];
        }
        $context = $this->audit->context(
            $actor,
            is_array($rawInput) ? $rawInput : []
        );

        $context = $this->audit->requested($db, $context);

        if ($this->allowedRoles === [] || array_intersect($roles, $this->allowedRoles) === []) {
            $this->audit->rejected(
                $db,
                $context,
                'ACCESS_DENIED',
                'UC023_ACCESS_DENIED'
            );
            throw SifException::forbidden('Installment payment role is not authorized');
        }
        try {
            if (!is_array($rawInput)) {
                throw SifException::validation('Invalid installment input');
            }

            $input = $rawInput;

            // The authenticated server-side actor is authoritative. Never trust a
            // browser-supplied username for audit/idempotency.
            $input['user'] = $actorId;

            $uuidFactura = trim((string) ($payload['uuid_factura'] ?? ''));
            $numVisible = trim((string) ($payload['num_visible'] ?? ''));

            if (($uuidFactura === '') === ($numVisible === '')) {
                throw SifException::validation('Provide exactly one invoice identifier');
            }

            $afterPersist = function (
                \PDO $transactionDb,
                array $paymentPayload,
                array $result
            ) use ($context): void {
                $this->audit->succeeded(
                    $transactionDb,
                    $context,
                    $paymentPayload,
                    $result
                );
            };

            if ($workspace) {
                if (($payload['contract_version'] ?? null) !== 'UC023-WORKSPACE-V1'
                    || array_key_exists('input', $payload)
                    || !is_array($payload['payment_payload']) || $uuidFactura === ''
                ) {
                    throw SifException::validation('Invalid workspace installment envelope');
                }
                $prepared = $payload['payment_payload'];
                $prepared['created_by'] = $actorId;
                return $this->installments->registerWorkspaceByUuid(
                    $db, $uuidFactura, $prepared, $afterPersist
                );
            }

            if ($uuidFactura !== '') {
                return $this->installments->registerByUuid(
                    $db,
                    $uuidFactura,
                    $input,
                    $afterPersist
                );
            }

            return $this->installments->registerByNumVisible(
                $db,
                $numVisible,
                $input,
                $afterPersist
            );
        } catch (\Throwable $exception) {
            try {
                $this->audit->failed($db, $context, $exception);
            } catch (\Throwable) {
                // Preserve the original payment failure. The REQUESTED event, when
                // successfully written, still proves that the operation was attempted.
            }

            throw $exception;
        }
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            $value = strtoupper(trim((string) $role));
            if ($value !== '') {
                $normalized[$value] = true;
            }
        }

        return array_keys($normalized);
    }
}
