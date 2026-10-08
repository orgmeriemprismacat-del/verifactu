<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;

final class LegacySyncService
{
    public function __construct(private LegacySyncRepository $repository)
    {
    }

    public function syncGroupPaymentProjection(
        \PDO $legacyDb,
        array $relations,
        string $paidTotal,
        string $movementDate,
        int $idpag
    ): void {
        $paidTotalCents = $this->toCents($paidTotal);
        if ($paidTotalCents < 0 || $idpag <= 0 || trim($movementDate) === '') {
            throw SifException::validation('Invalid group payment projection');
        }

        $inscriptionIds = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)
                || strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'INSCRIPCIO'
                || !isset($relation['source_id'])
            ) {
                continue;
            }
            $id = (int) $relation['source_id'];
            if ($id > 0) {
                $inscriptionIds[$id] = $id;
            }
        }
        ksort($inscriptionIds, SORT_NUMERIC);
        if ($inscriptionIds === []) {
            throw SifException::conflict('Group legacy sync requires inscription relations');
        }

        $ownsTransaction = !$legacyDb->inTransaction();
        if ($ownsTransaction) {
            $legacyDb->beginTransaction();
        }

        try {
            $remaining = $paidTotalCents;
            $groupTotal = 0;
            $fullyPaid = true;

            foreach ($inscriptionIds as $idInsc) {
                $state = $this->repository->groupPaymentState($legacyDb, $idInsc);
                if ($state === null) {
                    throw SifException::conflict(
                        'Group legacy inscription not found during payment projection'
                    );
                }
                if ((int) ($state['IDPAG'] ?? 0) !== $idpag) {
                    throw SifException::conflict(
                        'Group legacy inscription belongs to another IDPAG'
                    );
                }

                $due = $this->toCents((string) ($state['A_PAGAR'] ?? '0.00'));
                $current = $this->toCents((string) ($state['PAGAMENT'] ?? '0.00'));
                if ($due < 0 || $current < 0 || $current > $due) {
                    throw SifException::conflict('Invalid legacy group payment state');
                }

                $target = min($due, max(0, $remaining));
                $groupTotal += $due;
                $remaining -= $target;

                if ($current > $target) {
                    throw SifException::conflict(
                        'Legacy group payment is ahead of the SIF payment projection'
                    );
                }
                if ($current < $target) {
                    $this->repository->syncGroupPaymentTarget(
                        $legacyDb,
                        $idInsc,
                        $this->amount($target),
                        $movementDate
                    );
                }

                if ($target < $due) {
                    $fullyPaid = false;
                }
            }

            if ($remaining > 0 || $paidTotalCents > $groupTotal) {
                throw SifException::conflict(
                    'SIF group payment projection exceeds the legacy group obligation'
                );
            }

            if ($fullyPaid && $paidTotalCents === $groupTotal) {
                $this->repository->activatePaidGroupMorosos($legacyDb, $idpag);
            }

            if ($ownsTransaction) {
                $legacyDb->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $exception;
        }
    }
    public function syncPackFullPayment(
        \PDO $legacyDb,
        array $relations,
        string $movementDate
    ): void {
        foreach ($relations as $relation) {
            if (($relation['source_type'] ?? '') !== 'INSCRIPCIO' || !isset($relation['source_id'])) {
                continue;
            }

            $this->repository->syncPackFullPayment(
                $legacyDb,
                (int) $relation['source_id'],
                $movementDate
            );
        }
    }

    public function syncAfterSifSuccess(
        \PDO $legacyDb,
        array $relations,
        string $uuidFactura,
        string $numVisible,
        string $estatCobrament
    ): void {
        foreach ($relations as $relation) {
            $sourceType = strtoupper(trim((string) ($relation['source_type'] ?? '')));
            if (!isset($relation['source_id'])) {
                continue;
            }

            if ($sourceType === 'REGAL') {
                $this->repository->syncGiftSummary(
                    $legacyDb,
                    (int) $relation['source_id'],
                    $uuidFactura,
                    $numVisible,
                    $estatCobrament
                );
                continue;
            }

            if ($sourceType !== 'INSCRIPCIO') {
                continue;
            }

            $facturaRelacionada = isset($relation['factura_relacionada'])
                ? (int) $relation['factura_relacionada']
                : null;

            $this->repository->syncInscripcioSummary(
                $legacyDb,
                (int) $relation['source_id'],
                $facturaRelacionada,
                $uuidFactura,
                $numVisible,
                $estatCobrament
            );
        }
    }

    private function toCents(string $amount): int
    {
        $normalized = trim(str_replace(',', '.', $amount));
        if (!preg_match('/^-?\\d{1,10}(?:\\.\\d{1,2})?$/D', $normalized)) {
            throw SifException::validation('Invalid money amount');
        }

        $negative = str_starts_with($normalized, '-');
        if ($negative) {
            $normalized = substr($normalized, 1);
        }

        [$euros, $decimals] = array_pad(explode('.', $normalized, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
