<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository;

/**
 * Read-only, transaction-bound connector from a signed Redsys receipt to
 * SharedReceiptDistributionCoordinator. No invoice, CHARGE or fund movement
 * is written here. A caller must use the SAME transaction for settlement.
 */
final class SharedSifReceiptRoutePreparationService
{
    public function __construct(
        private ?SharedCommercialInvoiceCoverageRepository $coverage = null,
        private ?SharedReceiptDistributionCoordinator $coordinator = null,
        private ?RedsysNotificationRepository $notifications = null,
        private ?RedsysPaymentIntentRepository $intents = null
    ) {
        $this->coverage ??= new SharedCommercialInvoiceCoverageRepository();
        $this->coordinator ??= new SharedReceiptDistributionCoordinator();
        $this->notifications ??= new RedsysNotificationRepository();
        $this->intents ??= new RedsysPaymentIntentRepository();
    }

    /**
     * @return array<string,mixed> Immutable fiscal route + commercial identity.
     * $fiscalTiming MUST be supplied from server-approved fiscal classification.
     */
    public function prepare(
        \PDO $db,
        string $uuidOperation,
        string $dsOrder,
        string $fiscalTiming
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException('Shared receipt routing requires the enclosing SIF transaction');
        }
        if (trim($dsOrder) === '' || strlen($dsOrder) > 40
            || !in_array($fiscalTiming, ['ON_RECEIPT', 'PREINVOICE_REQUIRED'], true)) {
            throw SifException::validation('Shared receipt requires an approved fiscal timing and immutable order');
        }

