<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * DEC-UC088: pure payment partitions for ONE IDPAG with different recipients.
 *
 * Each row must come from a complete, SIF-locked, reconciled fiscal/commercial
 * scope. Nothing here checks that a caller actually held those locks: this
 * cannot be wired to a browser, Redsys writer or AEAT issuer by itself.
 *
 * Unlike the retired F-01 planner, each selected plan has ONE fiscal recipient
 * and never creates/reuses a DS_ORDER, UUID_PAYMENT or a fiscal invoice.
 */
final class PackRecipientPaymentSlicePlanner
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';

    /** @param array<string,array{cents:int,entries:list<array{id_insc:int,uuid_line:string,cents:int}>}> $parts */
    private function __construct(
        private readonly int $idpag,
        private readonly array $parts
    ) {}

    /**
     * Required row: idpag, id_insc, uuid_line, recipient_key (NIF:9 ASCII),
     * pending_amount (canonical EUR), coverage_status=LOCKED_RECONCILED.
     * Optional invoice_uuid (null or canonical UUID) must not cross recipients.
     *
     * @param list<array<string,mixed>> $lockedRows
     */
    public static function fromReconciledScope(int $idpag, array $lockedRows): self
    {
        if ($idpag <= 0 || !array_is_list($lockedRows)
            || count($lockedRows) < 2 || count($lockedRows) > 500) {
            throw SifException::validation('Invalid separated PACK payment scope');
        }
        $parts = [];
        $seenEnrollments = [];
        $seenLines = [];
        $invoiceRecipients = [];
        $allRecipients = [];
        foreach ($lockedRows as $row) {
            if (!is_array($row)
                || ($row['coverage_status'] ?? null) !== 'LOCKED_RECONCILED'
                || ($row['idpag'] ?? null) !== $idpag
                || !is_int($row['id_insc'] ?? null)
                || $row['id_insc'] <= 0
                || !is_string($row['uuid_line'] ?? null)
                || preg_match(self::UUID, $row['uuid_line']) !== 1
                || !is_string($row['recipient_key'] ?? null)
                || preg_match('/^NIF:[A-Z0-9]{9}$/D', $row['recipient_key']) !== 1) {
                throw SifException::conflict('PACK payment has untrusted fiscal coverage or recipient');
            }
            $id = $row['id_insc'];
            $line = $row['uuid_line'];
            $recipient = $row['recipient_key'];
            if (isset($seenEnrollments[$id]) || isset($seenLines[$line])) {
                throw SifException::conflict('Duplicate PACK enrollment or commercial line');
            }
            $seenEnrollments[$id] = true;
            $seenLines[$line] = true;
            $cents = self::cents($row['pending_amount'] ?? null, true);
            $invoice = $row['invoice_uuid'] ?? null;
            if ($invoice !== null) {
                if (!is_string($invoice) || preg_match(self::UUID, $invoice) !== 1
                    || (isset($invoiceRecipients[$invoice])
                        && $invoiceRecipients[$invoice] !== $recipient)) {
                    throw SifException::conflict('PACK existing invoice crosses fiscal recipients');
                }
                $invoiceRecipients[$invoice] = $recipient;
            }
            $allRecipients[$recipient] = true;
            if ($cents === 0) continue; // Prior verified coverage is not charged again.
            $parts[$recipient] ??= ['cents' => 0, 'entries' => []];
            $parts[$recipient]['cents'] += $cents;
            $parts[$recipient]['entries'][] = [
                'id_insc' => $id, 'uuid_line' => $line, 'cents' => $cents,
            ];
        }
        if (count($allRecipients) < 2 || $parts === []) {
            throw SifException::conflict('Use the current single-recipient PACK route or settle existing coverage');
        }
        ksort($parts, SORT_STRING);
        foreach ($parts as &$part) {
            usort($part['entries'], static fn (array $a, array $b): int =>
                ($a['id_insc'] <=> $b['id_insc']) ?: strcmp($a['uuid_line'], $b['uuid_line']));
        }
        unset($part);
        return new self($idpag, $parts);
    }

    /**
     * First split with other enrollments UNCONFIRMED. Only the chosen fiscal
     * receiver is known at this checkout. No other recipient may be invented
     * from a student, old PAYER, or shared IDPAG.
     *
     * The caller MUST read the entire PACK under SIF locks and verify zero
     * previous invoices, bank intents, notifications and charges. This PURE
     * factory never claims to hold locks or to authorize any money.
     *
     * @param list<array<string,mixed>> $completeLockedRows All commercial items
     * @param list<int> $selectedInscriptionIds PAY-confirmed receiver subset
     */
    public static function fromSelectedUnbilledScope(
        int $idpag,
        array $completeLockedRows,
        string $recipientKey,
        array $selectedInscriptionIds
    ): self {
        if ($idpag <= 0 || !array_is_list($completeLockedRows)
            || count($completeLockedRows) < 2 || count($completeLockedRows) > 500
            || preg_match('/^NIF:[A-Z0-9]{9}$/D', $recipientKey) !== 1
            || !array_is_list($selectedInscriptionIds)
            || $selectedInscriptionIds === [] || count($selectedInscriptionIds) > 500) {
            throw SifException::validation('Invalid selected PACK first-payment fiscal scope');
        }
        $selected = [];
        foreach ($selectedInscriptionIds as $id) {
            if (!is_int($id) || $id <= 0 || isset($selected[$id])) {
                throw SifException::validation('Invalid or duplicated selected PACK enrollment');
            }
            $selected[$id] = true;
        }
        $seenLines = [];
        $seenIds = [];
        $entries = [];
        foreach ($completeLockedRows as $row) {
            if (!is_array($row)
                || ($row['idpag'] ?? null) !== $idpag
                || ($row['coverage_status'] ?? null) !== 'LOCKED_RECONCILED'
                || !is_int($row['id_insc'] ?? null) || $row['id_insc'] <= 0
                || !is_string($row['uuid_line'] ?? null)
                || preg_match(self::UUID, $row['uuid_line']) !== 1
                || isset($seenLines[$row['uuid_line']])
                || isset($seenIds[$row['id_insc']])
                || ($row['invoice_uuid'] ?? null) !== null) {
                throw SifException::conflict('Incomplete or historically invoiced PACK selected scope');
            }
            $id = $row['id_insc'];
            $seenIds[$id] = true;
            $seenLines[$row['uuid_line']] = true;
            $amount = self::cents($row['pending_amount'] ?? null, true);
            $assigned = $row['recipient_key'] ?? null;
            if ($assigned !== null
                && (!is_string($assigned)
                    || preg_match('/^NIF:[A-Z0-9]{9}$/D', $assigned) !== 1)) {
                throw SifException::conflict('PACK has invalid frozen fiscal recipient');
            }
            if (isset($selected[$id])) {
                if ($assigned !== $recipientKey || $amount <= 0) {
                    throw SifException::conflict(
                        'Selected PACK enrollment lacks confirmed recipient or pending cents'
                    );
                }
                $entries[] = [
                    'id_insc' => $id,
                    'uuid_line' => $row['uuid_line'],
                    'cents' => $amount,
                ];
            }
            // Unselected rows may remain recipient_key=NULL; their checkout
            // will confirm identity later. Never materialize them here.
        }
        if (count($entries) !== count($selected)) {
            throw SifException::conflict('Selected enrollment not present in complete locked PACK family');
        }
        usort($entries, static fn(array $a, array $b): int =>
            ($a['id_insc'] <=> $b['id_insc']) ?: strcmp($a['uuid_line'], $b['uuid_line']));
        return new self($idpag, [
            $recipientKey => [
                'cents' => array_sum(array_column($entries, 'cents')),
                'entries' => $entries,
            ],
        ]);
    }

    /**
     * Selects exactly ONE recipient for ONE prospective CHARGE. The calling
     * bank/lock adapter must reserve its independent DS_ORDER/UUID_PAYMENT.
     * Never issue/charge based only on this pure output.
     *
     * @return array{idpag:int,recipient_key:string,receipt_amount:string,
     *   allocations:list<array{id_insc:int,uuid_line:string,amount:string}>,
     *   remaining_for_recipient:string}
     */
    public function selectPayment(string $recipientKey, string $amount, ?array $selectedInscriptionIds = null): array
    {
        if (!isset($this->parts[$recipientKey])) {
            throw SifException::conflict('Fiscal recipient has no verified payable PACK share');
        }
        $requested = self::cents($amount, false);
        if ($requested > $this->parts[$recipientKey]['cents']) {
            throw SifException::conflict('PACK receipt exceeds this recipient pending coverage');
        }
        // A scoped PAY confirmation may select SOME enrollments sharing
        // this recipient. Never allocate into the other enrollments merely
        // because they have the same NIF. A legacy/null selection retains
        // the preexisting deterministic oldest-enrollment behavior.
        $entries = $this->parts[$recipientKey]['entries'];
        $selected = null;
        if ($selectedInscriptionIds !== null) {
            if (!array_is_list($selectedInscriptionIds)
                || $selectedInscriptionIds === [] || count($selectedInscriptionIds) > 500) {
                throw SifException::validation('Invalid selected PACK payment enrollment list');
            }
            $selected = [];
            foreach ($selectedInscriptionIds as $id) {
                if (!is_int($id) || $id <= 0 || isset($selected[$id])) {
                    throw SifException::validation('PACK payment enrollment must be unique canonical ID');
                }
                $selected[$id] = true;
            }
            $entries = array_values(array_filter(
                $entries, static fn (array $line): bool => isset($selected[$line['id_insc']])
            ));
            if (count($entries) !== count($selected)) {
                throw SifException::conflict('PACK selected enrollment belongs to another recipient or is fully covered');
            }
            $selectable = array_sum(array_column($entries, 'cents'));
            if ($requested > $selectable) {
                throw SifException::conflict('PACK payment exceeds selected enrollment pending balance');
            }
        }

        $remaining = $requested;
        $allocations = [];
        foreach ($entries as $entry) {
            if ($remaining === 0) break;
            $applied = min($remaining, $entry['cents']);
            $allocations[] = [
                'id_insc' => $entry['id_insc'],
                'uuid_line' => $entry['uuid_line'],
                'amount' => self::money($applied),
            ];
            $remaining -= $applied;
        }
        if ($remaining !== 0) {
            throw SifException::conflict('PACK recipient funds cannot be allocated exactly');
        }
        if ($selected !== null) {
            $appliedIds = array_column($allocations, 'id_insc');
            sort($appliedIds, SORT_NUMERIC);
            $confirmedIds = array_keys($selected);
            sort($confirmedIds, SORT_NUMERIC);
            if ($appliedIds !== $confirmedIds) {
                throw SifException::conflict('PACK payment must allocate positive cents to every selected enrollment');
            }
        }
        return [
            'idpag' => $this->idpag,
            'recipient_key' => $recipientKey,
            'receipt_amount' => self::money($requested),
            'allocations' => $allocations,
            'remaining_for_recipient' => self::money($this->parts[$recipientKey]['cents'] - $requested),
        ];
    }

    /** @return list<array{recipient_key:string,pending_amount:string,inscription_ids:list<int>}> */
    public function payableRecipients(): array
    {
        $result = [];
        foreach ($this->parts as $recipient => $part) {
            $result[] = [
                'recipient_key' => $recipient,
                'pending_amount' => self::money($part['cents']),
                'inscription_ids' => array_column($part['entries'], 'id_insc'),
            ];
        }
        return $result;
    }

    private static function cents(mixed $raw, bool $allowZero): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $raw) !== 1) {
            throw SifException::validation('PACK recipient amount must be canonical exact cents');
        }
        [$euros, $fraction] = explode('.', $raw, 2);
        $cents = (int) $euros * 100 + (int) $fraction;
        if (!$allowZero && $cents <= 0) {
            throw SifException::validation('PACK receipt must contain positive funds');
        }
        return $cents;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
