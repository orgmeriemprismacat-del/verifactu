<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetCancellationCommand.php';
require_once __DIR__.'/CourseCancellationCommercialOwner.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\PaymentLinkSourceBlockService;

/** Read-only pre-academic PAY evidence, within the original edition lease.
 * No intent retirement, receipt creation, payment block or approval here. */
final class CourseCancellationPayFacts
{
    private static function query(PDO $db,string $sql,array $args):PDOStatement
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new DomainException('CUR010 PAY lookup unavailable');
        return $q;
    }

    public static function specialist(array $row):?string
    {return CourseCancellationCommercialOwner::specialist($row);}

    public static function supported(array $row):bool
    {return CourseCancellationCommercialOwner::supported($row);}

    public static function read(PDO $sif,PDO $web,array $m,Closure $assertLease):array
    {
        $held=static function()use($sif,$web,$m,$assertLease):bool {
            return $assertLease($sif,$web,['edition_id'=>$m['edition_id'],'request_id'=>$m['operation_id'],'actor'=>$m['actor']])===true
                && (string)self::query($sif,'SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',[Roots::editionLock($m['edition_id'])])->fetchColumn()==='1';
        };
        // The finalizer also checks its prerequisites inside its own WEB
        // transaction. In that phase, allow only native COMPLETE journal
        // readback; never use a WEB snapshot to authorize a new PAY action.
        $finalizationRead=$web->inTransaction();
        if (getenv('SIF_ENV')!=='development' || $sif===$web || $sif->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            || !$held()) throw new DomainException('CUR010 PAY lease unavailable');
        $children=[];$requests=Roots::childRequests($m);$intents=new RedsysPaymentIntentRepository();
        foreach ($m['children'] as $c) {
            $id=$c['enrollment_id'];$children[$id]=$c+['pay'=>'UNKNOWN'];
            $frozen=$c['commercial_owner']??null;
            if ($frozen!==null && $frozen!=='ORDINARY') {
                // The native specialist bridge owns the independent readback;
                // do not require or synthesize the ordinary WEB UC006 journal.
                $children[$id]['specialist']=$frozen;continue;
            }
            $binding=['manifest'=>$m,'child_key'=>$c['child_key'],'baixa_request'=>$requests[$id]];
            $p=IntranetCancellationCommand::readBatchProgress($web,$binding,$id,$m['actor']);$row=$p['row'];
            if (($p['job']['phase']??null)==='COMPLETE') continue; // native child receipt proves the completed PAY revocation
            if ($finalizationRead) throw new DomainException('CUR010 incomplete child during WEB finalization');
            if (!self::supported($row)) {
                $children[$id]['specialist']=self::specialist($row);
                continue; // specialist owner, never infer eligibility
            }
            if ($row['state']==='0' && !$p['source_current']) continue;
            $idpag=(int)$row['IDPAG'];
            $link=(new PaymentLinkSourceBlockService())->preview($sif,$web,['source_type'=>'CURS','source_id'=>(string)$id,'idpag'=>$idpag]);
            if (($link['ok']??null)!==true || ($link['read_only']??null)!==true
                || ($link['anchor_enrollment_id']??null)!==$id || ($link['idpag']??null)!==$idpag
                || !is_bool($link['link_blocked']??null) || ($row['state']==='0' && $link['link_blocked'])) continue;
            // All types present on this original receipt, including historical
            // types. A verified retirement is recognized only by native PAY.
            $types=self::query($sif,'SELECT DISTINCT SOURCE_TYPE FROM redsys_payment_intent WHERE IDPAG=?',[$idpag])->fetchAll(PDO::FETCH_COLUMN);
            $pending=false;
            foreach ($types as $type) {
                if (!is_string($type) || $type==='' || $intents->findUnnotifiedByIdpag($sif,$type,$idpag,true)!==[]) {$pending=true;break;}
            }
            if ($pending) continue;
            // A callback or validated bank receipt without a corresponding
            // settlement is not evidence that the payment flow is idle.
            if (self::query($sif,"SELECT 1 FROM redsys_payment_intent i
                LEFT JOIN payment_transaction pt ON pt.DS_ORDER=i.DS_ORDER
                WHERE i.IDPAG=? AND pt.UUID_PAYMENT IS NULL AND (
                  EXISTS (SELECT 1 FROM redsys_notifications n WHERE n.DS_ORDER=i.DS_ORDER AND n.STATUS='VALIDATED')
                  OR EXISTS (SELECT 1 FROM redsys_callback_queue q WHERE q.UUID_INTENT=i.UUID_INTENT)
                  OR EXISTS (SELECT 1 FROM payment_external_receipt_claim c WHERE c.RECEIPT_KEY=CONCAT('DS_ORDER|',i.DS_ORDER))
                ) LIMIT 1",[$idpag])->fetchColumn()!==false) continue;
            if (!$held() || IntranetCancellationCommand::readBatchProgress($web,$binding,$id,$m['actor'])!==$p)
                throw new DomainException('CUR010 PAY source changed');
            $children[$id]['pay']='VERIFIED';
        }
        if (!$held() || $web->inTransaction()!==$finalizationRead) throw new DomainException('CUR010 PAY lease or WEB transaction changed');
        return ['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'owner_protocol_verified'=>true,'children'=>$children];
    }
}
