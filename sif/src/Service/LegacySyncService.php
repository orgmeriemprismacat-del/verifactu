<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\LegacySyncRepository;

final class LegacySyncService
{
    public function __construct(private LegacySyncRepository $repository)
    {
    }

    public function syncGroupFullPayment(
        \PDO $legacyDb,
        array $relations,
        string $movementDate
    ): void {
        foreach ($relations as $relation) {
            if (($relation['source_type'] ?? '') !== 'INSCRIPCIO'
                || !isset($relation['source_id'])
            ) {
                continue;
            }

            $this->repository->syncGroupFullPayment(
                $legacyDb,
                (int) $relation['source_id'],
                $movementDate
            );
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
}
