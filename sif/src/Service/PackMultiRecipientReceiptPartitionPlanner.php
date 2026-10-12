<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * PURE multi-recipient PACK receipt partition contract.
 *
 * Input buckets MUST be produced from complete SIF-locked commercial/fiscal
 * coverage (never browser, callback URL, or legacy PAGAMENT projections).
 * This class cannot prove the caller performed that read. Until the SIF lock
 * adapter and multi-F1 executor exist, DO NOT connect it to live settlement.
 *
 * No CHARGE, invoice, AEAT record or outbox is written here.
 */
final class PackMultiRecipientReceiptPartitionPlanner
{
    public static function plan(
        string $uuidOperation,
        int $idpag,
        string $dsOrder,
        string $receiptAmount,
        array $lockedBuckets
    ): array {
        self::uuid($uuidOperation);
        if ($idpag <= 0 || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)
            || count($lockedBuckets) < 2 || count($lockedBuckets) > 2000) {
            throw SifException::validation('Invalid PACK multi-recipient receipt identity or scope');
        }
        $amount = self::cents($receiptAmount);
        if ($amount <= 0) {
            throw SifException::validation('PACK receipt must be positive');
        }

        $rows = [];
        $identities = [];
        $lineIdentity = [];
        $newInscription = [];
        $invoiceRecipient = [];
        $recipients = [];
        $due = 0;
        foreach ($lockedBuckets as $raw) {
            if (!is_array($raw) || ($raw['coverage_status'] ?? null) !== 'LOCKED_RECONCILED') {
                throw SifException::conflict('PACK receipt has unverified fiscal coverage');
            }
            $id = $raw['id_insc'] ?? null;
            $line = $raw['uuid_line'] ?? null;
            $recipient = $raw['recipient_key'] ?? null;
            $invoice = $raw['invoice_uuid'] ?? null;
            $state = $raw['invoice_state'] ?? null;
            $issueOrder = $raw['issue_order'] ?? null;
            if (!is_int($id) || $id <= 0 || !is_string($line)
                || !is_string($recipient) || !preg_match('/^NIF:[A-Z0-9]{5,20}$/D', $recipient)) {
                throw SifException::validation('PACK receipt bucket has invalid enrollment or recipient');
            }
            self::uuid($line);
            if ($invoice !== null) {
                if (!is_string($invoice) || $state !== 'ISSUED_F1_UNRECTIFIED'
                    || !is_int($issueOrder) || $issueOrder <= 0) {
                    throw SifException::conflict('PACK prior invoice must be issued, unrectified and ordered');
                }
                self::uuid($invoice);
                $invoice = strtolower($invoice);
                if (isset($invoiceRecipient[$invoice])
                    && $invoiceRecipient[$invoice] !== $recipient) {
                    throw SifException::conflict('One existing PACK invoice has contradictory fiscal recipients');
                }
                $invoiceRecipient[$invoice] = $recipient;
            } elseif ($state !== 'NOT_ISSUED' || $issueOrder !== null) {
                throw SifException::conflict('PACK unissued coverage contains prior fiscal identity');
            }
            $uuidLine = strtolower($line);
            // One SIF commercial line can never change its legal recipient
            // or enrollment between earlier F1 coverage and this receipt.
            if (isset($lineIdentity[$uuidLine])
                && $lineIdentity[$uuidLine] !== [$id, $recipient]) {
                throw SifException::conflict('PACK commercial line has conflicting fiscal ownership');
            }
            $lineIdentity[$uuidLine] = [$id, $recipient];
            if ($invoice === null) {
                if (isset($newInscription[$id])) {
                    throw SifException::conflict('One PACK inscription has duplicate unissued fiscal buckets');
                }
                $newInscription[$id] = true;
            }
            $key = $uuidLine . '|' . ($invoice ?? 'NEW');
            if (isset($identities[$key])) {
                throw SifException::conflict('Duplicate PACK fiscal coverage bucket');
            }
            $identities[$key] = true;
            $pending = self::cents($raw['pending_amount'] ?? null);
            if ($pending <= 0) {
                throw SifException::conflict('PACK fiscal bucket has no positive pending coverage');
            }
            $due += $pending;
            $recipients[$recipient] = true;
            $rows[] = [
                'id_insc' => $id,
                'uuid_line' => $uuidLine,
                'recipient_key' => $recipient,
                'invoice_uuid' => $invoice,
                'issue_order' => $issueOrder,
                'pending_cents' => $pending,
            ];
        }
        if (count($recipients) < 2) {
            throw SifException::conflict('Use existing single-recipient PACK settlement for this fiscal scope');
        }
        if ($amount > $due) {
            throw SifException::conflict('PACK receipt exceeds verified global pending balance');
        }
        usort($rows, static function (array $a, array $b): int {
            return ($a['id_insc'] <=> $b['id_insc'])
                ?: (($a['issue_order'] ?? PHP_INT_MAX) <=> ($b['issue_order'] ?? PHP_INT_MAX))
                ?: strcmp($a['uuid_line'], $b['uuid_line']);
        });

