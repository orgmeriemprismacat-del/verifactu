<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;

/**
 * UC090 family exact-lot effect writer. Caller MUST hold all shared FLOW
 * mutexes and derive the plan from authenticated, immutable SIF sources.
 * No arbitrary HTTP input is allowed to select an origin, beneficiary or sum.
 *
 * Canonical effects: credit_balance (UC029) OR a confirmed payment_transaction
 * (UC028). This writer adds the exact CREDIT_CREATE/REFUND_EXIT and provenance
 * to the existing enrollment fund ledger. It never creates a credit/payment,
 * authorizes a bank transfer, or treats a fiscal correction as a refund.
 */
final class LateDiscountFamilyExactFundExitWriter
{
    private const MAX = 300;
    private const MAX_CENTS = 99999999999;

    public function persist(\PDO $db, array $plan, string $effectUuid, string $expectedHash): array
    {
        LateDiscountFamilyData::transaction($db);
        $this->validate($plan, $effectUuid, $expectedHash);
        $choice = $plan['choice'];
        $isCredit = $choice === 'CREDIT_BALANCE';
        $effect = $this->effect($db,$plan,$effectUuid,$isCredit);
        $this->reserveAndVerify($db,$plan);
        // Reuse must not create a second consumer for a partly committed
        // effect. All effects and the terminal journal belong to one commit.
        $existing = $this->existing($db,$plan);
        if ($existing !== []) {
            if (count($existing) !== count($plan['invoices'])) {
                throw new \DomainException('UC090 existing family ledger is incomplete.');
            }
            return $this->verify($db,$plan,$effectUuid,$expectedHash);
        }
        foreach ($plan['invoices'] as $i=>$invoice) {
            $uuid = (new UuidGenerator())->generate();
            LateDiscountFamilyData::uuid($uuid);
            $key=self::key($plan['case_id'],$invoice['invoice_uuid'],$choice);
            $amount=LateDiscountFamilyData::money($invoice['amount_cents']);
            LateDiscountFamilyData::write($db,
                'INSERT INTO enrollment_fund_movement '
                . '(UUID_MOVEMENT,IDEMPOTENCY_KEY,MOVEMENT_TYPE,ORDRE,UUID_PAYMENT,'
                . 'UUID_CREDIT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,'
                . 'IMPORT,CURRENCY,UUID_OPERATION,CORRELATION_ID,NOTES) '
                . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[
                    $uuid,$key,$isCredit?'CREDIT_CREATE':'REFUND_EXIT',$i+1,
                    $isCredit?null:$effectUuid,$isCredit?$effectUuid:null,
                    $invoice['invoice_uuid'],null,$plan['id_insc'],null,
                    $amount,'EUR',null,
                    hash('sha256','UC090|FAMILY|'.$plan['case_id']),
                    'UC090 exact original owner lot settlement',
                ]);
            foreach($invoice['lots'] as $order=>$lot){
                $this->assertOriginal($db,$plan,$invoice,$lot);
                // Existing consumption must be absent, even for a fraction
                // of the original movement. Reserved-lot uniqueness alone
                // does not prove that the money is still unspent.
                $previous=LateDiscountFamilyData::rows($db,
                    "SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance "
                    ."WHERE UUID_SOURCE_MOVEMENT=? AND RELATION_TYPE='CONSUMES' "
                    ."ORDER BY ID LIMIT 301 FOR UPDATE",[$lot['uuid_movement']]);
                if ($previous!==[]) {
                    throw new \DomainException('UC090 selected original money already consumed.');
                }
                LateDiscountFamilyData::write($db,
                    'INSERT INTO enrollment_fund_movement_provenance '
                    .'(UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,ORDRE,IMPORT) '
                    ."VALUES (?,?,'CONSUMES',?,?)",[
                        $uuid,$lot['uuid_movement'],$order+1,
                        LateDiscountFamilyData::money($lot['return_cents']),
                    ]);
            }
        }
        return $this->verify($db,$plan,$effectUuid,$expectedHash);
    }

