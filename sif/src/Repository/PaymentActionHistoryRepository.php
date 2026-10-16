<?php
namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class PaymentActionHistoryRepository
{
    /** Bounded keyset page; never returns raw changesets or banking payloads. */
    public function page(\PDO $db, array $criteria): array
    {
        $payment = $criteria['uuid_payment'] ?? null;
        $correlation = $criteria['correlation_id'] ?? null;
        if (($payment === null) === ($correlation === null)) {
            throw SifException::validation('Provide exactly one payment or correlation identifier');
        }
        if ($payment !== null && (!is_string($payment)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/Di', $payment) !== 1)) {
            throw SifException::validation('Invalid payment identifier');
        }
        if ($correlation !== null && (!is_string($correlation) || trim($correlation) === ''
            || mb_strlen($correlation, 'UTF-8') > 120)) {
            throw SifException::validation('Invalid correlation identifier');
        }
        $limit = $criteria['limit'] ?? 50;
        $before = $criteria['before_id'] ?? null;
        if (!is_int($limit) || $limit < 1 || $limit > 100
            || ($before !== null && (!is_int($before) || $before < 1))) {
            throw SifException::validation('Invalid audit page bounds');
        }
        $where = $payment !== null ? 'UUID_PAYMENT = ?' : 'CORRELATION_ID = ?';
        $params = [$payment ?? $correlation];
        if ($before !== null) { $where .= ' AND ID < ?'; $params[] = $before; }
        // LIMIT is an integer validated above; identifiers are fixed and values bound.
        $statement = $db->prepare('SELECT ID, UUID_EVENT, UUID_PAYMENT, REQUEST_ID,
            CORRELATION_ID, CAUSATION_ID, ACTION, RESULT, IS_TERMINAL,
            SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE,
            REASON_CODE, ERROR_CODE, OCCURRED_AT, RECORDED_AT
            FROM payment_action_event WHERE ' . $where . ' ORDER BY ID DESC LIMIT ' . ($limit + 1));
        if ($statement === false || $statement->execute($params) !== true) {
            throw new \RuntimeException('Payment audit history query failed');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        return ['events' => $rows, 'has_more' => $hasMore,
            'next_before_id' => $hasMore ? (int) $rows[array_key_last($rows)]['ID'] : null];
    }
}
