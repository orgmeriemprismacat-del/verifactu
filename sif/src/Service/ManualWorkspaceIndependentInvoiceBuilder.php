<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Exception\SifException;

/**
 * Server-owned input boundary for a manually reviewed *independent* receipt.
 * Courses/PACK/GRUP must NEVER call this generic F1 builder; they retain their
 * UC023 and other commercial fiscal coverage services.
 */
final class ManualWorkspaceIndependentInvoiceBuilder
{
    public function build(PDO $intra, array $draft, string $commandId, bool $nativeTpv = false, bool $historicalTpv = false): array
    {
        if (!is_array($draft) || array_is_list($draft)
            || array_diff(array_keys($draft),[
                'billing','contact','entity_id','operation','lines','receipt','send_preference'
            ]) !== []
            || !is_array($draft['billing']??null)
            || !is_array($draft['contact']??null)
            || !is_array($draft['operation']??null)
            || !is_array($draft['receipt']??null)) {
            throw SifException::validation('Malformed manual invoice draft');
        }
        if (!is_string($commandId) || preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$commandId
        ) !== 1) {
            throw SifException::validation('Invalid manual invoice command ID');
        }
        $operation=$draft['operation'];
        if (array_keys($operation)!==['kind','reference','date','completed']) {
            throw SifException::validation('Invalid manual invoice operation');
        }
        if ($operation['kind']!=='INDEPENDENT' || !is_string($operation['reference'])) {
            throw SifException::conflict('Course, PACK and GROUP require their dedicated fiscal issuer');
        }
        if (!self::text($operation['reference'],80)) {
            throw SifException::validation('Invalid independent operation reference');
        }
        $receipt=$draft['receipt'];
        if (!in_array(array_keys($receipt),[['mode','bank','reference','date','amount'],['mode','bank','reference','date','amount','notes']],true)
            || !in_array($receipt['mode']??null,($historicalTpv?['TPV_HISTORICAL']:($nativeTpv?['TPV_INTENT']:['BANK_DECLARED','NONE'])),true)) {
            throw SifException::conflict('Independent manual invoice supports reviewed bank transfer or unpaid F1 only');
        }
        $paid=$receipt['mode']==='BANK_DECLARED';
        $notes=$receipt['notes']??'';
        if(is_string($notes))$notes=str_replace("\r\n","\n",$notes);
        if(!is_string($notes)||strlen($notes)>500||trim($notes)!==$notes
            ||preg_match('//u',$notes)!==1||preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]/',$notes)===1
            ||(!$paid&&$notes!=='')) {
            throw SifException::validation('Invalid internal payment notes');
        }
        $businessZone=new \DateTimeZone('Europe/Madrid');
        $today=new \DateTimeImmutable('today',$businessZone);
        $operationDate=$operation['date'];
        $serviceDate=null;
        if (is_string($operationDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$operationDate)===1) {
            $serviceDate=\DateTimeImmutable::createFromFormat('!Y-m-d',$operationDate,$businessZone);
        }
        if (!is_string($operationDate) || !is_bool($operation['completed'])
            || ($operation['completed'] && $operationDate==='')
            || ($operationDate!=='' && (
                !$serviceDate instanceof \DateTimeImmutable
                || $serviceDate->format('Y-m-d')!==$operationDate
                || $serviceDate>$today
            ))) {
            throw SifException::validation('Invalid confirmed service date');
        }
        if ($operation['completed']===false && $operationDate!=='') {
            throw SifException::validation(
                'Unperformed service cannot have a completed-service operation date'
            );
        }
        $amount=null;
        if ($paid) {
            if (!in_array($receipt['bank']??null,['BBVA','CAIXA'],true)
                || !self::text($receipt['reference']??null,120)
                || !is_string($receipt['date']??null)
                || !is_string($receipt['amount']??null)) {
                throw SifException::conflict('Confirmed bank transfer metadata required');
            }
            $amount=self::cents($receipt['amount']);
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$receipt['date'],$businessZone);
            if ($amount<1
                || !$date instanceof \DateTimeImmutable
                || $date->format('Y-m-d')!==$receipt['date']
                || $date>$today) {
                throw SifException::validation('Invalid bank transfer date or amount');
            }
        } else {
            if ($receipt['bank']!=='' || ($historicalTpv?(!is_string($receipt['reference'])||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$receipt['reference'])):$receipt['reference']!=='')
                || $receipt['date']!=='' || $receipt['amount']!==''
                || (!$nativeTpv && !$historicalTpv && ($operation['completed']!==true || $operationDate===''))) {
                throw SifException::conflict(
                    'Unpaid independent F1 requires completed service date and no payment declaration'
                );
            }
        }

        $entityId=$draft['entity_id']??null;
        if (!is_int($entityId) || $entityId<1 || $entityId>2147483647) {
            throw SifException::conflict('Save the entity in Intranet before issuing its invoice');
        }
        $billing=$this->trustedRecipient($intra,$entityId,$draft['billing'],$draft['contact']);
        if (!is_array($draft['lines']??null)
            || !array_is_list($draft['lines'])
            || count($draft['lines'])<1 || count($draft['lines'])>30) {
            throw SifException::validation('Invalid manual invoice lines');
        }
        $lines=[];$baseSum=0;$taxSum=0;$totalSum=0;$regimes=[];$rates=[];
        $grossSum=0;$discountSum=0;$e1Gross=0;
        foreach ($draft['lines'] as $item) {
            if (!is_array($item) || array_is_list($item)
                || !in_array(array_keys($item), [ ['concept','detail','quantity','unit_price','tax'], ['concept','detail','quantity','unit_price','tax','kind'] ], true)) {
                throw SifException::validation('Malformed manual invoice line');
            }
            $kind=array_key_exists('kind',$item)?$item['kind']:'CONCEPT';
            if (!in_array($kind,['CONCEPT','DISCOUNT'],true)) {
                throw SifException::validation('Invalid manual invoice line kind');
            }
            $isDiscount=$kind==='DISCOUNT';
            if (!self::text($item['concept'],180)
                || ($isDiscount && strlen($item['concept'])>165)
                || !is_string($item['detail'])) {
                throw SifException::validation('Manual invoice concept is unsafe');
            }
            $item['detail']=str_replace("\r\n","\n",$item['detail']);
            if (strlen($item['detail'])>500 || trim($item['detail'])!==$item['detail']
                || preg_match('//u',$item['detail'])!==1
                || preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]/',$item['detail'])===1) {
                throw SifException::validation('Manual invoice detail is unsafe');
            }
            $qty=self::quantity($item['quantity']);
            $unit=self::cents($item['unit_price']);
            if ($unit<1 || $qty>intdiv(PHP_INT_MAX,$unit)) {
                throw SifException::validation('Manual invoice amount overflow');
            }
            $product=$qty*$unit;
            if ($product%100!==0) {
                throw SifException::validation('Manual invoice subcent line is not admissible');
            }
            $base=intdiv($product,100);
            $code=$item['tax'];
            if ($isDiscount) {
                // In this increment only the approved educational E1 regime
                // permits ad-hoc discounts. No VAT allocation inferred.
                if ($qty!==100 || $code!=='EXEMPT_E1') {
                    throw SifException::validation('Manual discount requires quantity one and exempt formation');
                }
                $discountSum+=$base;
                $base=-$base;
                $unit=-$unit;
            } else {
                $grossSum+=$base;
                if($code==='EXEMPT_E1') $e1Gross+=$base;
            }
            if($grossSum>999999999999 || $discountSum>999999999999) {
                throw SifException::validation('Manual invoice amounts exceed safe limit');
            }
            $rate=match($code){
                'EXEMPT_E1'=>0,'IVA_4'=>4,'IVA_10'=>10,'IVA_21'=>21,
                default=>throw SifException::validation('Unknown tax classification'),
            };
            $quota=intdiv($base*$rate+50,100);
            $regime=$rate===0?'EXEMPT':'TAXABLE';
            $line=[
                // factura_linia.CONCEPTE is VARCHAR(180), while DETALL
                // is a distinct TEXT column. Never concatenate detail
                // into concept and cause SQL truncation after fiscal locks.
                'concept'=>trim($item['concept']),
                'detail'=>trim($item['detail']),
                'quantity'=>self::money($qty),
                'unit_price'=>self::money($unit),
                // Same storage convention as InvoiceDiscountLineSplitter:
                // discount rows contribute no gross, positive discount,
                // negative taxable base and total.
                'base'=>self::money($isDiscount?0:$base),
                'import_base'=>self::money($isDiscount?0:$base),
                'discount_amount'=>self::money($isDiscount?-$base:0),
                'taxable_base'=>self::money($base),
                'iva_regim'=>$regime,
                'exemption_reason'=>$rate===0?'E1':'',
                'iva_pct'=>self::money($rate*100),
                'iva_import'=>self::money($quota),
                'total'=>self::money($base+$quota),
            ];
            if ($isDiscount) {
                $line['discount_origin']='DESCOMPTE';
                $line['discount_mode']='AMOUNT';
                $line['discount_text']=$item['concept'];
            }
            if ($regime==='TAXABLE') $line['tax_qualification']='S1';
            $baseSum+=$base;$taxSum+=$quota;$totalSum+=$base+$quota;
            if($baseSum>999999999999 || $totalSum>999999999999)
                throw SifException::validation('Manual invoice total exceeds safe limit');
            $regimes[$regime]=true;$rates[$rate]=true;
            $lines[]=$line;
        }
        if ($totalSum<=0 || ($discountSum>0 && $discountSum>=$e1Gross)) {
            throw SifException::validation('Manual discount exceeds eligible exempt formation base');
        }
        if ($paid && $amount!==$totalSum) {
            throw SifException::conflict(
                'Transfer receipt differs from invoice total; installments require their dedicated SIF coverage'
            );
        }
        $regime=count($regimes)===1?array_key_first($regimes):'MIXED';
        $rate=count($rates)===1?(int)array_key_first($rates):0;
        $totals=[
            'import_base'=>self::money($grossSum),
            'discount'=>self::money($discountSum),
            'taxable_base'=>self::money($baseSum),
            'iva_regim'=>$regime,
            'exemption_reason'=>$regime==='EXEMPT'?'E1':'',
            'iva_pct'=>self::money($rate*100),
            'iva_import'=>self::money($taxSum),
            'total'=>self::money($totalSum),
        ];
        if ($regime==='MIXED' && getenv('SIF_MANUAL_INVOICE_MIXED_TAX_DEV_ENABLED')!=='1') {
            throw SifException::conflict('Mixed tax regimes require separate fiscal qualification');
        }
        (new FiscalMapper())->assertQualifiedInvoiceLines($lines,$totals);
        if (count($regimes)!==1 || $regime==='TAXABLE') {
            if (getenv('SIF_MANUAL_INVOICE_NONEDUCATIONAL_TAX_DEV_ENABLED')!=='1') {
                throw SifException::conflict('Non-educational tax requires separate fiscal qualification');
            }
        }
        $key='INTRANET|INDEPENDENT|'.strtolower($commandId);
        $payload=[
            'idempotency_key'=>$key,'series'=>'A','type'=>'F1',
            'source_channel'=>'INTRANET','source_type'=>'MANUAL',
            // AEAT DescripcionOperacion is limited to 500 characters.
            // With 30 lines the generic line-join fallback can exceed it,
            // so freeze the confirmed mandatory operation reason instead.
            'operation_description'=>$operation['reference'],
            'billing'=>$billing,'totals'=>$totals,'lines'=>$lines,
            'relations'=>[],
        ];
        // Service already delivered: use its confirmed date.
        // Human-reviewed advance (not yet delivered): freeze the declared
        // bank movement date as advance-operation date. ISSUE requires the
        // operator to confirm that transfer and date before fiscal COMMIT.
        if ($operationDate!=='') {
            $payload['operation_date']=$operationDate;
        } elseif ($paid) {
            $payload['operation_date']=$receipt['date'];
        }
        if ($paid) {
            $payload['payment']=[
                'idempotency_key'=>'PAYMENT|'.$key,
                'movement_type'=>'CHARGE','method'=>'TRANSFERENCIA',
                'source_channel'=>'INTRANET',
                'amount'=>self::money($amount),
                'movement_date'=>$receipt['date'],
                'bank'=>$receipt['bank'],
                'reference'=>$receipt['reference'],
                // A bank reference is NOT a PSP provider_ref (80-char
                // limit). PaymentRepository claims BANK_REFERENCE/BANK_REF
                // from this single canonical reference up to 120 chars.
                'allocation_type'=>'INVOICE_PAYMENT',
            ];
            if($notes!=='')$payload['payment']['notes']=$notes;
        }
        // Independent unpaid F1 has no payment block and no academic
        // INSCRIPCIO relation. Its separate SIF service will record
        // emesa_abans_cobrament ONLY after the generic intake ACL check.
        // Validate exactly as the central issuer will, without any write.
        $payload=(new InvoicePayloadValidator())->validate($payload);
        return $payload;
    }

    private function trustedRecipient(PDO $db,int $id,array $submitted,array $contact): array
    {
        $s=$db->prepare('SELECT e.RAO,e.CIF,e.ADRECA,e.CP,e.POBLACIO,e.ID_RESP,'
            .'f.PROVINCIA,f.PAIS,f.IDENT_TIPUS,f.IDENT_PAIS '
            .'FROM entitats e LEFT JOIN intra_manual_invoice_entity_fiscal f '
            .'ON f.ID_ENTITAT=e.ID WHERE e.ID=? LIMIT 2');
        $s->execute([$id]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)throw SifException::conflict('Entity absent or ambiguous in Intranet');
        $e=$rows[0];
        $expected=[
            'name'=>(string)$e['RAO'],'nif'=>(string)$e['CIF'],
            'address'=>(string)$e['ADRECA'],'cp'=>(string)$e['CP'],
            'city'=>(string)$e['POBLACIO'],
            'province'=>(string)$e['PROVINCIA'],
            'country'=>(string)($e['PAIS']??'ES'),
            'id_type'=>(string)($e['IDENT_TIPUS']??'NIF'),
            'id_country'=>(string)($e['IDENT_PAIS']??''),
        ];
        $expected=self::confirmedBilling($expected,$submitted);
        // Keep the persisted fiscal identity and the independent ES/NIF scope.
        // An absent province is not a mismatch: a legacy entity can declare it
        // explicitly for this invoice (as UC069 does), without mutating entitats.
        // The final acceptance is bound to the returned fiscal snapshot.
        $group=(int)$e['ID_RESP'];
        if($group<=0)throw SifException::conflict('Entity has no responsible contact group');
        $q=$db->prepare('SELECT NOM,COGNOMS,CORREU FROM entitats_resp '
            .'WHERE ID_RESP=? AND DATAI<=CURRENT_TIMESTAMP '
            .'AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2');
        $q->execute([$group]);$contacts=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($contacts)!==1)throw SifException::conflict('Entity contact is absent or ambiguous');
        $c=$contacts[0];
        $trusted=[
            'name'=>(string)$c['NOM'],'surname'=>(string)$c['COGNOMS'],
            'email'=>strtolower((string)$c['CORREU'])
        ];
        $trusted=self::canonicalContact($trusted);
        $contact=self::canonicalContact($contact);
        if ($trusted!==$contact) {
            // Additional contacts belong to the exact entity, never to a shared legacy group.
            $email=$contact['email']??null;
            if(!is_string($email)||filter_var($email,FILTER_VALIDATE_EMAIL)===false)
                throw SifException::conflict('Invoice contact changed since confirmed preview');
            try {
                $extra=$db->prepare('SELECT NOM,COGNOMS,CORREU FROM intra_manual_invoice_entity_contact '
                    .'WHERE ID_ENTITAT=? AND CORREU=? LIMIT 2');
                $extra->execute([$id,$email]);$matches=$extra->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Throwable $error) {
                throw SifException::conflict('Additional saved contact is unavailable');
            }
            if(count($matches)!==1)throw SifException::conflict('Invoice contact not saved for selected entity');
            $row=$matches[0];
            $candidate=['name'=>(string)$row['NOM'],'surname'=>(string)$row['COGNOMS'],'email'=>(string)$row['CORREU']];
            $candidate=self::canonicalContact($candidate);
            if($candidate!==$contact)throw SifException::conflict('Invoice contact changed since confirmed preview');
            $trusted=$candidate;
        }
        if(filter_var($trusted['email'],FILTER_VALIDATE_EMAIL)===false)
            throw SifException::conflict('Invoice contact email invalid');
        if($expected['id_type']!=='NIF' || $expected['country']!=='ES') {
            throw SifException::conflict('Foreign ID needs dedicated UC087 fiscal issuance');
        }
        return [
            'name'=>$expected['name'],'nif'=>$expected['nif'],
            'address'=>$expected['address'],'cp'=>$expected['cp'],
            'city'=>$expected['city'],'province'=>$expected['province'],
            'country'=>$expected['country'],'id_type'=>'NIF',
            'email'=>$trusted['email']
        ];
    }

    /** The browser trims fields. Compare canonical values, never an edited
     * name, address, CP, identity or persisted province. A legacy empty
     * province may be explicitly confirmed, just as in UC069. */
    public static function confirmedBilling(array $saved,array $submitted): array
    {
        if(array_diff_key($saved,$submitted)!==[]||array_diff_key($submitted,$saved)!==[])
            throw SifException::conflict('Invoice fiscal identity differs from confirmed saved entity');
        $canonical=static function(array $v):array {
            foreach($v as $k=>$value){
                if(!is_string($value))throw SifException::validation('Invalid fiscal identity field');
                $v[$k]=trim($value);
            }
            foreach(['country','id_type','id_country'] as $k)$v[$k]=strtoupper($v[$k]);
            if($v['id_type']==='NIF'&&$v['country']==='ES'&&$v['id_country']==='ES')$v['id_country']='';
            return $v;
        };
        $saved=$canonical($saved);$submitted=$canonical($submitted);
        if($saved['province']===''&&$saved['country']==='ES'&&$saved['id_type']==='NIF'){
            // No inference from CP or another person. This is the operator's
            // declared province in the proposal, not a persisted entity update.
            $saved['province']=InvoiceBeforePaymentProvinceInput::normalize($submitted['province']);
        }
        foreach($saved as $k=>$value)if($submitted[$k]!==$value)
            throw SifException::conflict('Invoice fiscal identity differs from confirmed saved entity');
        if($saved['province']===''||$saved['name']===''||$saved['nif']===''||strlen($saved['address'])>180
            ||$saved['country']!=='ES'||$saved['id_type']!=='NIF'||$saved['id_country']!=='')
            throw SifException::conflict('Invoice fiscal identity differs from confirmed saved entity');
        return $saved;
    }

    private static function canonicalContact(array $contact):array
    {
        if(count($contact)!==3||array_diff(['name','surname','email'],array_keys($contact))!==[])
            throw SifException::validation('Invalid invoice contact');
        $out=[];
        foreach(['name','surname','email'] as $key){
            if(!is_string($contact[$key]))throw SifException::validation('Invalid invoice contact');
            $out[$key]=trim($contact[$key]);
        }
        $out['email']=strtolower($out['email']);
        return $out;
    }

    private static function text(mixed $text,int $max): bool
    {
        return is_string($text) && trim($text)!=='' && strlen($text)<=$max
            && trim($text)===$text && preg_match('//u',$text)===1
            && preg_match('/[\x00-\x1f\x7f<>]/',$text)!==1;
    }

    private static function cents(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D',$raw)!==1) {
            throw SifException::validation('Money needs exact cents, not floats');
        }
        [$whole,$fraction]=array_pad(explode('.',$raw,2),2,'');
        return (int)$whole*100 + (int)str_pad($fraction,2,'0');
    }

    private static function quantity(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^[1-9][0-9]{0,3}(?:\.[0-9]{1,2})?$/D',$raw)!==1) {
            throw SifException::validation('Invalid manual invoice quantity');
        }
        [$whole,$fraction]=array_pad(explode('.',$raw,2),2,'');
        return (int)$whole*100+(int)str_pad($fraction,2,'0');
    }

    private static function money(int $cents): string
    {
        $sign=$cents<0?'-':'';$cents=abs($cents);
        return $sign.intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}