    /** Read-only and idempotent. Valid after a later credit compensation. */
    public function verify(\PDO $db,array $plan,string $effectUuid,string $expectedHash):array
    {
        LateDiscountFamilyData::transaction($db);
        $this->validate($plan,$effectUuid,$expectedHash);
        $isCredit=$plan['choice']==='CREDIT_BALANCE';
        $effect=$this->effect($db,$plan,$effectUuid,$isCredit);
        $this->reserveAndVerify($db,$plan);
        $expectedInvoice=[];$allOrigins=[];$actual=[];$sum=0;
        foreach($plan['invoices'] as $i=>$invoice){
            $key=self::key($plan['case_id'],$invoice['invoice_uuid'],$plan['choice']);
            $row=LateDiscountFamilyData::one($db,
                'SELECT UUID_MOVEMENT,IDEMPOTENCY_KEY,MOVEMENT_TYPE,ORDRE,UUID_PAYMENT,'
                .'UUID_CREDIT,UUID_FACTURA,ID_INSC_ORIGEN,ID_INSC_DESTI,'
                .'IMPORT,CURRENCY,CORRELATION_ID FROM enrollment_fund_movement '
                .'WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE',[$key]);
            if($row===null
                ||($row['IDEMPOTENCY_KEY']??null)!==$key
                ||($row['MOVEMENT_TYPE']??null)!==($isCredit?'CREDIT_CREATE':'REFUND_EXIT')
                ||(string)($row['ORDRE']??'')!==(string)($i+1)
                ||($row['UUID_FACTURA']??null)!==$invoice['invoice_uuid']
                ||(string)($row['ID_INSC_ORIGEN']??'')!==(string)$plan['id_insc']
                ||($row['ID_INSC_DESTI']??null)!==null
                ||($row['UUID_CREDIT']??null)!==($isCredit?$effectUuid:null)
                ||($row['UUID_PAYMENT']??null)!==($isCredit?null:$effectUuid)
                ||($row['CURRENCY']??null)!=='EUR'
                ||($row['CORRELATION_ID']??null)!==
                    hash('sha256','UC090|FAMILY|'.$plan['case_id'])
                ||LateDiscountFamilyData::cents($row['IMPORT']??null)!==$invoice['amount_cents']){
                throw new \DomainException('UC090 canonical family money exit differs.');
            }
            $movement=LateDiscountFamilyData::uuid($row['UUID_MOVEMENT']??null);
            $edges=LateDiscountFamilyData::rows($db,
                "SELECT UUID_SOURCE_MOVEMENT,RELATION_TYPE,ORDRE,IMPORT "
                ."FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? "
                ."ORDER BY ORDRE,ID LIMIT 301 FOR UPDATE",[$movement]);
            if(count($edges)!==count($invoice['lots'])){
                throw new \DomainException('UC090 canonical fund source count differs.');
            }
            $invoiceCents=0;
            foreach($invoice['lots'] as $j=>$lot){
                $edge=$edges[$j];
                if (($edge['UUID_SOURCE_MOVEMENT']??null)!==$lot['uuid_movement']
                    ||($edge['RELATION_TYPE']??null)!=='CONSUMES'
                    ||(string)($edge['ORDRE']??'')!==(string)($j+1)
                    ||LateDiscountFamilyData::cents($edge['IMPORT']??null)!==$lot['return_cents']
                    ||isset($allOrigins[$lot['uuid_movement']])) {
                    throw new \DomainException('UC090 exact original payer provenance changed.');
                }
                $this->assertOriginal($db,$plan,$invoice,$lot);
                // A later writer must not re-consume any reserved original
                // source behind this certificate. Inspect the SOURCE side
                // of the graph as well as the already checked consumer side.
                $sourceEdges=LateDiscountFamilyData::rows($db,
                    'SELECT UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,ORDRE,IMPORT '
                    .'FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? '
                    .'ORDER BY ID LIMIT 301 FOR UPDATE',[$lot['uuid_movement']]);
                if(count($sourceEdges)!==1
                    ||($sourceEdges[0]['UUID_MOVEMENT']??null)!==$movement
                    ||($sourceEdges[0]['UUID_SOURCE_MOVEMENT']??null)!==$lot['uuid_movement']
                    ||($sourceEdges[0]['RELATION_TYPE']??null)!=='CONSUMES'
                    ||(string)($sourceEdges[0]['ORDRE']??'')!==(string)($j+1)
                    ||LateDiscountFamilyData::cents($sourceEdges[0]['IMPORT']??null)!==$lot['return_cents']) {
                    throw new \DomainException('UC090 reserved money has a second or changed consumer.');
                }
                $allOrigins[$lot['uuid_movement']]=true;
                $invoiceCents+=$lot['return_cents'];
            }
            if($invoiceCents!==$invoice['amount_cents']){
                throw new \DomainException('UC090 original invoice money exit does not balance.');
            }
            $actual[]=['uuid_factura'=>$invoice['invoice_uuid'],
                'uuid_movement'=>$movement,'amount_cents'=>$invoiceCents];
            $sum+=$invoiceCents;
            $expectedInvoice[$invoice['invoice_uuid']]=$invoiceCents;
        }
        if($sum!==$plan['amount_cents']) {
            throw new \DomainException('UC090 total canonical funds do not equal verified payer choice.');
        }
        $all=LateDiscountFamilyData::rows($db,
            $isCredit
                ? "SELECT UUID_MOVEMENT FROM enrollment_fund_movement "
                    ."WHERE UUID_CREDIT=? AND MOVEMENT_TYPE='CREDIT_CREATE' "
                    ."ORDER BY ID LIMIT 301 FOR UPDATE"
                : "SELECT UUID_MOVEMENT FROM enrollment_fund_movement "
                    ."WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='REFUND_EXIT' "
                    ."ORDER BY ID LIMIT 301 FOR UPDATE",
            [$effectUuid]);
        if(count($all)!==count($actual)){
            throw new \DomainException('UC090 canonical effect has foreign or missing fund exits.');
        }
        $actualUuid=array_column($actual,'uuid_movement');
        sort($actualUuid,SORT_STRING);
        $returnedUuid=array_column($all,'UUID_MOVEMENT');
        sort($returnedUuid,SORT_STRING);
        if($actualUuid!==$returnedUuid){
            throw new \DomainException('UC090 canonical effect includes an unrelated money exit.');
        }
        if(!$isCredit){
            $allocations=LateDiscountFamilyData::rows($db,
                'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO '
                .'FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 301 FOR UPDATE',
                [$effectUuid]);
            if(count($allocations)!==count($expectedInvoice)){
                throw new \DomainException('UC090 refund invoice allocation count incorrect.');
            }
            foreach($allocations as $a){
                $invoice=$a['UUID_FACTURA']??null;
                if(!isset($expectedInvoice[$invoice])
                    ||($a['TIPUS_ASSIGNACIO']??null)!=='INVOICE_REFUND'
                    ||LateDiscountFamilyData::cents($a['IMPORT_ASSIGNAT']??null)!==$expectedInvoice[$invoice]){
                    throw new \DomainException('UC090 refund payment invoice allocations differ.');
                }
                unset($expectedInvoice[$invoice]);
            }
            if($expectedInvoice!==[])throw new \DomainException('UC090 refund not allocated to all original F1.');
        }
        return [
            'status'=>'FAMILY_EXACT_CANONICAL_FUND_EFFECT_RECORDED',
            'case_id'=>$plan['case_id'],'plan_hash'=>$expectedHash,
            'choice'=>$plan['choice'],'effect_uuid'=>$effectUuid,
            'amount_cents'=>$sum,'original_lot_count'=>count($allOrigins),
            'invoice_effects'=>$actual,
            'evidence_hash'=>LateDiscountFamilyData::digest([
                'version'=>'UC090_FAMILY_CANONICAL_FUND_EFFECT_V1',
                'case'=>$plan['case_id'],'plan'=>$expectedHash,
                'effect'=>$effectUuid,'choice'=>$plan['choice'],'parts'=>$actual,
            ]),
            'financial_effect_authorized'=>false,
        ];
    }

