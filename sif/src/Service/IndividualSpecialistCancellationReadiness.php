<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Metadata-only deployment check, not an accreditation or authorization.
 * The native journal, financial reservations, ACK event and notifications
 * must all support the same SIF transaction before the WEB academic effect. */
final class IndividualSpecialistCancellationReadiness
{
    private const SIF = [
        'individual_specialist_cancellation'=>['enrollment_id','approval_hash','approval_json','ack_json'],
        'pending_refund_case'=>['case_id','origin_key','input_hash','display_json','state','requested_cents','authorized_cents','reserved_cents'],
        'pending_refund_lot'=>['case_id','enrollment_id','lot_uuid','reserved_cents'],
        'pending_refund_access'=>['case_id','actor_id','can_manage','can_decide'],
        'pending_refund_event'=>['case_id','version','actor_id','actor_name','action_name','reason','allocation_json'],
        'academic_economic_state_event'=>['UUID_EVENT','ENROLLMENT_KEY','UUID_OPERATION','PARTICIPANT_PARTY_KEY','ACTION','RESULT',
            'ACADEMIC_STATE_BEFORE','ACADEMIC_STATE_AFTER','ACCESS_STATE_BEFORE','ACCESS_STATE_AFTER','ECONOMIC_STATE_SNAPSHOT',
            'ECONOMIC_SNAPSHOT_HASH','RULE_VERSION','ACTOR_TYPE','ACTOR_ID','CORRELATION_ID','CAUSATION_ID','REASON_CODE','METADATA_JSON','OCCURRED_AT'],
        'notification_outbox'=>['UUID_NOTIFICATION','IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION','RECIPIENT_TYPE','RECIPIENT_HASH',
            'PAYLOAD_JSON','UUID_FACTURA','UUID_PAYMENT','STATUS','CORRELATION_ID','CANCEL_REASON'],
    ];
    private const WEB = [
        'intra_course_cancellation_2008'=>['enrollment_id'],
        'inscripcions'=>['ID','IDPAG','INSC CURS','PERENNE','DATA_BAIXA','QUI_BAIXA','MOTIU_BAIXA','OBSERVACIONS'],
    ];

    /** Inputs are metadata, never customer data. Return only constant reason
     * codes; do not disclose SQL errors, data, accounts or credentials. */
    public static function tableStatus(?string $engine,array $columns,array $required):string
    {
        if ($engine===null) return 'TABLE_MISSING';
        if (strcasecmp($engine,'InnoDB')!==0) return 'ENGINE_NOT_TRANSACTIONAL';
        $known=array_map('strtolower',$columns);
        foreach ($required as $name) if(!in_array(strtolower($name),$known,true)) return 'COLUMN_MISSING';
        return 'READY';
    }

    /** The journal is uniquely keyed by exactly one enrollment. No new
     * uniqueness assumption is made about legacy WEB course editions. */
    public static function journalPrimaryKey(array $rows):bool
    {
        return count($rows)===1 && ($rows[0]['COLUMN_NAME']??null)==='enrollment_id'
            && (string)($rows[0]['NON_UNIQUE']??'')==='0'
            && (string)($rows[0]['SEQ_IN_INDEX']??'')==='1'
            && array_key_exists('SUB_PART',$rows[0]) && $rows[0]['SUB_PART']===null;
    }

    private static function status(PDO $db,array $requirements):array
    {
        $out=[];
        $table=$db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY ?');
        $columns=$db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY ?');
        foreach($requirements as $name=>$required) {
            $table->execute([$name]);$engines=$table->fetchAll(PDO::FETCH_COLUMN);
            $columns->execute([$name]);$actual=$columns->fetchAll(PDO::FETCH_COLUMN);
            $out[$name]=self::tableStatus(count($engines)===1&&is_string($engines[0])?$engines[0]:null,$actual,$required);
        }
        return $out;
    }

    public static function diagnostic(PDO $sif,PDO $web):array
    {
        $result=['metadata_only'=>true,'write_privileges'=>'NOT_TESTED','moodle'=>'NOT_TESTED',
            'receipt_ownership'=>'NOT_TESTED','sif'=>[],'web'=>[],'journal_primary_key'=>'NOT_CHECKED','ready'=>false];
        try {
            if(!TransitionalBusinessRuntime::individualCancellation()) return $result+['reason'=>'ENVIRONMENT_UNAVAILABLE'];
            Cur010ProjectionScope::pair($sif,$web,true);
            $result['sif']=self::status($sif,self::SIF);
            $result['web']=self::status($web,self::WEB);
            if($result['sif']['individual_specialist_cancellation']==='READY'){
                $rows=$sif->query("SELECT COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX,SUB_PART FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='individual_specialist_cancellation' AND INDEX_NAME='PRIMARY'
                    ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
                $result['journal_primary_key']=self::journalPrimaryKey($rows)?'READY':'INVALID';
            }
            $result['ready']=$result['journal_primary_key']==='READY'
                && !in_array(false,array_map(static fn(string $status):bool=>$status==='READY',
                    [...array_values($result['sif']),...array_values($result['web'])]),true);
            return $result;
        }catch(\Throwable){return $result+['reason'=>'METADATA_UNAVAILABLE'];}
    }

    public static function assertReady(PDO $sif,PDO $web):void
    {
        $diagnostic=self::diagnostic($sif,$web);
        if($diagnostic['ready']!==true){
            foreach(['sif','web'] as $schema) foreach($diagnostic[$schema] as $table=>$status) if($status!=='READY')
                error_log('INTRA_INDIVIDUAL_SPECIALIST_SCHEMA schema='.$schema.' table='.$table.' reason='.$status);
            error_log('INTRA_INDIVIDUAL_SPECIALIST_SCHEMA journal_pk='.$diagnostic['journal_primary_key'].' reason='.($diagnostic['reason']??'DEPENDENCY_NOT_READY'));
            throw new \RuntimeException('Falten dependències de dades del circuit de baixa especialitzada. No s’ha iniciat cap nou efecte acadèmic en aquesta petició.',503);
        }
    }
}
