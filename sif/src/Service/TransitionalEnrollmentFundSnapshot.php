<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository;

/**
 * #1986 trusted server-side snapshot for FAC044 lockedAvailability/reserve.
 * No ledger writes, inferred historical receipts, fiscal writes or commercial credit.
 * Direct confirmed CHARGE lots and incoming transfers with a single verified
 * receipt root. Native applied monetary credits can reserve their actual current
 * lot with all physical receipt roots; transfers still require their owner.
 */
final class TransitionalEnrollmentFundSnapshot
{
    /**
     * The owner/protection reader must use authoritative evidence in the owning
     * transaction, never browser fields or DNI/fiscal recipient alone. It returns
     * web_cents, protected_cents (null when unknown), and verified_lots (map of
     * exact movement UUID => true only with proven economic ownership and
     * satisfaction of the server-authorized operation's consent policy).
     * For a transfer, the reader receives the destination enrollment as fourth
     * argument and must return verified_destination_enrollment_id bound to it.
     * Each verified_lots entry attests source and destination economic ownership.
     * Destination consent remains required by default; only an independently
     * authorized course change for the exact source/destination scope may omit it.
     * The evidence producer selects that policy, never the snapshot or HTTP data.
     * Missing or non-boolean lot attestations remain unverified (fail closed).
     * Caller must maintain the established CURS/WEB lock order and transaction.
     */
    public function read(PDO $db, int $enrollment, callable $commercialEvidence, ?int $destination = null,
        string $expectedPolicy = 'CONSENT_BOUND'): array
    {
        if (!$db->inTransaction() || $enrollment <= 0
            || ($destination !== null && ($destination <= 0 || $destination === $enrollment))
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Locked enrollment snapshot required');
        }
        $historicalRead=$commercialEvidence instanceof StudentWalletHistoricalReadEvidence?$commercialEvidence:null;
        if ($historicalRead!==null && ($destination!==null||$expectedPolicy!=='CONSENT_BOUND'
            ||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()))
            throw new \DomainException('Historical wallet read scope unavailable');
        $hasCompensation=false;$hasMixedHistorical=false;
        SensitiveDiscountPaymentFence::lockAndAssertIds($db, [$enrollment]);
        $repo = new EnrollmentFundMovementRepository(new UuidGenerator());
        $view=$this->reconcileEnrollment($db,$repo,$enrollment);
        $ledger=$view['ledger'];
        $lots=$view['lots'];
        $roots=[];
        $verifiedAncestors=[$enrollment=>true];
        // Reconcile all active rows first. Only the exact remaining lots are
        // offered as reusable; verify the physical ancestry of each credit.
        foreach ($view['credit_rows'] as $id=>$row) {
            if ($row['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION') {
                $roots[$id]=$this->receiptRoot($db,$repo,$row);
            } elseif($row['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'){
                $hasCompensation=true;
                if($destination!==null||$expectedPolicy!=='CONSENT_BOUND'||(!$commercialEvidence instanceof TransitionalEnrollmentCommercialEvidence&&$historicalRead===null)
                    ||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
                    throw new \DomainException('REVIEW: compensation requires native reservation owner');
                $roots[$id]=self::compensationRoot($db,$row,$historicalRead);
            } else {
                $visited=0;
                // Keep auditing exhausted transfers. A completed legacy link with
                // no residual must not mark unrelated, active receipts as legacy.
                $active=isset($lots[$id]);
                $reader=$historicalRead!==null&&!$active?clone $historicalRead:$historicalRead;
                $root=$this->traceRoot($db,$repo,$row,0,$visited,$verifiedAncestors,$reader,$active);
                if(!$active&&$reader!==null){
                    if(isset($root['historical_receipt_parts']))$hasMixedHistorical=true;
                    if(isset($root['compensation_receipt_uuid']))$hasCompensation=true;
                }
                $roots[$id]=$root+['incoming_transfer_uuid'=>$id];
            }
        }
        foreach ($lots as $id => $amount) {
            if (LateDiscountFamilyReservedLotFence::isReserved($db,(string)($view['credit_rows'][$id]['ORIGINAL_UUID_MOVEMENT']??$id))) {
                throw new \DomainException('REVIEW: UC090 frozen receipt');
            }
            if (isset($roots[$id]['historical_receipt_parts'])) {
                // A mixed historical lot has no unique physical root. Only its
                // entire original amount has a proven partition; never assign
                // a partially consumed residual by FIFO or proportional share.
                self::assertHistoricalWholeLot($amount,$roots[$id]['historical_receipt_parts']);
                $hasMixedHistorical=true;
            }
            $roots[$id]['remaining_cents'] = $amount;
            $roots[$id]['current_invoice_uuid'] = (isset($roots[$id]['compensation_receipt_uuid'])&&!isset($roots[$id]['incoming_transfer_uuid']))?$roots[$id]['uuid_factura']:
                ($historicalRead!==null?$historicalRead->scope($db,$view['credit_rows'][$id])['destination']:self::currentInvoiceScope($view['credit_rows'][$id]));
        }
        $proof = $commercialEvidence($db, $enrollment, array_intersect_key($roots, $lots), $destination);
        if (!$db->inTransaction() || !is_array($proof) || !is_int($proof['web_cents'] ?? null)
            || $proof['web_cents'] < 0 || (isset($proof['protected_cents'])
                && (!is_int($proof['protected_cents']) || $proof['protected_cents'] < 0))) {
            throw new \DomainException('REVIEW: commercial evidence missing');
        }
        $authorization = self::courseChangeAuthorization($proof, $enrollment, $destination);
        $ownerVerified = self::ownerEvidenceMatches($lots, $proof, $destination, $expectedPolicy);
        // Keep the explicit caller expectation and require the typed adapter for
        // either exception. A generic callable or proof field is not authority.
        if ($expectedPolicy!=='CONSENT_BOUND'
            && !$commercialEvidence instanceof TransitionalEnrollmentCommercialEvidence) {
            $ownerVerified=false;
        }
        $result = [
            'ledger_cents'=>$ledger, 'web_cents'=>$proof['web_cents'],
            'protected_cents'=>$proof['protected_cents'] ?? null,
            'receipts_verified'=>true, 'owner_verified'=>$ownerVerified,
            'eligible_lots'=>$lots,
            'receipt_roots_by_lot'=>array_map(static fn(array $root): string => $root['root_movement_uuid'],
                array_filter(array_intersect_key($roots, $lots),static fn(array $root):bool=>isset($root['root_movement_uuid']))),
            // Explicit current scope and original fiscal/receipt identities.
            // Informational only: never authorizes fiscal reassignment.
            'receipt_attributions_by_lot'=>array_intersect_key($roots,$lots),
            // Reconciled ledger categories, not fiscal coverage or bank evidence.
            'movement_diagnostic'=>$view['movement_diagnostic'],
        ];
        if ($historicalRead!==null&&($hasCompensation||$hasMixedHistorical||$historicalRead->restricted())) {
            if($hasCompensation)$historicalRead->restrict();
            if($hasMixedHistorical)$historicalRead->restrict('MIXED_ROOTS');
            $result['wallet_transfer_restricted']=true;
            $result['wallet_restriction_reasons']=$historicalRead->restrictions();
        }
        if(array_key_exists('reservation_owner_keys',$proof)){
            $owners=$proof['reservation_owner_keys'];
            if($destination!==null||!$commercialEvidence instanceof TransitionalEnrollmentCommercialEvidence||!$ownerVerified
                ||!is_array($owners)||array_diff_key($lots,$owners)!==[]||array_diff_key($owners,$lots)!==[])
                throw new \DomainException('REVIEW: invalid reservation ownership partition');
            foreach($owners as $key)if(!CourseReceiptOwnershipJournal::sha($key))
                throw new \DomainException('REVIEW: invalid reservation owner key');
            $result['reservation_owner_keys']=$owners;
        }
        if (array_key_exists('fiscal_owners_by_lot',$proof)) {
            $owners=$proof['fiscal_owners_by_lot'];
            if ($expectedPolicy!=='CONSENT_BOUND'||$destination===null||!$ownerVerified||!is_array($owners)
                ||array_diff_key($lots,$owners)!==[]||array_diff_key($owners,$lots)!==[]
                ||count(array_unique($owners))<2)
                throw new \DomainException('REVIEW: invalid fiscal ownership partition');
            foreach ($owners as $key) if (!CourseReceiptOwnershipJournal::sha($key))
                throw new \DomainException('REVIEW: invalid fiscal owner proof');
            ksort($owners,SORT_STRING);$result['fiscal_owners_by_lot']=$owners;
        }
        if (array_key_exists('ownership_review_only', $proof)) {
            if ($proof['ownership_review_only'] !== true || $authorization !== null)
                throw new \DomainException('REVIEW: invalid read-only ownership evidence');
            $result['ownership_review_only'] = true;
        }
        if ($authorization !== null) {
            $result['course_change_authorization'] = $authorization;
        }
        return $result;
    }

    /**
     * Read-only inventory of invoices explicitly linked to this enrollment.
     * A separate diagnostic, not a balance, fiscal authorization or backfill.
     * Caller holds the established CURS locks and SIF transaction. Historical
     * documents not explicitly linked to this enrollment are NOT discovered.
     */
    public function inspectInvoiceReceipts(PDO $db,int $enrollment):array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$enrollment<=0||$enrollment>2147483647)
            throw new \LogicException('Locked enrollment invoice inspection required');
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$enrollment]);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $invoices=self::rows($db,"SELECT f.UUID_FACTURA,f.ESTAT_FACTURA,f.SOURCE_CHANNEL,f.EMESA_ABANS_COBRAMENT
            FROM factura f WHERE EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            OR EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?
                AND (r.RELATION_TYPE IS NULL OR r.RELATION_TYPE='ORIGIN'))
            ORDER BY f.UUID_FACTURA LIMIT 201 FOR UPDATE",[$enrollment,$enrollment]);
        if (count($invoices)>200) throw new \DomainException('REVIEW: invoice scope exceeds bounded inspection');
        $out=[];
        foreach ($invoices as $invoice) {
            $uuid=$invoice['UUID_FACTURA'];
            if (!is_string($uuid)||!self::uuid($uuid))
                throw new \DomainException('REVIEW: invalid invoice identity');
            $historical=$invoice['ESTAT_FACTURA']==='HISTORICAL'||$invoice['SOURCE_CHANNEL']==='MIGRACIO';
            $before=in_array($invoice['EMESA_ABANS_COBRAMENT'],[1,'1'],true);
            $rows=self::rows($db,"SELECT a.UUID_PAYMENT,a.IMPORT_ASSIGNAT FROM payment_allocation a
                JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
                WHERE a.UUID_FACTURA=? AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED'
                ORDER BY a.UUID_PAYMENT,a.ID LIMIT 1001 FOR UPDATE",[$uuid]);
            if (count($rows)>1000) throw new \DomainException('REVIEW: invoice receipt scope exceeds bounded inspection');
            $base=['uuid_factura'=>$uuid,'historical'=>$historical,'issued_before_payment'=>$before,
                'status'=>self::invoiceReceiptStatus($historical,$before,$rows!==[],false),
                'attributed_charge_cents'=>null,'receipt_roots'=>[]];
            // Document-line net (including explicit same-document discounts)
            // is NOT effective coverage across rectifications or money paid.
            $line=null;$grouped=null;
            try {
                $grouped=GroupedUc004Coverage::isShared($db,$uuid,true);
                if ($grouped) {
                    $members=self::verifiedGroupedReceiptMembers($db,$uuid);
                    $line=$members[$enrollment]??null;
                    if ($line===null) throw new \DomainException('REVIEW: missing grouped receipt member');
                    $base+=self::documentLineDiagnostic(null,$enrollment);
                    // The shared physical line is not the member's fiscal net.
                    // Keep the accepted ORIGINAL cap separate from effective coverage.
                    $base['grouped_original_member_cents']=self::cents($line['TOTAL']);
                    $base['document_line_id']=(int)$line['ID'];
                    $base['document_line_status']='GROUPED_UC004_ORIGINAL_MEMBER';
                } else {
                    $line=$repo->findNetInvoiceLineForInscription($db,$uuid,$enrollment);
                    $base+=self::documentLineDiagnostic($line,$enrollment);
                }
            } catch (\DomainException|\Prisma\Sif\Exception\SifException) {
                $base+=self::documentLineDiagnostic(null,$enrollment);
                if ($grouped!==false) {
                    $base['status']='REVIEW_RECEIPT_ATTRIBUTION';
                    $out[]=$base;
                    continue;
                }
            }
            if ($rows===[]) {
                $out[]=$base;
                continue;
            }
            try {
                // A migrated invoice identity is not evidence of payment.
                // For historical documents verify the existing canonical claim
                // as well as the actual confirmed payment and attributed lot.
                if ($historical) {
                    $links=self::rows($db,"SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=?
                        AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND RELATION_TYPE='HISTORIC_LINK'
                        ORDER BY ID LIMIT 2 FOR UPDATE",[$uuid]);
                    if (count($links)!==1||(int)$links[0]['SOURCE_ID']<=0
                        ||(string)(int)$links[0]['SOURCE_ID']!==(string)$links[0]['SOURCE_ID'])
                        throw new \DomainException('REVIEW: historical invoice identity missing');
                    $claim=(new \Prisma\Sif\Repository\HistoricalInvoiceLegacyCoverageRepository())
                        ->findClaim($db,(int)$links[0]['SOURCE_ID']);
                    if (($claim['UUID_FACTURA']??null)!==$uuid)
                        throw new \DomainException('REVIEW: historical invoice claim differs');
                }
                $lineId=(int)($line['ID']??0);
                if ($lineId<=0) throw new \DomainException('REVIEW: invoice line missing');
                $payments=[];
                foreach ($rows as $row) {
                    $payment=$row['UUID_PAYMENT'];$cents=self::cents($row['IMPORT_ASSIGNAT']);
                    if (!is_string($payment)||!self::uuid($payment)||$cents<=0)
                        throw new \DomainException('REVIEW: invalid receipt allocation');
                    $payments[$payment]=self::add($payments[$payment]??0,$cents);
                }
                $roots=[];$sum=0;
                foreach ($payments as $payment=>$amount) {
                    $proof=$repo->reconcileExistingPaymentAttributions($db,$payment,$uuid,'CHARGE',
                        $lineId,$enrollment,self::money($amount));
                    if ($proof['covered']!==true||(!$grouped&&$proof['movements']===[]))
                        throw new \DomainException('REVIEW: receipt lacks exact enrollment attribution');
                    // A completely reconciled shared receipt may belong only
                    // to siblings. No amount is attributed to this member.
                    // It is not safe to infer unpaid status from that alone.
                    foreach ($proof['movements'] as $movement) {
                        $lot=$movement['uuid_movement'];$cents=self::cents($movement['amount']);
                        if (isset($roots[$lot])||$cents<=0)
                            throw new \DomainException('REVIEW: duplicate invoice receipt root');
                        $stored=self::rows($db,"SELECT m.* FROM enrollment_fund_movement m WHERE m.UUID_MOVEMENT=?
                            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
                            FOR UPDATE",[$lot]);
                        if (count($stored)!==1||self::cents($stored[0]['IMPORT'])!==$cents)
                            throw new \DomainException('REVIEW: missing or changed invoice receipt lot');
                        $root=$this->receiptRoot($db,$repo,$stored[0]);
                        if ($root['uuid_payment']!==$payment||$root['uuid_factura']!==$uuid
                            ||$root['line_id']!==$lineId||$root['root_enrollment_id']!==$enrollment)
                            throw new \DomainException('REVIEW: invoice receipt scope changed');
                        $roots[$lot]=$root+['original_cents'=>$cents];
                        $sum=self::add($sum,$cents);
                    }
                }
                if ($roots===[]) throw new \DomainException('REVIEW: no confirmed receipt for selected member');
                ksort($roots,SORT_STRING);
                $base['status']=self::invoiceReceiptStatus($historical,$before,true,true);
                $base['attributed_charge_cents']=$sum;
                $base['receipt_roots']=array_values($roots);
            } catch (\DomainException|\Prisma\Sif\Exception\SifException) {
                // No partial totals or inferred missing allocations.
                $base['status']='REVIEW_RECEIPT_ATTRIBUTION';
            }
            $out[]=$base;
        }
        return $out;
    }

    /** Read the complete connected document families of the existing
     * receipt inventory. No fiscal writes or payment inference. The caller
     * owns CURS/FLOW/SIF locks; cross-enrollment fiscal writers must adopt
     * the same ordering before this can be used as a runtime dependency.
     */
    public function inspectFiscalCoverage(PDO $db,int $enrollment):array
    {
        $receipts=$this->inspectInvoiceReceipts($db,$enrollment);
        $queue=array_column($receipts,'uuid_factura');
        $queued=array_fill_keys($queue,true);$documents=[];$relations=[];$edgeReads=[];
        for ($i=0;$i<count($queue);$i++) {
            $uuid=$queue[$i];
            $rows=self::rows($db,'SELECT UUID_FACTURA,TIPUS_FACTURA,ESTAT_FACTURA,SOURCE_CHANNEL,
                EMESA_ABANS_COBRAMENT,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            if (count($rows)!==1||$rows[0]['UUID_FACTURA']!==$uuid)
                throw new \DomainException('REVIEW: missing linked fiscal document');
            $lines=self::rows($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia
                WHERE UUID_FACTURA=? ORDER BY ID LIMIT 257 FOR UPDATE',[$uuid]);
            if (count($lines)>256) throw new \DomainException('REVIEW: excessive fiscal document lines');
            $documents[]=$rows[0]+['lines'=>$lines];
            $links=self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA,UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO
                FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=?
                ORDER BY UUID_FACTURA_RECTIFICADA,UUID_FACTURA_RECTIFICATIVA LIMIT 401 FOR UPDATE',[$uuid,$uuid]);
            if (count($links)>400) throw new \DomainException('REVIEW: excessive rectification links');
            $local=[];
            foreach ($links as $link) {
                $parent=$link['UUID_FACTURA_RECTIFICADA']??null;$child=$link['UUID_FACTURA_RECTIFICATIVA']??null;
                if (!is_string($parent)||!is_string($child)||!self::uuid($parent)||!self::uuid($child)||$parent===$child
                    ||($parent!==$uuid&&$child!==$uuid))
                    throw new \DomainException('REVIEW: invalid rectification identity');
                $key=$parent.'|'.$child;
                if (isset($local[$key])||(isset($relations[$key])&&$relations[$key]!==$link))
                    throw new \DomainException('REVIEW: duplicate or changed rectification link');
                $local[$key]=true;$relations[$key]=$link;$edgeReads[$key]=($edgeReads[$key]??0)+1;
                if (count($relations)>400) throw new \DomainException('REVIEW: excessive rectification family');
                foreach ([$parent,$child] as $next) {
                    if (!isset($queued[$next])) {$queued[$next]=true;$queue[]=$next;}
                }
                if (count($queue)>200) throw new \DomainException('REVIEW: excessive fiscal document family');
            }
        }
        // Verify both endpoints reported the same edge under the owning
        // transaction; never use an incomplete one-sided adjacency read.
        foreach ($relations as $key=>$link) {
            if (($edgeReads[$key]??0)!==2)
                throw new \DomainException('REVIEW: incomplete fiscal family adjacency');
        }
        return TransitionalEnrollmentFiscalCoverage::diagnose($enrollment,$documents,array_values($relations),$receipts);
    }

    /** Separate document diagnostics from physical receipts and effective fiscal
     * coverage. Only the producer's authorized fiscal decision can certify
     * net coverage across documents; no inference from a gross or paid amount.
     */
    public static function documentLineDiagnostic(?array $line,int $enrollment):array
    {
        $out=['document_line_status'=>'REVIEW_DOCUMENT_LINE','document_line_id'=>null,
            'document_line_net_cents'=>null,'effective_fiscal_coverage_status'=>'REVIEW_FISCAL_COVERAGE'];
        if ($line===null||$enrollment<=0
            ||($line['SOURCE_TYPE']??null)!=='INSCRIPCIO'
            ||(!is_int($line['SOURCE_ID']??null)&&!is_string($line['SOURCE_ID']??null))
            ||(string)$line['SOURCE_ID']!==(string)$enrollment
            ||(!is_int($line['ID']??null)&&!is_string($line['ID']??null))||!ctype_digit((string)$line['ID'])
            ||(int)$line['ID']<=0||(string)(int)$line['ID']!==(string)$line['ID'])
            return $out;
        try {$cents=self::cents($line['TOTAL']??null);}
        catch (\DomainException) {return $out;}
        if ($cents<=0) return $out;
        $out['document_line_status']='DIRECT_DOCUMENT_NET';
        $out['document_line_id']=(int)$line['ID'];
        $out['document_line_net_cents']=$cents;
        return $out;
    }

    /** Only classify observed evidence; no invoice total becomes money. */
    public static function invoiceReceiptStatus(bool $historical,bool $beforePayment,bool $hasCharge,bool $attributed):string
    {
        if ($attributed&&!$hasCharge) throw new \DomainException('REVIEW: attribution without confirmed charge');
        if ($hasCharge) return $attributed?'ATTRIBUTED_CHARGE':'REVIEW_RECEIPT_ATTRIBUTION';
        if ($historical) return 'REVIEW_HISTORICAL_NO_CONFIRMED_CHARGE';
        return $beforePayment?'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE':'REVIEW_NO_CONFIRMED_CHARGE';
    }

    /** Private owner postcondition: exact locked ledger residual by lot.
     * No ownership attestation, WEB value, wallet or debit authorization. */
    public function lockedGrossLotResidual(PDO $db,int $enrollment):array
    {
        if (getenv('SIF_ENV')!=='development'||!$db->inTransaction()||$enrollment<=0
            ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV ledger transaction required');
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$enrollment]);
        return $this->reconcileEnrollment($db,new EnrollmentFundMovementRepository(new UuidGenerator()),$enrollment)['lots'];
    }

    /** Read-only complete monetary reconciliation for a current or ancestral
     * enrollment. Does not follow its other receipt trees or certify ownership.
     * Dynamic ancestor row locks require real MySQL deadlock/rollback testing. */
    private function reconcileEnrollment(PDO $db,EnrollmentFundMovementRepository $repo,int $enrollment):array
    {
        HistoricalFiscalLotProvenanceRepository::lockEnrollment($db,$enrollment);
        $ledger=self::cents($repo->availableAmountForInscription($db,$enrollment,true));
        $rows=self::rows($db,"SELECT m.* FROM enrollment_fund_movement m
            WHERE (m.ID_INSC_ORIGEN=? OR m.ID_INSC_DESTI=?)
            AND m.MOVEMENT_TYPE<>'REVERSAL'
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
            ORDER BY m.ID,m.UUID_MOVEMENT LIMIT 1001 FOR UPDATE",[$enrollment,$enrollment]);
        if (count($rows)>1000) throw new \DomainException('REVIEW: enrollment provenance exceeds bounded reconciliation');
        $credits=$debits=$creditRows=$links=$types=[];
        foreach ($rows as $row) {
            $id=(string)$row['UUID_MOVEMENT'];$amount=self::cents($row['IMPORT']);
            $origin=(int)($row['ID_INSC_ORIGEN']??0);$dest=(int)($row['ID_INSC_DESTI']??0);
            if ($amount<=0||!self::uuid($id)||$row['CURRENCY']!=='EUR'||(int)$row['ID']<=0
                ||isset($credits[$id])||isset($debits[$id])) {
                throw new \DomainException('REVIEW: invalid active fund movement');
            }
            if ((in_array($row['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)&&$dest===$enrollment&&$origin===0)
                ||($row['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'&&$dest===$enrollment&&$origin>0&&$origin!==$dest)) {
                $credits[$id]=$amount;$creditRows[$id]=$row;
            } elseif ($origin===$enrollment&&$dest!==$enrollment&&in_array($row['MOVEMENT_TYPE'],
                ['INTERNAL_TRANSFER','REFUND_EXIT','CREDIT_CREATE','NON_RETURN_EXIT'],true)) {
                $debits[$id]=$amount;
            } else throw new \DomainException('REVIEW: unsupported fund ancestry');
            $types[$id]=$row['MOVEMENT_TYPE'];
        }
        foreach ($creditRows as $id=>$credit) {
            $parts=self::rows($db,"SELECT p.UUID_MOVEMENT,p.IMPORT,c.ID,c.ID_INSC_ORIGEN,c.CURRENCY
                FROM enrollment_fund_movement_provenance p
                JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
                WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES'
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                    WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT)
                ORDER BY p.ID LIMIT 1001 FOR UPDATE",[$id]);
            if (count($parts)>1000) throw new \DomainException('REVIEW: lot provenance exceeds bounded reconciliation');
            foreach ($parts as $part) {
                if ((int)$part['ID']<=(int)$credit['ID']||(int)$part['ID_INSC_ORIGEN']!==$enrollment
                    ||$part['CURRENCY']!=='EUR') throw new \DomainException('REVIEW: invalid consumption scope');
                $links[]=['source'=>$id,'debit'=>(string)$part['UUID_MOVEMENT'],'cents'=>self::cents($part['IMPORT'])];
                if (count($links)>10000) throw new \DomainException('REVIEW: excessive enrollment consumption links');
            }
        }
        $residual=self::residualLots($credits,$debits,$links,$ledger);
        return ['ledger'=>$ledger,'lots'=>$residual,'credit_rows'=>$creditRows,
            'movement_diagnostic'=>self::movementDiagnostic($credits,$debits,$types,$ledger)];
    }

    /** Separate the reconciled ledger categories; an exit is not proof of
     * an external refund, nor can a fiscal document create a monetary exit.
     * Called only after residualLots verifies exact consumption provenance.
     */
    public static function movementDiagnostic(array $credits,array $debits,array $types,int $ledger):array
    {
        if ($ledger<0||array_intersect_key($credits,$debits)!==[]
            ||array_diff_key($credits+$debits,$types)!==[]
            ||array_diff_key($types,$credits+$debits)!==[])
            throw new \DomainException('REVIEW: incomplete monetary movement scope');
        $totals=['direct_allocation_cents'=>0,'incoming_transfer_cents'=>0,
            'outgoing_transfer_cents'=>0,'registered_refund_exit_cents'=>0,
            'credit_create_exit_cents'=>0,'non_return_exit_cents'=>0];
        $incoming=0;$outgoing=0;
        foreach ([$credits,$debits] as $direction=>$set) {
            foreach ($set as $id=>$amount) {
                if (!is_string($id)||!self::uuid($id)||!is_int($amount)||$amount<=0)
                    throw new \DomainException('REVIEW: invalid monetary movement');
                $field=match($types[$id]) {
                    'EXTERNAL_ALLOCATION'=>$direction===0?'direct_allocation_cents':null,
                    'COMPENSATION_ALLOCATION'=>$direction===0?'compensation_allocation_cents':null,
                    'INTERNAL_TRANSFER'=>$direction===0?'incoming_transfer_cents':'outgoing_transfer_cents',
                    'REFUND_EXIT'=>$direction===1?'registered_refund_exit_cents':null,
                    'CREDIT_CREATE'=>$direction===1?'credit_create_exit_cents':null,
                    'NON_RETURN_EXIT'=>$direction===1?'non_return_exit_cents':null,
                    default=>null,
                };
                if ($field===null) throw new \DomainException('REVIEW: incompatible monetary movement category');
                $totals[$field]=self::add($totals[$field]??0,$amount);
                if ($direction===0) $incoming=self::add($incoming,$amount);
                else $outgoing=self::add($outgoing,$amount);
            }
        }
        if ($outgoing>$incoming||$incoming-$outgoing!==$ledger)
            throw new \DomainException('REVIEW: monetary category totals do not reconcile');
        return $totals+['ledger_residual_cents'=>$ledger,
            'external_refund_confirmed_cents'=>null,'effective_fiscal_coverage_cents'=>null,
            'status'=>'LEDGER_DIAGNOSTIC_ONLY','executable'=>false];
    }

    /** Validate a direct confirmed physical receipt using the existing reconciler. */
    private function receiptRoot(PDO $db, EnrollmentFundMovementRepository $repo, array $row): array
    {
        $id = (string)$row['UUID_MOVEMENT'];
        $amount = self::cents($row['IMPORT']);
        $enrollment = (int)$row['ID_INSC_DESTI'];
        if (!self::uuid($id) || $amount <= 0 || $enrollment <= 0
            || $row['MOVEMENT_TYPE'] !== 'EXTERNAL_ALLOCATION'
            || (int)($row['ID_INSC_ORIGEN'] ?? 0) !== 0 || $row['CURRENCY'] !== 'EUR') {
            throw new \DomainException('REVIEW: invalid receipt root');
        }
        $payment = (string)$row['UUID_PAYMENT'];
        $invoice = (string)$row['UUID_FACTURA'];
        $line = (int)$row['ID_FACTURA_LINIA'];
        if (!self::uuid($payment) || !self::uuid($invoice) || $line <= 0) {
            throw new \DomainException('REVIEW: missing receipt attribution');
        }
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice)!==null){
            $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$invoice);
            $m=Uc004MultilineMemberAccount::receiptLot($db,$a,$payment,$enrollment,$amount);
            if($m['uuid_movement']!==$id||$line!==$a['course_line_id']||LateDiscountFamilyReservedLotFence::isReserved($db,$id)
                ||self::rows($db,"SELECT r.ID FROM enrollment_fund_movement r JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=r.REVERSES_UUID_MOVEMENT WHERE m.UUID_PAYMENT=? AND r.MOVEMENT_TYPE='REVERSAL' FOR UPDATE",[$payment])!==[])
                throw new \DomainException('REVIEW: native receipt root differs or is reserved');
            return ['uuid_payment'=>$payment,'uuid_factura'=>$invoice,'line_id'=>$line,'root_movement_uuid'=>$id,'root_enrollment_id'=>$enrollment];
        }
        $p = $repo->lockPayment($db, $payment);
        if ($p['TIPUS_MOVIMENT'] !== 'CHARGE' || $p['ESTAT'] !== 'CONFIRMED') {
            throw new \DomainException('REVIEW: receipt not confirmed');
        }
        // The existing attribution reconciler includes historical rows.
        // Until reversal attribution is independently verified, a reversed
        // allocation anywhere on this physical receipt is not a safe root.
        if (self::rows($db, "SELECT r.ID FROM enrollment_fund_movement r
            JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=r.REVERSES_UUID_MOVEMENT
            WHERE m.UUID_PAYMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
            AND r.MOVEMENT_TYPE='REVERSAL' ORDER BY r.ID FOR UPDATE", [$payment]) !== []) {
            throw new \DomainException('REVIEW: reversed receipt attribution');
        }
        $allocation = 0;
        foreach (self::rows($db, 'SELECT IMPORT_ASSIGNAT FROM payment_allocation
            WHERE UUID_PAYMENT=? AND UUID_FACTURA=? ORDER BY ID FOR UPDATE', [$payment, $invoice]) as $a) {
            $allocation = self::add($allocation, self::cents($a['IMPORT_ASSIGNAT']));
        }
        $check = $repo->reconcileExistingPaymentAttributions(
            $db, $payment, $invoice, 'CHARGE', $line, $enrollment, self::money($allocation)
        );
        $matching = array_values(array_filter($check['movements'], static fn(array $m): bool =>
            $m['uuid_movement'] === $id && self::cents($m['amount']) === $amount));
        $lines = self::rows($db, 'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia
            WHERE ID=? FOR UPDATE', [$line]);
        if ($check['covered'] !== true || count($matching) !== 1 || count($lines) !== 1
            || $lines[0]['UUID_FACTURA'] !== $invoice) {
            throw new \DomainException('REVIEW: receipt or invoice line not attributed');
        }
        // The normal direct-line proof remains unchanged. A CURS line with
        // no SOURCE_ID is admissible exclusively through the immutable UC004
        // acceptance, exact claims/relations and all reconciled member lots.
        $members=[];
        if ($lines[0]['SOURCE_TYPE']==='CURS' && $lines[0]['SOURCE_ID']===null) {
            $members=self::verifiedGroupedReceiptMembers($db,$invoice);
        }
        if (!self::receiptLineBelongs($lines[0],$line,$enrollment,$members)) {
            throw new \DomainException('REVIEW: receipt or invoice line not attributed');
        }

        if (LateDiscountFamilyReservedLotFence::isReserved($db,(string)($row['ORIGINAL_UUID_MOVEMENT']??$id))) {
            throw new \DomainException('REVIEW: UC090 frozen receipt root');
        }
        return ['uuid_payment'=>$payment, 'uuid_factura'=>$invoice, 'line_id'=>$line,
            'root_movement_uuid'=>$id, 'root_enrollment_id'=>$enrollment];
    }

    /** Every member of a shared accounting receipt must have a real
     * fiscal-attributed external lot, including siblings not being approved.
     * The caller already owns the family FLOW/WEB lease. */
    public function assertSharedAccountingAttributions(PDO $db,array $coverage):void
    {
        if(!$db->inTransaction()||!in_array($coverage['schema']??null,['ACCOUNTING_RECEIPT_V2','ACCOUNTING_RECEIPT_V3'],true))
            throw new \LogicException('Locked shared accounting coverage required');
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        foreach($coverage['lots'] as $lot=>$item){
            $rows=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE',[$lot]);
            if(count($rows)!==1||self::cents($rows[0]['IMPORT'])!==$item['cents'])
                throw new \DomainException('REVIEW: accounting member lot changed');
            $root=$this->receiptRoot($db,$repo,$rows[0]);
            if($root!==['uuid_payment'=>$coverage['uuid_payment'],'uuid_factura'=>$item['invoice'],
                'line_id'=>$item['line'],'root_movement_uuid'=>$lot,'root_enrollment_id'=>$item['enrollment']])
                throw new \DomainException('REVIEW: accounting fiscal member scope differs');
        }
    }

    /** No new fiscal authorization: reproduce original acceptance, including
     * historical member caps after a rectification, then reconcile ALL lots.
     * Receipt ownership and current fiscal availability remain separate gates. */
    private static function verifiedGroupedReceiptMembers(PDO $db,string $invoice):array
    {
        $members=GroupedUc004Coverage::readAll($db,$invoice,true,true);
        GroupedUc004Coverage::paidByMember($db,$invoice,$members,true);
        return $members;
    }

    /** The optional member map must come from verifiedGroupedReceiptMembers,
     * not a caller's commercial declarations or a shared line total. */
    public static function receiptLineBelongs(array $line,int $lineId,int $enrollment,array $members=[]):bool
    {
        if ($lineId<=0||$enrollment<=0) return false;
        if (($line['SOURCE_TYPE']??null)==='INSCRIPCIO')
            return (string)($line['SOURCE_ID']??'')===(string)$enrollment;
        if (($line['SOURCE_TYPE']??null)!=='CURS'||!array_key_exists('SOURCE_ID',$line)||$line['SOURCE_ID']!==null)
            return false;
        $member=$members[$enrollment]??null;
        return is_array($member)&&($member['SHARED_UC004']??null)===true
            && (string)($member['ID']??'')===(string)$lineId
            && ($member['SOURCE_TYPE']??null)==='CURS'
            && array_key_exists('SOURCE_ID',$member)&&$member['SOURCE_ID']===null;
    }

    /**
     * Follow immutable CONSUMES links back to a confirmed receipt. Rows must be
     * active, earlier than the child and owned by the child's origin enrollment.
     * A mixed-root incoming lot cannot safely allocate its later residuals to
     * individual payers without additional evidence; fail closed for now.
     */
    /** Re-read the immutable physical compensation. The logical reader may
     * append a CONSUMES amount or project a fiscal pointer. Neither changes
     * the underlying payment, credit or lot identity. */
    public static function compensationMovement(PDO $db,array $observed):array
    {
        if(!$db->inTransaction()||!self::uuid($observed['UUID_MOVEMENT']??''))
            throw new \DomainException('REVIEW: compensation movement unavailable');
        $rows=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE',[$observed['UUID_MOVEMENT']]);
        if(count($rows)!==1)throw new \DomainException('REVIEW: compensation physical movement unavailable');
        $raw=$rows[0];
        $context=HistoricalCompensationFiscalAttribution::contextual($db,$raw);
        self::assertCompensationContext($observed,$raw,$context);
        return $context;
    }

    public static function assertCompensationContext(array $observed,array $raw,array $context):void
    {
        $lot=$raw['UUID_MOVEMENT']??null;
        if(!is_string($lot)||!self::uuid($lot)||($raw['MOVEMENT_TYPE']??null)!=='COMPENSATION_ALLOCATION'
            ||!self::uuid($raw['UUID_PAYMENT']??'')||!self::uuid($raw['UUID_CREDIT']??'')
            ||(int)($raw['ID_INSC_DESTI']??0)<1||($raw['ID_INSC_ORIGEN']??null)!==null
            ||($raw['CURRENCY']??null)!=='EUR'||($raw['REVERSES_UUID_MOVEMENT']??null)!==null
            ||($raw['SOURCE_UUID_FACTURA']??null)!==null||($raw['DESTINATION_UUID_FACTURA']??null)!==null
            ||($observed['ORIGINAL_UUID_MOVEMENT']??$lot)!==$lot||($observed['SOURCE_FISCAL_LINE_ID']??null)!==null
            ||array_diff_key($raw,$context)!==[]||array_diff_key($context,$raw)!==[])
            throw new \DomainException('REVIEW: compensation identity changed');
        foreach($raw as $field=>$value){
            if(!array_key_exists($field,$observed))throw new \DomainException('REVIEW: compensation facts incomplete');
            $actual=$observed[$field];$resolved=$context[$field];
            if(in_array($field,['UUID_FACTURA','ID_FACTURA_LINIA'],true)){
                if($resolved===null||($value!==null&&(string)$resolved!==(string)$value)
                    ||($actual===null?$value!==null:(string)$actual!==(string)$resolved))
                    throw new \DomainException('REVIEW: compensation fiscal scope differs');
            }elseif($resolved!==$value||($actual===null)!==($value===null)||(string)$actual!==(string)$value){
                throw new \DomainException('REVIEW: compensation facts changed');
            }
        }
        if(!self::uuid($context['UUID_FACTURA']??'')||(int)($context['ID_FACTURA_LINIA']??0)<1)
            throw new \DomainException('REVIEW: compensation fiscal scope unavailable');
    }

    /** A compensation lot is atomic for reservations even when backed
     * by several receipts. Keep all physical origins, never choose the first. */
    public static function compensationRoot(PDO $db,array $row,?StudentWalletHistoricalReadEvidence $historicalRead=null):array
    {
        $row=self::compensationMovement($db,$row);
        $invoice=$row['UUID_FACTURA']??null;$member=(int)($row['ID_INSC_DESTI']??0);$lot=$row['UUID_MOVEMENT']??null;
        if(!self::uuid($lot)||!self::uuid($invoice)||$member<1||$row['MOVEMENT_TYPE']!=='COMPENSATION_ALLOCATION')
            throw new \DomainException('REVIEW: compensation scope unavailable');
        $line=(int)$row['ID_FACTURA_LINIA'];
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice)!==null){
            $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$invoice);
            $event=array_column($a['events'],null,'uuid')[$row['UUID_PAYMENT']]??null;
            if(($event['kind']??null)!=='COMPENSATION'||$event['credit_uuid']!==$row['UUID_CREDIT']
                ||($event['allocations']['M:'.$member]??null)!==self::cents($row['IMPORT'])
                ||$line!==$a['course_line_id'])
                throw new \DomainException('REVIEW: native compensation event differs');
        }else{
            // Historical attribution must name an exact member line. Do not
            // promote a guessed target or a free line into a monetary lot.
            $fiscal=InvoicePaymentLinkService::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA FROM factura_linia WHERE ID=? FOR UPDATE',[$line]);
            if(!self::compensationMemberLine($fiscal,$invoice,$member))
                throw new \DomainException('REVIEW: historical compensation has no exact member anchor');
        }
        $graph=RefundRegistrationMonetaryLineage::inspectHistoricalAllocation($db,$row);
        $receipts=[];$owners=[];$ancestors=[];
        foreach($graph['movements'] as $m)if($m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'){
            $pay=$m['UUID_PAYMENT'];
            if(($graph['payments'][$pay]['TIPUS_MOVIMENT']??null)!=='CHARGE'||!self::uuid($m['UUID_MOVEMENT'])
                ||!self::uuid($m['UUID_FACTURA'])||LateDiscountFamilyReservedLotFence::isReserved($db,$m['UUID_MOVEMENT']))
                throw new \DomainException('REVIEW: unproven or frozen compensation backing');
            $receipts[$m['UUID_MOVEMENT']]=['uuid_payment'=>$pay,'uuid_factura'=>$m['UUID_FACTURA'],
                'root_enrollment_id'=>(int)$m['ID_INSC_DESTI'],'line_id'=>(int)$m['ID_FACTURA_LINIA']];
        }
        foreach($graph['credits'] as $entry){
            $credit=$entry['credit'];$proof=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$credit);
            $approval=Uc004MultilineCreditOwner::approvedCreditOwnership($db,$credit,$proof['original_receipts']);
            if($approval===null&&$historicalRead!==null)$approval=$historicalRead->legacyCreditOwner($db,$credit,$proof);
            if($approval===null)throw new \DomainException('REVIEW: compensation source ownership not independently approved');
            $owners[$credit['UUID_CREDIT']]=$approval;
            $ancestors[$credit['UUID_CREDIT']]=array_keys($proof['credits']);
        }
        $immediate=$owners[$row['UUID_CREDIT']]??null;
        if($receipts===[]||$immediate===null)throw new \DomainException('REVIEW: compensation owner unavailable');
        foreach($ancestors as $credit=>$parents)foreach($parents as $parent){
            if(!isset($owners[$parent])||($owners[$parent]['owner_key']!==$owners[$credit]['owner_key']
                &&$owners[$credit]['basis']!=='ASSIGNMENT'))
                throw new \DomainException('REVIEW: historic credit ownership transfer not assigned');
        }
        $partition=self::compensationOwnerPartition($owners,$row['UUID_CREDIT']);
        ksort($receipts,SORT_STRING);
        return ['uuid_payment'=>$row['UUID_PAYMENT'],'uuid_factura'=>$invoice,'line_id'=>$line,
            'root_movement_uuid'=>$lot,'root_enrollment_id'=>$member,'compensation_receipt_uuid'=>$row['UUID_PAYMENT'],
            'physical_roots'=>$receipts,'credit_owner_key'=>$immediate['owner_key'],
            'credit_owner_approvals'=>$partition['approvals'],'mixed_credit_ownership'=>$partition['mixed']];
    }

    /** Both persisted member aliases are already supported by the native
     * historical attribution reader. Neither accepts free/entity lines. */
    public static function compensationMemberLine(?array $line,string $invoice,int $member):bool
    {
        return $member>0&&self::uuid($invoice)&&($line['UUID_FACTURA']??null)===$invoice
            &&in_array($line['SOURCE_TYPE']??null,['INSCRIPCIO','ENROLLMENT'],true)
            &&(string)($line['SOURCE_ID']??'')===(string)$member;
    }

    /** Do not divide a single credit into hypothetical owner amounts.
     * Each historic credit retains its approval; changing holder requires
     * an explicit assignment on the credit actually applied. Reservation
     * only, never a beneficiary or UC028 authorization. */
    public static function compensationOwnerPartition(array $owners,string $immediate):array
    {
        $keys=[];
        foreach($owners as $credit=>$proof){
            if(!self::uuid($credit)||!CourseReceiptOwnershipJournal::sha($proof['owner_key']??null)
                ||!CourseReceiptOwnershipJournal::sha($proof['approval_hash']??null)
                ||!in_array($proof['basis']??null,['DIRECT','THIRD_PARTY','ASSIGNMENT'],true))
                throw new \DomainException('REVIEW: invalid compensation owner approval');
            $keys[$proof['owner_key']]=true;
        }
        if(!isset($owners[$immediate])||(count($keys)>1&&$owners[$immediate]['basis']!=='ASSIGNMENT'))
            throw new \DomainException('REVIEW: compensation has multiple unassigned owners');
        ksort($owners,SORT_STRING);
        return ['approvals'=>$owners,'mixed'=>count($keys)>1];
    }

    private function traceRoot(PDO $db, EnrollmentFundMovementRepository $repo, array $row,
        int $depth, int &$visited, array &$verifiedAncestors, ?StudentWalletHistoricalReadEvidence $historicalRead=null,bool $verifyHistoricalChild=false): array
    {
        if ($depth > 64 || ++$visited > 256) {
            throw new \DomainException('REVIEW: ancestry exceeds bounded verification');
        }
        $id = (string)$row['UUID_MOVEMENT'];
        $amount = self::cents($row['IMPORT']);
        if (!self::uuid($id) || $amount <= 0 || $row['CURRENCY'] !== 'EUR') {
            throw new \DomainException('REVIEW: invalid ancestry movement');
        }
        $outgoing = self::rows($db, "SELECT p.IMPORT,c.UUID_MOVEMENT,c.ID,c.ID_INSC_ORIGEN,c.CURRENCY,c.MOVEMENT_TYPE
            FROM enrollment_fund_movement_provenance p
            JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
            WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES'
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT)
            ORDER BY p.ID FOR UPDATE", [$id]);
        $used = 0;
        $seen = [];
        foreach ($outgoing as $part) {
            $n = self::cents($part['IMPORT']);
            $consumer = (string)$part['UUID_MOVEMENT'];
            if ($n <= 0 || !self::uuid($consumer) || isset($seen[$consumer])
                || (int)$part['ID'] <= (int)$row['ID']
                || (int)$part['ID_INSC_ORIGEN'] !== (int)$row['ID_INSC_DESTI']
                || $part['CURRENCY'] !== 'EUR' || !in_array($part['MOVEMENT_TYPE'],
                    ['INTERNAL_TRANSFER','REFUND_EXIT','CREDIT_CREATE','NON_RETURN_EXIT'], true)) {
                throw new \DomainException('REVIEW: invalid ancestry consumption');
            }
            $seen[$consumer] = true;
            $used = self::add($used, $n);
        }
        if ($used > $amount || LateDiscountFamilyReservedLotFence::isReserved($db,(string)($row['ORIGINAL_UUID_MOVEMENT']??$id))) {
            throw new \DomainException('REVIEW: ancestry lot overdrawn or frozen');
        }
        if ($row['MOVEMENT_TYPE'] === 'EXTERNAL_ALLOCATION') {
            return $this->receiptRoot($db, $repo, $row);
        }
        if ($row['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'&&$historicalRead!==null) {
            $historicalRead->restrict();
            return self::compensationRoot($db,$row,$historicalRead);
        }
        $origin = (int)($row['ID_INSC_ORIGEN'] ?? 0);
        $dest = (int)($row['ID_INSC_DESTI'] ?? 0);
        if ($row['MOVEMENT_TYPE'] !== 'INTERNAL_TRANSFER' || $origin <= 0 || $dest <= 0
            || $origin === $dest || (int)$row['ID'] <= 0) {
            throw new \DomainException('REVIEW: unsupported ancestry movement');
        }
        if (!isset($verifiedAncestors[$origin])) {
            if (count($verifiedAncestors)>=64) throw new \DomainException('REVIEW: too many ancestral enrollments');
            $this->reconcileEnrollment($db,$repo,$origin);
            $verifiedAncestors[$origin]=true;
        }
        // A scoped transfer must carry an exact pair of invoice UUIDs.
        // Its immediate parent's current scope, not the physical root's
        // original invoice, must agree with the recorded source scope.
        $scope=$historicalRead!==null?$historicalRead->scope($db,$row):null;
        self::currentInvoiceScope($row);
        $parents = self::rows($db, "SELECT s.*,p.IMPORT AS CONSUMED_IMPORT
            FROM enrollment_fund_movement_provenance p
            JOIN enrollment_fund_movement s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
            WHERE p.UUID_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES'
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=s.UUID_MOVEMENT)
            ORDER BY p.ORDRE,p.ID FOR UPDATE", [$id]);
        $edges = [];
        foreach ($parents as $parent) {
            $parentId = (string)$parent['UUID_MOVEMENT'];
            if (isset($edges[$parentId]) || (int)$parent['ID'] >= (int)$row['ID']
                || (int)$parent['ID'] <= 0 || (int)$parent['ID_INSC_DESTI'] !== $origin) {
                throw new \DomainException('REVIEW: inconsistent ancestry link');
            }
            $part = self::cents($parent['CONSUMED_IMPORT']);
            if ($part <= 0 || $part > self::cents($parent['IMPORT'])) {
                throw new \DomainException('REVIEW: invalid ancestry share');
            }
            if ($historicalRead===null) self::assertScopedParent($row,$parent);
            elseif ($scope['source']!==$historicalRead->scope($db,$parent)['destination'])
                throw new \DomainException('REVIEW: historical parent fiscal scope differs');
            $edges[$parentId] = ['cents'=>$part,'parent_cents'=>self::cents($parent['IMPORT']),
                'root'=>$this->traceRoot($db, $repo, $parent, $depth+1, $visited, $verifiedAncestors,$historicalRead,$verifyHistoricalChild)];
        }
        if ($historicalRead===null) return self::singleReceiptRoot($amount,$edges);
        $root=self::historicalReceiptPartition($amount,$edges);
        if (self::currentInvoiceScope($row)!==null) {
            // Scoped native children are sealed against exactly one physical
            // root. Do not reinterpret a native plan as a legacy mixed lot.
            if (isset($root['historical_receipt_parts']))
                throw new \DomainException('REVIEW: mixed scoped transfer');
            if ($verifyHistoricalChild) StudentWalletDirectTransfer::historicalChild($db,$row,$root['root_movement_uuid']);
        }
        return $root;
    }

    /**
     * Structural scope only. An unscoped incoming transfer has unknown
     * current invoice; never substitute the physical root's invoice UUID.
     * The producer remains responsible for effective fiscal coverage.
     */
    public static function currentInvoiceScope(array $movement):?string
    {
        $type=$movement['MOVEMENT_TYPE']??null;
        $origin=$movement['SOURCE_UUID_FACTURA']??null;
        $destination=$movement['DESTINATION_UUID_FACTURA']??null;
        if (in_array($type,['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)) {
            $invoice=$movement['UUID_FACTURA']??null;
            if ($origin!==null||$destination!==null||!is_string($invoice)||!self::uuid($invoice))
                throw new \DomainException('REVIEW: invalid original invoice scope');
            return $invoice;
        }
        if ($type!=='INTERNAL_TRANSFER')
            throw new \DomainException('REVIEW: unsupported invoice scope movement');
        if ($origin===null&&$destination===null) return null;
        if (!is_string($origin)||!is_string($destination)||!self::uuid($origin)||!self::uuid($destination))
            throw new \DomainException('REVIEW: incomplete transfer invoice scope');
        return $destination;
    }

    /** The recorded source scope of a scoped transfer must match every parent. */
    public static function assertScopedParent(array $consumer,array $parent):void
    {
        if (($consumer['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER')
            throw new \DomainException('REVIEW: unsupported scoped consumer');
        self::currentInvoiceScope($consumer);
        $parentScope=self::currentInvoiceScope($parent);
        $expected=$consumer['SOURCE_UUID_FACTURA']??null;
        if ($expected!==null&&$expected!==$parentScope)
            throw new \DomainException('REVIEW: transfer consumes a different or unknown invoice scope');
    }

    /** Pure check: exact coverage and a unique verified root, not merely one payer name. */
    public static function singleReceiptRoot(int $amount, array $edges): array
    {
        $total = 0;
        $root = null;
        foreach ($edges as $edge) {
            $cents = $edge['cents'] ?? null;
            $candidate = $edge['root'] ?? null;
            if (!is_int($cents) || $cents <= 0 || !is_array($candidate)
                || !is_string($candidate['root_movement_uuid'] ?? null)
                || !self::uuid($candidate['root_movement_uuid'])
                || ($root !== null && $candidate !== $root)) {
                throw new \DomainException('REVIEW: mixed or invalid receipt ancestry');
            }
            $total = self::add($total, $cents);
            $root = $candidate;
        }
        if ($root === null || $amount <= 0 || $total !== $amount) {
            throw new \DomainException('REVIEW: incomplete receipt ancestry');
        }
        return $root;
    }

    /** Exact read-only partition from persisted CONSUMES edges. An already
     * mixed parent may only be consumed in full: its partial distribution is
     * unknown unless the original producer recorded a finer partition. */
    public static function historicalReceiptPartition(int $amount,array $edges):array
    {
        $parts=[];$total=0;
        foreach ($edges as $edge) {
            $cents=$edge['cents']??null;$gross=$edge['parent_cents']??null;$root=$edge['root']??null;
            if (!is_int($cents)||!is_int($gross)||$cents<1||$cents>$gross||!is_array($root))
                throw new \DomainException('REVIEW: invalid historical receipt share');
            if (isset($root['historical_receipt_parts'])) {
                if ($cents!==$gross) throw new \DomainException('REVIEW: partial mixed historical parent');
                $incoming=$root['historical_receipt_parts'];
                self::assertHistoricalWholeLot($gross,$incoming);
            } else {
                $id=$root['root_movement_uuid']??null;
                if (!is_string($id)||!self::uuid($id)) throw new \DomainException('REVIEW: invalid historical physical root');
                $incoming=[$id=>['root'=>$root,'cents'=>$cents]];
            }
            foreach ($incoming as $id=>$item) {
                if (isset($parts[$id])&&$parts[$id]['root']!==$item['root'])
                    throw new \DomainException('REVIEW: conflicting historical physical root');
                $parts[$id]=['root'=>$item['root'],'cents'=>self::add($parts[$id]['cents']??0,$item['cents'])];
            }
            $total=self::add($total,$cents);
        }
        if ($amount<1||$total!==$amount||$parts===[]) throw new \DomainException('REVIEW: incomplete historical receipt partition');
        if (count($parts)===1) return reset($parts)['root'];
        ksort($parts,SORT_STRING);
        self::assertHistoricalWholeLot($amount,$parts);
        return ['historical_receipt_parts'=>$parts];
    }

    public static function assertHistoricalWholeLot(int $amount,array $parts):void
    {
        $total=0;
        if (count($parts)<2||count($parts)>256) throw new \DomainException('REVIEW: invalid mixed historical partition');
        foreach ($parts as $id=>$part) {
            if (!is_string($id)||!self::uuid($id)||($part['root']['root_movement_uuid']??null)!==$id
                ||isset($part['root']['historical_receipt_parts'])||!is_int($part['cents']??null)||$part['cents']<1)
                throw new \DomainException('REVIEW: invalid historical root share');
            $total=self::add($total,$part['cents']);
        }
        if ($amount<1||$total!==$amount) throw new \DomainException('REVIEW: ambiguous mixed historical residual');
    }

    /** Validate and propagate only the scoped internal attestation.
     * The operation owner must still bind it to its expected event and operation.
     */
    public static function courseChangeAuthorization(array $proof, int $enrollment, ?int $destination): ?array
    {
        if (!array_key_exists('course_change_authorization', $proof)) return null;
        $a = $proof['course_change_authorization'];
        if (!is_array($a) || $destination === null || $enrollment <= 0
            || $destination <= 0 || $destination === $enrollment
            || ($a['operation'] ?? null) !== 'COURSE_CHANGE'
            || ($a['source_enrollment_id'] ?? null) !== $enrollment
            || ($a['destination_enrollment_id'] ?? null) !== $destination
            || ($proof['verified_destination_enrollment_id'] ?? null) !== $destination
            || !is_string($a['authorization_ref'] ?? null) || trim($a['authorization_ref']) === '') {
            throw new \DomainException('REVIEW: invalid course change authorization scope');
        }
        foreach (['uuid_event','uuid_operation'] as $field) {
            if (!is_string($a[$field] ?? null) || !self::uuid($a[$field]))
                throw new \DomainException('REVIEW: invalid course change authorization identity');
        }
        foreach (['source_idpag','destination_idpag'] as $field) {
            if (!is_int($a[$field] ?? null) || $a[$field] <= 0)
                throw new \DomainException('REVIEW: invalid course change payment scope');
        }
        if ($a['uuid_event'] === $a['uuid_operation'] || $a['source_idpag'] === $a['destination_idpag'])
            throw new \DomainException('REVIEW: conflicting course change authorization identities');
        return array_intersect_key($a, array_fill_keys(['operation','authorization_ref','uuid_event',
            'uuid_operation','source_enrollment_id','source_idpag','destination_enrollment_id',
            'destination_idpag'], true));
    }

    /** Exact lot evidence, optionally bound to the intended destination. */
    public static function ownerEvidenceMatches(array $lots, array $proof, ?int $destination,
        string $expectedPolicy = 'CONSENT_BOUND'): bool
    {
        $hasAuthorization=array_key_exists('course_change_authorization',$proof);
        $hasReview=array_key_exists('ownership_review_only',$proof);
        $policyMatches=match ($expectedPolicy) {
            'CONSENT_BOUND'=>!$hasAuthorization&&!$hasReview,
            'COURSE_CHANGE'=>$destination!==null&&is_array($proof['course_change_authorization']??null)&&!$hasReview,
            'COURSE_CHANGE_REVIEW'=>$destination!==null&&!$hasAuthorization&&($proof['ownership_review_only']??null)===true,
            default=>false,
        };
        if (!$policyMatches) return false;
        if ($destination !== null && ($proof['verified_destination_enrollment_id'] ?? null) !== $destination) {
            return false;
        }
        $verified = is_array($proof['verified_lots'] ?? null) ? $proof['verified_lots'] : [];
        foreach ($lots as $id => $amount) {
            if (($verified[$id] ?? null) !== true) return false;
        }
        return true;
    }

    /** Reconcile exact active provenance; no inference or new movements. */
    public static function residualLots(array $credits, array $debits, array $links, int $ledger): array
    {
        $remaining = $credits;
        $uncovered = $debits;
        foreach ([$credits, $debits] as $set) {
            foreach ($set as $id => $cents) {
                if (!is_string($id) || !is_int($cents) || $cents <= 0) {
                    throw new \DomainException('REVIEW: invalid lot amount');
                }
            }
        }
        if (array_intersect_key($credits, $debits) !== []) {
            throw new \DomainException('REVIEW: conflicting lot identity');
        }
        $seen = [];
        foreach ($links as $link) {
            $source = $link['source'] ?? '';
            $debit = $link['debit'] ?? '';
            $cents = $link['cents'] ?? null;
            if (!is_string($source) || !is_string($debit) || !is_int($cents) || $cents <= 0
                || !isset($remaining[$source], $uncovered[$debit])
                || isset($seen[$source][$debit])
                || $cents > $remaining[$source] || $cents > $uncovered[$debit]) {
                throw new \DomainException('REVIEW: invalid or overdrawn provenance');
            }
            $seen[$source][$debit] = true;
            $remaining[$source] -= $cents;
            $uncovered[$debit] -= $cents;
        }
        foreach ($uncovered as $cents) {
            if ($cents !== 0) throw new \DomainException('REVIEW: debit without complete provenance');
        }
        $total = 0;
        foreach ($remaining as $cents) $total = self::add($total, $cents);
        if ($total !== $ledger) throw new \DomainException('REVIEW: ledger and lot totals differ');
        return array_filter($remaining, static fn(int $cents): bool => $cents > 0);
    }

    private static function uuid(string $id): bool
    {
        return preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id) === 1;
    }

    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', (string)$value, $m) !== 1) {
            throw new \DomainException('REVIEW: invalid money precision');
        }
        return (int)$m[1]*100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function add(int $a, int $b): int
    {
        if ($b < 0 || $a < 0 || $b > PHP_INT_MAX - $a) {
            throw new \DomainException('REVIEW: money overflow');
        }
        return $a + $b;
    }

    private static function rows(PDO $db, string $sql, array $params): array
    {
        $q = HistoricalFiscalLotProvenanceRepository::prepareRead($db,$sql);
        if (!$q || !$q->execute($params)) throw new \RuntimeException('Fund evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
