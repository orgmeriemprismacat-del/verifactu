<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only student balance projection.
 *
 * Monetary credit and promotional value are shown together for UX purposes,
 * but are never merged in persistence or treated as the same economic asset.
 */
final class StudentBalanceSummaryService
{
    public function __construct(
        private ?NovicePromotionStudentSummaryService $novice = null
    ) {
        $this->novice ??= new NovicePromotionStudentSummaryService();
    }

    public function byIdentity(\PDO $db, string $identity): array
    {
        $identity = $this->normalizeIdentity($identity);
        if ($identity === '') {
            throw SifException::validation('Student identity is required.');
        }

        $credits = $this->many(
            $db,
            "SELECT IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                    REVIEW_AFTER, ESTAT
             FROM credit_balance
             WHERE UPPER(REPLACE(REPLACE(REPLACE(COALESCE(HOLDER_NIF_CIF, ''), ' ', ''), '-', ''), '.', '')) = ?
             ORDER BY SOURCE_TYPE, SOURCE_ID, UUID_CREDIT",
            [$identity]
        );

        $monetaryAvailable = 0;
        $monetaryDetails = [];
        foreach ($credits as $credit) {
            $original = $this->cents((string) $credit['IMPORT_ORIGINAL']);
            $available = $this->cents((string) $credit['IMPORT_DISPONIBLE']);
            $status = strtoupper(trim((string) $credit['ESTAT']));
            if ($original < 0 || $available < 0 || $available > $original) {
                throw SifException::conflict('Student monetary credit is inconsistent.');
            }

            if ($status === 'ACTIVE') {
                $monetaryAvailable += $available;
            }

            $monetaryDetails[] = [
                'kind' => 'MONETARY_CREDIT',
                'source_type' => (string) $credit['SOURCE_TYPE'],
                'source_id' => $credit['SOURCE_ID'] === null ? null : (string) $credit['SOURCE_ID'],
                'original_amount' => $this->money($original),
                'available_amount' => $this->money($available),
                'status' => $status,
                'review_after' => $credit['REVIEW_AFTER'] === null ? null : (string) $credit['REVIEW_AFTER'],
                // Refundability depends on the credit source and the approved
                // withdrawal/refund policy; do not infer it from ACTIVE alone.
                'refundability' => 'SOURCE_POLICY',
            ];
        }

        $promotion = $this->novice->byIdentity($db, $identity);
        $promotionalAvailable = 0;
        foreach ((array) ($promotion['rights'] ?? []) as $right) {
            $displayStatus = strtoupper(trim((string) ($right['display_status'] ?? '')));
            if (!in_array($displayStatus, ['CANCELLED', 'EXPIRED'], true)) {
                $promotionalAvailable += $this->cents(
                    (string) ($right['available_amount'] ?? '0.00')
                );
            }
        }

        return [
            'total_available_amount' => $this->money($monetaryAvailable + $promotionalAvailable),
            'monetary_available_amount' => $this->money($monetaryAvailable),
            'promotional_available_amount' => $this->money($promotionalAvailable),
            'details' => [
                'monetary_credits' => $monetaryDetails,
                'promotional_rights' => (array) ($promotion['rights'] ?? []),
            ],
        ];
    }

    private function normalizeIdentity(string $identity): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($identity)));
    }

    private function many(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function cents(string $value): int
    {
        $value = trim($value);
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', $value, $match)) {
            throw SifException::validation('Invalid student balance amount.');
        }

        return ((int) $match[1] * 100)
            + (int) str_pad($match[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
