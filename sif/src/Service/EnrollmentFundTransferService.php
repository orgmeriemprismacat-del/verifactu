<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

final class EnrollmentFundTransferService
{
    public function __construct(
        private TransactionRunner $transactions,
        private EnrollmentFundMovementRepository $funds,
        private EnrollmentFundTransferPayloadBuilder $builder
    ) {
    }

    public function transfer(array $input): array
    {
        return $this->transactions->run(
            fn (\PDO $db): array => $this->transferInTransaction($db, $input)
        );
    }

    public function transferInTransaction(\PDO $db, array $input, ?array $exactParts = null): array
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'transferInTransaction requires an active transaction'
            );
        }

        $payload = $this->builder->build($input);
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$payload['id_insc_origin'],$payload['id_insc_destination']]);

        return $this->funds->insertOrReuseInternalTransfer($db, $payload, $exactParts);
    }

    /** Private scoped child entry for the verified transitional batch.
     * Do not change the generic builder/HTTP contract or infer invoice scope. */
    public function transferScopedChildInTransaction(\PDO $db,array $proposal,array $payload,string $key,array $originalApproval):array
    {
        if (getenv('SIF_ENV')!=='development'||!$db->inTransaction())
            throw new \LogicException('Owning scoped DEV transaction required');
        TransitionalCourseChangeEventBinding::assertLocked($db,$originalApproval,$originalApproval['event'],
            $originalApproval['actor'],$payload['id_insc_origin'],$payload['id_insc_destination']);
        if (($originalApproval['invoice_scope_proposal']??null)!==$proposal)
            throw new \DomainException('REVIEW: scoped child differs from original event');
        $contract=TransitionalEnrollmentInvoiceScopePlan::writerContract($proposal,$payload);
        $child=$contract['children'][$key]??null;
        if ($child===null) throw new \DomainException('REVIEW: unknown scoped child');
        $input=$child['input'];
        $movement=$this->builder->build($input)+[
            'source_invoice'=>$input['source_invoice'],'destination_invoice'=>$input['destination_invoice']];
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$movement['id_insc_origin'],$movement['id_insc_destination']]);
        return $this->funds->insertOrReuseInternalTransfer($db,$movement,$child['parts']);
    }

    public function reverseTransfer(array $input): array
    {
        return $this->transactions->run(
            fn (\PDO $db): array => $this->reverseTransferInTransaction($db, $input)
        );
    }

    public function reverseTransferInTransaction(\PDO $db, array $input): array
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'reverseTransferInTransaction requires an active transaction'
            );
        }

        $payload = $this->builder->buildReversal($input);

        return $this->funds->insertOrReuseInternalTransferReversal($db, $payload);
    }
}
