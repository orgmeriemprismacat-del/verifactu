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

    public function register(\PDO $db, array $actor, array $payload, ?callable $editionGuard=null, ?callable $postCommit=null): array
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

            if ($workspace) {
                if (($payload['contract_version']??null)!=='UC023-WORKSPACE-V1'
                    || array_key_exists('input',$payload)
                    || !is_array($payload['payment_payload']) || $uuidFactura==='') {
                    throw SifException::validation('Invalid workspace installment envelope');
                }
                // Validate before a scope lookup; keep the native builder as
                // the authority. Its service repeats this validated contract.
                if ($editionGuard!==null) {
                    $prepared=$payload['payment_payload'];$prepared['created_by']=$actorId;
                    (new ManualInstallmentPaymentPayloadBuilder())->forWorkspacePayment($uuidFactura,$prepared);
                }
            }

            // The original audit/ACL and input checks precede any invoice
            // lookup. Optional DEV composition holds CUR010 through the
            // native payment transaction AND its existing postcommit phase.
            $run=function(callable $verifyCoverage,?string $expectedInvoice=null)use(
                $db,$context,$workspace,$payload,$uuidFactura,$numVisible,$input,$actorId,$postCommit):array {
                $afterPersist = function (
                    \PDO $transactionDb,
                    array $paymentPayload,
                    array $result
                ) use ($context,$verifyCoverage,$expectedInvoice,$numVisible): void {
                    $verifyCoverage($transactionDb);
                    if ($expectedInvoice!==null) {
                        if (strtolower((string)($result['uuid_factura']??''))!==strtolower($expectedInvoice))
                            throw SifException::conflict('Original installment invoice changed');
                        if ($numVisible!=='') {
                            $current=(new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository())->findByNumVisible($transactionDb,$numVisible,true);
                            if ($current===null || strtolower((string)$current['UUID_FACTURA'])!==strtolower($expectedInvoice))
                                throw SifException::conflict('Original visible installment invoice changed');
                        }
                    }
                    $this->audit->succeeded(
                        $transactionDb,
                        $context,
                        $paymentPayload,
                        $result
                    );
                };

                if ($workspace) {
                    $prepared = $payload['payment_payload'];
                    $prepared['created_by'] = $actorId;
                    $result=$this->installments->registerWorkspaceByUuid(
                        $db, $uuidFactura, $prepared, $afterPersist
                    );
                } elseif ($uuidFactura !== '' || $expectedInvoice!==null) {
                    $result=$this->installments->registerByUuid(
                        $db,
                        $expectedInvoice??$uuidFactura,
                        $input,
                        $afterPersist
                    );
                } else {
                    $result=$this->installments->registerByNumVisible(
                        $db,
                        $numVisible,
                        $input,
                        $afterPersist
                    );
                }
                return $postCommit!==null?$postCommit($result):$result;
            };
            if ($editionGuard===null) return $run(static fn()=>null);
            $repository=new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository();
            $invoice=$uuidFactura!==''?$repository->findByUuid($db,$uuidFactura):$repository->findByNumVisible($db,$numVisible);
            if ($invoice===null) throw SifException::validation('SIF invoice not found for manual installment');
            $expectedInvoice=(string)$invoice['UUID_FACTURA'];
            return $editionGuard($expectedInvoice,fn($verify)=>$run($verify,$expectedInvoice));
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
