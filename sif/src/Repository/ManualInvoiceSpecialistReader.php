<?php
declare(strict_types=1);
namespace Prisma\Sif\Repository;
use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Service\ConfirmedInvoicePaymentBalanceReader;

/** FULL administrative discovery. No code, payer documents, command, or monetary authorization leaves this reader. */
final class ManualInvoiceSpecialistReader
{
    public function read(PDO $web,PDO $db,array $candidates):array
    {
        if(!array_is_list($candidates)||count($candidates)>100)throw new \InvalidArgumentException('Invalid specialist search');
        $out=[];$seen=[];
        foreach($candidates as $c){
            if(!is_array($c)||array_keys($c)!==['kind','id']||!in_array($c['kind'],['REGAL','USOC'],true)
                ||!is_int($c['id'])||$c['id']<1||$c['id']>2147483647)
                throw new \InvalidArgumentException('Invalid specialist identity');
            $key=$c['kind'].':'.$c['id'];if(isset($seen[$key]))throw new \InvalidArgumentException('Duplicate specialist identity');
            $seen[$key]=true;
            $row=$c['kind']==='REGAL'?$this->gift($web,$db,$c['id']):$this->usoc($web,$db,$c['id']);
            if($row!==null)$out[]=$row+['kind'=>$c['kind'],'id'=>$c['id'],'can_issue_invoice'=>false,'can_register_payment'=>false];
        }
        return $out;
    }
    private function gift(PDO $web,PDO $db,int $id):?array
    {
        $sql='SELECT ID,NOMC,NOM_CURS,IMPORT,FACT_REL,USAT FROM regal WHERE ID=? LIMIT 2';
        $g=self::one($web,$sql,[$id]);if($g===null)return null;
        $net=self::money($g['IMPORT']);$paid=null;$state='REVIEW';
        $rows=self::rows($db,"SELECT DISTINCT f.UUID_FACTURA,f.TOTAL,f.ESTAT_FACTURA,f.TIPUS_FACTURA FROM fact_rels r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA WHERE r.SOURCE_TYPE='REGAL' AND r.SOURCE_ID=? LIMIT 2",[$id]);
        if(count($rows)===1){
            $paid=$this->balance($db,$rows[0],$net);
            if($paid!==null)$state='FISCAL_BALANCE';
        }elseif($rows===[]){
            $op=self::one($db,"SELECT UUID_OPERATION,STATUS,NET_AMOUNT,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT FROM commercial_operation WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND OPERATION_TYPE='GIFT_PURCHASE' LIMIT 2",[(string)$id]);
            if(($op===null||(($op['STATUS']??null)==='READY_FOR_PAYMENT'&&self::money($op['NET_AMOUNT'])===$net
                &&empty($op['UUID_FACTURA'])&&empty($op['UUID_PAYMENT'])&&empty($op['UUID_INTENT'])))&&empty($g['FACT_REL'])&&empty($g['USAT'])){
                try{
                    (new \Prisma\Sif\Service\SignedDeniedGiftIntentRetirement())->assertAllRetired($db,$id,$op['UUID_OPERATION']??null);
                    $state='AWAITING_PAYMENT_EVIDENCE'; // Never infer that zero money has arrived.
                }catch(\Prisma\Sif\Exception\SifException){$state='REVIEW';}
            }
        }
        if(self::one($web,$sql,[$id])!==$g)throw new \DomainException('Gift changed');
        return self::projection((string)$g['NOMC'],(string)$g['NOM_CURS'],$net,$paid,$state,'GIFT_PURCHASE');
    }
    private function usoc(PDO $web,PDO $db,int $id):?array
    {
        $sql="SELECT i.ID,i.IDPAG,i.NOM,i.COGNOMS,i.TIPUS_DESC,i.VALID_DESC,i.USOC_PAYMENT_MODEL,i.ENTITAT,c.NOM_CURS
            FROM inscripcions i LEFT JOIN curs c ON c.ID_CURS=CONCAT(i.ANY,i.CURS,i.MES)
            WHERE i.ID=? AND i.`INSC CURS` IN ('0','1','M') LIMIT 2";
        $i=self::one($web,$sql,[$id]);if($i===null||($i['USOC_PAYMENT_MODEL']??null)!=='ENTITY_FINANCING'
            ||(string)$i['TIPUS_DESC']!=='4'||(string)$i['VALID_DESC']!=='1'||strtoupper(trim((string)$i['ENTITAT']))!=='USOC')return null;
        $idpag=(int)$i['IDPAG'];if($idpag<1)throw new \DomainException('Invalid USOC payment scope');
        $caseSql='SELECT ID_INSC,IDPAG,ENTITY_AMOUNT,UUID_ENTITY_INVOICE,ENTITY_PAYMENT_STATUS,STUDENT_PAYMENT_STATUS,STATUS FROM usoc_financing_case WHERE ID_INSC=? AND IDPAG=? LIMIT 2';
        $case=self::one($db,$caseSql,[$id,$idpag]);
        $net=null;$paid=null;$state='REVIEW';
        if($case===null){
            try{
                $e=\Prisma\Sif\Service\ManualUsocStudentInstallment::observe($db,$web,$id);
                $net=$e['snapshot']['usoc']['student_amount'];$paid=$e['ledger']['paid'];$state='STUDENT_INSTALLMENT';
            }catch(\Prisma\Sif\Exception\SifException|\InvalidArgumentException|\DomainException){/* Foreign or incomplete ledger is review, never zero. */}
        }else{
            $net=self::money($case['ENTITY_AMOUNT']);
            if(!empty($case['UUID_ENTITY_INVOICE'])){
                $f=self::one($db,"SELECT f.UUID_FACTURA,f.TOTAL,f.ESTAT_FACTURA,f.TIPUS_FACTURA FROM factura f WHERE f.UUID_FACTURA=? AND EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=? AND r.RELATION_TYPE='USOC_ENTITY') LIMIT 2",[$case['UUID_ENTITY_INVOICE'],$id]);
                if($f!==null){$paid=$this->balance($db,$f,$net);if($paid!==null)$state='FISCAL_BALANCE';}
            }elseif($case['STATUS']==='PENDING_ENTITY_INVOICE'&&$case['STUDENT_PAYMENT_STATUS']==='PAID'&&$case['ENTITY_PAYMENT_STATUS']==='PENDING'
                &&self::rows($db,"SELECT ID FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND RELATION_TYPE='USOC_ENTITY' LIMIT 1",[$id])===[]){
                $state='PENDING_ENTITY_INVOICE';
                // Case identifies the entity obligation, but undistributed receipts may exist.
            }
        }
        if(self::one($web,$sql,[$id])!==$i||self::one($db,$caseSql,[$id,$idpag])!==$case)throw new \DomainException('USOC case changed');
        return self::projection('USOC · '.trim($i['NOM'].' '.$i['COGNOMS']),(string)$i['NOM_CURS'],$net,$paid,$state,$state==='STUDENT_INSTALLMENT'?'USOC_STUDENT':'USOC_ENTITY');
    }
    private function balance(PDO $db,array $f,string $net):?string
    {
        if(($f['ESTAT_FACTURA']??null)!=='ISSUED'||!str_starts_with((string)$f['TIPUS_FACTURA'],'F')||self::money($f['TOTAL'])!==$net)return null;
        $p=(new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($db,$f['UUID_FACTURA']);
        return DecimalAmount::cents($p)<=DecimalAmount::cents($net)?$p:null;
    }
    private static function projection(string $subject,string $title,?string $net,?string $paid,string $state,string $owner):array
    {
        return ['subject'=>$subject,'title'=>$title,'net'=>$net,'paid'=>$paid,'pending'=>$net===null||$paid===null?null:DecimalAmount::format(DecimalAmount::cents($net)-DecimalAmount::cents($paid)),
            'state'=>$state,'owner'=>$owner];
    }
    private static function money(mixed $v):string
    {
        if(!is_string($v)&&!is_int($v))throw new \DomainException('Exact specialist money required');
        $n=DecimalAmount::cents($v);if($n<0)throw new \DomainException('Negative specialist amount');
        return DecimalAmount::format($n);
    }
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);if(!$s||!$s->execute($args))throw new \RuntimeException('Specialist observation unavailable');
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    private static function one(PDO $db,string $sql,array $args):?array
    {
        $rows=self::rows($db,$sql,$args);if(count($rows)>1)throw new \DomainException('Ambiguous specialist scope');
        return $rows[0]??null;
    }
}
