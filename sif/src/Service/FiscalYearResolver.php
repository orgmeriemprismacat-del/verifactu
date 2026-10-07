<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class FiscalYearResolver
{
    public function __construct(
        private ?\DateTimeImmutable $now = null
    ) {
    }

    public function currentIssueYear(): int
    {
        $now = $this->now ?? new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Madrid')
        );

        return (int) $now
            ->setTimezone(new \DateTimeZone('Europe/Madrid'))
            ->format('Y');
    }

    public function resolveNewInvoiceYear(mixed $requestedYear = null): int
    {
        $currentYear = $this->currentIssueYear();

        if ($requestedYear === null || $requestedYear === '') {
            return $currentYear;
        }

        if (is_int($requestedYear)) {
            $year = $requestedYear;
        } elseif (is_string($requestedYear) && preg_match('/^\d{4}$/D', trim($requestedYear)) === 1) {
            $year = (int) trim($requestedYear);
        } else {
            throw SifException::validation('Invalid fiscal year');
        }

        if ($year !== $currentYear) {
            throw SifException::validation(
                'Fiscal year must match the server-side invoice issue year'
            );
        }

        return $currentYear;
    }
}
