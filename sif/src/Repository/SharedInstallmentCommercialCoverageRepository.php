<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptCommercialParticipantPolicy;

/**
 * Transactional, SIF-only source for the NEXT shared installment.
 *
 * Always verifies the existing invoice graph first. Commercial coverage and
 * the actual gross/discount rows of every old fiscal invoice are locked and
 * reconciled independently. Never infer previous discount attribution from
 * a payment, WEB balance, or the commercial discount percentage alone.
 */
final class SharedInstallmentCommercialCoverageRepository
{
    /** An explicit fiscal recipient selection is independent of the
     * historical commercial PAYER and of the receipt's money owner.
     * Only the first manual command can establish it. The audit event and
     * first F1 share one transaction; the original party is never rewritten. */
    public static function billingIdentity(array $billing):array
    {
        $raw=$billing['nif']??null;$name=$billing['name']??null;
        $nif=is_string($raw)?strtoupper((string)preg_replace('/[\s.\-]/u','',trim($raw))):'';
        if(!preg_match('/^[A-Z0-9]{1,30}$/D',$nif)||!is_string($name)||trim($name)==='')
            throw SifException::conflict('Invalid shared fiscal identity');
        return ['recipient_key'=>'NIF:'.$nif,'name_sha256'=>hash('sha256',trim($name))];
    }

