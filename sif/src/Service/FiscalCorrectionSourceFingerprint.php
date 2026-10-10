<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class FiscalCorrectionSourceFingerprint
{
    public function __construct(private ?PayloadIdempotencyValidator $hashes = null)
    {
        $this->hashes ??= new PayloadIdempotencyValidator();
    }

    public function calculate(array $invoice, array $fiscalRecord): string
    {
        $payloadJson = $fiscalRecord['PAYLOAD_JSON'] ?? null;
        $hashFact = strtolower(trim((string) ($fiscalRecord['HASH_FACT'] ?? '')));

        if (!is_string($payloadJson) || trim($payloadJson) === '') {
            throw SifException::conflict(
                'Original fiscal record payload is unavailable for UC-074 source fingerprint'
            );
        }
        if (preg_match('/^[a-f0-9]{64}$/D', $hashFact) !== 1) {
            throw SifException::conflict(
                'Original fiscal record hash is unavailable for UC-074 source fingerprint'
            );
        }

        $invoiceSnapshot = [];
        foreach ([
            'UUID_FACTURA',
            'NUM_VISIBLE',
            'TIPUS_SERIE',
            'ANY_FACT',
            'NUM_SEQ',
            'TIPUS_FACTURA',
            'DATA_EMISSIO',
            'DATA_OPERACIO',
            'EMESA_ABANS_COBRAMENT',
            'E_FACT',
            'BILLING_NOM_RAO',
            'BILLING_NIF_CIF',
            'BILLING_ADRECA',
            'BILLING_CP',
            'BILLING_POBLACIO',
            'BILLING_PROVINCIA',
            'BILLING_PAIS',
            'BILLING_EMAIL',
            'IMPORT_BASE',
            'BASE_IMPOSABLE',
            'IVA_REGIM',
            'IVA_PCT',
            'IVA_IMPORT',
            'CAUSA_EXEMPCIO_NO_SUBJECTA',
            'TOTAL',
        ] as $field) {
            $invoiceSnapshot[$field] = $invoice[$field] ?? null;
        }

        return $this->hashes->calculateHash([
            'invoice' => $invoiceSnapshot,
            'fiscal_record' => [
                'fiscal_order' => isset($fiscalRecord['FISCAL_ORDER'])
                    ? (int) $fiscalRecord['FISCAL_ORDER']
                    : null,
                'record_type' => strtoupper(trim((string) (
                    $fiscalRecord['TIPUS_REGISTRE'] ?? ''
                ))),
                'hash_fact' => $hashFact,
                'payload_sha256' => hash('sha256', $payloadJson),
            ],
        ]);
    }
}
