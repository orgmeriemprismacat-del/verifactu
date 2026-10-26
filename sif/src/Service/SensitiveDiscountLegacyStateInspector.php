<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Read-only inventory before activation; never converts payers, journals or authorizations. */
final class SensitiveDiscountLegacyStateInspector
{
    public function inspect(\PDO $sif,\PDO $web,int $limit=200):array
    {
        if($limit<1||$limit>500)throw SifException::validation('UC020b inspection limit invalid.');
        if($sif->inTransaction()||$web->inTransaction())throw SifException::conflict('UC020b inspection requires independent committed reads.');
        $count=$limit+1;
        $payers=$this->rows($web,'SELECT p.ID_INSC AS SOURCE_ID FROM uc020b_pending_enrollment_request p '
            .'JOIN inscripcions i ON i.ID=p.ID_INSC WHERE i.IDPAG=0 ORDER BY p.ID_INSC LIMIT '.$count);
        $works=$this->rows($sif,"SELECT w.REQUEST_ID,w.UUID_VALIDATION,w.STATUS,w.PAYLOAD_JSON,w.PAYLOAD_HASH "
            ."FROM discount_evidence_work w JOIN discount_validation v ON v.UUID_VALIDATION=w.UUID_VALIDATION "
            ."JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION "
            ."WHERE w.WORK_KIND='PRICE_PROJECTION' AND o.SOURCE_TYPE='INSCRIPCIO' "
            ."AND w.STATUS IN ('WAITING_RECONFIRMATION','READY_FOR_WEB') "
            ."AND (w.STATUS='WAITING_RECONFIRMATION' OR JSON_UNQUOTE(JSON_EXTRACT(w.PAYLOAD_JSON,'$.schema'))='UC020B_PRICE_PROJECTION_V1') "
            .'ORDER BY w.REQUEST_ID LIMIT '.$count);
        $issues=[];
        foreach(array_slice($payers,0,$limit) as $row)$issues[]=[
            'kind'=>'ZERO_PAYER_RECONCILIATION_REQUIRED','scope_sha256'=>hash('sha256','INSCRIPCIO|'.($row['SOURCE_ID']??''))];
        foreach(array_slice($works,0,$limit) as $row){
            $kind='LEGACY_PROJECTION_RECONCILIATION_REQUIRED';
            try{SensitiveDiscountProjectionPayload::decodeVerified($row['PAYLOAD_JSON']??null,$row['PAYLOAD_HASH']??null,(string)($row['STATUS']??''));}
            catch(SifException){$kind='INVALID_PROJECTION_RECONCILIATION_REQUIRED';}
            $issues[]=['kind'=>$kind,'scope_sha256'=>hash('sha256',(string)($row['UUID_VALIDATION']??'')),
                'request_sha256'=>hash('sha256',(string)($row['REQUEST_ID']??''))];
        }
        return ['read_only'=>true,'legacy_zero_payers_sample'=>min(count($payers),$limit),
            'legacy_open_projections_sample'=>min(count($works),$limit),'sample_truncated'=>count($payers)>$limit||count($works)>$limit,
            'requires_reconciliation'=>$issues!==[],'issues'=>$issues,'may_enable_flags'=>false];
    }
    private function rows(\PDO $db,string $sql):array
    {
        try{
            $stmt=$db->prepare($sql);
            if($stmt===false||$stmt->execute()!==true)throw SifException::unavailable('UC020b legacy inspection unavailable.');
            $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true))throw SifException::unavailable('UC020b legacy inspection unavailable.');
            return $rows;
        }catch(\PDOException){throw SifException::unavailable('UC020b legacy inspection unavailable.');}
    }
}
