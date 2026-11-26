<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSubsanationSourceRepository;

/** Rebuild the registration of the SAME issued invoice; never correct the invoice. */
final class FiscalSubsanationFrozenInvoiceSource implements FiscalRecordUc074SubsanationSourceVerifier
{
    public function resolve(\PDO $db, array $invoice, array $previous, array $businessInput = []): array
    {
        $aeatState = (new FiscalSubsanationAeatState())->resolve($db, $invoice, $previous);
        $origin = (new FiscalSubsanationSourceRepository())->original($db, $invoice['UUID_FACTURA']);
        try {
            $payload = json_decode((string) $origin['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Invalid immutable subsanation source JSON');
        }
        if (!is_array($payload)
            || ($payload['uuid_factura'] ?? null) !== $invoice['UUID_FACTURA']
            || ($origin['UUID_FACTURA'] ?? null) !== $invoice['UUID_FACTURA']
            || ($payload['num_visible'] ?? null) !== $invoice['NUM_VISIBLE']
            || (int) ($payload['fiscal_order'] ?? -1) !== (int) $origin['FISCAL_ORDER']
            || !is_string($origin['HASH_FACT'] ?? null)
            || !hash_equals(strtolower($origin['HASH_FACT']),
                (new HashCalculator())->calculate($payload, $origin['HASH_FACT_ANT'] ?? null))
        ) {
            throw SifException::conflict('Immutable subsanation source identity or hash mismatch');
        }
        $snapshot = $payload['fiscal_snapshot'] ?? null;
        $hashes = new PayloadIdempotencyValidator();
        if (!is_array($snapshot) || !is_string($payload['fiscal_snapshot_sha256'] ?? null)
            || !hash_equals($payload['fiscal_snapshot_sha256'], $hashes->calculateHash($snapshot))) {
            throw SifException::conflict('Immutable invoice fiscal snapshot is unavailable or altered');
        }
        $frozen = $snapshot['invoice'] ?? [];
        foreach ([
            'NUM_VISIBLE' => $frozen['number'] ?? null,
            'TIPUS_FACTURA' => $frozen['type'] ?? null,
            'BILLING_NOM_RAO' => $frozen['billing']['name'] ?? null,
            'BILLING_NIF_CIF' => $frozen['billing']['nif'] ?? $frozen['billing']['document'] ?? null,
            'TOTAL' => $frozen['totals']['total'] ?? null,
        ] as $column => $expected) {
            if (!is_string($expected) || (string) ($invoice[$column] ?? '') !== $expected) {
                throw SifException::conflict('Issued invoice differs from its immutable subsanation source');
            }
        }
        $issued = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, (string) ($frozen['issued_at'] ?? ''));
        if (!$issued || $issued->format('Y-m-d') !== substr((string) ($invoice['DATA_EMISSIO'] ?? ''), 0, 10)) {
            throw SifException::conflict('Subsanation cannot replace the invoice issue date');
        }
        $mapped = (new FiscalMapper())->map($snapshot);
        $original = $payload['aeat'] ?? null;
        if (!is_array($original) || ($original['type'] ?? null) !== 'RegistroAlta'
            || ($mapped['aeat_fields']['IDFactura'] ?? null) !== ($original['record']['IDFactura'] ?? null)
            || $hashes->calculateHash($mapped['aeat_header']) !== $hashes->calculateHash($original['header'] ?? [])
        ) {
            throw SifException::conflict('Subsanation source cannot replace issuer, invoice identity or header');
        }
        $correctedFields = $mapped['aeat_fields'];
        if (($businessInput['reason'] ?? null) === FiscalRecipientNonCensado07Correction::REASON) {
            $correctedFields = FiscalRecipientNonCensado07Correction::apply(
                $correctedFields, (array) ($frozen['billing'] ?? []), $previous, $aeatState, $businessInput
            );
        }
        return [
            'corrected_fields' => $correctedFields,
            'subsanation_source' => [
                'contract' => 'FROZEN_INVOICE_V1',
                'record_id' => (int) $origin['ID'],
                'fiscal_order' => (int) $origin['FISCAL_ORDER'],
                'hash_fact' => $origin['HASH_FACT'],
                'snapshot_sha256' => $payload['fiscal_snapshot_sha256'],
            ],
            'subsanation_state' => [
                'source_fingerprint' => (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $previous),
                'queue_status' => $previous['QUEUE_STATUS'] ?? null,
                'queue_attempts' => $previous['QUEUE_ATTEMPTS'] ?? null,
            ] + $aeatState,
        ];
    }

    public function assertAuthoritative(\PDO $db, array $invoice, array $previousFiscalRecord, array $input): void
    {
        $expected = $this->resolve($db, $invoice, $previousFiscalRecord, $input);
        $hashes = new PayloadIdempotencyValidator();
        foreach ($expected as $key => $value) {
            if (!is_array($input[$key] ?? null)
                || !hash_equals($hashes->calculateHash($value), $hashes->calculateHash($input[$key]))) {
                throw SifException::conflict('Subsanation source or approved proposal has changed');
            }
        }
    }
}
