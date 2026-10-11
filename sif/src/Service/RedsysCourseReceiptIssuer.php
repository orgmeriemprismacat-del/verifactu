<?php

namespace Prisma\Sif\Service;

interface RedsysCourseReceiptIssuer extends RedsysIntentHandler
{
    /** Resume independent post-commit work using the verified persisted receipt. */
    public function resumeReceiptSettlement(\PDO $db,string $dsOrder,array $snapshot,array $result): array;

    /** The callback runs in the invoice/payment transaction, before its commit. */
    public function issueReceiptSettlement(
        \PDO $db, string $dsOrder, array $snapshot, string $newInvoiceAmount,
        array $existingInvoiceAllocations, callable $beforeCommit
    ): array;
}
