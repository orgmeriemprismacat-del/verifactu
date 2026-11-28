<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

/**
 * UC-018 deployment bridge for gifts purchased before automatic GIFT
 * entitlement issuance existed.
 *
 * Read-only inventory is deliberately conservative. A historical unused gift
 * is backfillable only when SIF already contains one exact paid invoice and one
 * exact confirmed CHARGE allocated to that invoice.
 */
final class HistoricalGiftEntitlementBackfillService
{
    public function __construct(
        private CommercialEntitlementRepository $entitlements,
        private GiftEntitlementIssuerService $issuer
    ) {
    }

    public function inventory(
        \PDO $sifDb,
        \PDO $legacyDb,
        ?int $giftId = null
    ): array {
        if ($giftId !== null && $giftId <= 0) {
            throw SifException::validation('Invalid historical gift ID');
        }

        $sql = 'SELECT ID, CODI, IMPORT, FACT_REL, USAT, CCURS, NOM_CURS
                FROM regal';
        $params = [];
        if ($giftId !== null) {
            $sql .= ' WHERE ID = ?';
            $params[] = $giftId;
        }
        $sql .= ' ORDER BY ID';

        $statement = $legacyDb->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $gift) {
            if (!is_array($gift)) {
                continue;
            }
            $items[] = $this->assess($sifDb, $gift);
        }

        $summary = [
            'total' => count($items),
            'entitlement_present' => 0,
            'ready_to_backfill' => 0,
            'historical_used_no_backfill' => 0,
            'unpaid_no_right' => 0,
            'needs_review' => 0,
            'blocking_unused' => 0,
        ];

        foreach ($items as $item) {
            $status = (string) ($item['status'] ?? '');
            if ($status === 'ENTITLEMENT_PRESENT') {
                $summary['entitlement_present']++;
            } elseif ($status === 'READY_TO_BACKFILL') {
                $summary['ready_to_backfill']++;
                $summary['blocking_unused']++;
            } elseif ($status === 'HISTORICAL_USED_NO_BACKFILL') {
                $summary['historical_used_no_backfill']++;
            } elseif ($status === 'UNPAID_LEGACY_GIFT_NO_RIGHT') {
                $summary['unpaid_no_right']++;
            } else {
                $summary['needs_review']++;
                if (($item['legacy_used'] ?? true) === false) {
                    $summary['blocking_unused']++;
                }
            }
        }

