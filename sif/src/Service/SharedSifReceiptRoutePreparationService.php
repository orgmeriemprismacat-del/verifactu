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
        if (array_key_exists('uc091_effective_members',$intentSnapshot)) {
            if ($snapshot['source_type'] !== 'GRUP') throw SifException::conflict('UC091 debt belongs to GRUP only');
            (new GroupIntentSnapshotValidator())->validate($intentSnapshot,(int)$intent['IDPAG'],(string)$intent['SOURCE_ID'],$receipt);
            $frozen=Uc091GroupInvoicePayloadVerifier::effectiveDebt($intentSnapshot);
            $current=(new SharedReceiptLegacyProjectionService())->readDebtFamily($db,$uuidOperation,null,'GRUP',(int)$intent['IDPAG']);
            if ($frozen!==$current || $snapshot['contract_total']!==$intentSnapshot['payment']['total']
                || $snapshot['paid_before']!==$intentSnapshot['payment']['paid_before'])
                throw SifException::conflict('UC091 confirmed receipt requires reconciliation of changed effective debt');
        }
        [$participants, $recipient] = $this->participantsAndRecipient(
            $db, $snapshot, (int) $intent['IDPAG']
        );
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
    /**
     * Read source, fiscal PAYER and enrollment-linked commercial lines under
     * the SAME transaction as the signed notification and fiscal coverage.
     * PAYER is a frozen fiscal billing scope, not bank refund ownership.
     *
     * @param array<string,mixed> $fiscal Authoritative locked coverage
     * @return array{0:list<array{id_insc:int,recipient_key:string}>,1:string}
     */
    private function participantsAndRecipient(
        \PDO $db,
        array $fiscal,
        int $idpag
    ): array {
        $uuidOperation = (string) ($fiscal['uuid_operation'] ?? '');
        $operationStmt = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, CLASSIFICATION_REASON
             FROM commercial_operation
             WHERE UUID_OPERATION = ? FOR UPDATE'
        );
        if ($operationStmt === false || $operationStmt->execute([$uuidOperation]) !== true) {
            throw SifException::unavailable('Shared receipt operation lookup unavailable');
        }
        $operation = $operationStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($operation)
            || !in_array((string) ($operation['SOURCE_TYPE'] ?? ''), ['PACK_PAYMENT', 'GRUP_INVOICE'], true)
            || (($operation['SOURCE_TYPE'] === 'PACK_PAYMENT') ? 'PACK' : 'GRUP')
                !== ($fiscal['source_type'] ?? null)) {
            throw SifException::conflict('Locked shared operation source differs from signed receipt');
        }

        $payerStmt = $db->prepare(
            "SELECT PARTY_KEY, PARTY_ROLE, NIF_CIF
             FROM commercial_operation_party
             WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PAYER'
             ORDER BY PARTY_KEY FOR UPDATE"
        );
        if ($payerStmt === false || $payerStmt->execute([$uuidOperation]) !== true) {
            throw SifException::unavailable('Shared receipt fiscal party lookup unavailable');
        }
        $payers = $payerStmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($payers === [] && SharedCheckoutFiscalRecipientPreflightGuard::scopedDirectGroupIdpag($operation) === $idpag) {
            $locked = (new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())
                ->lockForNewInvoice($db, $uuidOperation, $idpag);
            return self::scopedGroupParticipants($locked, $fiscal);
        }
        // Different PAYER rows are not merged merely because their NIFs match.
        if (count($payers) !== 1) {
            throw SifException::conflict('Shared fiscal operation requires precisely one billing PAYER');
        }

        $lineStmt = $db->prepare(
            'SELECT l.UUID_LINE, l.LINE_TYPE, l.NET_AMOUNT, l.SNAPSHOT_JSON,
                    l.PARTICIPANT_PARTY_KEY, p.PARTY_KEY, p.PARTY_ROLE
             FROM commercial_operation_line l
             JOIN commercial_operation_party p
               ON p.UUID_OPERATION = l.UUID_OPERATION
              AND p.PARTY_KEY = l.PARTICIPANT_PARTY_KEY
             WHERE l.UUID_OPERATION = ?
             ORDER BY l.ORDRE FOR UPDATE'
        );
        $lineStmt->execute([$uuidOperation]);
        $lines = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);

        foreach($lines as &$line)if(isset($fiscal['native_effective_prices'][$line['UUID_LINE']]))
            $line['NET_AMOUNT']=$fiscal['native_effective_prices'][$line['UUID_LINE']];
        unset($line);
        $binding=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::recipientBinding($db,$uuidOperation);
        $scope = (new SharedReceiptCommercialParticipantPolicy())->resolve(
            $fiscal,
            (string) $operation['SOURCE_ID'],
            $payers[0],
            $lines,
            $idpag,
            $binding['recipient_key']??null
        );
        return [$scope['participants'], $scope['recipient_key']];
    }

    /** Consume the exact scope already validated by the native coverage owner. */
    public static function scopedGroupParticipants(array $locked, array $fiscal): array
    {
        $participants = $locked['participants'] ?? null;
        $recipient = $locked['recipient_key'] ?? null;
        if (($locked['recipient_scoped_direct'] ?? null) !== true
            || ($locked['fiscal'] ?? null) !== $fiscal
            || ($fiscal['source_type'] ?? null) !== 'GRUP'
            || !is_string($recipient) || $recipient !== ($fiscal['recipient_key'] ?? null)
            || !is_array($participants) || count($participants) < 2) {
            throw SifException::conflict('Locked recipient-scoped GRUP coverage differs from receipt');
        }
        $seen = [];
        foreach ($participants as $participant) {
            $id = $participant['id_insc'] ?? null;
            if (!is_int($id) || $id <= 0 || isset($seen[$id]) || ($participant['recipient_key'] ?? null) !== $recipient) {
                throw SifException::conflict('Invalid recipient-scoped GRUP participant');
            }
            $seen[$id] = true;
        }
        return [$participants, $recipient];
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


