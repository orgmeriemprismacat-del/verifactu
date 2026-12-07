<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Communication only: no invoice attachment, monetary assertion or academic activation. */
final class UsocCourseChangeNoticeComposer
{
    public function prepare(\PDO $sif, \PDO $web, array $row): array
    {
        $payload=json_decode((string)($row['PAYLOAD_JSON'] ?? ''),true);
        if (($row['TEMPLATE_CODE'] ?? '')!=='COURSE_CHANGE_CONFIRMED'
            || ($row['TEMPLATE_VERSION'] ?? '')!=='UC071-V1' || ($row['RECIPIENT_TYPE'] ?? '')!=='STUDENT'
            || !is_array($payload) || ($payload['usoc'] ?? null)!==true
            || !empty($row['UUID_FACTURA']) || !empty($row['UUID_PAYMENT'])) {
            throw new \RuntimeException('Unsupported course change notice');
        }
        $request=$payload['request_id'] ?? null;
        if (!is_string($request) || !preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$request)
            || ($row['CORRELATION_ID'] ?? null)!==$request) throw new \RuntimeException('Invalid course change notice identity');
        $stmt=$sif->prepare("SELECT * FROM usoc_lifecycle_execution WHERE REQUEST_ID=? AND OPERATION='COURSE_CHANGE' AND STATE='COMPLETED'");
        $stmt->execute([$request]); $execution=$stmt->fetch(\PDO::FETCH_ASSOC);
        $result=$execution ? json_decode((string)$execution['RESULT_JSON'],true) : null;
        $input=$execution ? json_decode((string)$execution['REQUEST_JSON'],true) : null;
        if (!is_array($result) || !is_array($input) || ($result['legacy_handoff_completed'] ?? null)!==true
            || ($result['state'] ?? '')!=='COMPLETED') throw new \RuntimeException('Course change notice requires committed completion');
        $source=$payload['source_enrollment_id'] ?? null; $target=$payload['target_enrollment_id'] ?? null;
        if (!is_int($source) || !is_int($target) || $source<1 || $target<1 || $source===$target
            || (string)$execution['ID_INSC']!==(string)$source || (int)($result['target_id_insc'] ?? 0)!==$target
            || ($input['target']['course'] ?? null)!==($payload['target_course'] ?? null)) throw new \RuntimeException('Course change notice destination mismatch');
        $index=null;
        foreach (($result['notifications'] ?? []) as $i=>$notice) {
            if (($notice['uuid_notification'] ?? '')===($row['UUID_NOTIFICATION'] ?? null)) $index=$i+1;
        }
        if ($index===null || ($row['IDEMPOTENCY_KEY'] ?? '')!==(new UsocCourseChangeIdempotency())->key($request,'student','NOTIFY').'|N:'.$index) {
            throw new \RuntimeException('Notice is not part of the committed course change');
        }
        $stmt=$web->prepare('SELECT ID,IDPAG,CORREU,`INSC CURS` FROM inscripcions WHERE ID IN (?,?)');
        $stmt->execute([$source,$target]); $rows=[];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $record) $rows[(int)$record['ID']]=$record;
        if (count($rows)!==2 || ($rows[$source]['INSC CURS'] ?? '')!=='C'
            || (string)$rows[$source]['IDPAG']!==(string)$execution['IDPAG']
            || (string)$rows[$target]['IDPAG']!==(string)($result['target_idpag'] ?? '')) throw new \RuntimeException('Academic course change identity changed');
        $email=strtolower(trim((string)$rows[$target]['CORREU']));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strtolower(trim((string)$rows[$source]['CORREU']))!==$email
            || !hash_equals((string)($row['RECIPIENT_HASH'] ?? ''),hash('sha256',$email))) throw new \RuntimeException('Course change recipient changed');
        $text='Hem confirmat el canvi al curs '.(string)$payload['target_course'].'. Referència: '.$request.'.'
            .' Els imports, factures i possibles devolucions es consulten als canals autoritzats de PrisMa.';
        return ['ready'=>true,'to'=>$email,'subject'=>'Confirmació del canvi de curs',
            'text'=>$text,'html'=>'<p>'.htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>', 'attachments'=>[]];
    }
}