        // Lock the notification and intent; never take amount/IDPAG/source
        // or fiscal recipient from a callback URL, browser, or legacy row.
        $notification = $this->notifications->findByDsOrder($db, $dsOrder, true);
        $intent = $this->intents->findByDsOrder($db, $dsOrder, true);
        if ($notification === null || $intent === null
            || (string) ($notification['STATUS'] ?? '') !== 'VALIDATED'
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || (int) ($notification['IDPAG'] ?? 0) <= 0
            || (int) ($notification['IDPAG'] ?? 0) !== (int) ($intent['IDPAG'] ?? 0)
            || !in_array((string) ($intent['SOURCE_TYPE'] ?? ''), ['PACK', 'GRUP'], true)) {
            throw SifException::conflict('Shared fiscal route requires a matching signed and validated Redsys intent');
        }
        // The provider currency and terminal must not contradict the
        // commercial intent when the validated callback carries them.
        $currency = trim((string) ($notification['CURRENCY_CODE'] ?? ''));
        $terminal = trim((string) ($notification['TERMINAL'] ?? ''));
        if ((string) ($intent['CURRENCY'] ?? '') !== 'EUR'
            || ($currency !== '' && $currency !== '978')
            || ($terminal !== '' && $terminal !== (string) ($intent['TERMINAL'] ?? ''))) {
            throw SifException::conflict('Signed Redsys currency or terminal conflicts with frozen intent');
        }
        $receipt = $this->money($notification['IMPORT'] ?? null);
        if ($receipt === '0.00' || $receipt !== $this->money($intent['EXPECTED_AMOUNT'] ?? null)) {
            throw SifException::conflict('Confirmed shared receipt differs from frozen Redsys amount');
        }
        $intentSnapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($intentSnapshot)
            || !is_array($intentSnapshot['operation'] ?? null)
            || !is_array($intentSnapshot['payment'] ?? null)
            || (int) ($intentSnapshot['payment']['idpag'] ?? 0) !== (int) $intent['IDPAG']
            || $this->money($intentSnapshot['payment']['amount'] ?? null) !== $receipt
            || strtolower(trim((string) ($intentSnapshot['operation']['uuid'] ?? '')))
                !== strtolower(trim($uuidOperation))) {
            throw SifException::conflict('Redsys intent refers to a different commercial operation');
        }

        $snapshot = $this->coverage->lockCoverage($db, $uuidOperation);
        if ($snapshot['source_type'] !== (string) $intent['SOURCE_TYPE']) {
            throw SifException::conflict('Commercial operation source differs from the signed Redsys intent');
        }
        [$participants, $recipient] = $this->participantsAndRecipient($db, $snapshot['uuid_operation']);
        if ($snapshot['recipient_key'] !== null && $snapshot['recipient_key'] !== $recipient) {
            throw SifException::conflict('Frozen commercial recipient differs from an issued invoice recipient');
        }

        $route = $this->coordinator->route(
            $snapshot['source_type'],
            (int) $intent['IDPAG'],
            $dsOrder,
            $snapshot['contract_total'],
            $snapshot['paid_before'],
            $receipt,
            $participants,
            $snapshot['issued_coverage'],
            $fiscalTiming
        );
        $route['uuid_operation'] = $snapshot['uuid_operation'];
        $route['fiscal_timing'] = $fiscalTiming;
        $route['participant_count'] = count($participants);
        return $route;
    }

    /**
     * @return array{0:list<array{id_insc:int,recipient_key:string}>,1:string}
     */
    private function participantsAndRecipient(\PDO $db, string $uuidOperation): array
    {
        $partyStmt = $db->prepare(
            'SELECT PARTY_KEY, PARTY_ROLE, NIF_CIF
             FROM commercial_operation_party WHERE UUID_OPERATION = ?
             ORDER BY PARTY_ROLE, PARTY_KEY FOR UPDATE'
        );
        $partyStmt->execute([$uuidOperation]);
        $payers = [];
        foreach ($partyStmt->fetchAll(\PDO::FETCH_ASSOC) as $party) {
            if ((string) ($party['PARTY_ROLE'] ?? '') === 'PAYER') {
                $key = $this->recipient((string) ($party['NIF_CIF'] ?? ''));
                $payers[$key] = true;
            }
        }
        // A different fiscal receiver requires explicit partitioned invoices;
        // do not substitute a group organizer/participant for the taxpayer.
        if (count($payers) !== 1) {
            throw SifException::conflict('Missing or multiple frozen commercial fiscal payers require review');
        }
        $recipient = (string) array_key_first($payers);

        $lineStmt = $db->prepare(
            'SELECT UUID_LINE, ORDRE, NET_AMOUNT, SNAPSHOT_JSON
             FROM commercial_operation_line
             WHERE UUID_OPERATION = ? ORDER BY ORDRE FOR UPDATE'
        );
        $lineStmt->execute([$uuidOperation]);
        $rows = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            throw SifException::conflict('Shared receipt has no commercial participants');
        }
        $participants = [];
        $seen = [];
        $order = 0;
        foreach ($rows as $row) {
            $scope = json_decode((string) ($row['SNAPSHOT_JSON'] ?? ''), true);
            $id = $scope['source_id'] ?? null;
            $order++;
            if (!is_array($scope) || (string) ($scope['source_type'] ?? '') !== 'INSCRIPCIO'
                || (!is_int($id) && !(is_string($id) && ctype_digit($id)))
                || (int) $id < 1 || isset($seen[(int) $id])
                || (int) ($row['ORDRE'] ?? 0) !== $order
                || $this->money($row['NET_AMOUNT'] ?? null) === '0.00') {
                throw SifException::conflict('Shared commercial participant scope is ambiguous or not reconciled');
            }
            $seen[(int) $id] = true;
            $participants[] = ['id_insc' => (int) $id, 'recipient_key' => $recipient];
        }
        return [$participants, $recipient];
    }

    private function recipient(string $nif): string
    {
        $value = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($nif)));
        if ($value === '' || strlen($value) > 150) {
            throw SifException::conflict('Fiscal recipient identity is not accredited');
        }
        return 'NIF:' . $value;
    }

    private function money(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared receipt requires exact frozen monetary amounts');
        }
        [$whole, $part] = array_pad(explode('.', $value, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($part, 2, '0', STR_PAD_RIGHT);
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
