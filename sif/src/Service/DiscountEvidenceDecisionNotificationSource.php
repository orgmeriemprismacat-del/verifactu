<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Read-only proof that a queued UC116 notice still matches SIF and WEB. */
final class DiscountEvidenceDecisionNotificationSource
{
    public function load(\PDO $sif,\PDO $web,string $uuid): array
    {
        if (!preg_match('/^[a-f0-9-]{36}$/Di',$uuid)) throw SifException::validation('Invalid UC116 notification identity.');
        $q=$sif->prepare('SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION=?');
        $q->execute([$uuid]);$notice=$q->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($notice) || !in_array((string)($notice['STATUS']??''),['PENDING','SENDING'],true)
            || (string)($notice['RECIPIENT_TYPE']??'')!=='ALUMNE'
            || ($notice['UUID_FACTURA']??null)!==null || ($notice['UUID_PAYMENT']??null)!==null) {
            throw SifException::conflict('UC116 notice not deliverable.');
        }
        $data=json_decode((string)$notice['PAYLOAD_JSON'],true,16);
        if (!is_array($data) || !is_int($data['inscription_id']??null)
            || !is_int($data['idpag']??null)
            || !is_string($data['review_request_id']??null)
            || !in_array($data['decision']??null,['APPROVED','REJECTED'],true)) {
            throw SifException::conflict('UC116 notice source identity invalid.');
        }
        $id=$data['inscription_id'];
        $q=$sif->prepare('SELECT w.REQUEST_ID,w.STATUS AS WORK_STATUS,v.UUID_VALIDATION,'
            .'v.STATUS AS DECISION,v.DISCOUNT_TYPE,v.SUBJECT_PARTY_KEY,'
            .'o.SOURCE_ID,o.SOURCE_TYPE,o.PRODUCT_CODE,o.PRODUCT_EDITION '
            .'FROM commercial_operation o JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION '
            .'JOIN discount_evidence_work w ON w.UUID_VALIDATION=v.UUID_VALIDATION '
            ."AND w.WORK_KIND='REVIEW' WHERE o.SOURCE_TYPE='UC116_DOC' AND o.SOURCE_ID=? LIMIT 2");
        $q->execute([(string)$id]);$cases=$q->fetchAll(\PDO::FETCH_ASSOC);
        $q=$web->prepare('SELECT ID,IDPAG,DNI,CORREU,CURS,`ANY`,MES,TIPUS_DESC,VALID_DESC '
            .'FROM inscripcions WHERE ID=? LIMIT 2');
        $q->execute([$id]);$enrollments=$q->fetchAll(\PDO::FETCH_ASSOC);
        $q=$web->prepare('SELECT ID_INSC,IDPAG,UUID_VALIDATION,REQUEST_ID,STATE,DECISION,'
            .'ORIGINAL_TYPE,TARGET_TYPE FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2');
        $q->execute([$id]);$offers=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (count($cases)!==1 || count($enrollments)!==1 || count($offers)!==1) {
            throw SifException::conflict('UC116 notice source missing or ambiguous.');
        }
        $case=$cases[0];$row=$enrollments[0];$offer=$offers[0];
        $normalized=strtoupper((string)preg_replace('/[\s.\-]+/u','',trim((string)$row['DNI'])));
        $edition=(string)$row['ANY'].'/'.str_pad((string)$row['MES'],2,'0',STR_PAD_LEFT);
        $decision=(string)$case['DECISION'];$state=(string)$offer['STATE'];
        if ($id<1 || $data['idpag']!==(int)$row['IDPAG']
            || (string)$row['ID']!==(string)$id
            || (string)$offer['ID_INSC']!==(string)$id
            || (string)$offer['IDPAG']!==(string)$row['IDPAG']
            || (string)$offer['UUID_VALIDATION']!==(string)$case['UUID_VALIDATION']
            || (string)$offer['REQUEST_ID']!==(string)$case['REQUEST_ID']
            || $data['review_request_id']!==(string)$case['REQUEST_ID']
            || $data['decision']!==$decision
            || (string)$offer['DECISION']!==$decision
            || (string)$offer['ORIGINAL_TYPE']!==(string)$case['DISCOUNT_TYPE']
            || !in_array((string)$case['DISCOUNT_TYPE'],['5','6','7','8'],true)
            || !hash_equals((string)$case['SUBJECT_PARTY_KEY'],
                'legacy-dni-sha256:'.hash('sha256',$normalized))
            || (string)$row['CURS']!==(string)$case['PRODUCT_CODE']
            || $edition!==(string)$case['PRODUCT_EDITION']
            || ($decision==='APPROVED' && ((string)$case['WORK_STATUS']!=='PROJECTED'
                || $state!=='APPLIED' || (string)$row['VALID_DESC']!=='1'
                || (string)$row['TIPUS_DESC']!==(string)$case['DISCOUNT_TYPE']))
            || ($decision==='REJECTED' && !in_array((string)$case['WORK_STATUS'],
                ['AWAITING_RECONFIRMATION','OFFER_ACCEPTED'],true))
            || ($decision==='REJECTED' && !in_array($state,['AWAITING_RECONFIRMATION','ACCEPTED'],true))
            || ($decision==='REJECTED' && $state==='AWAITING_RECONFIRMATION' && (string)$row['VALID_DESC']!=='0')
            || ($decision==='REJECTED' && $state==='ACCEPTED'
                && ((string)$row['VALID_DESC']!=='1'
                    || (string)$row['TIPUS_DESC']!==(string)$offer['TARGET_TYPE']))) {
            throw SifException::conflict('UC116 notice source changed.');
        }
        $expected=(new DiscountEvidenceDecisionNotificationPlan())->build(
            $id,$data['idpag'],(string)$row['CORREU'],$decision,$state,(string)$case['REQUEST_ID']);
        foreach (['IDEMPOTENCY_KEY'=>'idempotency_key','TEMPLATE_CODE'=>'template_code',
            'TEMPLATE_VERSION'=>'template_version','RECIPIENT_TYPE'=>'recipient_type',
            'RECIPIENT_HASH'=>'recipient_hash','CORRELATION_ID'=>'correlation_id'] as $field=>$key) {
            if (!hash_equals((string)($notice[$field]??''),(string)$expected[$key])) {
                throw SifException::conflict('UC116 notification binding changed.');
            }
        }
        if (count($data)!==count($expected['payload'])) {
            throw SifException::conflict('UC116 notification has unexpected content.');
        }
        foreach($expected['payload'] as $key=>$value) {
            if (!array_key_exists($key,$data)||$data[$key]!==$value) {
                throw SifException::conflict('UC116 notification payload changed.');
            }
        }
        return ['notice'=>$notice,'decision'=>$decision,'recipient_email'=>strtolower(trim((string)$row['CORREU']))];
    }
}