<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Source of a COMPLETE commercial price for one enrollment, independently of
 * the number of fiscal invoices/receipts or other members sharing them.
 * No commercial eligibility, fiscal classification or money is inferred here.
 */
final class LateDiscountFamilyContractScopeReader
{
    public function inspect(\PDO $db,array $intake):array
    {
        LateDiscountFamilyData::transaction($db);
        $id=LateDiscountFamilyData::id($intake['id_insc']??null);
        $idpag=LateDiscountFamilyData::id($intake['idpag']??null);
        $request=LateDiscountFamilyData::uuid($intake['request_id']??null);
        $anchor=LateDiscountFamilyData::uuid($intake['uuid_payment']??null);
        $intakeHash=LateDiscountFamilyData::hash($intake['source_fingerprint']??null);
        if(($intake['status']??null)!=='PENDING_COMMERCIAL_REVIEW') {
            throw new \DomainException('UC090 family quote needs its immutable commercial-review intake.');
        }
        // Discovery does not authorize a write. The caller has already taken
        // the enrollment mutex; every discovered row is reread under lock.
        $discovered=LateDiscountFamilyData::rows($db,
            "SELECT DISTINCT fl.UUID_FACTURA FROM factura_linia fl JOIN factura f ON f.UUID_FACTURA=fl.UUID_FACTURA "
            ."WHERE fl.SOURCE_TYPE='INSCRIPCIO' AND fl.SOURCE_ID=? AND f.TIPUS_FACTURA='F1' "
            .'ORDER BY fl.UUID_FACTURA LIMIT 301',[(string)$id]);
        if($discovered===[]) throw new \DomainException('UC090 family has no issued original fiscal materialization.');
        $ids=[];
        foreach($discovered as $row){$uuid=LateDiscountFamilyData::uuid($row['UUID_FACTURA']??null);if(isset($ids[$uuid]))throw new \DomainException('UC090 repeated family invoice.');$ids[$uuid]=true;}
        $fiscal=[];$operations=[];$commercialLines=[];$contractAmounts=[];$productIdentity=null;$targetCovered=0;$members=[$id=>true];
        // All family readers/writers acquire operation locks before fiscal
        // rows. Discover only identities here, then verify every linked row
        // against the locked set below. This is not financial authority.
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $opIds=LateDiscountFamilyData::rows($db,
            'SELECT DISTINCT col.UUID_OPERATION FROM operation_line_invoice_link l '
            .'JOIN commercial_operation_line col ON col.UUID_LINE=l.UUID_LINE '
            .'JOIN factura_linia fl ON fl.ID=l.FACTURA_LINE_ID '
            .'WHERE fl.UUID_FACTURA IN ('.$marks.') ORDER BY col.UUID_OPERATION LIMIT 301',array_keys($ids));
        foreach($opIds as $r){
            $opId=LateDiscountFamilyData::uuid($r['UUID_OPERATION']??null);
            $op=LateDiscountFamilyData::one($db,
                'SELECT UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,NET_AMOUNT,CURRENCY,PRICE_SNAPSHOT_JSON '
                .'FROM commercial_operation WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$opId]);
            if($op===null||LateDiscountFamilyData::uuid($op['UUID_OPERATION']??null)!==$opId||($op['CURRENCY']??null)!=='EUR')throw new \DomainException('UC090 authoritative commercial operation missing.');
            $operations[$opId]=$op;
        }

        foreach(array_keys($ids) as $invoice){
            $header=LateDiscountFamilyData::one($db,
                'SELECT UUID_FACTURA,TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$invoice]);
            if($header===null || LateDiscountFamilyData::uuid($header['UUID_FACTURA']??null)!==$invoice
                || ($header['TIPUS_FACTURA']??null)!=='F1' || ($header['TIPUS_SERIE']??null)!=='A'
                || ($header['ESTAT_FACTURA']??null)!=='ISSUED') {
                throw new \DomainException('UC090 family invoice is not an immutable issued original F1.');
            }
            if(LateDiscountFamilyData::rows($db,
                'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$invoice,$invoice],1)!==[]){
                throw new \DomainException('UC090 family quote with previous corrections needs its historical fiscal review, not a new original-price assumption.');
            }
            $invoiceCents=LateDiscountFamilyData::cents($header['TOTAL']??null);
            if($invoiceCents<1) throw new \DomainException('UC090 original invoice must have positive net coverage.');
            $lines=LateDiscountFamilyData::rows($db,
                'SELECT ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 301 FOR UPDATE',[$invoice]);
            $links=LateDiscountFamilyData::rows($db,
                'SELECT l.UUID_LINE,l.FACTURA_LINE_ID,l.LINK_TYPE,l.LINKED_AMOUNT,col.UUID_OPERATION '
                .'FROM operation_line_invoice_link l JOIN commercial_operation_line col ON col.UUID_LINE=l.UUID_LINE '
                .'JOIN factura_linia fl ON fl.ID=l.FACTURA_LINE_ID WHERE fl.UUID_FACTURA=? '
                .'ORDER BY l.FACTURA_LINE_ID,l.UUID_LINE LIMIT 301 FOR UPDATE',[$invoice]);
            $byLine=[];$net=0;
            foreach($links as $link){
                $line=LateDiscountFamilyData::id($link['FACTURA_LINE_ID']??null);
                $amount=LateDiscountFamilyData::cents($link['LINKED_AMOUNT']??null);
                if(isset($byLine[$line]) || $amount<1 || ($link['LINK_TYPE']??null)!=='MATERIALISED_AS') {
                    throw new \DomainException('UC090 ambiguous fiscal/commercial line attribution.');
                }
                $link['UUID_OPERATION']=LateDiscountFamilyData::uuid($link['UUID_OPERATION']??null);
                $link['UUID_LINE']=LateDiscountFamilyData::uuid($link['UUID_LINE']??null);
                $byLine[$line]=$link;$net+=$amount;
            }
            $fiscalSum=0;$target=[];$seen=[];$targetNet=0;
            foreach($lines as $line){
                $lineId=LateDiscountFamilyData::id($line['ID']??null);
                $value=LateDiscountFamilyData::cents($line['TOTAL']??null,true);
                if(isset($seen[$lineId])||LateDiscountFamilyData::uuid($line['UUID_FACTURA']??null)!==$invoice)throw new \DomainException('UC090 inconsistent original invoice composition.');
                $seen[$lineId]=true;$fiscalSum+=$value;
                if($value>0){
                    $link=$byLine[$lineId]??null;
                    if($link===null || ($line['SOURCE_TYPE']??null)!=='INSCRIPCIO'
                        || LateDiscountFamilyData::cents($link['LINKED_AMOUNT'])>$value) {
                        throw new \DomainException('UC090 positive fiscal price row has no exact commercial attribution.');
                    }
                    $members[LateDiscountFamilyData::id($line['SOURCE_ID']??null)]=true;
                    if((string)($line['SOURCE_ID']??'')===(string)$id){
                        $target[]=['invoice_line_id'=>$lineId,'uuid_line'=>$link['UUID_LINE'],
                            'uuid_operation'=>$link['UUID_OPERATION'],'covered_cents'=>LateDiscountFamilyData::cents($link['LINKED_AMOUNT'])];
                        $targetNet+=LateDiscountFamilyData::cents($link['LINKED_AMOUNT']);
                        if(!isset($operations[$link['UUID_OPERATION']]))throw new \DomainException('UC090 commercial materialization changed after source discovery.');
                        $op=$operations[$link['UUID_OPERATION']];
                        $col=LateDiscountFamilyData::one($db,
                            'SELECT UUID_LINE,UUID_OPERATION,LINE_TYPE,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,'
                            .'PARTICIPANT_PARTY_KEY,NET_AMOUNT,SNAPSHOT_JSON FROM commercial_operation_line WHERE UUID_LINE=? LIMIT 2 FOR UPDATE',[$link['UUID_LINE']]);
                        if($col===null || LateDiscountFamilyData::uuid($col['UUID_OPERATION']??null)!==$link['UUID_OPERATION']
                            || LateDiscountFamilyData::uuid($col['UUID_LINE']??null)!==$link['UUID_LINE']
                            || ($col['LINE_TYPE']??null)!=='PRODUCT'||($col['PRODUCT_TYPE']??null)!=='CURS')throw new \DomainException('UC090 selected materialization is not a course product.');
                        $product=[(string)($col['PRODUCT_CODE']??''),(string)($col['PRODUCT_EDITION']??'')];
                        if($product[0]===''||$product[1]===''||$productIdentity!==null&&$productIdentity!==$product)throw new \DomainException('UC090 family mixes course contracts or editions.');
                        $productIdentity=$product;
                        $commercialLines[$col['UUID_LINE']]=$col;
                        $contractAmounts[$op['UUID_OPERATION']]=$this->contract($db,$op,$col,$id,$idpag);
                    }
                } elseif($value<0){
                    if(($line['SOURCE_ID']??null)!==null && (string)$line['SOURCE_ID']!=='')throw new \DomainException('UC090 attributed negative fiscal row requires an explicit fiscal provenance review.');
                    if(LateDiscountFamilyData::cents($line['DESC_IMPORT']??null)!==-$value)throw new \DomainException('UC090 negative fiscal row lacks matching recorded discount.');
                } else throw new \DomainException('UC090 zero fiscal line requires explicit review.');
            }
            foreach($byLine as $lineId=>$_)if(!isset($seen[$lineId]))throw new \DomainException('UC090 materialization references an absent invoice line.');
            if($target===[]||$fiscalSum!==$invoiceCents||$net!==$invoiceCents)throw new \DomainException('UC090 full invoice net differs from materialized commercial coverage.');
            $targetCovered+=$targetNet;
            // Technical delivery/payment status is not a contractual price.
            // Later fiscal recovery reads the frozen attachment; it does not
            // reinterpret a changed family as a fresh commercial quote.
            unset($header['ESTAT_FACTURA']);
            $fiscal[$invoice]=['header'=>$header,'lines'=>$lines,'links'=>$links,'target_lines'=>$target,'target_coverage_cents'=>$targetNet];
        }
        if($contractAmounts===[]||count(array_unique(array_values($contractAmounts),SORT_REGULAR))!==1)throw new \DomainException('UC090 frozen receipts disagree on the complete course price.');
        $contract=array_values($contractAmounts)[0];
        if($contract<1||$targetCovered>$contract)throw new \DomainException('UC090 fiscal family duplicates contractual coverage.');
        // The request anchor must remain inside the declared family. It is
        // not the full price, but it cannot belong to another fiscal source.
        $anchorFunds=$intake['snapshot']['funds']??null;
        if(!is_array($anchorFunds)||$anchorFunds===[])throw new \DomainException('UC090 contract source has no frozen request lots.');
        foreach($anchorFunds as $lot){
            $invoice=LateDiscountFamilyData::uuid($lot['uuid_factura']??null);
            $lineId=LateDiscountFamilyData::id($lot['invoice_line_id']??null);
            $found=false;
            foreach($fiscal[$invoice]['target_lines']??[] as $target)if($target['invoice_line_id']===$lineId)$found=true;
            if(!$found)throw new \DomainException('UC090 request anchor is outside the reviewed enrollment family.');
        }
        ksort($members,SORT_NUMERIC);
        ksort($operations,SORT_STRING);ksort($commercialLines,SORT_STRING);ksort($fiscal,SORT_STRING);
        $source=['version'=>'UC090_FAMILY_CONTRACT_V1','intake_request_id'=>$request,'intake_source_hash'=>$intakeHash,
            'id_insc'=>$id,'idpag'=>$idpag,'anchor_uuid_payment'=>$anchor,'contract_net_cents'=>$contract,
            'covered_net_cents'=>$targetCovered,'unbilled_net_cents'=>$contract-$targetCovered,
            'product'=>$productIdentity,'operations'=>$operations,'commercial_lines'=>$commercialLines,'invoices'=>$fiscal];
        return ['status'=>'ORIGINAL_PRICE_FROZEN_ONLY','id_insc'=>$id,'before_net_cents'=>$contract,
            'original_quote_hash'=>LateDiscountFamilyData::digest($source),'intake_source_hash'=>$intakeHash,
            'line_ref'=>'UC090.FAMILY.'.substr(hash('sha256',$request.'|'.$id),0,48),
            'invoice_uuid'=>null,'invoice_line_id'=>null,'after_net_cents'=>null,
            'eligible_discount_verified'=>false,'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false,
            'affected_enrollment_ids'=>array_keys($members),'family_source'=>$source];
    }

    private function contract(\PDO $db,array $op,array $line,int $id,int $idpag):int
    {
        if(in_array($op['SOURCE_TYPE'],['CURS','CURS_PAYMENT'],true)){
            $scope=(new CourseCommercialReceiptScope())->resolve($op,$id,$idpag,(string)$op['NET_AMOUNT']);
            return LateDiscountFamilyData::cents($scope['contract_total']);
        }
        if(!in_array($op['SOURCE_TYPE'],['PACK_PAYMENT','GRUP_INVOICE'],true))throw new \DomainException('UC090 unsupported original commercial source; do not guess a contract price.');
        $snap=LateDiscountFamilyData::decode($line['SNAPSHOT_JSON']??null,65536);
        if(($snap['source_type']??null)!=='INSCRIPCIO'||LateDiscountFamilyData::id($snap['source_id']??null)!==$id)throw new \DomainException('UC090 shared materialization belongs to another participant.');
        $payers=LateDiscountFamilyData::rows($db,
            "SELECT PARTY_KEY,PARTY_ROLE,NIF_CIF FROM commercial_operation_party WHERE UUID_OPERATION=? AND PARTY_ROLE='PAYER' ORDER BY PARTY_KEY LIMIT 2 FOR UPDATE",[$op['UUID_OPERATION']],1);
        if(count($payers)!==1)throw new \DomainException('UC090 shared contract lacks unique frozen fiscal party.');
        $rows=LateDiscountFamilyData::rows($db,
            'SELECT l.UUID_LINE,l.LINE_TYPE,l.PARTICIPANT_PARTY_KEY,l.SNAPSHOT_JSON,l.NET_AMOUNT,p.PARTY_KEY,p.PARTY_ROLE '
            .'FROM commercial_operation_line l JOIN commercial_operation_party p ON p.UUID_OPERATION=l.UUID_OPERATION AND p.PARTY_KEY=l.PARTICIPANT_PARTY_KEY '
            .'WHERE l.UUID_OPERATION=? ORDER BY l.ORDRE LIMIT 301 FOR UPDATE',[$op['UUID_OPERATION']]);
        $scope=(new SharedReceiptCommercialParticipantPolicy())->resolve([
            'source_type'=>$op['SOURCE_TYPE']==='PACK_PAYMENT'?'PACK':'GRUP','contract_total'=>$op['NET_AMOUNT']],
            (string)$op['SOURCE_ID'],$payers[0],$rows,$idpag);
        if(!in_array($id,array_column($scope['participants'],'id_insc'),true))throw new \DomainException('UC090 enrollment is absent from the verified shared commercial scope.');
        return LateDiscountFamilyData::cents($line['NET_AMOUNT']);
    }
}