    private static function key(string $case,string $invoice,string $choice):string
    {
        return 'UC090|FAMILY|'.($choice==='CREDIT_BALANCE'?'CREDIT':'REFUND')
            .'|'.hash('sha256',$case.'|'.$invoice);
    }

    private function validate(array $plan,string $effectUuid,string $expectedHash):void
    {
        LateDiscountFamilyData::uuid($effectUuid);
        LateDiscountFamilyData::hash($expectedHash);
        if (($plan['version']??null)!=='UC090_FAMILY_SETTLEMENT_PARTS_V1'
            || ($plan['case_id']??null)===null
            || !is_string($plan['case_id'])
            || preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$plan['case_id'])!==1
            || !in_array($plan['choice']??null,['REFUND','CREDIT_BALANCE'],true)
            || ($plan['amount_cents']??null)<1
            || !is_int($plan['amount_cents']??null)
            || $plan['amount_cents']>self::MAX_CENTS
            || !is_array($plan['invoices']??null)
            || !array_is_list($plan['invoices'])
            || count($plan['invoices'])<1||count($plan['invoices'])>self::MAX
            || !hash_equals($expectedHash,LateDiscountFamilyData::digest($plan))) {
            throw new \DomainException('UC090 canonical money writer requires frozen immutable case plan.');
        }
        LateDiscountFamilyData::id($plan['id_insc']??null);
        LateDiscountFamilyData::uuid($plan['request_id']??null);
        LateDiscountFamilyData::hash($plan['consent_proof_hash']??null);
        LateDiscountFamilyData::hash($plan['mandate_hash']??null);
        LateDiscountFamilyData::hash($plan['source_scope_hash']??null);
        $seen=[];$sum=0;
        foreach($plan['invoices'] as $invoice){
            if(!is_array($invoice)
                ||array_keys($invoice)!==['invoice_uuid','amount_cents','lots']) {
                throw new \DomainException('UC090 invoice settlement part malformed.');
            }
            $id=LateDiscountFamilyData::uuid($invoice['invoice_uuid']??null);
            $amount=LateDiscountFamilyData::integer($invoice['amount_cents']??null,self::MAX_CENTS);
            if($id!==$invoice['invoice_uuid']||$amount<1||isset($seen[$id])
                ||!is_array($invoice['lots'])||!array_is_list($invoice['lots'])
                ||count($invoice['lots'])<1||count($invoice['lots'])>self::MAX){
                throw new \DomainException('UC090 invoice money source invalid.');
            }
            $seen[$id]=true;$take=0;$ids=[];
            foreach($invoice['lots'] as $lot){
                if(!is_array($lot) || array_keys($lot)!==
                    ['uuid_movement','uuid_payment','invoice_line_id','return_cents']){
                    throw new \DomainException('UC090 exact source lot malformed.');
                }
                $movement=LateDiscountFamilyData::uuid($lot['uuid_movement']??null);
                LateDiscountFamilyData::uuid($lot['uuid_payment']??null);
                LateDiscountFamilyData::id($lot['invoice_line_id']??null);
                $portion=LateDiscountFamilyData::integer($lot['return_cents']??null,self::MAX_CENTS);
                if(isset($ids[$movement])||$portion<1){
                    throw new \DomainException('UC090 repeated or empty original source.');
                }
                $ids[$movement]=true;$take+=$portion;
            }
            if($take!==$amount)throw new \DomainException('UC090 F1 part does not equal exact original money.');
            $sum+=$amount;
        }
        if($sum!==$plan['amount_cents']){
            throw new \DomainException('UC090 original payer settlement does not balance.');
        }
    }

    private function effect(\PDO $db,array $plan,string $uuid,bool $credit):array
    {
        $row=LateDiscountFamilyData::one($db,
            $credit ? 'SELECT UUID_CREDIT,IDEMPOTENCY_KEY,IMPORT_ORIGINAL,SOURCE_TYPE '
                .'FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE'
                : 'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT '
                .'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$uuid]);
        if ($row===null
            || ($credit && (($row['UUID_CREDIT']??null)!==$uuid
                || ($row['SOURCE_TYPE']??null)!=='UC090_FAMILY'
                || ($row['IDEMPOTENCY_KEY']??null)!==
                    'UC090|FAMILY|CREDIT|'.hash('sha256',$plan['case_id']))
                || !$credit && (($row['UUID_PAYMENT']??null)!==$uuid
                    || ($row['TIPUS_MOVIMENT']??null)!=='REFUND'
                    || ($row['ESTAT']??null)!=='CONFIRMED'))
            || LateDiscountFamilyData::cents(
                $credit?($row['IMPORT_ORIGINAL']??null):($row['IMPORT']??null)
            )!==$plan['amount_cents']) {
            throw new \DomainException('UC090 canonical credit or confirmed REFUND not bound to payer.');
        }
        return $row;
    }

    private function reserveAndVerify(\PDO $db,array $plan):void
    {
        $rows=LateDiscountFamilyData::rows($db,
            'SELECT UUID_MOVEMENT,REQUEST_ID,APPROVAL_ID,PAYER_PARTY_KEY,RETURN_CENTS,LINE_REF '
            .'FROM uc090_family_payer_lot_reservation WHERE REQUEST_ID=? '
            .'ORDER BY UUID_MOVEMENT LIMIT 301 FOR UPDATE',[$plan['request_id']]);
        $expected=[];$actual=[];
        foreach($plan['invoices'] as $invoice) {
            foreach($invoice['lots'] as $lot){
                $uuid=$lot['uuid_movement'];
                if(isset($expected[$uuid]))throw new \DomainException('UC090 duplicate family original money.');
                $expected[$uuid]=[$invoice['invoice_uuid'].':'.$lot['invoice_line_id'],
                    $lot['return_cents']];
            }
        }
        foreach($rows as $row) {
            if(($row['PAYER_PARTY_KEY']??null)!==$plan['payer_party_key'])continue;
            $uuid=LateDiscountFamilyData::uuid($row['UUID_MOVEMENT']??null);
            if(isset($actual[$uuid])||!isset($expected[$uuid])
                ||($row['REQUEST_ID']??null)!==$plan['request_id']
                ||($row['APPROVAL_ID']??null)!==$plan['approval_id']
                ||($row['LINE_REF']??null)!==$expected[$uuid][0]
                ||(string)($row['RETURN_CENTS']??'')!==(string)$expected[$uuid][1]){
                throw new \DomainException('UC090 money exit not tied to the frozen payer allocation.');
            }
            $actual[$uuid]=true;
        }
        if(count($actual)!==count($expected)){
            throw new \DomainException('UC090 original owner reservations have changed.');
        }
    }

    private function assertOriginal(\PDO $db,array $plan,array $invoice,array $lot):void
    {
        $row=LateDiscountFamilyData::one($db,
            'SELECT m.UUID_MOVEMENT,m.UUID_PAYMENT,m.UUID_FACTURA,m.ID_FACTURA_LINIA,'
            .'m.ID_INSC_DESTI,m.ID_INSC_ORIGEN,m.MOVEMENT_TYPE,m.CURRENCY,m.IMPORT,'
            .'pt.TIPUS_MOVIMENT AS PAYMENT_TYPE,pt.ESTAT AS PAYMENT_STATUS '
            .'FROM enrollment_fund_movement m JOIN payment_transaction pt '
            .'ON pt.UUID_PAYMENT=m.UUID_PAYMENT '
            .'WHERE m.UUID_MOVEMENT=? LIMIT 2 FOR UPDATE',
            [$lot['uuid_movement']]);
        if($row===null||($row['UUID_PAYMENT']??null)!==$lot['uuid_payment']
            ||($row['UUID_FACTURA']??null)!==$invoice['invoice_uuid']
            ||(string)($row['ID_FACTURA_LINIA']??'')!==(string)$lot['invoice_line_id']
            ||(string)($row['ID_INSC_DESTI']??'')!==(string)$plan['id_insc']
            ||($row['ID_INSC_ORIGEN']??null)!==null
            ||($row['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
            ||($row['PAYMENT_TYPE']??null)!=='CHARGE'
            ||($row['PAYMENT_STATUS']??null)!=='CONFIRMED'
            ||($row['CURRENCY']??null)!=='EUR'
            ||LateDiscountFamilyData::cents($row['IMPORT']??null)<$lot['return_cents']){
            throw new \DomainException('UC090 original payer source ledger mismatch.');
        }
        $reversals=LateDiscountFamilyData::rows($db,
            "SELECT UUID_MOVEMENT FROM enrollment_fund_movement "
            ."WHERE REVERSES_UUID_MOVEMENT=? AND MOVEMENT_TYPE='REVERSAL' "
            ."ORDER BY ID LIMIT 2 FOR UPDATE",[$lot['uuid_movement']],1);
        if($reversals!==[]){
            throw new \DomainException('UC090 original payer receipt has a reversal.');
        }
    }

    private function existing(\PDO $db,array $plan):array
    {
        $rows=[];
        foreach($plan['invoices'] as $invoice){
            $row=LateDiscountFamilyData::one($db,
                'SELECT UUID_MOVEMENT FROM enrollment_fund_movement '
                .'WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE',[
                    self::key($plan['case_id'],$invoice['invoice_uuid'],$plan['choice']),
                ]);
            if($row!==null)$rows[]=$row;
        }
        return $rows;
    }
}