    /** Read only an actor-bound, hash-matched original manual dispatch.
     * This is a separate fiscal choice, not a PAYER party or a bank receipt.
     * The writer has already locked commercial operation and family FLOW. */
    public static function recipientBinding(\PDO $db,string $operation,bool $lock=true):?array
    {
        if(!$db->inTransaction())throw SifException::conflict('Shared recipient requires owning transaction');
        $q=$db->prepare("SELECT a.CHANGESET_JSON,d.CHANGESET_JSON AS DISPATCH_JSON,co.SOURCE_TYPE,co.SOURCE_ID
            FROM sif_audit_event a LEFT JOIN sif_audit_event d ON d.RESOURCE_TYPE=a.RESOURCE_TYPE AND d.RESOURCE_ID=a.RESOURCE_ID
                AND d.REQUEST_ID=a.REQUEST_ID AND d.RESOURCE_ID=d.REQUEST_ID AND d.ACTOR_TYPE='HUMAN' AND BINARY d.ACTOR_ID=BINARY a.ACTOR_ID AND d.AFTER_HASH=a.AFTER_HASH
                AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED' AND d.SOURCE_ENVIRONMENT='DEVELOPMENT' AND d.SOURCE_CHANNEL='INTRANET'
            LEFT JOIN commercial_operation co ON co.UUID_OPERATION=JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.uuid_operation'))
            WHERE a.RESOURCE_TYPE IN ('MANUAL_SHARED_FISCAL_COMMAND','MANUAL_HISTORICAL_FISCAL_COMMAND') AND a.ACTION='BIND_RECIPIENT' AND a.RESULT='SUCCEEDED'
              AND a.SOURCE_ENVIRONMENT='DEVELOPMENT' AND a.SOURCE_CHANNEL='INTRANET' AND a.ACTOR_TYPE='HUMAN' AND a.RESOURCE_ID=a.REQUEST_ID
              AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.uuid_operation'))=? LIMIT 2".($lock?' FOR UPDATE':''));
        $q->execute([$operation]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if($rows===[])return null;
        if(count($rows)!==1)throw SifException::conflict('Ambiguous shared fiscal recipient binding');
        $binding=json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $dispatch=is_string($rows[0]['DISPATCH_JSON']??null)?json_decode($rows[0]['DISPATCH_JSON'],true,32,JSON_THROW_ON_ERROR):null;
        return self::validateRecipientBinding($operation,$binding,$dispatch,$rows[0]['SOURCE_TYPE'],$rows[0]['SOURCE_ID']);
    }

    /** Pure validation of the durable journal, including source identity.
     * Exposes no mutable fields or new fiscal data to the client. */
    public static function validateRecipientBinding(string $operation,mixed $binding,mixed $dispatch,mixed $sourceType,mixed $sourceId):array
    {
        $scope=$binding['scope']??null;
        $idpag=$scope['idpag']??null;$kind=$scope['kind']??null;
        $validSource=is_int($idpag)&&$idpag>0&&is_string($sourceId)&&(
            ($kind==='GRUP'&&$sourceType==='GRUP_INVOICE'&&$sourceId==='IDPAG:'.$idpag)
            ||($kind==='PACK'&&$sourceType==='PACK_PAYMENT'&&preg_match('/^IDPAG:'.$idpag.'\|PACK:[1-9][0-9]*$/D',$sourceId)));
        $identity=$binding['identity']??null;
        if(!$validSource||!is_array($dispatch)||($binding['uuid_operation']??null)!==$operation||($binding['scope']??null)!==($dispatch['fiscal_scope']??$dispatch['scope']??null)
            ||($binding['scope']['paid']??null)!=='0.00'||($dispatch['prior_allocations']??null)!==[]
            ||!is_array($identity)||$identity!=($dispatch['recipient_identity']??null)
            ||!preg_match('/^NIF:[A-Z0-9]{1,30}$/D',(string)($identity['recipient_key']??''))
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($identity['name_sha256']??'')))
            throw SifException::conflict('Shared recipient binding differs from original dispatch');
        return ['recipient_key'=>$identity['recipient_key'],'name_sha256'=>$identity['name_sha256']];
    }

    /** Only zero covered/paid cents admit the first binding. A different
     * recipient of an issued invoice is a rectification, not a new F1. */
    public static function canSelect(array $chosen,array $original,?array $frozen):bool
    {
        if($frozen===null)return true;
        if(($frozen['recipient_identity']??null)===$chosen)return true;
        return ($frozen['recipient_binding']??null)===null
            &&($frozen['recipient_identity']??null)===$original
            &&($frozen['fiscal']['issued_coverage']??null)===[]
            &&($frozen['fiscal']['paid_before']??null)==='0.00';
    }

    /**
     * @return array{fiscal:array<string,mixed>,recipient_key:string,lines:list<array<string,mixed>>}
     */
    public function lockForNewInvoice(\PDO $db, string $uuidOperation, int $idpag, bool $lock = true): array
    {
        if (!$db->inTransaction() || $idpag <= 0) {
            throw SifException::conflict('Installment coverage requires an active trusted SIF transaction');
        }
        $fiscal = (new SharedCommercialInvoiceCoverageRepository())
            ->lockCoverage($db, $uuidOperation, $lock);
        $uuidOperation = (string) $fiscal['uuid_operation'];

        $sourceStmt = $db->prepare(
            'SELECT SOURCE_ID, CLASSIFICATION_REASON, UUID_FACTURA FROM commercial_operation
             WHERE UUID_OPERATION = ?' . ($lock ? ' FOR UPDATE' : '')
        );
        $sourceStmt->execute([$uuidOperation]);
        $operation=$sourceStmt->fetch(\PDO::FETCH_ASSOC);
        $sourceId=$operation['SOURCE_ID']??null;
        $scoped=($operation['CLASSIFICATION_REASON']??null)==='RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION';
        if (!is_string($sourceId) || $sourceId === '') {
            throw SifException::conflict('Shared commercial operation has no frozen source');
        }

        $payerStmt = $db->prepare(
            "SELECT PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO
             FROM commercial_operation_party
             WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PAYER'
             ORDER BY PARTY_KEY" . ($lock ? " FOR UPDATE" : "")
        );
        $payerStmt->execute([$uuidOperation]);
        $payers = $payerStmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($scoped ? $payers!==[] : count($payers)!==1) {
            throw SifException::conflict('Shared installment has ambiguous fiscal payer scope');
        }

        $lineStmt = $db->prepare(
            'SELECT l.UUID_LINE, l.ORDRE, l.LINE_TYPE,
                    l.PARTICIPANT_PARTY_KEY, l.SNAPSHOT_JSON,
                    l.DESCRIPTION, l.GROSS_AMOUNT, l.DISCOUNT_AMOUNT, l.NET_AMOUNT, l.PRICE_RULE_VERSION,
                    l.TAX_REGIME, l.EXEMPTION_OR_NON_SUBJECT_REASON,
                    p.PARTY_KEY, p.PARTY_ROLE, p.SNAPSHOT_JSON AS PARTICIPANT_SNAPSHOT
             FROM commercial_operation_line l
             JOIN commercial_operation_party p
               ON p.UUID_OPERATION = l.UUID_OPERATION
              AND p.PARTY_KEY = l.PARTICIPANT_PARTY_KEY
             WHERE l.UUID_OPERATION = ? ORDER BY l.ORDRE' . ($lock ? ' FOR UPDATE' : '')
        );
        $lineStmt->execute([$uuidOperation]);
        $rows = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === [] || count($rows) > 500) {
            throw SifException::conflict('Shared installment has no bounded commercial line snapshot');
        }

        $binding=self::recipientBinding($db,$uuidOperation,$lock);
        $original=$scoped?null:self::billingIdentity(['nif'=>$payers[0]['NIF_CIF'],'name'=>$payers[0]['NOM_RAO']]);
        $identity=$binding??$original;
        $linksStmt = $db->prepare(
            'SELECT l.UUID_LINE, l.LINKED_AMOUNT, l.FACTURA_LINE_ID,
                    fl.UUID_FACTURA, fl.TOTAL AS FISCAL_GROSS,
                    fl.DESC_IMPORT AS DIRECT_DISCOUNT
             FROM operation_line_invoice_link l
             JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
             ORDER BY l.UUID_LINE, l.FACTURA_LINE_ID' . ($lock ? ' FOR UPDATE' : '')
        );
        $linksStmt->execute([$uuidOperation]);
        $priorLinks = $linksStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($priorLinks)) {
            throw SifException::conflict('Cannot lock previous shared line materializations');
        }

