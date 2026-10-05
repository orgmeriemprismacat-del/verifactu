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

        // The fiscal invoice transaction has already committed here. Document
        // work is deliberately post-COMMIT so a renderer/storage incident can
        // never roll back or recreate the fiscal ALTA.
        if ($this->documents === null) {
            $result['document_status'] = 'NOT_ENQUEUED';

            return $result;
        }

        try {
            $job = $this->documents->ensurePdf(
                (string) $result['uuid_factura'],
                (string) $payload['idempotency_key']
            );
        } catch (\Throwable) {
            // Retrying UC-004 remains safe: InvoiceService reuses the same
            // invoice UUID and the document queue is idempotent independently.
            $result['document_status'] = 'ERROR';
            $result['document_error_code'] = 'DOCUMENT_QUEUE_FAILED';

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
