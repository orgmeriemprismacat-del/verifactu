<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

/**
 * UC-004/014: a before-payment invoice is existing fiscal coverage, not a
 * conflicting new invoice. Fail before redirecting a customer to Redsys if
 * this is not a single-enrolment, immutable and collectible original F1.
 *
 * The billing recipient is frozen by the issued invoice. The declared person
 * making the payment is independent of that fiscal recipient.
 */
final class CourseBeforePaymentCollectionGuard
{
    /**
     * Called under the enrolment InnoDB row lock at PAY checkout and checked
     * again at callback. Returns null only when no UC-004 coverage is claimed.
     */
    public function resolve(
        \PDO $db,
        int $idInsc,
        int $contractCents,
        int $paidCents,
        int $requestedCents,
        array $confirmedBilling,
        ?RedsysCustodyReturnedPriorGraph $custodyHistory = null,
        ?int $idpag = null
    ): ?string {
        $claims = (new InvoiceBeforePaymentCoverageRepository())->findClaims($db, [[
            'source_type' => 'INSCRIPCIO',
            'source_id' => $idInsc,
            'relation_type' => 'ORIGIN',
        ]], $db->inTransaction());
        if ($claims === []) {
            if($custodyHistory!==null)throw SifException::conflict('Custody history has no original invoice');
            return null;
        }
        if (count($claims) !== 1 || $idInsc <= 0 || $contractCents <= 0
            || $paidCents < 0 || $requestedCents <= 0
            || $paidCents + $requestedCents > $contractCents) {
            throw SifException::conflict('Course prior-invoice coverage is ambiguous or the balance changed');
        }
        $uuid = strtolower(trim((string) ($claims[0]['UUID_FACTURA'] ?? '')));
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid)) {
            throw SifException::conflict('Course prior invoice has no valid fiscal identifier');
        }
        $suffix = $db->inTransaction() ? ' FOR UPDATE' : '';
        $stmt = $db->prepare(
            "SELECT f.UUID_FACTURA, f.TOTAL, f.TIPUS_SERIE, f.TIPUS_FACTURA,
                    f.ESTAT_FACTURA, f.EMESA_ABANS_COBRAMENT, f.IDEMPOTENCY_KEY,
                    f.BILLING_NOM_RAO, f.BILLING_NIF_CIF, f.BILLING_ADRECA,
                    f.BILLING_CP, f.BILLING_POBLACIO, f.BILLING_PROVINCIA,
                    f.BILLING_PAIS, f.BILLING_EMAIL,
                    (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr
                     WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS ISSUE_ORDER,
                    EXISTS(SELECT 1 FROM factura_rectificacio x
                           WHERE x.UUID_FACTURA_RECTIFICADA=f.UUID_FACTURA) AS HAS_RECTIFICATION
             FROM factura f WHERE f.UUID_FACTURA = ?" . $suffix
        );
        $stmt->execute([$uuid]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice)
            || (string) $invoice['TIPUS_SERIE'] !== 'A'
            || (string) $invoice['TIPUS_FACTURA'] !== 'F1'
            || !in_array($invoice['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
            || (int) $invoice['EMESA_ABANS_COBRAMENT'] !== 1
            || (int) ($invoice['ISSUE_ORDER'] ?? 0) < 1
            ) {
            throw SifException::conflict('Course prior invoice is not an unrectified full-coverage F1');
        }

        $grouped=GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)
            &&GroupedUc004Coverage::isShared($db,$uuid,$db->inTransaction());
        if(!$grouped&&($invoice['ESTAT_FACTURA']!=='ISSUED'||(int)$invoice['HAS_RECTIFICATION']!==0))
            throw SifException::conflict('Course prior invoice requires fiscal reconciliation');
        $recipient=$invoice;
        if($grouped){
            $effective=GroupedUc004Coverage::effectiveDocument($db,$uuid,$db->inTransaction());
            if($effective!==$uuid){
                $q=$db->prepare('SELECT * FROM factura WHERE UUID_FACTURA=?'.$suffix);
                $q->execute([$effective]);$recipient=$q->fetch(\PDO::FETCH_ASSOC);
                if(!$recipient)throw SifException::conflict('Replacement fiscal recipient unavailable');
            }
        }

        // A different PAY recipient must not silently replace the legally
        // issued invoice recipient. The payer may, legitimately, be different.
        foreach ([
            'BILLING_NOM_RAO' => 'name', 'BILLING_NIF_CIF' => 'nif',
            'BILLING_ADRECA' => 'address', 'BILLING_CP' => 'cp',
            'BILLING_POBLACIO' => 'city', 'BILLING_PROVINCIA' => 'province',
            'BILLING_PAIS' => 'country', 'BILLING_EMAIL' => 'email',
        ] as $column => $key) {
            $expected = $confirmedBilling[$key] ?? null;
            if (!is_string($expected)) {
                throw SifException::conflict('Course prior invoice needs confirmed original billing data');
            }
            $actual = trim((string) ($recipient[$column] ?? ''));
            $expected = trim($expected);
            if ($key === 'nif') {
                $actual = strtoupper((string) preg_replace('/[\s.\-]+/', '', $actual));
                $expected = strtoupper((string) preg_replace('/[\s.\-]+/', '', $expected));
            }
            if (!hash_equals($actual, $expected)) {
                throw SifException::conflict('Confirmed recipient differs from the issued course invoice');
            }
        }

        if ($grouped) {
            if($custodyHistory!==null)throw SifException::conflict('Custody returned history is individual only');
            $members=GroupedUc004Coverage::readAll($db,$uuid,$db->inTransaction());
            $member=$members[$idInsc]??null;
            $paid=GroupedUc004Coverage::paidByMember($db,$uuid,$members,$db->inTransaction());
            if($member&&$this->cents($member['TOTAL'])!==$contractCents
                &&PartialInvoiceLinkRemainder::forClaim($db,$idInsc,$requestedCents,$contractCents,$paidCents)!==null)return null;
            if(!$member||$this->cents($member['TOTAL'])!==$contractCents
                ||$paid[$idInsc]!==$paidCents||$paidCents+$requestedCents>$contractCents)
                throw SifException::conflict('Grouped prior invoice does not match member contract and confirmed funds');
            return $uuid;
        }
        if($this->cents($invoice['TOTAL'])!==$contractCents){
            if(PartialInvoiceLinkRemainder::forClaim($db,$idInsc,$requestedCents,$contractCents,$paidCents)!==null)return null;
            throw SifException::conflict('Course prior invoice does not cover the contract');
        }

        // A multi-enrolment/grup invoice must be routed by its shared-payment
        // service, never by the single-enrolment CURS worker.
        $stmt = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, RELATION_TYPE FROM fact_rels
             WHERE UUID_FACTURA = ?' . $suffix
        );
        $stmt->execute([$uuid]);
        $originCount = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $relation) {
            if ((string) ($relation['RELATION_TYPE'] ?? '') !== 'ORIGIN') {
                continue;
            }
            ++$originCount;
            if ((string) ($relation['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                || (string) ($relation['SOURCE_ID'] ?? '') !== (string) $idInsc) {
                throw SifException::conflict('Course prior invoice belongs to a shared or different enrollment');
            }
        }
        if ($originCount !== 1) {
            throw SifException::conflict('Course prior invoice has ambiguous origin relations');
        }

        // Mirror the CURS worker's single-product-plus-discounts invariant,
        // so a Redsys charge cannot be accepted before discovering an
        // ineligible fiscal structure on callback.
        $stmt = $db->prepare(
            'SELECT ID, CONCEPTE, TOTAL, DESC_IMPORT, SOURCE_TYPE, SOURCE_ID, IMPORT_BASE FROM factura_linia
             WHERE UUID_FACTURA = ? ORDER BY ORDRE' . $suffix
        );
        $stmt->execute([$uuid]);
        $lines = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($lines) < 1 || count($lines) > 21) {
            throw SifException::conflict('Course prior invoice has ambiguous fiscal lines');
        }
        $courseChange = $idpag === null ? null
            : TransitionalCourseChangeCollectionEvidence::forCollection($db, $idInsc, $idpag);
        $feeAnchor=TransitionalCourseChangeCollectionEvidence::collectibleFeeLine(
            $courseChange,$uuid,$idInsc,$contractCents,$lines);
        if ($feeAnchor!==null) {
            TransitionalCourseChangeCollectionEvidence::assertFeeExistingReceipts($db,$courseChange);
        } else {
            $productCount = 0;
            $lineTotal = 0;
            foreach ($lines as $line) {
                $value = $this->signedCents($line['TOTAL'] ?? null);
                $sourceType = trim((string) ($line['SOURCE_TYPE'] ?? ''));
                $sourceId = trim((string) ($line['SOURCE_ID'] ?? ''));
                if ($sourceType === 'INSCRIPCIO' && $sourceId === (string) $idInsc) {
                    if ($value <= 0 || ++$productCount !== 1) {
                        throw SifException::conflict('Course prior invoice has duplicate product lines');
                    }
                } elseif ($value >= 0 || $sourceType !== '' || $sourceId !== ''
                    || $this->cents($line['DESC_IMPORT'] ?? null) !== -$value) {
                    throw SifException::conflict('Course prior invoice has foreign or invalid discount lines');
                }
                $lineTotal += $value;
            }
            if ($productCount !== 1 || $lineTotal !== $contractCents) {
                throw SifException::conflict('Course prior invoice lines do not cover the original contract');
            }
        }

        $stmt = $db->prepare(
            'SELECT pa.IMPORT_ASSIGNAT, p.UUID_PAYMENT, p.TIPUS_MOVIMENT, p.ESTAT
             FROM payment_allocation pa
             JOIN payment_transaction p ON p.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?' . $suffix
        );
        $stmt->execute([$uuid]);
        $verifiedCustodyReturns=$custodyHistory?->returnsFor($db,$uuid,$idInsc)??[];
        $allocated = 0;$seenReturns=[];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $allocation) {
            $payment=$allocation['UUID_PAYMENT']??null;
            if ($allocation['TIPUS_MOVIMENT']==='REFUND'&&$allocation['ESTAT']==='CONFIRMED'
                &&is_string($payment)&&isset($verifiedCustodyReturns[$payment])&&!isset($seenReturns[$payment])
                &&$verifiedCustodyReturns[$payment]===$this->cents($allocation['IMPORT_ASSIGNAT'])
                &&$db->inTransaction()) {
                // Only the custody owner can present a graph verified under
                // the same transaction. Normal checkout keeps the old guard.
                $seenReturns[$payment]=true;$allocated-=$verifiedCustodyReturns[$payment];continue;
            }
            if ((string) $allocation['ESTAT'] !== 'CONFIRMED'
                || !in_array((string) $allocation['TIPUS_MOVIMENT'], ['CHARGE', 'COMPENSATION'], true)) {
                throw SifException::conflict('Course prior invoice has unresolved or reversed money');
            }
            $allocated += $this->cents($allocation['IMPORT_ASSIGNAT']);
        }
        if ($courseChange !== null && $custodyHistory !== null) {
            throw SifException::conflict('Mixed UC071 and custody return coverage requires review.');
        }
        if ($courseChange !== null && $courseChange['invoice_uuid'] !== $uuid) {
            throw SifException::conflict('UC071 transfer belongs to a different invoice.');
        }
        $allocated = TransitionalCourseChangeCollectionEvidence::invoicePaid($courseChange, $uuid, $allocated, $contractCents);
        if (array_diff_key($verifiedCustodyReturns,$seenReturns)!==[] || $allocated !== $paidCents || $allocated + $requestedCents > $contractCents) {
            throw SifException::conflict('Course prior invoice does not match reconciled SIF funds');
        }
        return $uuid;
    }

    /**
     * A claimed before-payment invoice MUST receive this payment; no new F1,
     * substitution or alternative invoice can be routed under the same intent.
     */
    public function assertFrozenRoute(?string $claimedUuid, ?string $frozenUuid, array $plan, int $receiptCents): void
    {
        if ($claimedUuid === null && $frozenUuid === null) {
            return;
        }
        if ($claimedUuid === null || $frozenUuid === null
            || !hash_equals($claimedUuid, strtolower($frozenUuid))
            || ($plan['new_invoice_amount'] ?? null) !== null
            || count($plan['invoice_allocations'] ?? []) !== 1) {
            throw SifException::conflict('Before-payment invoice changed or receipt would issue another invoice');
        }
        $allocation = $plan['invoice_allocations'][0];
        if (strtolower((string) ($allocation['uuid_factura'] ?? '')) !== $claimedUuid
            || $this->cents($allocation['amount'] ?? null) !== $receiptCents) {
            throw SifException::conflict('Course receipt is not fully allocated to the frozen prior invoice');
        }
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount) && !is_int($amount)) {
            throw SifException::conflict('Invalid exact currency amount in prior invoice');
        }
        $value = (string) $amount;
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
            throw SifException::conflict('Invalid exact currency amount in prior invoice');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function signedCents(mixed $amount): int
    {
        if (!is_string($amount) || !preg_match('/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount)) {
            throw SifException::conflict('Invalid exact course invoice line amount');
        }
        if (str_starts_with($amount, '-')) {
            return -$this->cents(substr($amount, 1));
        }
        return $this->cents($amount);
    }
}