        $covered = [];
        $discounts = [];
        $linkedFiscalIdsByInvoice = [];
        $grossDeltaByInvoice = []; $native=[];$nativeClosed=[]; $commercialByUuid=array_column($rows,null,'UUID_LINE');
        $partitions=[];$linkCounts=array_count_values(array_column($priorLinks,'UUID_LINE'));
        foreach($priorLinks as $link){
            $product=$link['UUID_LINE'];
            if(($linkCounts[$product]??0)<2||isset($partitions[$product])||Uc004MultilineEconomicJournal::discover($db,$link['UUID_FACTURA'])===null)continue;
            $commercial=$commercialByUuid[$product];$snap=json_decode($commercial['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $partitions[$product]=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,$product,(int)$snap['source_id'],$this->cents($commercial['NET_AMOUNT']));
        }
        foreach ($priorLinks as $link) {
            $uuid = strtolower((string) ($link['UUID_LINE'] ?? ''));
            $invoice = strtolower((string) ($link['UUID_FACTURA'] ?? ''));
            $lineId = (int) ($link['FACTURA_LINE_ID'] ?? 0);
            $net = $this->cents($link['LINKED_AMOUNT'] ?? null);
            $grossFiscal = $this->cents($link['FISCAL_GROSS'] ?? null);
            $directDiscount = $this->cents($link['DIRECT_DISCOUNT'] ?? null);
            if(Uc004MultilineEconomicJournal::discover($db,$invoice)!==null){
                $a=$native[$invoice]??=Uc004MultilineEconomicJournal::snapshot($db,$invoice);
                $product=$commercialByUuid[$uuid]??null;
                $snap=json_decode((string)($product['SNAPSHOT_JSON']??''),true);
                $member=$a['targets']['M:'.($snap['source_id']??'')]??null;
                if(!$member||$lineId!==$a['course_line_id']||$net!==$member['total']
                    ||(!isset($partitions[$uuid])&&isset($covered[$uuid])))
                    throw SifException::conflict('UC004 installment commercial member coverage differs');
                $id=(int)$snap['source_id'];
                $effective=isset($partitions[$uuid])?$partitions[$uuid][$invoice]['effective']:
                    \Prisma\Sif\Service\Uc004MultilineCommercialBinding::effective($a,$id,$this->cents($product['NET_AMOUNT']),$net);
                $covered[$uuid]=($covered[$uuid]??0)+$effective;
                if(isset($partitions[$uuid])){
                    $linkedFiscalIdsByInvoice[$invoice][$lineId]=true;
                    continue;
                }
                if($effective===0)$nativeClosed[$uuid]=true;
                // Fully materialised price: internal planning only. Do not
                // present a rectification as a new sale or a new discount.
                $discounts[$uuid]=$this->cents($product['GROSS_AMOUNT'])-$effective;
                foreach($rows as &$effectiveRow)if($effectiveRow['UUID_LINE']===$uuid){
                    $effectiveRow['NET_AMOUNT']=$this->money($effective);
                    $effectiveRow['DISCOUNT_AMOUNT']=$this->money($discounts[$uuid]);
                }
                unset($effectiveRow);
                $linkedFiscalIdsByInvoice[$invoice][$lineId]=true;
                continue;
            }
            if ($uuid === '' || $invoice === '' || $lineId <= 0 || $net <= 0
                || $grossFiscal < $net || ($grossFiscal > $net && $directDiscount > 0)
                || isset($linkedFiscalIdsByInvoice[$invoice][$lineId])) {
                throw SifException::conflict('Ambiguous previous shared invoice discount provenance');
            }
            $covered[$uuid] = ($covered[$uuid] ?? 0) + $net;
            $discounts[$uuid] = ($discounts[$uuid] ?? 0)
                + $directDiscount + ($grossFiscal - $net);
            $linkedFiscalIdsByInvoice[$invoice][$lineId] = true;
            $grossDeltaByInvoice[$invoice] = ($grossDeltaByInvoice[$invoice] ?? 0)
                + ($grossFiscal - $net);
        }

        foreach($partitions as $uuid=>$parts){
            $effective=array_sum(array_column($parts,'effective'));
            if(($covered[$uuid]??null)!==$effective)throw SifException::conflict('UC004 installment partition coverage changed');
            $discounts[$uuid]=$this->cents($commercialByUuid[$uuid]['GROSS_AMOUNT'])-$effective;
            if($effective===0)$nativeClosed[$uuid]=true;
            foreach($rows as &$effectiveRow)if($effectiveRow['UUID_LINE']===$uuid){
                $effectiveRow['NET_AMOUNT']=$this->money($effective);
                $effectiveRow['DISCOUNT_AMOUNT']=$this->money($discounts[$uuid]);
            }
            unset($effectiveRow);
        }

        // All fiscal price rows for this operation must have a materialized
        // commercial link. Negative rows must be unattributed and sum exactly
        // to the gross-minus-net differences of this invoice.
        foreach ($linkedFiscalIdsByInvoice as $invoice => $linkedIds) {
            if(isset($native[$invoice])){
                \Prisma\Sif\Service\Uc004MultilineCommercialBinding::assertLinked($db,$native[$invoice],$uuidOperation,$fiscal['source_type'],$idpag);
                continue; // journal verifies every signed positive/discount line
            }
            $invoiceLines = $db->prepare(
                'SELECT ID, TOTAL, DESC_IMPORT, SOURCE_TYPE, SOURCE_ID
                 FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID' . ($lock ? ' FOR UPDATE' : '')
            );
            $invoiceLines->execute([$invoice]);
            $negativeTotal = 0;
            $positiveIds = [];
            foreach ($invoiceLines->fetchAll(\PDO::FETCH_ASSOC) as $line) {
                $lineId = (int) $line['ID'];
                $amount = $this->signedCents($line['TOTAL']);
                if ($amount > 0) {
                    if (!isset($linkedIds[$lineId])
                        || (string) ($line['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                        || (int) ($line['SOURCE_ID'] ?? 0) <= 0) {
                        throw SifException::conflict('Prior shared invoice has unlinked positive lines');
                    }
                    $positiveIds[$lineId] = true;
                } elseif ($amount < 0) {
                    if (trim((string) ($line['SOURCE_TYPE'] ?? '')) !== ''
                        || trim((string) ($line['SOURCE_ID'] ?? '')) !== ''
                        || $this->cents($line['DESC_IMPORT'] ?? null) !== -$amount) {
                        throw SifException::conflict('Prior shared invoice has attributed or invalid negative discount');
                    }
                    $negativeTotal += -$amount;
                } else {
                    throw SifException::conflict('Prior shared invoice has unsupported zero fiscal row');
                }
            }
            if (count($positiveIds) !== count($linkedIds)
                || $negativeTotal !== ($grossDeltaByInvoice[$invoice] ?? 0)) {
                throw SifException::conflict('Prior shared fiscal discounts cannot be attributed by immutable rows');
            }
        }

        if($scoped){
            // UC088 has participants and independent BILLING_RECIPIENT
            // relations, not a fictional legacy PAYER. Admit only the
            // complete single native UC004 GRUP already accepted and issued.
            $issued=$fiscal['issued_coverage'];
            $root=$operation['UUID_FACTURA']??null;
            $account=is_string($root)?($native[$root]??null):null;
            if(getenv('SIF_ENV')!=='development'||!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()
                ||$fiscal['source_type']!=='GRUP'||$sourceId!=='IDPAG:'.$idpag
                ||count($issued)!==1||($issued[0]['uuid_factura']??null)!==$root
                ||($issued[0]['covered_amount']??null)!==$fiscal['contract_total']||!is_array($account)
                ||array_filter($account['events']??[],static fn(array $e):bool=>$e['kind']==='CORRECTION')!==[])
                throw SifException::conflict('Recipient-scoped installment requires one complete original UC004 group');
            $identity=self::billingIdentity($account['billing']);
            if(($binding!==null&&$binding!==$identity)||$identity['recipient_key']!==$fiscal['recipient_key'])
                throw SifException::conflict('Recipient-scoped group fiscal identity differs from original UC004');
            $q=$db->prepare("SELECT r.UUID_OPERATION,r.UUID_LINE,r.PARTY_ROLE,r.CONSENT_SHA256,
                    p.PARTY_ROLE AS RECIPIENT_ROLE,p.NIF_CIF
                FROM commercial_operation_line_recipient r
                LEFT JOIN commercial_operation_party p ON p.UUID_OPERATION=r.UUID_OPERATION
                    AND p.PARTY_KEY=r.PARTY_KEY AND p.PARTY_ROLE=r.PARTY_ROLE
                WHERE r.UUID_OPERATION=? OR r.UUID_LINE IN
                    (SELECT UUID_LINE FROM commercial_operation_line WHERE UUID_OPERATION=?)
                ORDER BY r.UUID_LINE".($lock?' FOR UPDATE':''));
            $q->execute([$uuidOperation,$uuidOperation]);
            $scope=self::resolveScopedDirectGroup($uuidOperation,$idpag,$fiscal,$account,$rows,$q->fetchAll(\PDO::FETCH_ASSOC),$identity);
        }else{
            $scope = (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $fiscal, $sourceId, $payers[0], $rows, $idpag,$binding['recipient_key']??null
            );
        }
        $recipientKey = $scope['recipient_key'];

        $commercial = [];
        $totalNet = 0;
        $totalCovered = 0;
        $seen = [];
        foreach ($rows as $index => $row) {
            $uuid = strtolower((string) $row['UUID_LINE']);
            $gross = $this->cents($row['GROSS_AMOUNT']);
            $discount = $this->cents($row['DISCOUNT_AMOUNT']);
            $net = $this->cents($row['NET_AMOUNT']);
            $prev = $covered[$uuid] ?? 0;
            $prevDiscount = $discounts[$uuid] ?? 0;
            if (isset($seen[$uuid]) || (int) $row['ORDRE'] !== $index + 1
                || ($net<=0&&!isset($nativeClosed[$uuid])) || $gross - $discount !== $net || $prev > $net
                || $prevDiscount !== ($net===0?$discount:intdiv($discount * $prev, $net))
                || (string) $row['TAX_REGIME'] !== 'EXEMPT'
                || (string) $row['EXEMPTION_OR_NON_SUBJECT_REASON'] !== 'E1') {
                throw SifException::conflict('Shared prior product fiscal discount does not match locked SIF evidence');
            }
            $seen[$uuid] = true;
            $snapshot = json_decode((string) ($row['SNAPSHOT_JSON'] ?? ''), true);
            $rawId = is_array($snapshot) ? ($snapshot['source_id'] ?? null) : null;
            $idInsc = is_int($rawId) ? $rawId
                : (is_string($rawId) && ctype_digit($rawId) ? (int) $rawId : 0);
            if ($idInsc <= 0 || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO') {
                throw SifException::conflict('Missing immutable commercial enrollment identity');
            }
            $commercial[] = [
                'uuid_line' => $uuid,
                'ordinal' => $index + 1,
                'id_insc' => $idInsc,
                'recipient_key' => $recipientKey,
                'description' => (string) $row['DESCRIPTION'],
                'gross_amount' => $this->money($gross),
                'discount_amount' => $this->money($discount),
                'net_amount' => $this->money($net),
                'covered_before' => $this->money($prev),
                'discount_materialized_before' => $this->money($prevDiscount),
                'tax_regime' => (string) $row['TAX_REGIME'],
                'exemption_reason' => (string) $row['EXEMPTION_OR_NON_SUBJECT_REASON'],
                'discount_origin' => (string) ($snapshot['discount_origin'] ?? ''),
                'discount_text' => (string) ($snapshot['discount_text'] ?? ''),
            ]+(isset($nativeClosed[$uuid])?['native_closed'=>true]:[]);
            $totalNet += $net;
            $totalCovered += $prev;
        }
        if (count($seen) !== count($scope['participants'])
            || $totalNet !== $this->cents($fiscal['contract_total'])
            || $totalCovered !== array_sum(array_map(
                fn (array $r): int => $this->cents($r['covered_amount']),
                $fiscal['issued_coverage']
            ))) {
            throw SifException::conflict('Per-enrollment coverage differs from shared fiscal family');
        }
        foreach (array_keys($covered) as $uuid) {
            if (!isset($seen[$uuid])) {
                throw SifException::conflict('Orphan immutable fiscal line materialization');
            }
        }
        // A historical whole or sliced binding is not an ordinary new receipt. Verify
        // all paid member lots through the existing shared owner before
        // opening another bank order, and compare the immutable family sum.
        if($lock&&getenv('SIF_ENV')==='development'&&$this->cents($fiscal['paid_before'])>0
            &&HistoricalFundFiscalLinkRepository::source($db)!=='enrollment_fund_movement'){
            $q=$db->prepare("SELECT m.UUID_PAYMENT FROM enrollment_fund_movement m
                JOIN ".HistoricalFundFiscalLinkRepository::bindingSource($db)." h ON h.UUID_MOVEMENT=m.UUID_MOVEMENT
                WHERE m.UUID_OPERATION=? ORDER BY m.UUID_PAYMENT LIMIT 1 FOR UPDATE");
            $q->execute([$uuidOperation]);$receipt=$q->fetchColumn();
            if($receipt!==false){
                $targets=(new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService())->readDebtFamily($db,$uuidOperation,(string)$receipt,$fiscal['source_type'],$idpag);
                if(array_sum(array_column($targets,'paid'))!==$this->cents($fiscal['paid_before']))
                    throw SifException::conflict('Historical shared member totals differ from fiscal allocation');
            }
        }
        return ['fiscal' => $fiscal, 'recipient_key' => $recipientKey, 'lines' => $commercial,
            'recipient_identity'=>$identity,'recipient_binding'=>$binding]+($scoped?['recipient_scoped_direct'=>true,'participants'=>$scope['participants']]:[]);
    }

    /** Pure boundary after the original native journal and materializations
     * have been locked/verified. No PAYER is synthesized, and historical or
     * other recipient-scoped settlement is not admitted by this method. */
    public static function resolveScopedDirectGroup(string $operation,int $idpag,array $fiscal,array $account,array $lines,array $bindings,array $identity):array
    {
        $service=new self();
        $recipient=$identity['recipient_key']??null;
        if(!is_string($recipient)||!preg_match('/^NIF:[A-Z0-9]{1,30}$/D',$recipient)
            ||($fiscal['recipient_key']??null)!==$recipient||count($lines)<2||count($lines)>500
            ||count($bindings)>count($lines))
            throw SifException::conflict('Invalid recipient-scoped UC004 group');
        $participants=[];$byLine=[];$total=0;
        foreach($lines as $row){
            $s=json_decode((string)($row['SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
            $party=json_decode((string)($row['PARTICIPANT_SNAPSHOT']??''),true,32,JSON_THROW_ON_ERROR);
            $id=filter_var($s['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $uuid=$row['UUID_LINE']??null;
            $target=$id!==false?($account['targets']['M:'.$id]??null):null;
            $net=$service->cents($row['NET_AMOUNT']??null);
            if($id===false||isset($participants[$id])||!is_string($uuid)||isset($byLine[$uuid])
                ||($s['source_type']??null)!=='INSCRIPCIO'||(string)($s['idpag']??'')!==(string)$idpag
                ||($row['LINE_TYPE']??null)!=='PRODUCT'||($row['PRICE_RULE_VERSION']??null)!=='UC088-SCOPED-V1'
                ||($row['PARTY_ROLE']??null)!=='PARTICIPANT'||($row['PARTY_KEY']??null)!=='enrollment:'.$id
                ||($row['PARTICIPANT_PARTY_KEY']??null)!=='enrollment:'.$id
                ||($party['source_type']??null)!=='INSCRIPCIO'||(string)($party['source_id']??'')!==(string)$id
                ||($target['kind']??null)!=='MEMBER'||($target['idpag']??null)!==$idpag
                ||($target['total']??null)!==$net||$net<=0)
                throw SifException::conflict('Recipient-scoped UC004 participant or price differs');
            $byLine[$uuid]=$id;$participants[$id]=['id_insc'=>$id,'recipient_key'=>$recipient];$total+=$net;
        }
        if(count($participants)!==count($account['targets']??[])||$total!==$service->cents($fiscal['contract_total']??null))
            throw SifException::conflict('Recipient-scoped UC004 group coverage incomplete');
        $seen=[];
        foreach($bindings as $r){
            $line=$r['UUID_LINE']??null;
            if(!is_string($line)||!isset($byLine[$line])||isset($seen[$line])
                ||($r['UUID_OPERATION']??null)!==$operation||($r['PARTY_ROLE']??null)!=='BILLING_RECIPIENT'
                ||($r['RECIPIENT_ROLE']??null)!=='BILLING_RECIPIENT'
                ||!is_string($r['CONSENT_SHA256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['CONSENT_SHA256'])
                ||!is_string($r['NIF_CIF']??null)||!preg_match('/^[A-Z0-9]{9}$/D',$r['NIF_CIF'])
                ||'NIF:'.$r['NIF_CIF']!==$recipient)
                throw SifException::conflict('Recipient-scoped UC004 original billing binding differs');
            $seen[$line]=true;
        }
        // Unbound lines are already decided by the signed native UC004 fiscal
        // snapshot above, exactly as initial issuance. Never create a binding.
        ksort($participants,SORT_NUMERIC);
        return ['recipient_key'=>$recipient,'participants'=>array_values($participants)];
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared fiscal evidence requires exact safe-range cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function signedCents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^-?(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid exact signed fiscal line money');
        }
        $negative = str_starts_with($value, '-');
        $amount = $this->cents($negative ? substr($value, 1) : $value);
        return $negative ? -$amount : $amount;
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

