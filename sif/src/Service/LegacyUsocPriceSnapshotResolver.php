<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class LegacyUsocPriceSnapshotResolver
{
    public function resolve(\PDO $legacyDb, array $context): array
    {
        $inscription = $context['inscription'] ?? null;
        $course = $context['course'] ?? null;
        if (!is_array($inscription) || !is_array($course)) {
            throw SifException::validation('USOC checkout requires course and inscription context');
        }

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) !== 4
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1
        ) {
            throw SifException::conflict('USOC discount is not validated for payment');
        }
        // This resolver models an entity-funded contractual course only.
        // It must never infer an entity debt from an ordinary USOC affiliate
        // discount identified by the same legacy TIPUS_DESC.
        if (($context['usoc_checkout_model'] ?? null)
            !== UsocCheckoutModelPolicy::ENTITY_FINANCING
        ) {
            throw SifException::conflict(
                'USOC entity financing requires explicitly classified trusted checkout context'
            );
        }

        $priceId = (int) ($course['ID_PREU'] ?? 0);
        if ($priceId <= 0) {
            throw SifException::validation('USOC course price identifier is missing');
        }

        $stmt = $legacyDb->prepare(
            "SELECT p.IMPORT AS BASE_AMOUNT, d.PREU AS STUDENT_AMOUNT
             FROM preu p
             INNER JOIN descomptes d ON d.ID_PREU = p.ID
             WHERE p.ID = ?
               AND d.TIPUS = 4
               AND p.DATAI <= CURRENT_TIMESTAMP
               AND (p.DATAF IS NULL OR CURRENT_TIMESTAMP <= p.DATAF)
               AND d.DATAI <= CURRENT_TIMESTAMP
               AND (d.DATAF IS NULL OR CURRENT_TIMESTAMP <= d.DATAF)"
        );
        $stmt->execute([$priceId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict(
                'USOC authoritative price snapshot is missing or ambiguous'
            );
        }

        $baseCents = $this->positiveMoneyToCents(
            $rows[0]['BASE_AMOUNT'] ?? null,
            'Invalid USOC base price'
        );
        $studentCents = $this->positiveMoneyToCents(
            $rows[0]['STUDENT_AMOUNT'] ?? null,
            'Invalid USOC student price'
        );
        if ($studentCents >= $baseCents) {
            throw SifException::conflict(
                'USOC discount must leave a positive entity-funded difference'
            );
        }

        $legacyStudentCents = $this->positiveMoneyToCents(
            $inscription['A_PAGAR'] ?? null,
            'Invalid USOC inscription payable amount'
        );
        if ($legacyStudentCents !== $studentCents) {
            throw SifException::conflict(
                'USOC inscription payable amount differs from the active discount price'
            );
        }

        return [
            'price_id' => $priceId,
            'base_amount' => $this->amount($baseCents),
            'student_amount' => $this->amount($studentCents),
            'entity_amount' => $this->amount($baseCents - $studentCents),
            // The entity's real payment is a financing share, NOT a
            // discount granted by PrisMa to the student.
            'discount_amount' => '0.00',
            'financing_mode' => 'ENTITY_SHARE',
            'discount_type' => 4,
        ];
    }

    private function positiveMoneyToCents(mixed $value, string $message): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation($message);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation($message);
        }

        return $cents;
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

