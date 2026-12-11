<?php
declare(strict_types=1);

/**
 * Private WEB projection participant for UC071 PACK, not a controller.
 * Only clean, unpaid legacy packs with no invoice reference, fee, active
 * Moodle enrollment or RID/RH1 are supported by this first write boundary.
 * The future orchestrator owns the SIF authorization, family payment fence,
 * UC107 academic locks, target availability, and durable reservation/event
 * binding. It must keep all those guarantees until both stores acknowledge.
 */
final class PackCourseChangeAcademicProjection
{
    private static function fail(string $reason): never
    {
        throw new RuntimeException($reason,409);
    }

    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',(string)$value)!==1) {
            self::fail('PACK_PROJECTION_AMOUNT_INVALID');
        }
        $parts=explode('.',(string)$value,2);
        return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0',STR_PAD_RIGHT);
    }

    private static function money(int $value): string
    {
        return intdiv($value,100).'.'.str_pad((string)($value%100),2,'0',STR_PAD_LEFT);
    }

    private static function event(string $uuid): void
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$uuid)!==1) {
            self::fail('PACK_PROJECTION_EVENT_INVALID');
        }
    }

    /** Retain the original PACK ID and ordinal. Never forge or replace RID/RH1. */
    public static function rewriteMetadata(string $observations, array $line, int $packId, string $uuid): string
    {
        self::event($uuid);
        if (preg_match('/(?:^|\s)(?:RID|RH1)\|/i',$observations)) {
            self::fail('PACK_PROJECTION_PURCHASE_VERSION_REQUIRED');
        }
        $base=self::cents($line['base']??null);
        $discount=self::cents($line['discount']??null);
        $net=self::cents($line['a_pagar']??null);
        if ($discount>$base || $base-$discount!==$net) self::fail('PACK_PROJECTION_PRICE_MISMATCH');
        $ordinal=$line['ordinal']??null;
        if (!is_int($ordinal) || $ordinal<1 || $packId<1) self::fail('PACK_PROJECTION_SCOPE_INVALID');
        $values=[
            'PACK_BASE'=>self::money($base),'PACK_DISCOUNT'=>self::money($discount),
            'PACK_DISCOUNT_PCT'=>self::money($base===0?0:intdiv($discount*10000+intdiv($base,2),$base)),
            'PACK_TOTAL'=>self::money($net),
        ];
        foreach (['PACK'=>(string)$packId,'PACK_ORDINAL'=>(string)$ordinal]+$values as $key=>$value) {
            $pattern='/(^|\s)'.preg_quote($key,'/').'\|([^\s]+)/i';
            if (preg_match_all($pattern,$observations,$matches)!==1) self::fail('PACK_PROJECTION_METADATA_AMBIGUOUS');
            if ($key==='PACK'||$key==='PACK_ORDINAL') {
                if ($matches[2][0]!==$value) self::fail('PACK_PROJECTION_IDENTITY_CHANGED');
            } else {
                $observations=preg_replace_callback($pattern,static fn(array $m):string=>$m[1].$key.'|'.$value,$observations);
                if (!is_string($observations)) self::fail('PACK_PROJECTION_METADATA_INVALID');
            }
        }
        if (preg_match('/(?:^|\s)PACK_CHANGE\|'.preg_quote($uuid,'/').'(?:\s|$)/',$observations)) {
            self::fail('PACK_PROJECTION_ALREADY_APPLIED_RECONCILE');
        }
        return $observations.' PACK_CHANGE|'.$uuid;
    }

    /**
     * Fingerprint a complete raw family snapshot (server-side, no PII output).
     * Rows are sorted by ID; key order and mysqli/PDO int/string representation
     * do not affect the digest. The reserved target is excluded explicitly.
     */
    public static function fingerprint(array $rows): string
    {
        $byId=[];
        foreach ($rows as $row) {
            $id=(int)($row['ID']??0);
            if ($id<1 || isset($byId[$id])) self::fail('PACK_PROJECTION_SCOPE_INVALID');
            ksort($row,SORT_STRING);
            foreach ($row as &$v) {
                if ($v!==null) {
                    if (!is_scalar($v)) self::fail('PACK_PROJECTION_SCOPE_INVALID');
                    $v=(string)$v;
                }
            }
            unset($v);
            $byId[$id]=$row;
        }
        ksort($byId,SORT_NUMERIC);
        return hash('sha256',json_encode(array_values($byId),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }

    private static function query(PDO $db,string $sql,array $args=[]): PDOStatement
    {
        $stmt=$db->prepare($sql);
        if (!$stmt||!$stmt->execute($args)) self::fail('PACK_PROJECTION_SQL_FAILED');
        return $stmt;
    }

    private static function transaction(PDO $db): void
    {
        if (!$db->inTransaction()) throw new LogicException('PACK WEB projection requires an owning transaction');
        $engine=self::query($db,"SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'")->fetchColumn();
        if ($engine!=='InnoDB') self::fail('PACK_PROJECTION_TRANSACTIONAL_STORAGE_REQUIRED');
        if ((int)self::query($db,"SELECT @@SESSION.sql_mode LIKE '%STRICT_TRANS_TABLES%' OR
             @@SESSION.sql_mode LIKE '%STRICT_ALL_TABLES%'")->fetchColumn()!==1) self::fail('PACK_PROJECTION_STRICT_SQL_REQUIRED');
    }

    private static function family(PDO $db,int $idpag): array
    {
        if ($idpag<1) self::fail('PACK_PROJECTION_SCOPE_INVALID');
        $rows=self::query($db,"SELECT * FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501 FOR UPDATE",[$idpag])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)>500) self::fail('PACK_PROJECTION_SCOPE_INVALID');
        return $rows;
    }

    /** Only the initial no-funds legacy scope is enabled in this primitive. */
    private static function assertClean(array $rows,int $sourceId,array $preview): array
    {
        if (($preview['kind']??null)!=='PACK'||(int)($preview['pack_origin_id']??0)<1
            ||!is_array($preview['target']??null)) self::fail('PACK_PROJECTION_SCOPE_INVALID');
        $active=[];$source=null;$dni=null;
        foreach ($rows as $r) {
            $state=strtoupper((string)$r['INSC CURS']);
            if ($state==='D') continue;
            $id=(int)$r['ID'];
            if ($dni===null) $dni=(string)$r['DNI'];
            if ($dni==='' || (string)$r['DNI']!==$dni || strtoupper((string)$r['TIPUS_INSC'])!=='P'
                || self::cents($r['PAGAMENT']??null)!==0
                || !in_array($r['FACTURA_RELACIONADA']??null,[null,'',0,'0'],true)
                || (int)($r['TIPUS_DESC']??0)===4 || trim((string)($r['ENTITAT']??''))!=='') {
                self::fail('PACK_PROJECTION_PAID_OR_SPECIAL_REVIEW');
            }
            if ($state==='C') continue;
            // Do not change Moodle/certificates or already active courses
            // through this initial academic-only boundary.
            if ($state!=='0'||(string)($r['PERENNE']??'')==='1'
                || preg_match('/(?:^|\s)(?:RID|RH1)\|/i',(string)$r['OBSERVACIONS'])) {
                self::fail('PACK_PROJECTION_ACTIVE_OR_PURCHASE_VERSION_REVIEW');
            }
            $active[$id]=$r;
            if ($id===$sourceId) $source=$r;
        }
        $lines=$preview['lines']??null;
        if (!is_array($lines)||count($lines)!==count($active)||$source===null||count($active)<2
            || self::cents($preview['web_projection']['paid_before']??null)!==0
            || self::cents($preview['management_fee']['amount']??null)!==0) self::fail('PACK_PROJECTION_SCOPE_INVALID');
        $seen=[];$before=0;$after=0;
        foreach ($lines as $offset=>$line) {
            $id=(int)($line['enrollment_id']??0);
            $row=$active[$id]??null;
            if (!is_array($row)||isset($seen[$id])||($line['ordinal']??null)!==$offset+1
                || ($line['replaced']??null)!==($id===$sourceId)
                || self::cents($row['A_PAGAR']??null)!==self::cents($line['a_pagar_before']??null)
                || (int)$row['ANY']!==($line['before_edition']['year']??null)
                || (string)$row['MES']!==($line['before_edition']['month']??null)
                || (string)$row['CURS']!==($line['before_edition']['course']??null)
                || self::cents($line['pagament_web_before']??null)!==0) self::fail('PACK_PROJECTION_SNAPSHOT_CHANGED');
            if (($line['after_edition']??null)!==($id===$sourceId?$preview['target']:$line['before_edition'])) self::fail('PACK_PROJECTION_SNAPSHOT_CHANGED');
            // Validate commercial metadata before the first reservation/write.
            self::rewriteMetadata((string)$row['OBSERVACIONS'],['base'=>$line['base_after'],'discount'=>$line['discount_after'],
                'a_pagar'=>$line['a_pagar_after'],'ordinal'=>$line['ordinal']],(int)$preview['pack_origin_id'],'00000000-0000-0000-0000-000000000000');
            $seen[$id]=true;
            $before+=self::cents($line['a_pagar_before']);
            $after+=self::cents($line['a_pagar_after']);
        }
        if ($before!==self::cents($preview['total_before']??null)||$after!==self::cents($preview['total_after']??null)) self::fail('PACK_PROJECTION_TOTAL_MISMATCH');
        return $source;
    }

    /**
     * Reserve a destination under the owning family/academic locks. The
     * authoritative coordinator must bind this returned ID before economics.
     * A staging row is deliberately not chargeable (no PACK commercial marks).
     * It must not be exposed while the family payment fence is active.
     */
    public static function reserveInTransaction(PDO $db,array $preview,int $sourceId,string $uuid,string $expectedFamilyHash): array
    {
        self::transaction($db); self::event($uuid);
        $idpag=(int)($preview['idpag']??0);
        $rows=self::family($db,$idpag);
        $marker='PACK_CHANGE_RESERVATION|'.$uuid;
        $staged=[];$before=[];
        foreach ($rows as $r) {
            if ((string)($r['OBSERVACIONS']??'')===$marker) $staged[]=$r;else $before[]=$r;
        }
        if (count($staged)>1 || !hash_equals($expectedFamilyHash,self::fingerprint($before))) self::fail('PACK_PROJECTION_SNAPSHOT_CHANGED');
        $source=self::assertClean($before,$sourceId,$preview);
        $target=$preview['target']??null;
        if (!is_array($target)||!is_int($target['year']??null)||!is_string($target['month']??null)||!is_string($target['course']??null)
            || !is_int($target['hours']??null)) self::fail('PACK_PROJECTION_TARGET_INVALID');
        $edition=self::query($db,'SELECT `ANY`,MES,CURS,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
            [$target['year'],$target['month'],$target['course']])->fetchAll(PDO::FETCH_ASSOC);
        if (count($edition)!==1||(int)$edition[0]['ANY']!==$target['year']||(string)$edition[0]['MES']!==$target['month']
            ||(string)$edition[0]['CURS']!==$target['course']||(int)$edition[0]['HORES']!==$target['hours']) self::fail('PACK_PROJECTION_TARGET_CHANGED');
        $reservedId=(int)($staged[0]['ID']??0);
        $duplicates=self::query($db,"SELECT ID FROM inscripcions WHERE DNI=? AND `ANY`=? AND MES=? AND CURS=? AND ID<>? AND `INSC CURS` IN ('0','1','M') LIMIT 1 FOR UPDATE",
            [$source['DNI'],$target['year'],$target['month'],$target['course'],$reservedId])->fetchColumn();
        if ($duplicates!==false) self::fail('PACK_PROJECTION_TARGET_DUPLICATE');
        if ($staged===[]) {
            // Same source columns as the canonical PACK writer and original
            // change insertion. Require typed document columns, no silent loss.
            $stmt=self::query($db,"INSERT INTO inscripcions (`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,
                TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,ADRECA,Codi_Postal,Poblacio,PERFIL,Titulacio,TELEFON,
                A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,`INSC CURS`,TIPUS_INSC,
                OBSERVACIONS,COMENTARIS,FRACCIONAT,usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC,PERENNE)
                SELECT ?,?,?,CURRENT_TIMESTAMP,NOM,COGNOMS,CORREU,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,
                ADRECA,Codi_Postal,Poblacio,PERFIL,Titulacio,TELEFON,
                0,0,0,NULL,NULL,'0','P',?,COMENTARIS,0,usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC,'0'
                FROM inscripcions WHERE ID=? AND IDPAG=? AND `INSC CURS`='0'",
                [$target['year'],$target['month'],$target['course'],$marker,$sourceId,$idpag]);
            if ($stmt->rowCount()!==1) self::fail('PACK_PROJECTION_RESERVATION_FAILED');
            $newId=(int)$db->lastInsertId();
            $staged=self::query($db,'SELECT * FROM inscripcions WHERE ID=? AND IDPAG=? FOR UPDATE',[$newId,$idpag])->fetchAll(PDO::FETCH_ASSOC);
        }
        $row=$staged[0]??null;
        if (!is_array($row)||count($staged)!==1||(int)$row['ID']===$sourceId
            || (string)$row['DNI']!==(string)$source['DNI']||(string)$row['TIPUS_INSC']!=='P'
            || (string)$row['INSC CURS']!=='0'||(string)$row['OBSERVACIONS']!==$marker
            || (int)$row['ANY']!==$target['year']||(string)$row['MES']!==$target['month']||(string)$row['CURS']!==$target['course']
            || self::cents($row['A_PAGAR'])!==0||self::cents($row['PAGAMENT'])!==0
            || !in_array($row['FACTURA_RELACIONADA']??null,[null,'',0,'0'],true)) self::fail('PACK_PROJECTION_RESERVATION_CHANGED');
        foreach (['NOM','COGNOMS','CORREU','DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','ADRECA','Codi_Postal','Poblacio','PERFIL','Titulacio','TELEFON','COMENTARIS','usuari','INSC_MAILING','CONEGUT','TIPUS_DESC','VALID_DESC'] as $field) {
            if (!array_key_exists($field,$source)||!array_key_exists($field,$row)||$source[$field]!==$row[$field]) self::fail('PACK_PROJECTION_RESERVATION_CHANGED');
        }
        return ['target_enrollment_id'=>(int)$row['ID'],'reservation_hash'=>self::fingerprint([$row]),
            'family_hash'=>$expectedFamilyHash,'status'=>'DESTINATION_RESERVED'];
    }

    /**
     * Only after the SIF economic receipt for exactly this family event is
     * durably committed, fetched by the trusted coordinator, never HTTP input.
     * No Moodle/SMTP here. Caller owns commit and recovery of the cross-store ACK.
     */
    public static function finalizeInTransaction(PDO $db,array $preview,array $receipt,string $expectedFamilyHash,
        string $reservationHash,string $actor,string $reason): array
    {
        self::transaction($db);
        $uuid=(string)($receipt['uuid_event']??''); self::event($uuid);
        $plan=$receipt['plan']??null;
        if (!is_array($plan)||($receipt['status']??null)!=='ACADEMIC_PENDING'
            || ($plan['schema']??null)!=='UC071_PACK_FUNDS_PLAN_V1'||($plan['status']??null)!=='FUNDS_PLAN_READY'
            || ($plan['confirmed_funds_total']??null)!=='0.00'||($plan['management_fee']??null)!=='0.00'
            || ($plan['transfers']??null)!==[]||($plan['unresolved_excess_by_source']??null)!==[]
            || ($plan['idpag']??null)!==($preview['idpag']??null)||($plan['pack_origin_id']??null)!==($preview['pack_origin_id']??null)
            || ($plan['pack_total_after']??null)!==($preview['total_after']??null)
            || trim($actor)===''||strlen($actor)>100||trim($reason)===''||strlen($reason)>500
            || preg_match('/PACK_CHANGE\|/i',$reason)) self::fail('PACK_PROJECTION_RECEIPT_REQUIRED');
        $idpag=(int)$plan['idpag'];$sourceId=(int)$plan['source_enrollment_id'];$targetId=(int)$plan['target_enrollment_id'];
        $rows=self::family($db,$idpag);$before=[];$byId=[];$reserved=null;
        foreach ($rows as $r) {
            if ((int)$r['ID']===$targetId) $reserved=$r;
            else {$before[]=$r;$byId[(int)$r['ID']]=$r;}
        }
        if ($reserved===null||$sourceId===$targetId
            || !hash_equals($expectedFamilyHash,self::fingerprint($before))
            || !hash_equals($reservationHash,self::fingerprint([$reserved]))
            || (string)$reserved['OBSERVACIONS']!=='PACK_CHANGE_RESERVATION|'.$uuid) self::fail('PACK_PROJECTION_RECONCILE_REQUIRED');
        $source=self::assertClean($before,$sourceId,$preview);
        if (!is_array($plan['after']??null)||count($plan['after'])!==count($preview['lines'])) self::fail('PACK_PROJECTION_RECEIPT_REQUIRED');
        $expectedRows=[];
        foreach ($plan['after'] as $i=>$line) {
            $old=$preview['lines'][$i];$oldId=(int)$old['enrollment_id'];
            $id=$oldId===$sourceId?$targetId:$oldId;
            if (($line['enrollment_id']??null)!==$id||($line['source_enrollment_id']??null)!==$oldId
                ||($line['ordinal']??null)!==$old['ordinal']||($line['a_pagar']??null)!==$old['a_pagar_after']
                ||($line['base']??null)!==$old['base_after']||($line['discount']??null)!==$old['discount_after']
                ||($line['edition']??null)!==$old['after_edition']||($line['pagament_after']??null)!=='0.00') self::fail('PACK_PROJECTION_RECEIPT_REQUIRED');
            $obs=self::rewriteMetadata((string)$byId[$oldId]['OBSERVACIONS'],$line,(int)$plan['pack_origin_id'],$uuid);
            if ($oldId===$sourceId) $obs.=' (Ve de '.$source['ANY'].$source['CURS'].$source['MES'].' ID '.$sourceId.').';
            $stmt=self::query($db,"UPDATE inscripcions SET A_PAGAR=?,OBSERVACIONS=? WHERE ID=? AND IDPAG=? AND `INSC CURS`='0' AND PAGAMENT=0",
                [$line['a_pagar'],$obs,$id,$idpag]);
            if ($stmt->rowCount()!==1) self::fail('PACK_PROJECTION_UPDATE_FAILED');
            $expectedRows[$id]=['net'=>self::cents($line['a_pagar']),'obs'=>$obs];
        }
        // Historical A_PAGAR and commercial markers on the source stay intact.
        $motiu=trim((string)($source['MOTIU_BAIXA']??''));
        $motiu.=($motiu===''?'':' // ').$reason.' (Passa a ID '.$targetId.') PACK_CHANGE|'.$uuid;
        $stmt=self::query($db,"UPDATE inscripcions SET `INSC CURS`='C',PERENNE='X',DATA_BAIXA=CURRENT_TIMESTAMP,
            QUI_BAIXA=?,MOTIU_BAIXA=? WHERE ID=? AND IDPAG=? AND `INSC CURS`='0' AND PAGAMENT=0",
            [$actor,$motiu,$sourceId,$idpag]);
        if ($stmt->rowCount()!==1) self::fail('PACK_PROJECTION_SOURCE_CLOSE_FAILED');
        $after=self::family($db,$idpag);
        if (count($after)!==count($rows)) self::fail('PACK_PROJECTION_POSTFLIGHT_FAILED');
        $activeTotal=0;$seen=[];
        foreach ($after as $r) {
            $id=(int)$r['ID'];
            if (isset($expectedRows[$id])) {
                $expected=$expectedRows[$id];
                if ((string)$r['INSC CURS']!=='0'||self::cents($r['PAGAMENT'])!==0
                    ||self::cents($r['A_PAGAR'])!==$expected['net']||(string)$r['OBSERVACIONS']!==$expected['obs']) self::fail('PACK_PROJECTION_POSTFLIGHT_FAILED');
                $activeTotal+=$expected['net'];$seen[$id]=true;
            } elseif ($id===$sourceId) {
                if ((string)$r['INSC CURS']!=='C'||(string)$r['PERENNE']!=='X'
                    ||(string)$r['MOTIU_BAIXA']!==$motiu||self::cents($r['A_PAGAR'])!==self::cents($source['A_PAGAR'])
                    ||(string)$r['OBSERVACIONS']!==(string)$source['OBSERVACIONS']||self::cents($r['PAGAMENT'])!==0) self::fail('PACK_PROJECTION_POSTFLIGHT_FAILED');
            } elseif (!isset($byId[$id])||self::fingerprint([$r])!==self::fingerprint([$byId[$id]])) {
                self::fail('PACK_PROJECTION_HISTORY_CHANGED');
            }
        }
        if (count($seen)!==count($expectedRows)||$activeTotal!==self::cents($plan['pack_total_after'])) self::fail('PACK_PROJECTION_POSTFLIGHT_FAILED');
        return ['status'=>'WEB_PROJECTED','uuid_event'=>$uuid,'source_enrollment_id'=>$sourceId,
            'target_enrollment_id'=>$targetId,'idpag'=>$idpag,'after_family_hash'=>self::fingerprint($after)];
    }
}