        $remaining = $amount;
        $enrollments = [];
        $existing = [];
        $new = [];
        foreach ($rows as $row) {
            if ($remaining === 0) break;
            $cents = min($row['pending_cents'], $remaining);
            if ($cents <= 0) continue;
            $remaining -= $cents;
            $enrollments[] = [
                'id_insc' => $row['id_insc'],
                'uuid_line' => $row['uuid_line'],
                'recipient_key' => $row['recipient_key'],
                'invoice_uuid' => $row['invoice_uuid'],
                'amount' => self::money($cents),
            ];
            if ($row['invoice_uuid'] !== null) {
                $uuid = $row['invoice_uuid'];
                if (!isset($existing[$uuid])) {
                    $existing[$uuid] = [
                        'uuid_factura' => $uuid,
                        'recipient_key' => $row['recipient_key'],
                        'cents' => 0,
                    ];
                }
                $existing[$uuid]['cents'] += $cents;
            } else {
                $key = $row['recipient_key'];
                if (!isset($new[$key])) {
                    $new[$key] = [
                        'recipient_key' => $key,
                        'cents' => 0,
                        'inscription_ids' => [],
                        'line_allocations' => [],
                    ];
                }
                $new[$key]['cents'] += $cents;
                $new[$key]['inscription_ids'][$row['id_insc']] = true;
                $new[$key]['line_allocations'][] = [
                    'uuid_line' => $row['uuid_line'],
                    'id_insc' => $row['id_insc'],
                    'amount' => self::money($cents),
                ];
            }
        }
        if ($remaining !== 0 || $enrollments === []) {
            throw SifException::conflict('PACK receipt could not be partitioned exactly');
        }

        $existingParts = [];
        foreach ($existing as $part) {
            $existingParts[] = [
                'uuid_factura' => $part['uuid_factura'],
                'recipient_key' => $part['recipient_key'],
                'amount' => self::money($part['cents']),
            ];
        }
        usort($existingParts, static fn (array $a, array $b): int =>
            strcmp($a['uuid_factura'], $b['uuid_factura']));

        $newParts = [];
        foreach ($new as $part) {
            $ids = array_keys($part['inscription_ids']);
            sort($ids, SORT_NUMERIC);
            // Not a fiscal invoice number. Stable private idempotency scope.
            $key = 'SIF|PACK|MULTI|' . hash('sha256',
                strtolower($uuidOperation) . '|' . $dsOrder . '|' . $part['recipient_key']);
            $newParts[] = [
                'recipient_key' => $part['recipient_key'],
                'invoice_idempotency_key' => $key,
                'inscription_ids' => $ids,
                'amount' => self::money($part['cents']),
                'line_allocations' => $part['line_allocations'],
            ];
        }
        usort($newParts, static fn (array $a, array $b): int =>
            $a['inscription_ids'][0] <=> $b['inscription_ids'][0]);

        $check = 0;
        foreach ($existingParts as $part) $check += self::cents($part['amount']);
        foreach ($newParts as $part) $check += self::cents($part['amount']);
        if ($check !== $amount) {
            throw SifException::conflict('PACK fiscal invoice partitions do not reconcile to single receipt');
        }
        return [
            'uuid_operation' => strtolower($uuidOperation),
            'idpag' => $idpag,
            'ds_order' => $dsOrder,
            'receipt_amount' => self::money($amount),
            'currency' => 'EUR',
            'required_charge_count' => 1,
            'existing_invoice_allocations' => $existingParts,
            'new_invoice_partitions' => $newParts,
            'enrollment_allocations' => $enrollments,
            'unallocated_amount' => '0.00',
        ];
    }

    private static function uuid(string $value): void
    {
        if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $value)) {
            throw SifException::validation('PACK fiscal coverage UUID invalid');
        }
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value)
            || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
            throw SifException::validation('PACK monetary precision must be exact cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
