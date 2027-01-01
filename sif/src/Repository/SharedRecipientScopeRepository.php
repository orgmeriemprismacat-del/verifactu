<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\RecipientScopedReceiptEvidence;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\SharedEnrollmentOrderedNetSharePlanner;

/**
 * Authoritative, transaction-scoped UC-088 commercial/fiscal/money reader.
 *
 * Reads the COMPLETE operation, including unselected enrollments. Fiscal
 * recipients come from explicit bindings or original issued invoices, never
 * from PAYER/PARTICIPANT. Quantitative EXTERNAL_ALLOCATION lots reconcile the
 * real payment_allocation rows even when a fiscal invoice has several lines.
 */
final class SharedRecipientScopeRepository
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';

    public function lockScope(PDO $db, string $uuidOperation, int $idpag, ?string $ignoreDsOrder = null,bool $retryPreview=false): array
    {
        return $this->readLockedScope($db,$uuidOperation,$idpag,$ignoreDsOrder,null,$retryPreview);
    }

    /**
     * Only the administrative bank-verified retirement owner calls this.
     * Validate the frozen PACK request, all current lines and its exact prior
     * allocation without treating the candidate as either approved or paid.
     * No writes, no minting of new commands and no exemption in ordinary checkout.
     */
    public function lockForVerifiedPackRetirement(PDO $db,string $uuidOperation,int $idpag,array $intent):void
    {
        if (!$db->inTransaction() || ($intent['SOURCE_TYPE']??null)!=='PACK'
            || ($intent['STATUS']??null)!=='PENDING' || (int)($intent['IDPAG']??0)!==$idpag
            || !is_string($intent['DS_ORDER']??null))
            throw SifException::conflict('Invalid scoped PACK retirement candidate');
        $bank=new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator());
        $bank->assertNoBankEvidenceForPendingSharedRetirement($db,$intent);
        $frozen=(new RecipientScopedReceiptEvidence())->frozen($db,$intent['DS_ORDER'],true);
        $receipt=$frozen['scope'];
        if($frozen['intent']!==$intent || ($frozen['request']['STATUS']??null)!=='PENDING'
            || $receipt['uuid_operation']!==$uuidOperation || $receipt['idpag']!==$idpag
            || $receipt['source_type']!=='PACK')
            throw SifException::conflict('Scoped PACK retirement differs from its frozen request');
        $scope=$this->readLockedScope($db,$uuidOperation,$idpag,null,$intent);
        $plan=$this->selectLockedPayment($scope,$receipt['recipient_key'],$receipt['inscription_ids'],$receipt['receipt_amount']);
        $hash=$frozen['snapshot']['scoped_receipt']['scope_sha256']??null;
        $validator=new PayloadIdempotencyValidator();
        if(!is_string($hash)||!hash_equals($hash,$scope['scope_sha256'])
            || !hash_equals($validator->calculateHash($receipt['allocations']),$validator->calculateHash($plan['allocations'])))
            throw SifException::conflict('Scoped PACK retirement no longer matches frozen allocation and balance');
    }

    private function readLockedScope(PDO $db,string $uuidOperation,int $idpag,?string $ignoreDsOrder,?array $retiringIntent,bool $retryPreview=false):array
    {
        if (!$db->inTransaction() || preg_match(self::UUID, $uuidOperation) !== 1 || $idpag < 1
            || ($ignoreDsOrder !== null && preg_match('/^[A-Za-z0-9]{4,40}$/D', $ignoreDsOrder) !== 1)) {
            throw SifException::conflict('Recipient payment scope requires a canonical operation and active SIF transaction');
        }
        $operations = $this->all($db, 'SELECT * FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE', [$uuidOperation]);
        $operation = $operations[0] ?? null;
        if (count($operations) !== 1 || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || ($operation['CLASSIFICATION'] ?? null) !== 'BILLABLE'
            || !in_array($operation['SOURCE_TYPE'] ?? null, ['PACK_PAYMENT', 'GRUP_INVOICE'], true)
            || in_array($operation['STATUS'] ?? null, ['CANCELLED','VOID','REJECTED','REVIEW','EXPIRED','WITHDRAWN'], true)) {
            throw SifException::conflict('Recipient payment requires an active qualified PACK/GRUP obligation');
        }
        $source = $operation['SOURCE_TYPE'] === 'PACK_PAYMENT' ? 'PACK' : 'GRUP';
        $sourceId = $operation['SOURCE_ID'] ?? null;
        if (!is_string($sourceId) || ($source === 'GRUP' ? $sourceId !== 'IDPAG:' . $idpag
            : preg_match('/^IDPAG:' . $idpag . '\\|PACK:[1-9][0-9]*$/D', $sourceId) !== 1)) {
            throw SifException::conflict('Recipient payment operation does not belong to this IDPAG');
        }
        $rawLines = $this->all($db, 'SELECT * FROM commercial_operation_line WHERE UUID_OPERATION = ? ORDER BY ORDRE, UUID_LINE FOR UPDATE', [$uuidOperation]);
        $parties = $this->all($db, 'SELECT * FROM commercial_operation_party WHERE UUID_OPERATION = ? ORDER BY PARTY_KEY, PARTY_ROLE FOR UPDATE', [$uuidOperation]);
        $bindings = $this->all($db, 'SELECT * FROM commercial_operation_line_recipient
            WHERE UUID_OPERATION = ? OR UUID_LINE IN
                (SELECT UUID_LINE FROM commercial_operation_line WHERE UUID_OPERATION = ?)
            ORDER BY UUID_LINE FOR UPDATE', [$uuidOperation,$uuidOperation]);
        if (count($rawLines) < ($source === 'PACK' ? 2 : 1) || count($rawLines) > 500 || count($parties) > 1500) {
            throw SifException::conflict('Recipient payment operation has an incomplete commercial family');
        }
        $partyMap = [];
        foreach ($parties as $party) {
            $key = (string) $party['PARTY_KEY'] . '|' . (string) $party['PARTY_ROLE'];
            if (isset($partyMap[$key])) throw SifException::conflict('Duplicate commercial party');
            $partyMap[$key] = $party;
        }
        $bindingMap = [];
        foreach ($bindings as $binding) {
            $uuid = $binding['UUID_LINE'] ?? null;
            $partyKey = $binding['PARTY_KEY'] ?? null;
            $party = is_string($partyKey) ? ($partyMap[$partyKey . '|BILLING_RECIPIENT'] ?? null) : null;
            if (!is_string($uuid) || isset($bindingMap[$uuid]) || !is_array($party)
                || ($binding['UUID_OPERATION'] ?? null) !== $uuidOperation
                || ($binding['PARTY_ROLE'] ?? null) !== 'BILLING_RECIPIENT'
                || !is_string($binding['CONSENT_SHA256'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $binding['CONSENT_SHA256']) !== 1) {
                throw SifException::conflict('Recipient line binding has no immutable fiscal party');
            }
            $bindingMap[$uuid] = ['recipient_key' => $this->partyRecipient($party),
                'party_key' => $partyKey, 'consent_sha256' => $binding['CONSENT_SHA256']];
        }
        $lines = []; $byUuid = []; $byId = []; $netTotal = 0;
        foreach ($rawLines as $i => $line) {
            $uuid = $line['UUID_LINE'] ?? null;
            $snapshot = $this->decode($line['SNAPSHOT_JSON'] ?? null);
            $id = $snapshot['source_id'] ?? null;
            if (is_string($id) && preg_match('/^[1-9][0-9]*$/D', $id) === 1) $id = (int) $id;
            $participant = $line['PARTICIPANT_PARTY_KEY'] ?? null;
            $matched = [];
            foreach (['PAYER','PARTICIPANT','BILLING_RECIPIENT'] as $role) {
                if (is_string($participant) && isset($partyMap[$participant . '|' . $role])) $matched[] = $partyMap[$participant . '|' . $role];
            }
            if (!is_string($uuid) || preg_match(self::UUID, $uuid) !== 1 || isset($byUuid[$uuid])
                || (int) ($line['ORDRE'] ?? 0) !== $i + 1 || ($line['LINE_TYPE'] ?? null) !== 'PRODUCT'
                || ($line['PRODUCT_TYPE'] ?? null) !== 'CURS' || ($line['TAX_REGIME'] ?? null) !== 'EXEMPT'
                || ($line['EXEMPTION_OR_NON_SUBJECT_REASON'] ?? null) !== 'E1'
                || $this->cents($line['TAX_RATE'] ?? null) !== 0 || $this->cents($line['TAX_AMOUNT'] ?? null) !== 0
                || !is_int($id) || $id <= 0 || isset($byId[$id]) || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO'
                || count($matched) !== 1 || (($snapshot['idpag'] ?? $idpag) != $idpag)) {
                throw SifException::conflict('Recipient payment has an ambiguous frozen enrollment or tax scope');
            }
            $gross = $this->cents($line['GROSS_AMOUNT'] ?? null);
            $discount = $this->cents($line['DISCOUNT_AMOUNT'] ?? null);
            $net = $this->cents($line['NET_AMOUNT'] ?? null);
            if ($net <= 0 || $gross - $discount !== $net) throw SifException::conflict('Recipient commercial cents do not reconcile');
            $recipient = $bindingMap[$uuid]['recipient_key'] ?? null;
            if ($matched[0]['PARTY_ROLE'] === 'BILLING_RECIPIENT') {
                $legacyRecipient = $this->partyRecipient($matched[0]);
                if ($recipient !== null && $recipient !== $legacyRecipient) throw SifException::conflict('Recipient binding differs from original fiscal party');
                $recipient = $legacyRecipient;
            }
            $lines[] = [
                'uuid_line' => $uuid, 'id_insc' => $id, 'idpag' => $idpag, 'source_type' => 'INSCRIPCIO',
                'ordinal' => $i + 1, 'recipient_key' => $recipient, 'description' => (string) $line['DESCRIPTION'],
                'title' => (string) $line['DESCRIPTION'],
                'gross_amount' => $this->money($gross), 'discount_amount' => $this->money($discount),
                'net_amount' => $this->money($net), 'commercial_net_amount' => $this->money($net),
                'covered_before' => '0.00', 'paid_before' => '0.00', 'pending_amount' => $this->money($net),
                'discount_materialized_before' => '0.00', 'tax_regime' => 'EXEMPT', 'exemption_reason' => 'E1',
                'discount_origin' => (string) ($snapshot['discount_origin'] ?? ''),
                'discount_text' => (string) ($snapshot['discount_text'] ?? ''), 'coverage_status' => 'LOCKED_RECONCILED',
            ];
            $byUuid[$uuid] = $i; $byId[$id] = $uuid; $netTotal += $net;
            unset($bindingMap[$uuid]);
        }
        if ($bindingMap !== [] || $netTotal !== $this->cents($operation['NET_AMOUNT'] ?? null)) {
            throw SifException::conflict('Recipient operation total or binding membership differs from frozen lines');
        }
        $links = $this->all($db, 'SELECT l.*, fl.UUID_FACTURA, fl.ORDRE AS FISCAL_ORDRE,
                fl.SOURCE_TYPE AS FISCAL_SOURCE_TYPE, fl.SOURCE_ID AS FISCAL_SOURCE_ID,
                fl.TOTAL AS FISCAL_TOTAL, fl.DESC_IMPORT AS FISCAL_DISCOUNT
            FROM operation_line_invoice_link l JOIN commercial_operation_line c ON c.UUID_LINE=l.UUID_LINE
            JOIN factura_linia fl ON fl.ID=l.FACTURA_LINE_ID WHERE c.UUID_OPERATION=?
            ORDER BY fl.UUID_FACTURA, fl.ORDRE, fl.ID FOR UPDATE', [$uuidOperation]);
        $invoiceMap = []; $fiscalLineMap = []; $nativeLineMap=[]; $native=[]; $covered = []; $discounts = [];
        $partitions=[];$linkCounts=array_count_values(array_column($links,'UUID_LINE'));
        foreach($links as $link){
            $product=$link['UUID_LINE'];
            if(($linkCounts[$product]??0)<2||isset($partitions[$product])||Uc004MultilineEconomicJournal::discover($db,$link['UUID_FACTURA'])===null)continue;
            $item=$lines[$byUuid[$product]];
            $parts=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,$product,$item['id_insc'],$this->cents($item['net_amount']));
            $partitions[$product]=$parts;
        }
        foreach ($links as $link) {
            $uuid = $link['UUID_LINE']; $invoice = $link['UUID_FACTURA']; $lineId = (int) $link['FACTURA_LINE_ID'];
            $index = $byUuid[$uuid] ?? null;
            $amount = $this->cents($link['LINKED_AMOUNT'] ?? null);
            $fiscalTotal = $this->cents($link['FISCAL_TOTAL'] ?? null);
            $directDiscount = $this->cents($link['FISCAL_DISCOUNT'] ?? null);
            if(Uc004MultilineEconomicJournal::discover($db,$invoice)!==null){
                $a=$native[$invoice]??=Uc004MultilineEconomicJournal::snapshot($db,$invoice);
                if($index===null)throw SifException::conflict('UC004 scoped receipt has unrelated commercial line');
                $id=$lines[$index]['id_insc'];$member=$a['targets']['M:'.$id]??null;$memberKey=$lineId.':'.$id;
                if(!$member||$lineId!==$a['course_line_id']||$amount!==$member['total']
                    ||(!isset($partitions[$uuid])&&isset($covered[$uuid]))||isset($nativeLineMap[$memberKey])
                    ||($link['LINK_TYPE']??null)!=='MATERIALISED_AS')
                    throw SifException::conflict('UC004 scoped fiscal member coverage differs');
                $originalNet=$this->cents($lines[$index]['net_amount']);
                if(isset($partitions[$uuid]))$amount=$partitions[$uuid][$invoice]['effective'];
                else{
                    $amount=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::effective($a,$id,$originalNet,$amount);
                    $netTotal-=$originalNet-$amount;
                    $lines[$index]['net_amount']=$lines[$index]['commercial_net_amount']=$lines[$index]['pending_amount']=$this->money($amount);
                    $lines[$index]['discount_amount']=$this->money($this->cents($lines[$index]['gross_amount'])-$amount);
                }
                $nativeLineMap[$memberKey]=['uuid_line'=>$uuid,'uuid_factura'=>$invoice,'id_insc'=>$id];
                $covered[$uuid]=($covered[$uuid]??0)+$amount;
                if(!isset($partitions[$uuid]))$discounts[$uuid]=$this->cents($lines[$index]['discount_amount']);
                $invoiceMap[$invoice]['links'][]=['uuid_line'=>$uuid,'id_insc'=>$id,'invoice_line_id'=>$lineId,'linked_amount'=>$this->money($amount),'paid_before'=>'0.00'];
                $invoiceMap[$invoice]['covered']=($invoiceMap[$invoice]['covered']??0)+$amount;
                continue;
            }
            if ($index === null || !is_string($invoice) || preg_match(self::UUID, $invoice) !== 1
                || $lineId <= 0 || isset($fiscalLineMap[$lineId]) || ($link['LINK_TYPE'] ?? null) !== 'MATERIALISED_AS'
                || ($link['FISCAL_SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                || (int) $link['FISCAL_SOURCE_ID'] !== $lines[$index]['id_insc']
                || $amount <= 0 || $fiscalTotal < $amount || ($fiscalTotal > $amount && $directDiscount > 0)) {
                throw SifException::conflict('Recipient fiscal line linkage is missing or ambiguous');
            }
            $fiscalLineMap[$lineId] = ['uuid_line' => $uuid, 'uuid_factura' => $invoice, 'id_insc' => $lines[$index]['id_insc']];
            $covered[$uuid] = ($covered[$uuid] ?? 0) + $amount;
            $discounts[$uuid] = ($discounts[$uuid] ?? 0) + $directDiscount + $fiscalTotal - $amount;
            $invoiceMap[$invoice]['links'][] = ['uuid_line' => $uuid, 'id_insc' => $lines[$index]['id_insc'],
                'invoice_line_id' => $lineId, 'linked_amount' => $this->money($amount), 'paid_before' => '0.00'];
            $invoiceMap[$invoice]['covered'] = ($invoiceMap[$invoice]['covered'] ?? 0) + $amount;
            $invoiceMap[$invoice]['negative_discount'] = ($invoiceMap[$invoice]['negative_discount'] ?? 0) + $fiscalTotal - $amount;
        }
        foreach($partitions as $uuid=>$parts){
            $index=$byUuid[$uuid];$effective=array_sum(array_column($parts,'effective'));
            if(($covered[$uuid]??null)!==$effective)throw SifException::conflict('UC004 recipient partition coverage changed');
            $netTotal-=$this->cents($lines[$index]['net_amount'])-$effective;
            $lines[$index]['net_amount']=$lines[$index]['commercial_net_amount']=$lines[$index]['pending_amount']=$this->money($effective);
            $discounts[$uuid]=$this->cents($lines[$index]['gross_amount'])-$effective;
            $lines[$index]['discount_amount']=$this->money($discounts[$uuid]);
        }
        // The line ledger is authoritative only if no historical invoice is
        // hiding outside it under the same source or enrollment identities.
        $ids = array_keys($byId); $marks = implode(',', array_fill(0, count($ids), '?'));
        $candidates = $this->all($db, "SELECT UUID_FACTURA FROM fact_rels
            WHERE (IDPAG=? AND SOURCE_TYPE IN ('PACK','GRUP'))
               OR (SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks))
            ORDER BY UUID_FACTURA FOR UPDATE", array_merge([$idpag], $ids));
        $candidates = array_merge($candidates, $this->all($db, "SELECT UUID_FACTURA FROM factura_linia
            WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks) ORDER BY UUID_FACTURA FOR UPDATE", $ids));
        $knownCorrections=[];
        foreach($native as $a)foreach($a['events'] as $event)if($event['kind']==='CORRECTION')$knownCorrections[$event['uuid']]=true;
        foreach ($candidates as $candidate) {
            if (!isset($invoiceMap[$candidate['UUID_FACTURA']])&&!isset($knownCorrections[$candidate['UUID_FACTURA']])) throw SifException::conflict('Recipient scope has an invoice outside its reconciled commercial line ledger');
        }
        $primary = $operation['UUID_FACTURA'] ?? null;
        if ($primary !== null && $primary !== '' && !isset($invoiceMap[$primary])) throw SifException::conflict('Recipient primary fiscal pointer is unlinked');
        ksort($invoiceMap, SORT_STRING);
        foreach ($invoiceMap as $uuid => &$entry) {
            $headers = $this->all($db, 'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE', [$uuid]);
            $header = $headers[0] ?? null;
            $rectifications = $this->all($db, 'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE', [$uuid]);
            $records = $this->all($db, "SELECT FISCAL_ORDER,PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' ORDER BY ID FOR UPDATE", [$uuid]);
            if (count($headers) !== 1 || !in_array($header['ESTAT_FACTURA']??null,isset($native[$uuid])?['ISSUED','RECTIFIED']:['ISSUED'],true)
                || ($header['TIPUS_FACTURA'] ?? null) !== 'F1' || (!isset($native[$uuid])&&$rectifications !== []) || count($records) !== 1
                || (int) $records[0]['FISCAL_ORDER'] < 1 || (!isset($native[$uuid])&&$this->cents($header['TOTAL'] ?? null) !== $entry['covered'])) {
                throw SifException::conflict('Recipient fiscal document is not valid immutable F1 coverage');
            }
            $frozen = $this->decode($records[0]['PAYLOAD_JSON']);
            $billing = $frozen['billing'] ?? null;
            if (!is_array($billing)) throw SifException::conflict('Recipient original fiscal billing is missing');
            $key = $this->billingRecipient($billing);
            $headerNif = strtoupper((string) preg_replace('/[\s.\-]/u', '', (string) ($header['BILLING_NIF_CIF'] ?? '')));
            if ($key !== 'NIF:' . $headerNif) throw SifException::conflict('Recipient header differs from immutable ALTA');
            if ($this->all($db, 'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_ORIGEN=? OR UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE', [$uuid,$uuid]) !== []) {
                throw SifException::conflict('Recipient fiscal coverage has a credit adjustment requiring its own lifecycle');
            }
            $fiscalRows = $this->all($db, 'SELECT ID,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE', [$uuid]);
            $negative = 0; $positives = 0;$typedDiscounts=false;
            if(isset($native[$uuid])){
                \Prisma\Sif\Service\Uc004MultilineCommercialBinding::assertLinked($db,$native[$uuid],$uuidOperation,$source,$idpag);
            }else{
            foreach ($fiscalRows as $row) {
                $amount = $this->signedCents($row['TOTAL'] ?? null); $lineId = (int) $row['ID'];
                if ($amount > 0) {
                    if (!isset($fiscalLineMap[$lineId]) || $fiscalLineMap[$lineId]['uuid_factura'] !== $uuid) throw SifException::conflict('Recipient invoice has an unlinked positive fiscal line');
                    ++$positives;
                } elseif ($amount < 0 && trim((string) ($row['SOURCE_TYPE'] ?? '')) === ''
                    && trim((string) ($row['SOURCE_ID'] ?? '')) === '' && $this->cents($row['DESC_IMPORT'] ?? null) === -$amount) {
                    $negative -= $amount;
                } elseif($amount<0&&($row['SOURCE_TYPE']??null)==='INSCRIPCIO'
                    &&getenv('SIF_ENV')==='development'&&\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()){
                    $negative-=$amount;$typedDiscounts=true;
                } else throw SifException::conflict('Recipient invoice has an ambiguous fiscal discount line');
            }
            if($typedDiscounts){
                $net=\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::members($db,$uuid,true);
                foreach($entry['links'] as $link){
                    $item=$net[$link['id_insc']]??null;
                    if(!$item||(int)$item['ID']!==$link['invoice_line_id']||$this->cents($item['TOTAL'])!==$this->cents($link['linked_amount']))
                        throw SifException::conflict('Recipient attributed discount differs from materialized member net');
                }
            }
            if ($negative !== $entry['negative_discount'] || $positives !== count($entry['links'])) throw SifException::conflict('Recipient positive and discount fiscal rows do not reconcile');
            }
            $entry['recipient_key'] = $key; $entry['issue_order'] = (int) $records[0]['FISCAL_ORDER']; $entry['billing'] = $billing;
            foreach ($entry['links'] as $link) {
                $index = $byUuid[$link['uuid_line']];
                if ($lines[$index]['recipient_key'] !== null && $lines[$index]['recipient_key'] !== $key) throw SifException::conflict('Recipient commercial line contradicts issued fiscal coverage');
                $lines[$index]['recipient_key'] = $key;
            }
        }
        unset($entry);
        $invoiceIds = array_keys($invoiceMap);
        $paymentParams = [$idpag]; $paymentWhere = 'IDPAG=?';
        if ($invoiceIds !== []) {
            $invoiceMarks = implode(',', array_fill(0, count($invoiceIds), '?'));
            $paymentWhere .= " OR UUID_PAYMENT IN (SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA IN ($invoiceMarks))";
            $paymentParams = array_merge($paymentParams, $invoiceIds);
        }
        $payments = $this->all($db, "SELECT * FROM payment_transaction WHERE $paymentWhere ORDER BY UUID_PAYMENT FOR UPDATE", $paymentParams);
        $paidByLine = []; $paidByInvoiceLine = []; $paidByInvoice = []; $paymentMap = []; $orders = []; $paymentSummary = []; $verifiedReturns=[];$verifiedCompensations=[];
        foreach ($payments as $payment) {
            $uuidPayment = $payment['UUID_PAYMENT']; $order = $payment['DS_ORDER'] ?? null;
            $movement=$payment['TIPUS_MOVIMENT']??null;
            if(in_array($movement,['REFUND','COMPENSATION'],true)&&($payment['ESTAT']??null)==='CONFIRMED'
                &&getenv('SIF_ENV')==='development'&&\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()){
                $allocationRows=$this->all($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE',[$uuidPayment]);
                $hasNative=false;foreach($allocationRows as $r)if(isset($native[$r['UUID_FACTURA']]))$hasNative=true;
                // Native returns keep their existing journal path (including
                // independent entity lines); direct historical returns and
                // member-only compensation use their actual monetary lots.
                if($movement==='COMPENSATION'||!$hasNative){
                    $expected=[];$actual=[];$parts=[];$recipient=null;
                    foreach($allocationRows as $r){
                        $f=$r['UUID_FACTURA'];$amount=$this->cents($r['IMPORT_ASSIGNAT']);
                        if(!isset($invoiceMap[$f])||$amount<=0||($movement==='COMPENSATION'&&$r['TIPUS_ASSIGNACIO']!=='CREDIT_COMPENSATION'))
                            throw SifException::conflict('Recipient adjustment has a foreign fiscal allocation');
                        $key=$invoiceMap[$f]['recipient_key'];
                        if($recipient!==null&&$recipient!==$key)throw SifException::conflict('Recipient adjustment spans fiscal recipients');
                        $recipient=$key;$expected[$f]=($expected[$f]??0)+$amount;
                    }
                    $funds=$this->all($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$uuidPayment]);
                    foreach($funds as $fund){
                        $f=$fund['UUID_FACTURA'];$line=(int)$fund['ID_FACTURA_LINIA'];
                        $id=(int)$fund[$movement==='REFUND'?'ID_INSC_ORIGEN':'ID_INSC_DESTI'];
                        if($movement==='REFUND'&&$line===0){
                            $anchor=\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::refundAnchor($db,$fund,$uuidOperation);
                            $line=$anchor['line'];
                        }
                        $memberKey=$line.':'.$id;
                        $mapping=$nativeLineMap[$memberKey]??$fiscalLineMap[$line]??null;
                        if(!$mapping||$mapping['uuid_factura']!==$f||$mapping['id_insc']!==$id
                            ||!isset($expected[$f])||$fund['MOVEMENT_TYPE']!==($movement==='REFUND'?'REFUND_EXIT':'COMPENSATION_ALLOCATION'))
                            throw SifException::conflict('Recipient adjustment does not belong to an exact fiscal member');
                        $proof=\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::adjustment($db,$fund,$f,$id,isset($native[$f])?null:$uuidOperation);
                        $delta=$proof['delta'];$amount=abs($delta);
                        $actual[$f]=($actual[$f]??0)+$amount;
                        $paidByLine[$mapping['uuid_line']]=($paidByLine[$mapping['uuid_line']]??0)+$delta;
                        $paidByInvoiceLine[$memberKey]=($paidByInvoiceLine[$memberKey]??0)+$delta;
                        $paidByInvoice[$f]=($paidByInvoice[$f]??0)+$delta;
                        $parts[]=['uuid_movement'=>$fund['UUID_MOVEMENT'],'uuid_factura'=>$f,'id_insc'=>$id,'amount'=>$amount,'proof'=>$proof['proof']];
                    }
                    ksort($expected);ksort($actual);
                    $sum=array_sum($expected);
                    if($expected!==$actual||$sum<=0||$sum!==$this->cents($payment['IMPORT']))
                        throw SifException::conflict('Recipient adjustment does not conserve its original receipt');
                    if($movement==='REFUND')$verifiedReturns[$uuidPayment]=true;
                    else $verifiedCompensations[$uuidPayment]=true;
                    $paymentSummary[]=['uuid_payment'=>$uuidPayment,'movement_type'=>$movement,'recipient_key'=>$recipient,'amount'=>$this->money($sum),'adjustments'=>$parts];
                    continue;
                }
            }
            if(($payment['TIPUS_MOVIMENT']??null)==='REFUND'&&($payment['ESTAT']??null)==='CONFIRMED'&&$native!==[]){
                $allocations=$this->all($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA FOR UPDATE',[$uuidPayment]);
                $sum=0;$seen=[];$parts=[];$memberSum=0;
                foreach($allocations as $allocation){
                    $invoice=$allocation['UUID_FACTURA'];$amount=$this->cents($allocation['IMPORT_ASSIGNAT']);$event=null;
                    if(isset($native[$invoice]))foreach($native[$invoice]['events'] as $candidate)if($candidate['uuid']===$uuidPayment)$event=$candidate;
                    if(!isset($native[$invoice])&&getenv('SIF_ENV')==='development'&&\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()){
                        if(isset($seen[$invoice])||!isset($invoiceMap[$invoice])||$amount<=0)
                            throw SifException::conflict('Recipient mixed return has foreign fiscal root');
                        $local=0;
                        foreach($this->all($db,"SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND UUID_FACTURA=? AND MOVEMENT_TYPE='REFUND_EXIT' ORDER BY ID FOR UPDATE",[$uuidPayment,$invoice]) as $fund){
                            $anchor=\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::refundAnchor($db,$fund,$uuidOperation);
                            $key=$anchor['line'].':'.$anchor['id'];$mapping=$fiscalLineMap[$anchor['line']]??null;
                            if(!$mapping||$mapping['uuid_factura']!==$invoice||$mapping['id_insc']!==$anchor['id'])
                                throw SifException::conflict('Recipient mixed return member anchor differs');
                            $n=-$anchor['proof']['delta'];$local+=$n;$memberSum+=$n;
                            $paidByLine[$mapping['uuid_line']]=($paidByLine[$mapping['uuid_line']]??0)-$n;
                            $paidByInvoiceLine[$key]=($paidByInvoiceLine[$key]??0)-$n;
                            $paidByInvoice[$invoice]=($paidByInvoice[$invoice]??0)-$n;
                            $parts[]=['uuid_movement'=>$fund['UUID_MOVEMENT'],'uuid_factura'=>$invoice,'target'=>'M:'.$anchor['id'],'amount'=>$n,'proof'=>$anchor['proof']['proof']];
                        }
                        if($local!==$amount)throw SifException::conflict('Recipient mixed return historical amount differs');
                        $seen[$invoice]=true;$sum+=$amount;continue;
                    }
                    if(isset($seen[$invoice])||($event['kind']??null)!=='REFUND'||$event['amount']!==$amount)
                        throw SifException::conflict('Recipient return requires complete native member provenance');
                    $seen[$invoice]=true;$sum+=$amount;
                    foreach($event['refunds'] as $slice){
                        $parts[]=$slice;
                        // Independent fiscal lines belong to the entity owner,
                        // never to this commercial member ledger.
                        if(str_starts_with($slice['target'],'E:'))continue;
                        $member=substr($slice['target'],2);
                        $key=$native[$invoice]['course_line_id'].':'.$member;$mapping=$nativeLineMap[$key]??null;
                        if(!str_starts_with($slice['target'],'M:')||!$mapping||$mapping['uuid_factura']!==$invoice)
                            throw SifException::conflict('Recipient return does not belong to a commercial member');
                        $paidByLine[$mapping['uuid_line']]=($paidByLine[$mapping['uuid_line']]??0)-$slice['amount'];
                        $paidByInvoiceLine[$key]=($paidByInvoiceLine[$key]??0)-$slice['amount'];
                        $memberSum+=$slice['amount'];
                        $paidByInvoice[$invoice]=($paidByInvoice[$invoice]??0)-$slice['amount'];
                    }
                }
                if($sum<=0||$sum!==$this->cents($payment['IMPORT'])||array_sum(array_column($parts,'amount'))!==$sum)
                    throw SifException::conflict('Native recipient return is not conserved');
                $verifiedReturns[$uuidPayment]=true;
                $paymentSummary[]=['uuid_payment'=>$uuidPayment,'movement_type'=>'REFUND','amount'=>$this->money($sum),'refunds'=>$parts]+($memberSum===$sum?[]:['commercial_amount'=>$this->money($memberSum)]);
                continue;
            }
            if (($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE' || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
                || !is_string($uuidPayment) || preg_match(self::UUID,$uuidPayment)!==1) {
                throw SifException::conflict('Recipient money history includes an unreconciled adjustment');
            }
            $allocationRows = $this->all($db, 'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE', [$uuidPayment]);
            $allocated = 0; $commercialAllocated=0; $allocatedByInvoice = []; $recipient = null;
            $external=\Prisma\Sif\Service\ManualExternalTpvInvoiceReceipt::verifiedSharedHistorical($db,$payment,$uuidOperation,$idpag,$source);
            $multi=$external['multifiscal_recipients']??null;
            $cross=($external['cross_family']??false)===true;
            if($cross){$local=[];$memberParts=[];foreach($external['allocations'] as $x)$local[$x['uuid_factura']]=$this->cents($x['amount']);
                foreach($external['native']['attributions'] as $x)$memberParts[$x['uuid_factura']]['M:'.$x['id_insc']]=$this->cents($x['amount']);
                $allocationRows=array_values(array_filter($allocationRows,static fn($r)=>isset($local[$r['UUID_FACTURA']])));}

            foreach ($allocationRows as $allocation) {
                $invoice = $allocation['UUID_FACTURA']; $physical = $this->cents($allocation['IMPORT_ASSIGNAT'] ?? null);$amount=$cross?($local[$invoice]??0):$physical;
                if (!isset($invoiceMap[$invoice]) || $amount <= 0) throw SifException::conflict('Recipient payment has a foreign or empty fiscal allocation');
                $key = $invoiceMap[$invoice]['recipient_key'];
                if($multi!==null){
                    if(($multi[$invoice]??null)!==substr($key,4)||!str_starts_with($key,'NIF:'))
                        throw SifException::conflict('External receipt fiscal partition changed');
                }elseif ($recipient !== null && $recipient !== $key) throw SifException::conflict('One historical CHARGE crosses fiscal recipients');
                $recipient = $key; $allocated += $amount;
                $memberAmount=$amount;
                if(isset($native[$invoice])){
                    $event=null;
                    foreach($native[$invoice]['events'] as $candidate)if($candidate['uuid']===$uuidPayment)$event=$candidate;
                    if(($event['kind']??null)!=='CHARGE'||$event['amount']!==$physical)
                        throw SifException::conflict('Recipient CHARGE has no exact native fiscal attribution');
                    $memberAmount=0;
                    $seenLocal=[];
                    foreach($event['allocations'] as $target=>$part)if(str_starts_with($target,'M:')){
                        $mapping=$nativeLineMap[$native[$invoice]['course_line_id'].':'.substr($target,2)]??null;
                        if($cross&&!isset($memberParts[$invoice][$target])){
                            if($mapping&&$mapping['uuid_factura']===$invoice)throw SifException::conflict('Recipient CHARGE omitted a local member');
                            continue;
                        }
                        if(!$mapping||$mapping['uuid_factura']!==$invoice||($cross&&$memberParts[$invoice][$target]!==$part))throw SifException::conflict('Recipient CHARGE contains a foreign member');
                        $memberAmount+=$part;$seenLocal[$target]=$part;
                    }
                    if($cross){$expectedLocal=$memberParts[$invoice]??[];ksort($expectedLocal);ksort($seenLocal);
                        if($seenLocal!==$expectedLocal||$memberAmount!==$amount)throw SifException::conflict('Recipient joint native allocation differs from custody');}
                }
                if($memberAmount>0){
                    $commercialAllocated+=$memberAmount;
                    $allocatedByInvoice[$invoice]=($allocatedByInvoice[$invoice]??0)+$memberAmount;
                    $paidByInvoice[$invoice]=($paidByInvoice[$invoice]??0)+$memberAmount;
                }
            }
            if ($allocated !== $this->cents($cross?$external['native']['route']['receipt_amount']:($payment['IMPORT'] ?? null)) || $allocated <= 0) throw SifException::conflict('Recipient CHARGE invoice allocations are incomplete');
            $funds = $this->all($db, 'SELECT fm.*, own.UUID_PAYMENT AS VERIFIED_PAYMENT, own.SOURCE_TYPE AS VERIFIED_SOURCE
                FROM enrollment_fund_movement fm LEFT JOIN shared_receipt_fund_ownership own ON own.UUID_MOVEMENT=fm.UUID_MOVEMENT
                WHERE fm.UUID_PAYMENT=? ORDER BY fm.ID FOR UPDATE', [$uuidPayment]);
            $fundByInvoice = [];
            foreach ($funds as $fund) {
                if($cross&&(!isset($local[$fund['UUID_FACTURA']])||($fund['UUID_OPERATION']??null)!==$uuidOperation))continue;
                $invoice = $fund['UUID_FACTURA'] ?? null; $lineId = (int) ($fund['ID_FACTURA_LINIA'] ?? 0);
                $memberKey=$lineId.':'.(int)($fund['ID_INSC_DESTI']??0);
                $mapping = $nativeLineMap[$memberKey]??$fiscalLineMap[$lineId]??null; $amount = $this->cents($fund['IMPORT'] ?? null);
                if (($fund['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION' || ($fund['CURRENCY'] ?? null) !== 'EUR'
                    || !is_array($mapping) || $mapping['uuid_factura'] !== $invoice
                    || (int) ($fund['ID_INSC_DESTI'] ?? 0) !== $mapping['id_insc'] || $fund['ID_INSC_ORIGEN'] !== null
                    || $fund['REVERSES_UUID_MOVEMENT'] !== null || ($fund['UUID_OPERATION'] ?? null) !== $uuidOperation
                    || ($fund['VERIFIED_PAYMENT'] ?? null) !== $uuidPayment || ($fund['VERIFIED_SOURCE'] ?? null) !== $source || $amount <= 0) {
                    throw SifException::conflict('Recipient CHARGE has incomplete or adjusted quantitative fund ownership');
                }
                $fundByInvoice[$invoice] = ($fundByInvoice[$invoice] ?? 0) + $amount;
                $paidByLine[$mapping['uuid_line']] = ($paidByLine[$mapping['uuid_line']] ?? 0) + $amount;
                $paidByInvoiceLine[$memberKey] = ($paidByInvoiceLine[$memberKey] ?? 0) + $amount;
            }
            ksort($fundByInvoice); ksort($allocatedByInvoice);
            if ($fundByInvoice !== $allocatedByInvoice) throw SifException::conflict('Recipient line funds differ from actual invoice-level payment ledger');
            if($commercialAllocated===0){
                if(!empty($payment['IDPAG']))throw SifException::conflict('Entity-only receipt cannot claim commercial IDPAG');
                continue;
            }
            if(!$cross&&(int)($payment['IDPAG']??0)!==$idpag)throw SifException::conflict('Recipient CHARGE lacks its commercial IDPAG');
            if (($payment['METODE'] ?? null) === 'REDSYS') {
                if (!is_string($order) || preg_match('/^[A-Za-z0-9]{4,40}$/D',$order)!==1 || isset($orders[$order])) throw SifException::conflict('Recipient CHARGE has repeated bank evidence');
                $orders[$order] = true;
            }
            $paymentMap[$uuidPayment] = $payment;
            $paymentSummary[] = ['uuid_payment'=>$uuidPayment,'ds_order'=>$order,'recipient_key'=>$multi===null?$recipient:'EXTERNAL_MULTIFISCAL','amount'=>$this->money($allocated)]+($commercialAllocated===$allocated?[]:['commercial_amount'=>$this->money($commercialAllocated)]);
        }
        // Orphan movements for this obligation must not disappear from paid
        // balances simply because their payment row has another IDPAG.
        $familyFunds = $this->all($db, 'SELECT UUID_PAYMENT,MOVEMENT_TYPE FROM enrollment_fund_movement WHERE UUID_OPERATION=? ORDER BY ID FOR UPDATE', [$uuidOperation]);
        foreach ($familyFunds as $fund) {
            if(($fund['MOVEMENT_TYPE']??null)==='REFUND_EXIT'&&isset($verifiedReturns[$fund['UUID_PAYMENT']??'']))continue;
            if(($fund['MOVEMENT_TYPE']??null)==='COMPENSATION_ALLOCATION'&&isset($verifiedCompensations[$fund['UUID_PAYMENT']??'']))continue;
            if (($fund['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION' || !isset($paymentMap[$fund['UUID_PAYMENT'] ?? ''])) throw SifException::conflict('Recipient operation contains an orphan or adjusted fund movement');
        }
        $this->assertBankFamily($db,$uuidOperation,$idpag,$source,$paymentMap,$ignoreDsOrder,$retiringIntent,$retryPreview);
        $invoiceCoverage = []; $paidTotal = 0;
        foreach ($invoiceMap as $uuid => $entry) {
            $paid = $paidByInvoice[$uuid] ?? 0;
            if ($paid<0||$paid > $entry['covered']) throw SifException::conflict('Recipient invoice is overpaid');
            foreach ($entry['links'] as &$link) {
                $amount = $paidByInvoiceLine[$link['invoice_line_id'].':'.$link['id_insc']] ?? 0;
                if ($amount<0||$amount > $this->cents($link['linked_amount'])) throw SifException::conflict('Recipient fiscal line is overpaid');
                $link['paid_before'] = $this->money($amount);
            }
            unset($link);
            $invoiceCoverage[] = ['uuid_factura'=>$uuid,'issue_order'=>$entry['issue_order'],'recipient_key'=>$entry['recipient_key'],
                'covered_amount'=>$this->money($entry['covered']),'allocated_before'=>$this->money($paid),'links'=>$entry['links']];
            $paidTotal += $paid;
        }
        usort($invoiceCoverage,static fn(array $a,array $b):int=>($a['issue_order']<=>$b['issue_order'])?:strcmp($a['uuid_factura'],$b['uuid_factura']));
        foreach ($lines as &$line) {
            $uuid = $line['uuid_line']; $net = $this->cents($line['net_amount']); $prior = $covered[$uuid] ?? 0;
            $paid = $paidByLine[$uuid] ?? 0; $discount = $discounts[$uuid] ?? 0;
            if ($prior > $net || $paid<0||$paid > $prior || $discount !== ($net===0?$this->cents($line['discount_amount']):intdiv($this->cents($line['discount_amount'])*$prior,$net))) throw SifException::conflict('Recipient line money or prior fiscal discount does not reconcile');
            $line['covered_before']=$this->money($prior); $line['paid_before']=$this->money($paid);
            $line['pending_amount']=$this->money($net-$paid); $line['discount_materialized_before']=$this->money($discount);
        }
        unset($line);
        $scope = ['uuid_operation'=>$uuidOperation,'idpag'=>$idpag,'source_type'=>$source,'source_id'=>$sourceId,
            'total_amount'=>$this->money($netTotal),'contract_total'=>$this->money($netTotal),'paid_before'=>$this->money($paidTotal),
            'pending_before'=>$this->money($netTotal-$paidTotal),'lines'=>$lines,'invoice_coverage'=>$invoiceCoverage,
            'payments'=>$paymentSummary,'operation'=>$operation,'raw_lines'=>$rawLines,'parties'=>$parties,'bindings'=>$bindings];
        $hashMaterial=['uuid_operation'=>$uuidOperation,'idpag'=>$idpag,'source_type'=>$source,'source_id'=>$sourceId,
            'contract_total'=>$scope['contract_total'],'lines'=>$lines,'invoice_coverage'=>$invoiceCoverage,'payments'=>$paymentSummary];
        $scope['scope_sha256']=(new PayloadIdempotencyValidator())->calculateHash($hashMaterial);
        $scope['snapshot_sha256']=$scope['scope_sha256'];
        $scope['fiscal']=['source_type'=>$source,'uuid_operation'=>$uuidOperation,'contract_total'=>$scope['contract_total'],
            'paid_before'=>$scope['paid_before'],'recipient_key'=>null,'issued_coverage'=>$invoiceCoverage];
        return $scope;
    }

    public function lockForSettlement(PDO $db,string $uuidOperation,int $idpag,string $sourceType,string $recipientKey,array $selectedIds,string $dsOrder): array
    {
        $scope=$this->lockScope($db,$uuidOperation,$idpag,$dsOrder);
        if ($scope['source_type']!==$sourceType) throw SifException::conflict('Recipient settlement source differs from frozen intent');
        $selected=$this->selected($scope,$recipientKey,$selectedIds,false);
        $scope['selected_lines']=$selected;
        return $scope;
    }

    public function selectLockedPayment(array $scope,string $recipientKey,array $selectedIds,string $amount): array
    {
        $selected=$this->selected($scope,$recipientKey,$selectedIds,true); $requested=$this->cents($amount);
        $available=array_sum(array_map(fn(array $line):int=>$this->cents($line['pending_amount']),$selected));
        if ($requested<=0 || $requested>$available) throw SifException::conflict('Recipient payment exceeds only its selected enrollment pending amount');
        usort($selected,static fn(array $a,array $b):int=>($a['id_insc']<=>$b['id_insc'])?:strcmp($a['uuid_line'],$b['uuid_line']));
        $plannerRows=[];
        foreach($selected as $i=>$line)$plannerRows[]=['uuid_line'=>$line['uuid_line'],'id_insc'=>$line['id_insc'],
            'ordinal'=>$i+1,'net_amount'=>$line['net_amount'],'covered_before'=>$line['paid_before']];
        $parts=(new SharedEnrollmentOrderedNetSharePlanner())->plan($plannerRows,$amount);
        $allocations=[];
        foreach ($selected as $line) {
            $apply=$this->cents($parts[$line['uuid_line']]??null);
            if ($apply<=0) throw SifException::conflict('Every selected enrollment must receive positive cents');
            $allocations[]=['id_insc'=>$line['id_insc'],'uuid_line'=>$line['uuid_line'],'amount'=>$this->money($apply)];
        }
        $ids=array_column($selected,'id_insc');sort($ids,SORT_NUMERIC);
        return ['idpag'=>$scope['idpag'],'recipient_key'=>$recipientKey,'receipt_amount'=>$this->money($requested),
            'selected_inscription_ids'=>$ids,'allocations'=>$allocations,'selected_available_before'=>$this->money($available),
            'selected_remaining_after'=>$this->money($available-$requested),'remaining_for_recipient'=>$this->money($available-$requested)];
    }

    private function selected(array $scope,string $recipientKey,array $selectedIds,bool $requirePending): array
    {
        if (preg_match('/^NIF:[A-Z0-9]{9}$/D',$recipientKey)!==1 || !array_is_list($selectedIds) || $selectedIds===[] || count($selectedIds)>500) throw SifException::validation('Invalid recipient enrollment selection');
        $set=[];foreach($selectedIds as $id){if(!is_int($id)||$id<=0||isset($set[$id]))throw SifException::validation('Invalid duplicate enrollment selection');$set[$id]=true;}
        $selected=[];
        foreach (($scope['lines']??[]) as $line) if(isset($set[$line['id_insc']])) {
            if ($line['recipient_key']!==$recipientKey || ($requirePending&&$this->cents($line['pending_amount'])<=0)) throw SifException::conflict('Selected enrollment has another fiscal recipient or no pending balance');
            $line['ordinal']=count($selected)+1;$selected[]=$line;
        }
        if(count($selected)!==count($set))throw SifException::conflict('Selected enrollment is outside the complete commercial family');
        return $selected;
    }

    private function assertBankFamily(PDO $db,string $uuidOperation,int $idpag,string $source,array $payments,?string $ignoreOrder,?array $retiringIntent=null,bool $retryPreview=false): void
    {
        $intents=$this->all($db,'SELECT * FROM redsys_payment_intent WHERE IDPAG=? ORDER BY DS_ORDER FOR UPDATE',[$idpag]);
        $notifications=$this->all($db,'SELECT * FROM redsys_notifications WHERE IDPAG=? ORDER BY DS_ORDER FOR UPDATE',[$idpag]);
        $queues=$this->all($db,'SELECT q.*,i.DS_ORDER FROM redsys_callback_queue q JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT WHERE i.IDPAG=? ORDER BY i.DS_ORDER FOR UPDATE',[$idpag]);
        $byNotification=[];foreach($notifications as $row)$byNotification[$row['DS_ORDER']]=$row;
        $byQueue=[];foreach($queues as $row){if(isset($byQueue[$row['DS_ORDER']]))throw SifException::conflict('Repeated bank callback queue identity');$byQueue[$row['DS_ORDER']]=$row;}
        $byOrder=[];foreach($payments as $payment)if(($payment['METODE']??null)==='REDSYS')$byOrder[$payment['DS_ORDER']]=$payment;
        $seenOwn=false;$seenRetiring=false;
        foreach($intents as $intent){
            $order=$intent['DS_ORDER'];
            if(($intent['SOURCE_TYPE']??null)!==$source)throw SifException::conflict('IDPAG contains a different bank source family');
            $intentSnapshot=$this->decode($intent['SNAPSHOT_JSON']??null);
            $intentOperation=$intentSnapshot['operation']['uuid']??null;
            if(($intentOperation!==null&&$intentOperation!==$uuidOperation)
                ||(array_key_exists('recipient_scoped_protocol',$intentSnapshot)&&$intentOperation!==$uuidOperation)) {
                throw SifException::conflict('Recipient bank evidence belongs to another commercial operation');
            }
            if($order===$ignoreOrder){
                $own=$byNotification[$order]??null;$response=$own['RESPONSE_CODE']??null;
                if(!is_array($own)||($own['STATUS']??null)!=='VALIDATED'||(int)($own['SIGNATURE_VALID']??0)!==1
                    ||!is_string($response)||preg_match('/^[0-9]{1,4}$/D',$response)!==1||(int)$response>=100
                    ||($intent['CURRENCY']??null)!=='EUR'||$this->cents($own['IMPORT']??null)!==$this->cents($intent['EXPECTED_AMOUNT']??null)) {
                    throw SifException::conflict('Current recipient receipt has no approved matching bank evidence');
                }
                $this->assertScopedApprovedCustody($db,$intent,$own);
                $seenOwn=true;unset($byOrder[$order],$byNotification[$order],$byQueue[$order]);continue;
            }
            $payment=$byOrder[$order]??null;$notification=$byNotification[$order]??null;$queue=$byQueue[$order]??null;
            if($retiringIntent!==null && $order===($retiringIntent['DS_ORDER']??null)){
                if($intent!==$retiringIntent || $intent['STATUS']!=='PENDING'
                    || $source!=='PACK' || $payment!==null || $notification!==null || $queue!==null)
                    throw SifException::conflict('Scoped PACK retirement has unresolved bank evidence');
                $seenRetiring=true;
                continue;
            }
            if($payment!==null){
                $snapshot=$this->decode($intent['SNAPSHOT_JSON']??null);
                $committedScoped=false;
                if(array_key_exists('recipient_scoped_protocol',$snapshot)) {
                    $evidence=(new RecipientScopedReceiptEvidence())->receipt($db,$order,true);
                    if(($evidence['request']['STATUS']??null)!=='SETTLED'
                        ||($evidence['scope']['uuid_operation']??null)!==$uuidOperation
                        ||($evidence['scope']['uuid_payment']??null)!==$payment['UUID_PAYMENT']) {
                        throw SifException::conflict('Historical scoped CHARGE has no matching committed request');
                    }
                    $this->assertScopedApprovedCustody($db,$intent,$notification);
                    $committedScoped=true;
                }
                $this->assertApprovedBankReceipt($intent,$notification,$queue,$payment,$idpag,$committedScoped);
                unset($byOrder[$order],$byNotification[$order],$byQueue[$order]);continue;
            }
            // A bank-declined authenticated UC-088 attempt is not unpaid
            // money in flight. Preserve it and allow a NEW request/order;
            // never recycle its DS_ORDER or its idempotency key.
            if($this->isFinalScopedDecline($db,$uuidOperation,$intent,$notification,$queue,$idpag,$source)) {
                unset($byNotification[$order],$byQueue[$order]);continue;
            }
            if($retryPreview&&\Prisma\Sif\Service\RedsysLocalCheckoutRetry::enabled()&&$notification===null&&$queue===null&&\Prisma\Sif\Service\RedsysLocalCheckoutRetry::expired($intent)){
                \Prisma\Sif\Service\RedsysLocalCheckoutRetry::assertNoLocalReceipt($db,$intent);continue;
            }
            if($queue===null&&($intent['STATUS']??null)===\Prisma\Sif\Service\RedsysLocalCheckoutRetry::STATE){
                \Prisma\Sif\Service\RedsysLocalCheckoutRetry::assertNoLocalReceipt($db,$intent);unset($byNotification[$order]);continue;
            }
            if(($intent['STATUS']??null)==='CANCELLED' && $notification===null && $queue===null){
                $retired=$this->all($db,'SELECT * FROM redsys_verified_intent_retirement WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]);
                if(count($retired)===1){
                    // An earlier verified retirement never excuses late bank
                    // custody, claims or money. Revalidate under the same lock.
                    (new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()))
                        ->assertVerifiedSharedHistoricalRetirement($db,$intent,$retired[0],['kind'=>$source,'idpag'=>$idpag]);
                    continue;
                }
            }
            throw SifException::conflict('Another recipient bank intent is outstanding; reconcile it before a new payment');
        }
        // The only unsigned external receipts admitted are fully verified
        // private bank reconciliation custody. Any notification/intent is
        // still rejected by the custody verifier as late evidence.
        foreach($byOrder as $order=>$payment){
            $proof=\Prisma\Sif\Service\ManualExternalTpvInvoiceReceipt::verifiedSharedHistorical($db,$payment,$uuidOperation,$idpag,$source);
            if($proof!==null&& !isset($byNotification[$order])&&!isset($byQueue[$order]))unset($byOrder[$order]);
        }
        if(($ignoreOrder!==null&&!$seenOwn)||($retiringIntent!==null&&!$seenRetiring)||$byOrder!==[] || $byNotification!==[] || $byQueue!==[])throw SifException::conflict('Recipient scope has orphan bank evidence');
    }

    /** The UC004 owner may reuse only a definitively refused, original UC088
     * GRUP attempt. Never infer a refusal from expiry, ERROR alone, or a
     * cancelled/review row. The original intent/request remain immutable. */
    public function isFinalScopedDeclineForInvoice(PDO $db,string $operation,int $idpag,array $intent):bool
    {
        if(!$db->inTransaction()||getenv('SIF_ENV')!=='development'||$idpag<1
            ||!preg_match(self::UUID,$operation)||($intent['SOURCE_TYPE']??null)!=='GRUP'
            ||($intent['SOURCE_ID']??null)!==(string)$idpag||(string)($intent['IDPAG']??'')!==(string)$idpag
            ||($intent['STATUS']??null)!=='PENDING'||!is_string($intent['UUID_INTENT']??null)
            ||!preg_match(self::UUID,$intent['UUID_INTENT'])||!is_string($intent['DS_ORDER']??null)
            ||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$intent['DS_ORDER']))return false;
        $order=$intent['DS_ORDER'];
        $notices=$this->invoiceDeclineRows($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 2 FOR UPDATE',[$order,$order]);
        if(count($notices)!==1)return false;
        $notice=$notices[0];
        $jobs=$this->invoiceDeclineRows($db,'SELECT * FROM redsys_callback_queue WHERE UUID_INTENT=? OR NOTIFICATION_ID=? LIMIT 2 FOR UPDATE',[$intent['UUID_INTENT'],$notice['ID']]);
        if(count($jobs)>1||!self::matchesInvoiceDeclineIdentity($intent,$notice,$jobs[0]??null))return false;
        if(!$this->isFinalScopedDecline($db,$operation,$intent,$notice,$jobs[0]??null,$idpag,'GRUP'))return false;
        // Reuse the full UC088 frozen contract, including the original
        // request hash, exact fiscal selection, amount and scope. No second
        // request or mutable snapshot reconstructed by this reader.
        $evidence=(new RecipientScopedReceiptEvidence())->frozen($db,$order,true);
        if($evidence['intent']!==$intent||($evidence['request']['STATUS']??null)!=='PENDING'
            ||($evidence['scope']['uuid_operation']??null)!==$operation||($evidence['scope']['idpag']??null)!==$idpag)return false;
        foreach([
            ['SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=? LIMIT 1 FOR UPDATE',[$order]],
            ['SELECT RECEIPT_KEY FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? LIMIT 1 FOR UPDATE',['DS_ORDER|'.$order]],
            ['SELECT DS_ORDER FROM course_payment_fiscal_link WHERE DS_ORDER=? LIMIT 1 FOR UPDATE',[$order]],
        ] as [$sql,$args])if($this->invoiceDeclineRows($db,$sql,$args)!==[])return false;
        return true;
    }

    private function invoiceDeclineRows(PDO $db,string $sql,array $args):array
    {
        $stmt=$db->prepare($sql);
        if(!$stmt||$stmt->execute($args)!==true)throw SifException::unavailable('Scoped invoice bank evidence unavailable');
        try{
            $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true))
                throw SifException::unavailable('Scoped invoice bank evidence unavailable');
            return $rows;
        }finally{$stmt->closeCursor();}
    }

    /** Strict identity/terminal-outcome boundary, separate from the legacy
     * UC088 retry predicate. Signed custody and monetary absence are checked
     * by isFinalScopedDeclineForInvoice, never by this predicate alone. */
    public static function matchesInvoiceDeclineIdentity(array $intent,array $notice,?array $job):bool
    {
        return ($intent['STATUS']??null)==='PENDING'&&($intent['SOURCE_TYPE']??null)==='GRUP'
            &&is_string($intent['DS_ORDER']??null)&&($notice['DS_ORDER']??null)===$intent['DS_ORDER']
            &&(int)($notice['ID']??0)>0&&(string)($notice['IDPAG']??'')===(string)($intent['IDPAG']??'')
            &&($intent['CURRENCY']??null)==='EUR'&&($notice['CURRENCY_CODE']??null)==='978'
            &&is_string($intent['TERMINAL']??null)&&($notice['TERMINAL']??null)===$intent['TERMINAL']
            &&is_string($intent['EXPECTED_AMOUNT']??null)&&($notice['IMPORT']??null)===$intent['EXPECTED_AMOUNT']
            &&($notice['STATUS']??null)==='ERROR'&&(int)($notice['SIGNATURE_VALID']??0)===1
            &&is_string($notice['PAYLOAD_HASH']??null)&&preg_match('/^[a-f0-9]{64}$/D',$notice['PAYLOAD_HASH'])===1
            &&\Prisma\Sif\Service\CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry($notice['RESPONSE_CODE']??null)
            &&($job===null||(($job['UUID_INTENT']??null)===($intent['UUID_INTENT']??null)
                &&(string)($job['NOTIFICATION_ID']??'')===(string)$notice['ID']&&($job['STATUS']??null)==='REJECTED'
                &&empty($job['UUID_PAYMENT'])&&empty($job['UUID_FACTURA'])));
    }

    private function isFinalScopedDecline(PDO $db,string $uuidOperation,array $intent,?array $notification,?array $queue,int $idpag,string $source): bool
    {
        $response=$notification['RESPONSE_CODE']??null;
        if(!is_array($notification)||($notification['STATUS']??null)!=='ERROR'
            ||(int)($notification['SIGNATURE_VALID']??0)!==1||!is_string($response)
            ||preg_match('/^[0-9]{1,4}$/D',$response)!==1||(int)$response<100
            ||($queue!==null&&(($queue['STATUS']??null)!=='REJECTED'||trim((string)($queue['UUID_PAYMENT']??''))!==''))
            ||($intent['CURRENCY']??null)!=='EUR'
            ||$this->cents($notification['IMPORT']??null)!==$this->cents($intent['EXPECTED_AMOUNT']??null))return false;
        // Notifications are the first accepted callback projection. A later,
        // contradictory signed approval is retained independently in custody
        // even when callback reconciliation rejects it. That evidence MUST
        // block all later automatic money, including a different new order.
        $journal=$this->all($db,'SELECT PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence
            WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? ORDER BY ID FOR UPDATE',[$intent['DS_ORDER'],$intent['DS_ORDER']]);
        if(count($journal)!==1||($journal[0]['STATUS']??null)!=='CAPTURED'
            ||($journal[0]['RESPONSE_CODE']??null)!==$response
            ||$this->cents($journal[0]['IMPORT']??null)!==$this->cents($notification['IMPORT']??null)
            ||!is_string($journal[0]['PAYLOAD_HASH']??null)||!is_string($notification['PAYLOAD_HASH']??null)
            ||!hash_equals($journal[0]['PAYLOAD_HASH'],$notification['PAYLOAD_HASH']))return false;
        $snapshot=$this->decode($intent['SNAPSHOT_JSON']??null);
        if(($snapshot['recipient_scoped_protocol']??null)!=='UC088_V1'
            ||($snapshot['operation']['uuid']??null)!==$uuidOperation)return false;
        $requests=$this->all($db,'SELECT * FROM shared_recipient_payment_request WHERE UUID_INTENT=? AND DS_ORDER=? AND UUID_OPERATION=? FOR UPDATE',
            [$intent['UUID_INTENT'],$intent['DS_ORDER'],$uuidOperation]);
        $request=$requests[0]??null;
        return count($requests)===1&&($request['STATUS']??null)==='PENDING'
            &&($request['UUID_PAYMENT']??null)===null&&(int)($request['IDPAG']??0)===$idpag
            &&($request['SOURCE_TYPE']??null)===$source
            &&($request['REQUEST_KEY']??null)===($snapshot['scoped_receipt']['request_key']??null)
            &&($request['RECIPIENT_KEY']??null)===($snapshot['scoped_receipt']['recipient_key']??null)
            &&$this->cents($request['AMOUNT']??null)===$this->cents($intent['EXPECTED_AMOUNT']??null)
            &&hash_equals((string)$request['SNAPSHOT_SHA256'],(new PayloadIdempotencyValidator())->calculateHash($snapshot));
    }

    private function assertScopedApprovedCustody(PDO $db,array $intent,?array $notification): void
    {
        if(!is_array($notification))throw SifException::conflict('Recipient signed bank notification is missing');
        $snapshot=$this->decode($intent['SNAPSHOT_JSON']??null);
        if(($snapshot['recipient_scoped_protocol']??null)!=='UC088_V1')throw SifException::conflict('Recipient settlement requires its frozen scoped bank protocol');
        $order=$intent['DS_ORDER'];
        $journal=$this->all($db,'SELECT PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence
            WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? ORDER BY ID FOR UPDATE',[$order,$order]);
        if(count($journal)!==1||($journal[0]['STATUS']??null)!=='CAPTURED'
            ||($journal[0]['RESPONSE_CODE']??null)!==($notification['RESPONSE_CODE']??null)
            ||$this->cents($journal[0]['IMPORT']??null)!==$this->cents($notification['IMPORT']??null)
            ||!is_string($journal[0]['PAYLOAD_HASH']??null)||!is_string($notification['PAYLOAD_HASH']??null)
            ||!hash_equals($journal[0]['PAYLOAD_HASH'],$notification['PAYLOAD_HASH'])) {
            throw SifException::conflict('Recipient bank receipt has missing or contradictory durable signed custody');
        }
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
    }

    private function assertApprovedBankReceipt(array $intent,?array $notification,?array $queue,array $payment,int $idpag,bool $committedScoped=false): void
    {
        $response=$notification['RESPONSE_CODE']??null;
        $queueValid=$committedScoped
            ? ($queue===null||(in_array($queue['STATUS']??null,['QUEUED','PENDING','PROCESSING','RETRY','PROCESSED'],true)
                &&(empty($queue['UUID_PAYMENT'])||$queue['UUID_PAYMENT']===$payment['UUID_PAYMENT'])))
            : (is_array($queue)&&($queue['STATUS']??null)==='PROCESSED'&&($queue['UUID_PAYMENT']??null)===$payment['UUID_PAYMENT']);
        if(!is_array($notification)||!$queueValid||($notification['STATUS']??null)!=='VALIDATED'
            ||(int)($notification['SIGNATURE_VALID']??0)!==1||!is_string($response)||preg_match('/^[0-9]{1,4}$/D',$response)!==1||(int)$response>=100
            ||(int)($intent['IDPAG']??0)!==$idpag||($intent['CURRENCY']??null)!=='EUR'
            ||$this->cents($intent['EXPECTED_AMOUNT']??null)!==$this->cents($payment['IMPORT']??null)
            ||$this->cents($notification['IMPORT']??null)!==$this->cents($payment['IMPORT']??null)) {
            throw SifException::conflict('Historical recipient CHARGE has no final matching signed bank evidence');
        }
    }

    private function partyRecipient(array $party): string
    {
        if(($party['PARTY_ROLE']??null)!=='BILLING_RECIPIENT'||!is_string($party['NIF_CIF']??null)
            ||preg_match('/^[A-Z0-9]{9}$/D',$party['NIF_CIF'])!==1)throw SifException::conflict('Missing explicit national fiscal recipient binding');
        return 'NIF:'.$party['NIF_CIF'];
    }

    private function billingRecipient(array $billing): string
    {
        $type=$billing['id_type']??(($billing['country']??'ES')==='ES'?'NIF':null);
        if($type==='NIF'&&is_string($billing['nif']??null)) {
            // Match the central payment guard's historical NIF presentation
            // compatibility without altering any immutable fiscal snapshot.
            $billing['nif']=strtoupper((string)preg_replace('/[\s.\-]/u','',$billing['nif']));
        }
        try{$id=FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);}catch(SifException){throw SifException::conflict('Frozen recipient identity needs reconciliation');}
        if(!isset($id['NIF']))throw SifException::conflict('Scoped checkout requires a classified national fiscal recipient');
        return 'NIF:'.$id['NIF'];
    }

    private function all(PDO $db,string $sql,array $params): array
    {
        $stmt=$db->prepare($sql);
        if(!$stmt||!$stmt->execute($params))throw SifException::conflict('Recipient locked SIF read failed');
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>10000)throw SifException::conflict('Recipient locked family exceeds bounded reconciliation');
        return $rows;
    }

    private function decode(mixed $raw): array
    {
        if(!is_string($raw))throw SifException::conflict('Recipient immutable snapshot is missing');
        try{$row=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw SifException::conflict('Recipient immutable snapshot is malformed');}
        if(!is_array($row))throw SifException::conflict('Recipient immutable snapshot is not an object');return $row;
    }

    private function cents(mixed $amount): int
    {
        if(!is_string($amount)||preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D',$amount)!==1)throw SifException::validation('Recipient payment requires exact bounded EUR cents');
        [$whole,$fraction]=array_pad(explode('.',$amount,2),2,'');return(int)$whole*100+(int)str_pad($fraction,2,'0');
    }
    private function signedCents(mixed $amount): int
    {
        if(is_string($amount)&&str_starts_with($amount,'-'))return-$this->cents(substr($amount,1));return$this->cents($amount);
    }
    private function money(int $cents): string{return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
}
