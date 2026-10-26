<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

interface LegacyDivergenceSource
{
    /** Live, minimized snapshot of two independently read sources; never client data. */
    public function read(array $scope): array;
}
