<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CrossChannelCoverageRepository;

final class CrossChannelCoverageClassifier
{
    public function __construct(private CrossChannelCoverageRepository $coverage)
    {
    }

    public function classify(
        \PDO $db,
        array $relations,
        string $currentIdempotencyKey
    ): array {
        $currentIdempotencyKey = trim($currentIdempotencyKey);
        if ($currentIdempotencyKey === '') {
            throw SifException::validation('Cross-channel coverage requires current idempotency key');
        }

        $ids = $this->inscriptionOrigins($relations);
        $rows = $this->coverage->findByInscriptionIds($db, $ids);

        if ($rows === []) {
            return [
                'status' => 'CLEAR',
                'blocking' => false,
                'inscription_ids' => $ids,
                'existing' => [],
            ];
        }

        $sameOperation = [];
        $foreignCoverage = [];

        foreach ($rows as $row) {
            $existingKey = trim((string) ($row['IDEMPOTENCY_KEY'] ?? ''));
            $item = [
                'source_id' => (int) ($row['SOURCE_ID'] ?? 0),
                'uuid_factura' => strtolower(trim((string) ($row['UUID_FACTURA'] ?? ''))),
                'num_visible' => (string) ($row['NUM_VISIBLE'] ?? ''),
                'source_channel' => strtoupper(trim((string) ($row['SOURCE_CHANNEL'] ?? ''))),
                'relation_type' => strtoupper(trim((string) ($row['RELATION_TYPE'] ?? ''))),
                'invoice_status' => strtoupper(trim((string) ($row['ESTAT_FACTURA'] ?? ''))),
                'payment_status' => strtoupper(trim((string) ($row['ESTAT_COBRAMENT'] ?? ''))),
                'aeat_status' => strtoupper(trim((string) ($row['ESTAT_AEAT'] ?? ''))),
                'invoice_type' => strtoupper(trim((string) ($row['TIPUS_FACTURA'] ?? ''))),
                'series' => strtoupper(trim((string) ($row['TIPUS_SERIE'] ?? ''))),
                'total' => $this->money((string) ($row['TOTAL'] ?? '0')),
                'before_payment' => (int) ($row['EMESA_ABANS_COBRAMENT'] ?? 0) === 1,
                'billing_nif' => strtoupper(trim((string) ($row['BILLING_NIF_CIF'] ?? ''))),
                'uc004_claimed' => (int) ($row['UC004_COVERAGE_ID'] ?? 0) > 0,
            ];

            $coverageKey = trim((string) ($row['UC004_COVERAGE_KEY'] ?? ''));
            $isSameUc004Operation = $existingKey !== ''
                && $coverageKey !== ''
                && hash_equals($currentIdempotencyKey, $existingKey)
                && hash_equals($currentIdempotencyKey, $coverageKey)
                && $item['uc004_claimed'] === true
                && $item['before_payment'] === true
                && $item['source_channel'] === 'INTRANET';

            if ($isSameUc004Operation) {
                $sameOperation[] = $item;
            } else {
                $foreignCoverage[] = $item;
            }
        }

        if ($foreignCoverage !== []) {
            return [
                'status' => 'NEEDS_REVIEW',
                'blocking' => true,
                'reason_code' => 'EXISTING_CROSS_CHANNEL_FISCAL_COVERAGE',
                'inscription_ids' => $ids,
                'existing' => $foreignCoverage,
                'existing_total' => $this->sumTotals($foreignCoverage),
                'same_operation' => $sameOperation,
            ];
        }

        return [
            'status' => 'SAME_OPERATION',
            'blocking' => false,
            'reason_code' => 'IDEMPOTENT_REUSE',
            'inscription_ids' => $ids,
            'existing' => $sameOperation,
            'existing_total' => $this->sumTotals($sameOperation),
        ];
    }

    public function assertCompatibleOrReview(
        \PDO $db,
        array $relations,
        string $currentIdempotencyKey
    ): array {
        $classification = $this->classify($db, $relations, $currentIdempotencyKey);

        if (($classification['blocking'] ?? false) !== true) {
            return $classification;
        }

        $numbers = [];
        foreach ($classification['existing'] ?? [] as $item) {
            $visible = trim((string) ($item['num_visible'] ?? ''));
            if ($visible !== '') {
                $numbers[$visible] = true;
            }
        }

        $suffix = $numbers === []
            ? ''
            : ' (' . implode(', ', array_keys($numbers)) . ')';

        throw SifException::conflict(
            'One or more selected inscriptions already have fiscal coverage from another invoice operation'
            . $suffix
            . '; manual coverage review is required'
        );
    }

    private function sumTotals(array $items): string
    {
        $cents = 0;

        foreach ($items as $item) {
            $value = (string) ($item['total'] ?? '0.00');
            if (!preg_match('/^-?\\d{1,12}(?:\\.\\d{1,2})?$/D', $value)) {
                throw SifException::conflict(
                    'Invalid stored invoice total in cross-channel coverage'
                );
            }

            $negative = str_starts_with($value, '-');
            $normalized = ltrim($value, '-');
            [$euros, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
            $itemCents = ((int) $euros * 100)
                + (int) str_pad($decimal, 2, '0');

            $cents += $negative ? -$itemCents : $itemCents;
        }

        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign
            . intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function money(string $value): string
    {
        $value = trim(str_replace(',', '.', $value));
        if (!preg_match('/^-?\\d{1,12}(?:\\.\\d{1,2})?$/D', $value)) {
            throw SifException::conflict(
                'Invalid stored invoice total in cross-channel coverage'
            );
        }

        $negative = str_starts_with($value, '-');
        $normalized = ltrim($value, '-');
        [$euros, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $result = ltrim($euros, '0');
        if ($result === '') {
            $result = '0';
        }

        return ($negative ? '-' : '')
            . $result
            . '.'
            . str_pad(substr($decimal, 0, 2), 2, '0');
    }

    private function inscriptionOrigins(array $relations): array
    {
        $ids = [];

        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                continue;
            }
            if (strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'INSCRIPCIO') {
                continue;
            }
            if (strtoupper(trim((string) ($relation['relation_type'] ?? 'ORIGIN'))) !== 'ORIGIN') {
                continue;
            }

            $sourceId = $relation['source_id'] ?? null;
            if (is_string($sourceId) && ctype_digit($sourceId)) {
                $sourceId = (int) $sourceId;
            }
            if (!is_int($sourceId) || $sourceId <= 0) {
                throw SifException::validation(
                    'Cross-channel coverage requires positive INSCRIPCIO/ORIGIN source ids'
                );
            }
            $ids[$sourceId] = true;
        }

        $ids = array_keys($ids);
        sort($ids, SORT_NUMERIC);

        if ($ids === []) {
            throw SifException::validation(
                'Cross-channel coverage requires at least one INSCRIPCIO/ORIGIN relation'
            );
        }

        return $ids;
    }
}
