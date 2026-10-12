<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\InvoiceBeforePaymentDocumentQueueInterface;

final class InvoiceBeforePaymentService
{
    public function __construct(
        private InvoiceBeforePaymentPayloadBuilder $payloadBuilder,
        private InvoiceService $invoices,
        private ?InvoiceBeforePaymentDocumentQueueInterface $documents = null
    ) {
    }

    public function issueBeforePayment(array $input): array
    {
        $payload = $this->payloadBuilder->build($input);
        $result = $this->invoices->issueInvoice($payload);

        if ($this->documents === null) {
            // Central invoice issuance already enqueues the PDF atomically.
            // A missing optional UC-004 adapter must not hide that job.
            return $result;
        }

        try {
            $job = $this->documents->ensurePdf(
                (string) $result['uuid_factura'],
                (string) $payload['idempotency_key']
            );
        } catch (\Throwable) {
            // The fiscal invoice is already committed at this point. A
            // document-queue failure must never turn into a second invoice on
            // retry. Surface the document failure independently and let the
            // caller retry the same idempotent UC-004 command.
            $result['document_error_code'] = 'UC004_DOCUMENT_ADAPTER_FAILED';

            return $result;
        }

        $result['document_status'] = (string) $job['status'];
        $result['document_job'] = [
            'id' => (int) $job['document_job_id'],
            'uuid_job' => (string) $job['uuid_job'],
            'type' => (string) $job['document_type'],
            'generator_version' => (string) $job['generator_version'],
            'status' => (string) $job['status'],
            'reused' => (bool) $job['reused'],
        ];

        return $result;
    }
}
