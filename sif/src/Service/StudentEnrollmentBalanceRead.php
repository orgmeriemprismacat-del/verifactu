<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\StudentEconomicReadRepository;

/**
 * Consultation only. WEB's per-enrollment terms are distinct from a payable
 * fiscal document. An informational reconciliation of direct receipts does
 * not authorize collection, a debit, a transfer or a change of payer.
 */
final class StudentEnrollmentBalanceRead
{
    public const MAX_BATCH=40;

    private const SELECT="SELECT i.ID,i.DNI,i.IDPAG,i.TIPUS_INSC,i.TIPUS_DESC,i.VALID_DESC,
        i.`INSC CURS`,i.A_PAGAR,i.PAGAMENT,
        CASE WHEN i.TIPUS_INSC='R' OR EXISTS (
            SELECT 1 FROM regal g JOIN inscripcions r ON r.ID=g.USAT WHERE r.ID=i.ID OR (i.IDPAG>0 AND r.IDPAG=i.IDPAG)
        ) OR (i.TIPUS_INSC='I' AND i.OBSERVACIONS LIKE '%CURS REGAL%'
             AND TRIM(COALESCE(i.pag_observacions,''))<>'') THEN 1 ELSE 0 END AS GIFT
        FROM inscripcions i";

    public static function validIds(mixed $ids):bool
    {
        if (!is_array($ids)||!array_is_list($ids)||$ids===[]||count($ids)>self::MAX_BATCH) return false;
        foreach ($ids as $id) if (!is_int($id)||$id<1||$id>2147483647) return false;
        return count(array_unique($ids))===count($ids);
    }