        return [
            'ok' => true,
            'read_only' => true,
            'summary' => $summary,
            'items' => $items,
        ];
    }

    public function backfillOne(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $giftId
    ): array {
        if ($giftId <= 0) {
            throw SifException::validation('Invalid historical gift ID');
        }

        $statement = $legacyDb->prepare(
            'SELECT ID, CODI, IMPORT, FACT_REL, USAT, CCURS, NOM_CURS
             FROM regal WHERE ID = ?'
        );
        $statement->execute([$giftId]);
        $gift = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($gift)) {
            throw SifException::conflict('Historical gift was not found');
        }

        $assessment = $this->assess($sifDb, $gift);
        if ($assessment['status'] === 'ENTITLEMENT_PRESENT') {
            return [
                'ok' => true,
                'gift_id' => $giftId,
                'status' => 'ENTITLEMENT_PRESENT',
                'idempotency_reused' => true,
                'assessment' => $assessment,
            ];
        }

        if ($assessment['status'] !== 'READY_TO_BACKFILL') {
            throw SifException::conflict(
                'Historical gift is not safe to backfill: '
                . (string) $assessment['status']
            );
        }

        $evidence = (array) $assessment['evidence'];
        $reference = sprintf(
            'HISTORIC|REGAL:%d|PAYMENT:%s',
            $giftId,
            (string) $evidence['uuid_payment']
        );

        $result = $this->issuer->issue(
            $sifDb,
            [
                'ID' => $giftId,
                'CODI' => (string) $gift['CODI'],
                'CCURS' => (string) $gift['CCURS'],
                'IMPORT' => (string) $gift['IMPORT'],
            ],
            [
                'uuid_factura' => (string) $evidence['uuid_factura'],
                'uuid_payment' => (string) $evidence['uuid_payment'],
            ],
            $reference,
            'MIGRATION',
            'gift-entitlement-backfill'
        );

        return [
            'ok' => true,
            'gift_id' => $giftId,
            'status' => 'BACKFILLED',
            'idempotency_reused' => (bool) $result['idempotency_reused'],
            'uuid_operation' => (string) $result['uuid_operation'],
            'uuid_entitlement' => (string) $result['uuid_entitlement'],
            'holder_state' => (string) $result['holder_state'],
            'entitlement_status' => (string) $result['status'],
            'expires_at' => $result['expires_at'] ?? null,
            'evidence' => $evidence,
        ];
    }

    /**
     * Explicit, single-gift recovery of a previously missing expiry.
     * Preview is read-only. Apply requires the operator-reviewed original
     * payment date to match the committed evidence; never extend a right.
     */
    public function reconcileExpiry(
        \PDO $sifDb, \PDO $legacyDb, int $giftId,
        ?string $confirmedPurchaseDate = null
    ): array {
        if ($giftId <= 0 || $sifDb->inTransaction()
            || $sifDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $legacyDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::validation('Invalid gift validity recovery context');
        }
        $apply = $confirmedPurchaseDate !== null;
        if ($apply && !in_array(getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)) {
            throw SifException::forbidden('Gift validity recovery requires non-production authorization');
        }
        $giftStmt = $legacyDb->prepare('SELECT ID, CODI, IMPORT, FACT_REL, USAT, CCURS FROM regal WHERE ID=? LIMIT 2');
        if (!$giftStmt || !$giftStmt->execute([$giftId])) throw SifException::unavailable('Historical gift unavailable');
        $gifts = $giftStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($gifts)!==1) throw SifException::conflict('Historical gift not unique');
        $gift = $gifts[0];
        $amount = $this->moneyOrNull($gift['IMPORT'] ?? null);
        $legacyFactRel = $this->nullablePositiveInt($gift['FACT_REL'] ?? null);
        $code = trim((string)($gift['CODI'] ?? ''));
        if ($amount===null || \Prisma\Sif\Domain\DecimalAmount::cents($amount)<=0
            || $legacyFactRel===null || $this->nullablePositiveInt($gift['USAT']??null)!==null || $code==='') {
            throw SifException::conflict('Historical gift requires individual review');
        }
        $hash = hash('sha256',$code);
        if ($apply && !$sifDb->beginTransaction()) throw SifException::unavailable('Gift recovery transaction unavailable');
        try {
            // Same lock order as the original issuer: operation, then entitlement.
            $observed = $this->entitlements->findByCodeHash($sifDb,$hash,false);
            if ($observed===null) throw SifException::conflict('Use ordinary backfill for a missing right');
            $q = $sifDb->prepare('SELECT * FROM commercial_operation WHERE UUID_OPERATION=?'.($apply?' FOR UPDATE':''));
            if (!$q || !$q->execute([$observed['ORIGIN_UUID_OPERATION']])) throw SifException::unavailable('Gift origin unavailable');
            $ops=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($ops)!==1) throw SifException::conflict('Gift origin missing or ambiguous');
            $op=$ops[0];
            $ent=$this->entitlements->findByCodeHash($sifDb,$hash,$apply);
            $rule=json_decode((string)($ent['RULE_SNAPSHOT_JSON']??''),true);
            if ($ent===null || ($ent['UUID_ENTITLEMENT']??null)!==($observed['UUID_ENTITLEMENT']??null)
                || ($ent['ORIGIN_UUID_OPERATION']??null)!==$op['UUID_OPERATION']
                || ($ent['ENTITLEMENT_TYPE']??null)!=='GIFT'
                || ($ent['RULE_VERSION']??null)!==GiftEntitlementIssuerService::RULE_VERSION
                || !is_array($rule) || (int)($rule['legacy_gift_id']??0)!==$giftId
                || strtoupper((string)($rule['legacy_course_code']??''))!==strtoupper(trim((string)$gift['CCURS']))
                || ($ent['HOLDER_PARTY_KEY']??null)!==CommercialEntitlementRepository::unclaimedGiftHolderKey($hash)
                || !in_array($ent['STATUS']??null,['ISSUED','ACTIVE'],true)
                || ($ent['CURRENCY']??null)!=='EUR' || $this->moneyOrNull($ent['FACE_VALUE']??null)!==$amount
                || ($op['SOURCE_TYPE']??null)!=='REGAL' || ($op['OPERATION_TYPE']??null)!=='GIFT_PURCHASE'
                || (string)($op['SOURCE_ID']??'')!==(string)$giftId
                || !in_array($op['STATUS']??null,['PAID','INVOICED','COMPLETED'],true)
                || ($op['CURRENCY']??null)!=='EUR' || $this->moneyOrNull($op['NET_AMOUNT']??null)!==$amount) {
                throw SifException::conflict('Existing gift identity or state requires individual review');
            }
            $invoices=$this->invoiceEvidence($sifDb,$giftId);
            if(count($invoices)!==1 || $invoices[0]['UUID_FACTURA']!==$op['UUID_FACTURA']
                || (int)$invoices[0]['FACTURA_RELACIONADA']!==$legacyFactRel
                || $invoices[0]['ESTAT_FACTURA']!=='ISSUED' || $invoices[0]['ESTAT_COBRAMENT']!=='PAID'
                || $this->moneyOrNull($invoices[0]['TOTAL'])!==$amount) {
                throw SifException::conflict('Gift invoice evidence mismatch');
            }
            $charges=$this->confirmedChargeEvidence($sifDb,$op['UUID_FACTURA']);
            if(count($charges)!==1 || $charges[0]['UUID_PAYMENT']!==$op['UUID_PAYMENT']
                || $this->moneyOrNull($charges[0]['IMPORT'])!==$amount
                || $this->moneyOrNull($charges[0]['IMPORT_ASSIGNAT'])!==$amount) {
                throw SifException::conflict('Gift payment evidence mismatch');
            }
            $paid=$charges[0]['DATA_MOVIMENT'];
            $expires=GiftValidityPolicy::fromCommittedCharge($sifDb,$op['UUID_PAYMENT'],$op['UUID_FACTURA'],$amount);
            $current=$ent['EXPIRES_AT']??null;
            if ($current!==null && substr((string)$current,0,19)!==$expires) {
                throw SifException::conflict('Existing expiry differs; never overwrite it');
            }
            if ($apply && $confirmedPurchaseDate!==$paid) throw SifException::conflict('Reviewed purchase date differs from committed evidence');
            $changed=false;
            if ($apply && $current===null) {
                $update=$sifDb->prepare('UPDATE commercial_entitlement SET EXPIRES_AT=? WHERE UUID_ENTITLEMENT=? AND EXPIRES_AT IS NULL');
                if (!$update || !$update->execute([$expires,$ent['UUID_ENTITLEMENT']]) || $update->rowCount()!==1) {
                    throw SifException::conflict('Gift expiry changed concurrently');
                }
                $uuid=(new \Prisma\Sif\Domain\UuidGenerator())->generate();
                (new \Prisma\Sif\Repository\SifAuditEventRepository())->append($sifDb,[
                    'request_id'=>$uuid,'correlation_id'=>$uuid,'action'=>'GIFT_EXPIRY_RECONCILE','result'=>'SUCCEEDED',
                    'resource_type'=>'GIFT_CARD','resource_id'=>$ent['UUID_ENTITLEMENT'],
                    'source_environment'=>strtoupper((string)getenv('SIF_ENV')),'source_channel'=>'CLI','actor_type'=>'SYSTEM',
                    'actor_id'=>'historical-gift-expiry-recovery','reason_code'=>'UC017_ORIGINAL_CHARGE',
                    'before_snapshot'=>['expires_at'=>null],
                    'after_snapshot'=>['expires_at'=>$expires,'uuid_payment'=>$op['UUID_PAYMENT']],
                ]);
                $changed=true;
            }
            if ($apply && !$sifDb->commit()) throw SifException::unavailable('Gift expiry commit uncertain');
            return ['ok'=>true,'gift_id'=>$giftId,'uuid_entitlement'=>$ent['UUID_ENTITLEMENT'],
                'purchase_date'=>$paid,'expires_at'=>$expires,'previous_expiry'=>$current,
                'expired'=>GiftValidityPolicy::isUnavailable($expires),'read_only'=>!$apply,'changed'=>$changed];
        } catch (\Throwable $e) {
            if ($apply && $sifDb->inTransaction()) $sifDb->rollBack();
            throw $e;
        }
    }

    private function assess(\PDO $sifDb, array $gift): array
    {
        $giftId = $this->positiveInt($gift['ID'] ?? null);
        $code = trim((string) ($gift['CODI'] ?? ''));
        $course = strtoupper(trim((string) ($gift['CCURS'] ?? '')));
        $legacyUsedBy = $this->nullablePositiveInt($gift['USAT'] ?? null);
        $legacyUsed = $legacyUsedBy !== null;
        $legacyFactRel = $this->nullablePositiveInt($gift['FACT_REL'] ?? null);

        $base = [
            'gift_id' => $giftId,
            'legacy_used' => $legacyUsed,
            'legacy_used_enrollment_id' => $legacyUsedBy,
            'legacy_fact_rel' => $legacyFactRel,
            'code_hash' => $code === '' ? null : hash('sha256', $code),
        ];

        if ($giftId <= 0 || $code === '' || strlen($code) > 200) {
            return $base + [
                'status' => 'INVALID_LEGACY_GIFT',
                'reason' => 'Gift ID/code is invalid.',
            ];
        }

        $amount = $this->moneyOrNull($gift['IMPORT'] ?? null);
        if ($amount === null || (float) $amount <= 0.0 || $course === '') {
            return $base + [
                'status' => 'INVALID_LEGACY_GIFT',
                'reason' => 'Gift amount/course is invalid.',
            ];
        }

        $codeHash = hash('sha256', $code);
        $entitlement = $this->entitlements->findByCodeHash($sifDb, $codeHash, false);
        if ($entitlement !== null) {
            $type = strtoupper((string) ($entitlement['ENTITLEMENT_TYPE'] ?? ''));
            $faceValue = $this->moneyOrNull($entitlement['FACE_VALUE'] ?? null);
            $currency = strtoupper((string) ($entitlement['CURRENCY'] ?? ''));
            $status = strtoupper((string) ($entitlement['STATUS'] ?? ''));

            if ($type !== 'GIFT' || $faceValue !== $amount || $currency !== 'EUR') {
                return $base + [
                    'status' => 'CONFLICT_EXISTING_ENTITLEMENT',
                    'reason' => 'Existing entitlement does not match legacy gift value/type.',
                    'entitlement_status' => $status,
                ];
            }

            if (!$legacyUsed) {
                if (in_array($status, ['ISSUED', 'ACTIVE'], true)) {
                    if (GiftValidityPolicy::isUnavailable($entitlement['EXPIRES_AT'] ?? null)) {
                        return $base + [
                            'status' => 'GIFT_VALIDITY_REVIEW',
                            'reason' => 'Original expiry is missing, invalid or elapsed; verify historical purchase evidence.',
                            'entitlement_status' => $status,
                            'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
                            'expires_at' => $entitlement['EXPIRES_AT'] ?? null,
                        ];
                    }
                    return $base + [
                        'status' => 'ENTITLEMENT_PRESENT',
                        'entitlement_status' => $status,
                        'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
                    ];
                }

                if ($status === 'RESERVED') {
                    return $base + [
                        'status' => 'RESERVED_ENTITLEMENT_REVIEW',
                        'reason' => 'Unused legacy gift has a reserved SIF entitlement.',
                        'entitlement_status' => $status,
                    ];
                }

                return $base + [
                    'status' => 'CONFLICT_UNUSED_LEGACY_UNUSABLE_SIF',
                    'reason' => 'Unused legacy gift has a non-redeemable SIF entitlement.',
                    'entitlement_status' => $status,
                ];
            }

            if (in_array($status, ['ISSUED', 'ACTIVE', 'RESERVED'], true)) {
                return $base + [
                    'status' => 'USED_LEGACY_WITH_OPEN_SIF_ENTITLEMENT_REVIEW',
                    'reason' => 'Legacy gift is used but SIF entitlement remains open.',
                    'entitlement_status' => $status,
                ];
            }

            return $base + [
                'status' => 'ENTITLEMENT_PRESENT',
                'entitlement_status' => $status,
                'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
            ];
        }

        if ($legacyUsed) {
            return $base + [
                'status' => 'HISTORICAL_USED_NO_BACKFILL',
                'reason' => 'Gift was already consumed in legacy before entitlement backfill.',
            ];
        }

        $invoiceEvidence = $this->invoiceEvidence($sifDb, $giftId);
        if (count($invoiceEvidence) === 0) {
            if ($legacyFactRel === null) {
                return $base + [
                    'status' => 'UNPAID_LEGACY_GIFT_NO_RIGHT',
                    'reason' => 'Legacy gift has no confirmed invoice/payment marker.',
                ];
            }

            return $base + [
                'status' => 'MISSING_SIF_INVOICE',
                'reason' => 'Paid legacy gift has no SIF invoice relation.',
            ];
        }

        if ($legacyFactRel === null) {
            return $base + [
                'status' => 'LEGACY_PAYMENT_MARKER_MISSING_REVIEW',
                'reason' => 'SIF invoice evidence exists but legacy FACT_REL is not confirmed.',
                'invoice_count' => count($invoiceEvidence),
            ];
        }

        if (count($invoiceEvidence) > 1) {
            return $base + [
                'status' => 'AMBIGUOUS_SIF_INVOICE',
                'reason' => 'More than one SIF invoice is related to this gift.',
                'invoice_count' => count($invoiceEvidence),
            ];
        }

        $invoice = $invoiceEvidence[0];
        $invoiceTotal = $this->moneyOrNull($invoice['TOTAL'] ?? null);
        if ($invoiceTotal !== $amount
            || (int) ($invoice['FACTURA_RELACIONADA'] ?? 0) !== $legacyFactRel
            || strtoupper((string) ($invoice['ESTAT_COBRAMENT'] ?? '')) !== 'PAID'
            || strtoupper((string) ($invoice['ESTAT_FACTURA'] ?? '')) !== 'ISSUED'
        ) {
            return $base + [
                'status' => 'INVOICE_EVIDENCE_MISMATCH',
                'reason' => 'SIF invoice is not one exact ISSUED+PAID invoice for the gift.',
                'uuid_factura' => (string) ($invoice['UUID_FACTURA'] ?? ''),
            ];
        }

        $payments = $this->confirmedChargeEvidence(
            $sifDb,
            (string) $invoice['UUID_FACTURA']
        );
        if (count($payments) === 0) {
            return $base + [
                'status' => 'MISSING_CONFIRMED_CHARGE',
                'reason' => 'No confirmed CHARGE is allocated to the gift invoice.',
                'uuid_factura' => (string) $invoice['UUID_FACTURA'],
            ];
        }

        if (count($payments) > 1) {
            return $base + [
                'status' => 'AMBIGUOUS_CONFIRMED_CHARGE',
                'reason' => 'More than one confirmed CHARGE is allocated to the gift invoice.',
                'uuid_factura' => (string) $invoice['UUID_FACTURA'],
                'payment_count' => count($payments),
            ];
        }

        $payment = $payments[0];
        $paymentAmount = $this->moneyOrNull($payment['IMPORT'] ?? null);
        $allocatedAmount = $this->moneyOrNull($payment['IMPORT_ASSIGNAT'] ?? null);
        if ($paymentAmount !== $amount || $allocatedAmount !== $amount) {
            return $base + [
                'status' => 'PAYMENT_EVIDENCE_MISMATCH',
                'reason' => 'Confirmed CHARGE/allocation does not exactly match gift value.',
                'uuid_factura' => (string) $invoice['UUID_FACTURA'],
                'uuid_payment' => (string) ($payment['UUID_PAYMENT'] ?? ''),
            ];
        }

        try {
            $expiresAt = GiftValidityPolicy::expiryFromMovement($payment['DATA_MOVIMENT'] ?? null);
        } catch (SifException) {
            return $base + ['status' => 'GIFT_PURCHASE_DATE_REVIEW',
                'reason' => 'Confirmed charge has no valid original movement date.'];
        }
        if (GiftValidityPolicy::isUnavailable($expiresAt)) {
            return $base + ['status' => 'GIFT_VALIDITY_REVIEW',
                'reason' => 'Original purchase anniversary has elapsed; review historical coverage.',
                'expires_at' => $expiresAt];
        }
        return $base + [
            'status' => 'READY_TO_BACKFILL',
            'evidence' => [
                'uuid_factura' => (string) $invoice['UUID_FACTURA'],
                'uuid_payment' => (string) $payment['UUID_PAYMENT'],
                'amount' => $amount,
                'invoice_status' => (string) $invoice['ESTAT_FACTURA'],
                'payment_status' => (string) $payment['ESTAT'],
                'purchase_date' => $payment['DATA_MOVIMENT'],
                'expires_at' => $expiresAt,
                'payment_method' => (string) $payment['METODE'],
                'source_channel' => (string) $payment['SOURCE_CHANNEL'],
                'provider_reference_hash' => trim((string) ($payment['DS_ORDER'] ?? '')) === ''
                    ? null
                    : hash('sha256', (string) $payment['DS_ORDER']),
            ],
        ];
    }

    private function invoiceEvidence(\PDO $db, int $giftId): array
    {
        $statement = $db->prepare(
            "SELECT DISTINCT f.UUID_FACTURA, f.TOTAL, f.ESTAT_COBRAMENT,
                    f.ESTAT_FACTURA, f.SOURCE_CHANNEL, f.CREATED_AT,
                    fr.FACTURA_RELACIONADA
             FROM fact_rels fr
             INNER JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
             WHERE fr.SOURCE_TYPE = 'REGAL' AND fr.SOURCE_ID = ?
             ORDER BY f.CREATED_AT, f.UUID_FACTURA"
        );
        $statement->execute([$giftId]);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function confirmedChargeEvidence(\PDO $db, string $uuidInvoice): array
    {
        $statement = $db->prepare(
            "SELECT p.UUID_PAYMENT, p.TIPUS_MOVIMENT, p.METODE,
                    p.SOURCE_CHANNEL, p.IMPORT, p.DS_ORDER, p.ESTAT, p.DATA_MOVIMENT,
                    pa.IMPORT_ASSIGNAT
             FROM payment_allocation pa
             INNER JOIN payment_transaction p
                ON p.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
               AND pa.TIPUS_ASSIGNACIO = 'INVOICE_PAYMENT'
               AND p.TIPUS_MOVIMENT = 'CHARGE'
               AND p.ESTAT = 'CONFIRMED'
             ORDER BY p.CREATED_AT, p.UUID_PAYMENT"
        );
        $statement->execute([$uuidInvoice]);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function positiveInt(mixed $value): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : 0;
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return null;
        }

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function moneyOrNull(mixed $value): ?string
    {
        if (!is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }
}
