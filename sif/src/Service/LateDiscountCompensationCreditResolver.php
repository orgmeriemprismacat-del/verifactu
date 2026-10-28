<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;

/** Read-only graph bridge. A compensation receipt is not necessarily a credit UUID. */
final class LateDiscountCompensationCreditResolver
{
    public function creditForPayment(\PDO $db, string $paymentId): string
    {
        self::transaction($db);
        $paymentId = self::uuid($paymentId);
        $rows = self::rows($db,
            'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,PROVIDER_REF,IDEMPOTENCY_KEY '
            . 'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE', [$paymentId], 1);
        if (count($rows) !== 1 || self::uuid($rows[0]['UUID_PAYMENT'] ?? null) !== $paymentId
            || ($rows[0]['TIPUS_MOVIMENT'] ?? null) !== 'COMPENSATION') {
            throw new \DomainException('UC090 compensation transaction is missing or changed.');
        }
        $payment = $rows[0];
        $reference = $payment['PROVIDER_REF'] ?? null;
        if (!is_string($reference)) {
            throw new \DomainException('UC090 compensation receipt identity missing.');
        }
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $reference) === 1) {
            $credits = self::rows($db,
                'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE',
                [$reference], 1);
        } else {
            $key = $payment['IDEMPOTENCY_KEY'] ?? null;
            if (preg_match('/^COMP\|[a-f0-9]{64}$/D', $reference) !== 1
                || !is_string($key) || $key === '' || strlen($key) > 160) {
                throw new \DomainException('UC090 compensation application identity malformed.');
            }
            // Exact inverse of the canonical application reference. This also
            // finds historic applications with no enrollment-fund row. Never
            // infer the credit from invoice, holder, amount or a matching name.
            $credits = self::rows($db,
                "SELECT UUID_CREDIT FROM credit_balance WHERE BINARY CONCAT('COMP|',"
                . "SHA2(CONCAT(UUID_CREDIT,'|',?),256))=BINARY ? "
                . 'ORDER BY UUID_CREDIT LIMIT 2 FOR UPDATE', [$key, $reference], 1);
        }
        if (count($credits) !== 1
            || !CreditCompensationReceiptIdentity::matches($payment, (string)($credits[0]['UUID_CREDIT'] ?? ''))) {
            throw new \DomainException('UC090 compensation has no unique canonical credit.');
        }
        $credit = self::uuid($credits[0]['UUID_CREDIT']);
        $funds = self::rows($db,
            'SELECT UUID_PAYMENT,UUID_CREDIT,MOVEMENT_TYPE FROM enrollment_fund_movement '
            . "WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='COMPENSATION_ALLOCATION' "
            . 'ORDER BY ID LIMIT 301 FOR UPDATE', [$paymentId], 300);
        foreach ($funds as $fund) {
            if (self::uuid($fund['UUID_PAYMENT'] ?? null) !== $paymentId
                || self::uuid($fund['UUID_CREDIT'] ?? null) !== $credit
                || ($fund['MOVEMENT_TYPE'] ?? null) !== 'COMPENSATION_ALLOCATION') {
                throw new \DomainException('UC090 compensation receipt and fund lineage disagree.');
            }
        }
        return $credit;
    }

    /** Includes applications elsewhere, even when there is no fund-provenance edge. */
    public function paymentsForCredit(\PDO $db, string $creditId): array
    {
        self::transaction($db);
        $creditId = self::uuid($creditId);
        $rows = self::rows($db,
            'SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.PROVIDER_REF,p.IDEMPOTENCY_KEY '
            . "FROM payment_transaction p WHERE p.TIPUS_MOVIMENT='COMPENSATION' AND ("
            . 'BINARY p.PROVIDER_REF=BINARY ? OR '
            . "(p.IDEMPOTENCY_KEY IS NOT NULL AND p.IDEMPOTENCY_KEY<>'' AND "
            . "BINARY p.PROVIDER_REF=BINARY CONCAT('COMP|',SHA2(CONCAT(?,'|',p.IDEMPOTENCY_KEY),256))) OR "
            . 'EXISTS (SELECT 1 FROM enrollment_fund_movement f WHERE f.UUID_PAYMENT=p.UUID_PAYMENT '
            . "AND f.MOVEMENT_TYPE='COMPENSATION_ALLOCATION' AND f.UUID_CREDIT=?)) "
            . 'ORDER BY p.UUID_PAYMENT LIMIT 301 FOR UPDATE', [$creditId, $creditId, $creditId], 300);
        $ids = [];
        foreach ($rows as $row) {
            $id = self::uuid($row['UUID_PAYMENT'] ?? null);
            if (isset($ids[$id]) || ($row['TIPUS_MOVIMENT'] ?? null) !== 'COMPENSATION'
                || !CreditCompensationReceiptIdentity::matches($row, $creditId)) {
                throw new \DomainException('UC090 credit applications have inconsistent canonical identities.');
            }
            $ids[$id] = true;
        }
        ksort($ids, SORT_STRING);
        return array_keys($ids);
    }

    private static function transaction(\PDO $db): void
    {
        if (!$db->inTransaction()) throw new \LogicException('UC090 credit coverage requires caller-owned locks.');
    }

    private static function uuid(mixed $id): string
    {
        if (!is_string($id) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $id) !== 1) {
            throw new \DomainException('UC090 invalid compensation graph UUID.');
        }
        return strtolower($id);
    }

    private static function rows(\PDO $db, string $sql, array $args, int $maximum): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || $stmt->execute($args) !== true) {
            throw new \RuntimeException('UC090 compensation evidence query unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > $maximum) {
            throw new \DomainException('UC090 compensation graph is ambiguous or exceeds its review limit.');
        }
        return $rows;
    }
}
