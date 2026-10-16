<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;

final class InvoiceBeforePaymentLegacyPreparationService
{
    public function __construct(
        private InvoiceBeforePaymentSelectionRepository $selection,
        private InvoiceBeforePaymentBillingPartyRepository $billing,
        private InvoiceBeforePaymentServerPayloadAssembler $assembler,
        private InvoiceBeforePaymentPayloadBuilder $beforePaymentBuilder,
        private PayloadIdempotencyValidator $fingerprints
    ) {
    }

    public function prepare(
        \PDO $legacyWebDb,
        \PDO $legacyIntranetDb,
        array $inscriptionIds,
        int $entityId,
        array $context = []
    ): array {
        $selection = $this->selection->loadByIds($legacyWebDb, $inscriptionIds);
        $billing = $this->billing->loadByEntityId($legacyIntranetDb, $entityId);

        // The legacy entity record does not carry an authoritative province.
        // Accept only a normalized, explicit, operator-provided value through
        // the signed UC-004 preview/confirm contract. Never guess from CP,
        // municipality or the student's address, and never UPDATE legacy.
        if (array_key_exists('billing_province', $context)) {
            $billing['province'] = InvoiceBeforePaymentProvinceInput::normalize(
                $context['billing_province']
            );
        }

        $input = $this->assembler->buildInput($selection, $billing, $context);
        if (array_key_exists('billing_province', $context)) {
            // This provenance participates in the approved preview digest.
            $input['uc004_context']['billing_province_source'] = 'OPERATOR_DECLARED';
        }
        $payload = $this->beforePaymentBuilder->build($input);

        return [
            'input' => $input,
            'payload' => $payload,
            'fingerprint' => $this->fingerprints->calculateHash($payload),
            'selection' => [
                'ids' => array_values(array_map(
                    static fn (array $row): int => (int) $row['ID'],
                    $selection
                )),
                'count' => count($selection),
            ],
            'billing' => [
                'entity_id' => (int) $billing['entity_id'],
                'name' => (string) $billing['name'],
                'nif' => (string) $billing['nif'],
                'address' => $billing['address'] ?? null,
                'cp' => $billing['cp'] ?? null,
                'city' => $billing['city'] ?? null,
                'province' => $billing['province'] ?? null,
                'country' => $billing['country'] ?? 'ES',
                'email' => $billing['email'] ?? null,
            ],
        ];
    }
}