    private static function amount(mixed $v):?int
    {
        if ((!is_int($v)&&!is_string($v))||preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)!==1) return null;
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function projection(array $row):array
    {
        $id=(int)($row['ID']??0);
        $empty=['id'=>$id,'status'=>'REVIEW','total_cents'=>null,'paid_cents'=>null,'pending_cents'=>null];
        if (in_array($row['GIFT']??null,[1,'1'],true)) {
            $empty['status']='NOT_APPLICABLE';
            return $empty;
        }
        // Withdrawn / changed / duplicate records do not become a fresh
        // obligation simply because a historic WEB price exceeds collections.
        if (!in_array($row['INSC CURS']??null,['0','1','M',0,1],true)
            ||!in_array($row['TIPUS_INSC']??null,[null,'','I','P','G'],true)
            ||!in_array($row['GIFT']??null,[0,'0'],true)) return $empty;
        $total=self::amount($row['A_PAGAR']??null);$paid=self::amount($row['PAGAMENT']??null);
        if ($total===null||$paid===null) return $empty;
        return ['id'=>$id,'status'=>'WEB_ONLY','total_cents'=>$total,'paid_cents'=>$paid,
            'pending_cents'=>max(0,$total-$paid)];
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('Student balance read unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Complete IDPAG receipt evidence, never just the selected person's
     * visible subset. Only individually assigned direct, confirmed receipts
     * can prove agreement. Historical transfers and financing are handled
     * by the separate native wallet owner, not inferred here. */
    private static function familyEvidence(PDO $db,array $members,int $order):array
    {
        if (!$members||count($members)>200) throw new \DomainException('Family too large');
        $kind=(string)$members[0]['TIPUS_INSC'];
        HistoricalPaymentAccess::scope($members,in_array($kind,['P','G'],true)?'pagaments':'pagament');
        foreach ($members as $member) {
            $p=self::projection($member);
            if ($p['status']!=='WEB_ONLY'||$p['paid_cents']>$p['total_cents']
                ||(string)($member['TIPUS_DESC']??'')==='4')
                throw new \DomainException('Family requires native owner');
        }
        $ids=array_map(static fn(array $m):int=>(int)$m['ID'],$members);
        $repo=new StudentEconomicReadRepository();
        $invoices=$repo->expandInvoiceRectificationClosure($db,$repo->findInvoiceUuidsForEnrollments($db,$ids));
        $relations=$repo->findFactRelations($db,$invoices);
        $movements=$repo->findFundMovements($db,$ids);
        $payments=$repo->findPayments($db,$invoices,$movements,array_merge($relations,[['IDPAG'=>$order]]));
        $uuids=array_column($payments,'UUID_PAYMENT');
        if (count($invoices)>200||count($movements)>1000||count($payments)>500)
            throw new \DomainException('Family evidence too large');
        // Include all allocations of the receipt, even an unexpected invoice
        // outside the selected family; the existing proof then rejects it.
        $allocations=$uuids===[]?[]:self::rows($db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT
            FROM payment_allocation WHERE UUID_PAYMENT IN ('.implode(',',array_fill(0,count($uuids),'?')).')
            ORDER BY ID LIMIT 1001',$uuids);
        if ($repo->findPendingPaymentActions($db,$uuids)!==[]||$repo->findPendingReconciliation($db,$invoices,$uuids)!==[])
            throw new \DomainException('Receipt reconciliation pending');
        $lineReader=$db->prepare('SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? LIMIT 2');
        foreach ($movements as $m) {
            if (!$lineReader->execute([$m['ID_FACTURA_LINIA']??null])) throw new \RuntimeException('Line read failed');
            $lines=$lineReader->fetchAll(PDO::FETCH_ASSOC);
            if (count($lines)!==1||$lines[0]['UUID_FACTURA']!==($m['UUID_FACTURA']??null)
                ||$lines[0]['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$lines[0]['SOURCE_ID']!==(string)($m['ID_INSC_DESTI']??''))
                throw new \DomainException('Receipt line is not individually attributed');
        }
        // No payment intent is started; this reuses the notice's pure proof,
        // with MANUAL also permitted for the informational consultation.
        $paid=AcademicNoticePaymentRead::directReceipts($members,$movements,$payments,$allocations,true)['paid'];
        return ['paid'=>$paid,'evidence'=>hash('sha256',serialize([$invoices,$relations,$movements,$payments,$allocations])),
            'methods'=>array_values(array_unique(array_column($payments,'METODE'))),'relations'=>$relations];
    }

    /** AL-012 only. Re-read the actual receipt graph, never a displayed balance.
     * A legacy receipt, shared payment or non-direct movement needs the full
     * historical search. No invoice reference is inferred from IDPAG.
     */
    public static function withdrawalMethods(PDO $sif,PDO $web,int $id,?callable $history=null):?array
    {
        if (!self::validIds([$id]) || $sif===$web || $sif->inTransaction() || $web->inTransaction())
            throw new \InvalidArgumentException('Invalid withdrawal scope');
        $sql=self::SELECT.' WHERE i.IDPAG=(SELECT IDPAG FROM inscripcions WHERE ID=?)
            AND i.IDPAG>0 ORDER BY i.ID LIMIT 2';
        $scope=static function()use($web,$sql,$id,$history):array {
            $members=self::rows($web,$sql,[$id]);
            if (count($members)!==1 || (int)$members[0]['ID']!==$id
                || $members[0]['TIPUS_INSC']!=='I' || self::projection($members[0])['status']!=='WEB_ONLY')
                return [];
            $link=self::rows($web,'SELECT FACTURA_RELACIONADA FROM inscripcions WHERE ID=? AND IDPAG=?',
                [$id,$members[0]['IDPAG']]);
            if (count($link)!==1 || !array_key_exists('FACTURA_RELACIONADA',$link[0])) return [];
            $group=$link[0]['FACTURA_RELACIONADA'];
            if (!in_array($group,[null,0,'0'],true)) {
                if ($history===null) return [];
                // A reference can also be generated by SIF. Rule out original
                // receipts in GESTIO before using only the attributed SIF graph.
                $group=\Prisma\Sif\Repository\EnrollmentPaymentMethodSearch::positiveId($group);
                if (self::rows($history(),"SELECT 1 FROM factures WHERE factura_relacionada=?
                    AND tipus='A' AND import>0 AND data_pagament>'1000-01-01' LIMIT 1",[$group])) return [];
            }
            $members[0]['FACTURA_RELACIONADA']=$group;
            return $members;
        };
        $members=$scope();
        if (!$members) return null;
        $order=(int)$members[0]['IDPAG'];
        if (!self::validIds([$order])) return null;
        try {
            $before=self::familyEvidence($sif,$members,$order);
        } catch (\DomainException $e) {
            return null;
        } catch (\RuntimeException $e) {
            if ($e->getMessage()==='CUR010_PAYMENT_REVIEW') return null;
            throw $e;
        }
        foreach ($before['relations'] as $rel) {
            if ($rel['SOURCE_TYPE']==='INSCRIPCIO' && (int)$rel['SOURCE_ID']!==$id)
                throw new \DomainException('Conflicting receipt owner');
        }
        if ($before!==self::familyEvidence($sif,$members,$order) || $scope()!==$members)
            throw new \DomainException('Withdrawal scope changed');
        return $before['methods'];
    }

    public function read(PDO $sif,PDO $web,array $ids,string $dni):array
    {
        if (!self::validIds($ids)||trim($dni)===''||strlen($dni)>150||$sif===$web
            ||$sif->inTransaction()||$web->inTransaction()) throw SifException::validation('Invalid student balance scope');
        $selected=self::rows($web,self::SELECT.' WHERE i.ID IN ('.implode(',',array_fill(0,count($ids),'?')).')
            AND BINARY i.DNI=BINARY ? ORDER BY i.ID',array_merge($ids,[$dni]));
        if (count($selected)!==count($ids)) throw SifException::conflict('Selected enrollment changed');
        $families=[];$result=[];
        foreach ($selected as $row) {
            $p=self::projection($row);
            $order=(int)$row['IDPAG'];
            if ($p['status']==='WEB_ONLY'&&$order>0&&$order<=2147483647) {
                if (!array_key_exists($order,$families)) {
                    $families[$order]=null;
                    try {
                        $members=self::rows($web,self::SELECT.' WHERE i.IDPAG=? ORDER BY i.ID LIMIT 201',[$order]);
                        // No cross-channel writer fence is claimed. Double
                        // read the informational snapshot; a changing scope
                        // or a missing proof remains WEB_ONLY.
                        $before=self::familyEvidence($sif,$members,$order);
                        $again=self::rows($web,self::SELECT.' WHERE i.IDPAG=? ORDER BY i.ID LIMIT 201',[$order]);
                        $after=self::familyEvidence($sif,$again,$order);
                        if ($members===$again&&$before===$after) $families[$order]=['members'=>$members,'paid'=>$after['paid']];
                    } catch (\Throwable $error) {
                        // Degrade only the independent evidence; no amount
                        // from the SIF is invented and no private data logged.
                        error_log('SIF_STUDENT_BALANCE_EVIDENCE_REVIEW class='.get_class($error));
                    }
                }
                $family=$families[$order];
                if (is_array($family)&&in_array($row,$family['members'],true)
                    &&($family['paid'][$p['id']]??null)===$p['paid_cents']) $p['status']='RECEIPTS_MATCHED';
            }
            $result[]=$p;
        }
        $again=self::rows($web,self::SELECT.' WHERE i.ID IN ('.implode(',',array_fill(0,count($ids),'?')).')
            AND BINARY i.DNI=BINARY ? ORDER BY i.ID',array_merge($ids,[$dni]));
        if ($again!==$selected) throw SifException::conflict('Selected enrollment changed');
        return ['ok'=>true,'read_only'=>true,'coverage'=>'SELECTED_ENROLLMENT_BALANCES','rows'=>$result];
    }

    /** The native wallet has stronger evidence and a qualified fence. Its
     * uncapped protection is the actual active commercial obligation; the
     * availability view caps protection at held funds and cannot give debt. */
    public static function fromWallet(int $id,array $member,array $source,array $view):?array
    {
        $total=$member['price_cents']??null;$paid=$member['payment_cents']??null;
        if (($member['enrollment_id']??null)!==$id||!in_array($member['state']??null,['0','1','M'],true)
            ||!is_int($total)||!is_int($paid)||$total<0||$paid<0||max($total,$paid)>999999999999
            ||($source['protected_cents']??null)!==$total||($source['ledger_cents']??null)!==$paid
            ||($source['web_cents']??null)!==$paid||($source['owner_verified']??null)!==true
            ||($source['receipts_verified']??null)!==true||($view['status']??null)!=='CALCULATED'
            ||($view['held_cents']??null)!==$paid||($view['protected_cents']??null)!==min($total,$paid)) return null;
        return ['id'=>$id,'status'=>'SIF_VERIFIED','total_cents'=>$total,'paid_cents'=>$paid,
            'pending_cents'=>max(0,$total-$paid)];
    }
}
