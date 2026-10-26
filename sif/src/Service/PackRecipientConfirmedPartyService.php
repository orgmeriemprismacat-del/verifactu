<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackRecipientCommercialPartyLockedPreviewRepository;
use Prisma\Sif\Repository\PackRecipientLockedHistoryRepository;

/**
 * Internal SIF producer for an authenticated PAY checkout confirmation.
 * DEC-UC088: the confirmed billing form defines the recipient, not the pupil,
 * cardholder or a separate staff approval. The caller must authenticate PAY
 * before invoking this service; request hashes alone are not authentication.
 * This binds commercial parties only, never a bank intent or fiscal invoice.
 */
final class PackRecipientConfirmedPartyService
{
    public function bindFirstPayment(
        PDO $db, string $operation, int $idpag, int $packId,
        array $trustedSnapshot, array $confirmation, string $amount
    ): array {
        $environment = strtoupper(trim((string) getenv('SIF_ENV')));
        if (!in_array($environment, ['TEST', 'TESTING', 'DEV', 'DEVELOPMENT'], true)
            || getenv('SIF_UC088_FISCAL_PARTY_WRITER_ENABLED') !== '1') {
            throw SifException::conflict('UC088 confirmed recipient binding is disabled');
        }
        if ($db->inTransaction()) {
            throw SifException::conflict('UC088 confirmed recipient binding owns its transaction');
        }
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
        $base = $confirmation;
        unset($base['recipient_payment_scope']);
        $normalized = PackBillingConfirmationPolicy::normalize($base, $trustedSnapshot, $idpag, $packId, $amount);
        if (($normalized['billing']['id_type'] ?? 'NIF') !== 'NIF') {
            throw SifException::conflict('UC088 scoped binding currently requires supported NIF identity');
        }
        $recipientKey = 'NIF:' . $normalized['billing']['nif'];
        $selected = $confirmation['recipient_payment_scope']['inscription_ids'] ?? null;
        if (!is_array($selected) || !array_is_list($selected) || $selected === []) {
            throw SifException::validation('UC088 confirmed enrollment subset is required');
        }
        return (new TransactionRunner($db))->run(function (PDO $db) use (
            $operation, $idpag, $packId, $trustedSnapshot, $confirmation, $amount, $recipientKey, $selected
        ): array {
            $history = (new PackRecipientLockedHistoryRepository())->lockHistory($db, $operation, $idpag);
            $op = $history['operation'];
            if ($op['SOURCE_ID'] !== 'IDPAG:' . $idpag . '|PACK:' . $packId
                || $op['STATUS'] !== 'READY_FOR_PAYMENT') {
                throw SifException::conflict('UC088 confirmation differs from current commercial operation');
            }
            foreach (['invoices', 'links', 'relations', 'payments', 'allocations', 'intents', 'notifications'] as $family) {
                if ($history[$family] !== []) {
                    throw SifException::conflict('UC088 existing fiscal or bank history requires subsequent-payment reconciliation');
                }
            }
            PackRecipientCommercialPartyReferenceGuard::assertComplete($operation, $history['lines'], $history['parties']);
            $parties = [];
            foreach ($history['parties'] as $party) $parties[$party['PARTY_KEY']] = $party;
            $signedItems = [];
            foreach ($trustedSnapshot['items'] as $item) {
                $signedItems[$item['inscription']['ID']] = $item['inscription'];
            }
            $scope = $commercial = [];
            $total = 0;
            foreach ($history['lines'] as $line) {
                $source = json_decode($line['SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
                $id = $source['source_id'];
                $net = $this->cents($line['NET_AMOUNT']);
                if ($line['LINE_TYPE'] !== 'PRODUCT' || $line['TAX_REGIME'] !== 'EXEMPT'
                    || $line['EXEMPTION_OR_NON_SUBJECT_REASON'] !== 'E1'
                    || $this->cents($line['GROSS_AMOUNT']) - $this->cents($line['DISCOUNT_AMOUNT']) !== $net
                    || $net <= 0 || !isset($signedItems[$id])
                    || $this->cents($signedItems[$id]['TOTAL'] ?? null) !== $net) {
                    throw SifException::conflict('UC088 signed commercial prices differ from locked SIF lines');
                }
                $party = $parties[$line['PARTICIPANT_PARTY_KEY']];
                $current = $party['PARTY_ROLE'] === 'BILLING_RECIPIENT' ? 'NIF:' . $party['NIF_CIF'] : null;
                if (in_array($id, $selected, true)) {
                    if ($current !== null && $current !== $recipientKey) {
                        throw SifException::conflict('UC088 existing fiscal recipient cannot be silently replaced');
                    }
                    // Prospective binding derives from the normalized, scoped
                    // checkout confirmation. Other pupils stay unconfirmed.
                    $current = $recipientKey;
                }
                $scope[] = [
                    'idpag' => $idpag, 'id_insc' => $id, 'uuid_line' => $line['UUID_LINE'],
                    'recipient_key' => $current, 'pending_amount' => $line['NET_AMOUNT'],
                    'coverage_status' => 'LOCKED_RECONCILED', 'invoice_uuid' => null,
                ];
                $commercial[] = [
                    'idpag' => $idpag, 'id_insc' => $id, 'uuid_line' => $line['UUID_LINE'],
                    'source_type' => 'INSCRIPCIO', 'commercial_net_amount' => $line['NET_AMOUNT'],
                    'pending_amount' => $line['NET_AMOUNT'],
                ];
                $total += $net;
            }
            if ($total !== $this->cents($op['NET_AMOUNT']) || count($signedItems) !== count($scope)) {
                throw SifException::conflict('UC088 complete signed family differs from SIF');
            }
            $planner = PackRecipientPaymentSlicePlanner::fromSelectedUnbilledScope($idpag, $scope, $recipientKey, $selected);
            $consent = PackRecipientScopedPaymentConsentPolicy::bind(
                $planner, $trustedSnapshot, $confirmation, $idpag, $packId, $amount, $recipientKey
            );
            $prepared = PackRecipientCommercialPartyPreparation::prepare($operation, $idpag, $consent, $commercial);
            $preview = (new PackRecipientCommercialPartyLockedPreviewRepository())->inspectLocked($db, $prepared);
            if ($preview['action'] === 'INSERT_PARTY_AND_LINK') {
                $this->execute($db,
                    'INSERT INTO commercial_operation_party
                        (UUID_OPERATION, PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO, EMAIL, SNAPSHOT_JSON)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$operation, $prepared['party_key'], 'BILLING_RECIPIENT', $prepared['recipient']['nif'],
                     $prepared['recipient']['name'], $prepared['recipient']['email'],
                     json_encode(['source' => 'PAY_CHECKOUT_CONFIRMED', 'confirmed_scope_hash' => $prepared['confirmed_scope_hash'],
                         'confirmation' => $consent], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
            foreach ($preview['bind_lines'] as $binding) {
                $updated = $this->execute($db,
                    'UPDATE commercial_operation_line SET PARTICIPANT_PARTY_KEY = ?
                      WHERE UUID_OPERATION = ? AND UUID_LINE = ? AND PARTICIPANT_PARTY_KEY = ?',
                    [$binding['to_party_key'], $operation, $binding['uuid_line'], $binding['from_party_key']]);
                if ($updated !== 1) throw SifException::conflict('UC088 recipient binding lost a locked commercial line');
            }
            $after = (new PackRecipientCommercialPartyLockedPreviewRepository())->inspectLocked($db, $prepared);
            if ($after['action'] !== 'ALREADY_BOUND') {
                throw SifException::conflict('UC088 confirmed recipient binding postcondition failed');
            }
            return ['status' => 'BOUND', 'uuid_operation' => $operation,
                'recipient_key' => $recipientKey, 'selected_inscription_ids' => $preview['selected_ids'],
                'unselected_inscription_ids' => $preview['untouched_ids'],
                'confirmed_scope_hash' => $prepared['confirmed_scope_hash'],
                'bank_intent_created' => false, 'invoice_created' => false];
        });
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::conflict('UC088 locked or signed commercial amount is not exact');
        }
        return (int) substr($value, 0, -3) * 100 + (int) substr($value, -2);
    }

    private function execute(PDO $db, string $sql, array $params): int
    {
        $query = $db->prepare($sql);
        if ($query === false || !$query->execute($params)) throw SifException::unavailable('UC088 recipient binding write failed');
        return $query->rowCount();
    }
}
