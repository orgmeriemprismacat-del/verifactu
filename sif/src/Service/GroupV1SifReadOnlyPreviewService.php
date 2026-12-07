<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * A diagnostic projection, not a reconciler that can settle funds.
 * All SQL is SELECT; only the authenticated operator may compare independent
 * acquiring-bank evidence and authorize later SIF financial action.
 */
final class GroupV1SifReadOnlyPreviewService
{
    public function inspect(\PDO $sif, array $signed): array
    {
        $order = (string) ($signed['order'] ?? '');
        $cents = $signed['amount_cents'] ?? null;
        if (!preg_match('/^[0-9]{4,12}$/D', $order)
            || !is_int($cents) || $cents <= 0
            || !preg_match('/^[0-9]{4}$/D', (string) ($signed['response_code'] ?? ''))) {
            throw new \RuntimeException('GROUP_V1_PREVIEW_REFERENCE_INVALID');
        }
        if ($sif->inTransaction()) {
            throw new \RuntimeException('GROUP_V1_PREVIEW_REQUIRES_OWN_TRANSACTION');
        }
        self::assertDevelopmentDatabase($sif);
        try {
            if ($sif->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false) {
                throw new \RuntimeException('GROUP_V1_PREVIEW_ISOLATION_FAILED');
            }
            if ($sif->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY') === false
                || !$sif->inTransaction()) {
                throw new \RuntimeException('GROUP_V1_PREVIEW_TRANSACTION_FAILED');
            }
            $intentRows = $this->rows($sif,
                'SELECT UUID_INTENT, IDPAG, SOURCE_TYPE, STATUS, EXPECTED_AMOUNT, CURRENCY, TERMINAL
                   FROM redsys_payment_intent WHERE DS_ORDER = ? LIMIT 3', $order);
            $notifications = $this->rows($sif,
                'SELECT IDPAG, STATUS, IMPORT, SIGNATURE_VALID, RESPONSE_CODE
                   FROM redsys_notifications WHERE DS_ORDER = ? LIMIT 3', $order);
            $payments = $this->rows($sif,
                'SELECT UUID_PAYMENT, IDPAG, TIPUS_MOVIMENT, METODE, IMPORT, ESTAT
                   FROM payment_transaction WHERE DS_ORDER = ? LIMIT 3', $order);
            $allocations = [];
            foreach ($payments as $payment) {
                $uuid = (string) ($payment['UUID_PAYMENT'] ?? '');
                if ($uuid === '') throw new \RuntimeException('GROUP_V1_PAYMENT_WITHOUT_UUID');
                $allocations[$uuid] = $this->rows($sif,
                    'SELECT pa.IMPORT_ASSIGNAT, pa.UUID_FACTURA, f.ESTAT_FACTURA
                       FROM payment_allocation pa
                       LEFT JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
                      WHERE pa.UUID_PAYMENT = ? LIMIT 1001', $uuid);
            }
            $result = self::classify($signed, $intentRows, $notifications, $payments, $allocations);
            if (!$sif->commit()) {
                throw new \RuntimeException('GROUP_V1_PREVIEW_COMMIT_FAILED');
            }
            return $result;
        } catch (\Throwable $e) {
            if ($sif->inTransaction() && !$sif->rollBack()) {
                throw new \RuntimeException('GROUP_V1_PREVIEW_ROLLBACK_FAILED', 0, $e);
            }
            throw $e;
        }
    }

    /** Pure policy: even a matched, signed historical receipt is NEVER payable here. */
    public static function classify(
        array $signed,
        array $intents,
        array $notifications,
        array $payments,
        array $allocations
    ): array {
        $cents = $signed['amount_cents'] ?? null;
        $code = (string) ($signed['response_code'] ?? '');
        if (!is_int($cents) || $cents <= 0 || !preg_match('/^[0-9]{4}$/D', $code)) {
            throw new \RuntimeException('GROUP_V1_PREVIEW_EVIDENCE_INVALID');
        }
        $reasons = [
            'HISTORICAL_REDSYS_KEY_NOT_BANK_PROOF',
            'EXTERNAL_BANK_SETTLEMENT_PROOF_REQUIRED',
            'LEGACY_WEB_INVOICE_AND_RELATIONS_NOT_VERIFIED',
        ];
        // LIMIT 3 / LIMIT 1001 are sentinels, not complete record counts.
        $complete = count($intents) < 3 && count($notifications) < 3 && count($payments) < 3;
        foreach ($allocations as $rows) {
            if (count($rows) >= 1001) $complete = false;
        }
        $conflict = !$complete;
        if (!$complete) $reasons[] = 'SIF_EVIDENCE_LIMIT_REACHED';

        // Compare only database values; never use the unsigned GET IDPAG.
        // A matching IDPAG is consistency evidence, NOT fiscal ownership.
        $bindings = [];
        $missingBinding = false;
        foreach (array_merge($intents, $notifications, $payments) as $row) {
            $id = $row['IDPAG'] ?? null;
            if ((!is_string($id) && !is_int($id))
                || preg_match('/^[1-9][0-9]*$/D', (string) $id) !== 1) {
                $missingBinding = true;
                continue;
            }
            $bindings['id:' . (string) $id] = true;
        }
        if ($missingBinding) $reasons[] = 'SIF_ORDER_BINDING_INCOMPLETE';
        if (count($bindings) > 1) {
            $reasons[] = 'SIF_ORDER_BINDING_CONFLICT';
            $conflict = true;
        }
        if ((int) $code > 99) {
            $reasons[] = 'SIGNED_BANK_RESPONSE_DENIED';
            if ($payments) {
                $reasons[] = 'DENIED_CALLBACK_HAS_SIF_PAYMENT';
                $conflict = true;
            }
        }
        if (!$intents) $reasons[] = 'NO_TRUSTED_SIF_ORDER_ENROLLMENT_BINDING';
        if (count($intents) > 1) {
            $reasons[] = 'MULTIPLE_SIF_INTENTS';
            $conflict = true;
        }
        foreach ($intents as $row) {
            if (!in_array((string) ($row['SOURCE_TYPE'] ?? ''), ['GRUP'], true)
                || self::moneyCents($row['EXPECTED_AMOUNT'] ?? null) !== $cents
                || ($row['CURRENCY'] ?? null) !== 'EUR'
                || !preg_match('/^[0-9]{1,3}$/D', (string) ($row['TERMINAL'] ?? ''))
                || (int) $row['TERMINAL'] !== (int) ($signed['terminal'] ?? 0)) {
                $reasons[] = 'SIF_INTENT_SCOPE_OR_AMOUNT_CONFLICT';
                $conflict = true;
            }
            if (in_array((string) ($row['STATUS'] ?? ''), ['REVIEW', 'EXPIRED', 'CANCELLED', 'REVOKED'], true)) {
                $reasons[] = 'SIF_INTENT_REQUIRES_REVIEW';
            }
        }
        if (count($notifications) > 1) {
            $reasons[] = 'MULTIPLE_SIF_NOTIFICATIONS';
            $conflict = true;
        }
        foreach ($notifications as $row) {
            if ((int) ($row['SIGNATURE_VALID'] ?? 0) !== 1
                || self::moneyCents($row['IMPORT'] ?? null) !== $cents
                || (string) ($row['RESPONSE_CODE'] ?? '') !== $code) {
                $reasons[] = 'SIF_NOTIFICATION_CONFLICT';
                $conflict = true;
            }
        }
        if (count($payments) > 1) {
            $reasons[] = 'MULTIPLE_SIF_PAYMENTS_FOR_ORDER';
            $conflict = true;
        }
        foreach ($payments as $row) {
            $uuid = (string) ($row['UUID_PAYMENT'] ?? '');
            if ($uuid === ''
                || ($row['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
                || ($row['ESTAT'] ?? null) !== 'CONFIRMED'
                || ($row['METODE'] ?? null) !== 'REDSYS'
                || self::moneyCents($row['IMPORT'] ?? null) !== $cents) {
                $reasons[] = 'SIF_PAYMENT_CONFLICT';
                $conflict = true;
                continue;
            }
            $lines = $allocations[$uuid] ?? [];
            if (!$lines || count($lines) > 1000) {
                $reasons[] = 'SIF_ALLOCATIONS_MISSING_OR_AMBIGUOUS';
                $conflict = true;
                continue;
            }
            $sum = 0;
            foreach ($lines as $line) {
                $amount = self::moneyCents($line['IMPORT_ASSIGNAT'] ?? null);
                if ($amount === null || $amount <= 0
                    || ($line['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                    || !is_string($line['UUID_FACTURA'] ?? null)
                    || $line['UUID_FACTURA'] === '') {
                    $reasons[] = 'SIF_ALLOCATION_OR_INVOICE_CONFLICT';
                    $conflict = true;
                    break;
                }
                $sum += $amount;
            }
            if ($sum !== $cents) {
                $reasons[] = 'SIF_ALLOCATION_SUM_CONFLICT';
                $conflict = true;
            }
        }
        if ($payments && !$conflict) $reasons[] = 'EXISTING_SIF_CHARGE_REQUIRES_BANK_CROSSCHECK';
        if (!$payments) $reasons[] = 'NO_SIF_CHARGE_FOR_SIGNED_ORDER';
        return [
            'status' => 'REVIEW_REQUIRED',
            'result' => $conflict ? 'CONFLICT' : 'PENDING_RECONCILIATION',
            'reason_codes' => array_values(array_unique($reasons)),
            'sif_query_results_truncated' => !$complete,
            'evidence_counts_are_lower_bounds' => !$complete,
            'evidence_counts' => [
                'sif_intents' => count($intents),
                'sif_notifications' => count($notifications),
                'sif_payment_transactions' => count($payments),
                'sif_allocation_rows' => array_sum(array_map('count', $allocations)),
            ],
            'signed_bank_response_authorized' => (int) $code <= 99,
            'bank_settlement_verified' => false,
            'may_create_payment' => false,
            'may_create_invoice' => false,
            'may_change_web' => false,
            'ready_for_write' => false,
        ];
    }

    /** Check the configured database BEFORE connecting or recording an API nonce. */
    public static function assertDevelopmentConfiguration(array $config): void
    {
        $dsn = $config['db']['dsn'] ?? null;
        if (!in_array(($config['env'] ?? null), ['development', 'preproduction'], true) || !is_string($dsn)
            || !str_starts_with($dsn, 'mysql:')) {
            throw new \RuntimeException('GROUP_V1_PREVIEW_DATABASE_CONFIGURATION_FORBIDDEN');
        }
        $names = [];
        foreach (explode(';', substr($dsn, 6)) as $part) {
            $pair = explode('=', $part, 2);
            if (strtolower(trim($pair[0])) === 'dbname') $names[] = trim($pair[1] ?? '');
        }
        if ($names !== [(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')]) {
            throw new \RuntimeException('GROUP_V1_PREVIEW_DATABASE_CONFIGURATION_FORBIDDEN');
        }
    }

    /** Verify the physical connection BEFORE authentication writes its replay nonce. */
    public static function assertDevelopmentDatabase(\PDO $db): void
    {
        $stmt = $db->query('SELECT DATABASE()');
        if ($stmt === false || $stmt->fetchColumn() !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
            throw new \RuntimeException('GROUP_V1_PREVIEW_DATABASE_FORBIDDEN');
        }
    }

    private function rows(\PDO $db, string $sql, string $value): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute([$value])) {
            throw new \RuntimeException('GROUP_V1_PREVIEW_QUERY_FAILED');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) throw new \RuntimeException('GROUP_V1_PREVIEW_QUERY_FAILED');
        return $rows;
    }

    private static function moneyCents(mixed $value): ?int
    {
        try {
            if (!is_string($value) && !is_int($value)) return null;
            return GroupV1ReviewEvidence::cents((string) $value);
        } catch (\Throwable $ignored) {
            return null;
        }
    }
}
