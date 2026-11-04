<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/UsocInput.php';
require_once dirname(__DIR__).'/UsocMoodleCourseWithdrawal.php';

/** UC013 academic adapter; prices/identity come exclusively from the signed SIF checkpoint. */
final class UsocCourseChangeAcademicService
{
    public function __construct(private PDO $web, private PDO $allocator,
        private UsocMoodleCourseWithdrawal $moodle, private object $sif) {}

    /** Read-only readiness inspection; never reserves IDPAG or mutates Moodle. */
    public function inspectSchema(): array
    {
        $this->assertTransactionalSchema();
        $this->typedDocumentSchema($this->web);
        $this->moodle->inspectSchema();
        $this->web->query('SELECT ID,IDPAG,`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,
            Codi_Postal,Poblacio,PERFIL,Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
            `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,usuari,INSC_MAILING,CONEGUT,
            TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,ENTITAT,Grup,PERENNE,DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA FROM inscripcions WHERE 1=0');
        $this->web->query('SELECT ID,ID_INSC,IDPAG,ID_PREU,COURSE_YEAR,COURSE_MONTH,COURSE_CODE,
            CONTRACT_REF,APPROVAL_REF,APPROVED_BY,APPROVED_AT,VALID_UNTIL,BASE_AMOUNT,DISCOUNT_AMOUNT,
            CONTRACT_AMOUNT,STUDENT_AMOUNT,ENTITY_AMOUNT FROM usoc_enrollment_contract_quote WHERE 1=0');
        $this->web->query('SELECT QUOTE_ID FROM usoc_enrollment_quote_revocation WHERE 1=0');
        $sequence=$this->allocator->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn();
        UsocInput::positiveInt($sequence,'Shared WEB IDPAG sequence is not initialized');
        return ['web_schema'=>true,'web_transactions'=>true,'shared_idpag_sequence'=>true,'both_moodle_schemas'=>true];
    }

    public function complete(string $actor,array $roles,string $requestId,string $reason): array
    {
        $requestId=UsocInput::requestId($requestId);
        if (trim($actor)==='' || trim($reason)==='' || strlen($reason)>1000 || preg_match('/SIF[-_]USOC/i',$reason)) throw new RuntimeException('Missing actor or course change reason',422);
        $execution=$this->response($this->sif->courseChangeExecutionStatus($actor,$roles,$requestId))['execution'] ?? null;
        if (!is_array($execution)) throw new RuntimeException('Missing SIF preparation',409);
        if (($execution['state'] ?? '')==='COMPLETED') return ['ok'=>true,'academic_completed'=>true,'execution'=>$execution,'idempotency_reused'=>true];
        if (($execution['state'] ?? '')!=='REQUESTED' || !in_array($execution['phase'] ?? '',['REQUESTED','DESTINATION_RESERVED','LEGACY_COMPLETED'],true)) {
            throw new RuntimeException('Course change requires review before academic effects',409);
        }
        $authorization=$this->response($this->sif->authorizeCourseChangeAcademic($actor,$roles,$requestId));
        if (($authorization['academic_authorized'] ?? false)!==true || ($authorization['request_id'] ?? '')!==$requestId) {
            throw new RuntimeException('SIF academic authorization is unavailable',403);
        }
        $sourceId=UsocInput::positiveInt($execution['id_insc'] ?? null,'Invalid prepared source');
        $sourceIdpag=UsocInput::positiveInt($execution['idpag'] ?? null,'Invalid prepared source IDPAG');
        $pricing=$execution['pricing'] ?? null;
        $target=$execution['preview']['target'] ?? null;
        if (!is_array($pricing) || !is_array($target) || !is_array($pricing['contract_quote'] ?? null)) throw new RuntimeException('Missing frozen course price',409);
        $total=UsocInput::positiveMoney($target['target_student_total'] ?? null,'Invalid prepared student obligation');
        $marker='SIF-USOC-CC:'.substr(hash('sha256',$requestId.'|'.$sourceId.'|'.$sourceIdpag),0,32);
        $completion='SIF_USOC_CC_ACADEMIC_COMPLETE:'.substr($marker,12);
        $lock='uc013-academic-source:'.$sourceId;
        $stmt=$this->web->prepare('SELECT GET_LOCK(?, 5)'); $stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn()!==1) throw new RuntimeException('Another academic operation is running; retry the same preparation',409);
        try {
            $this->assertTransactionalSchema();
            $typedDocuments=$this->typedDocumentSchema($this->web);
            $source=$this->source($sourceId,$sourceIdpag);
            $this->documentClassification($source,$typedDocuments);
            if (($source['USOC_PAYMENT_MODEL'] ?? '')!=='ENTITY_FINANCING' || (int)$source['TIPUS_DESC']!==4 || (int)$source['VALID_DESC']!==1) throw new RuntimeException('Source is not approved USOC financing',409);
            $destination=$this->destination($marker,$sourceId);
            if ($destination!==null) $this->assertDestination($destination,$source,$pricing,$total,$marker,$reason,$typedDocuments);
            $closed=(string)$source['INSC CURS']==='C';
            if (($execution['phase'] ?? '')==='LEGACY_COMPLETED' && !$closed) throw new RuntimeException('Academic checkpoint contradicts source state',409);
            if ($closed) {
                if ($destination===null || !str_contains((string)$destination['OBSERVACIONS'],$completion)
                    || !str_contains((string)$source['OBSERVACIONS'],$marker)) throw new RuntimeException('Source closed outside this academic operation; review required',409);
            } else {
                if (!in_array((string)$source['INSC CURS'],['0','1','M'],true)) throw new RuntimeException('Source enrollment cannot change course',409);
                // Revalidate live approved convention before reservation or campus effects.
                $fresh=$this->response($this->sif->courseChangePreview($actor,$roles,$sourceId,$sourceIdpag,
                    UsocInput::courseChangeTarget($pricing['target_request'] ?? null)));
                if ($this->canonical($fresh['pricing'] ?? [])!==$this->canonical($pricing)
                    || ($fresh['preview']['requires_review'] ?? true)!==false) throw new RuntimeException('Prepared convention or funds changed; review required',409);
                if ($destination===null) $destination=$this->reserve($source,$pricing,$total,$marker,$reason,$typedDocuments);
            }
            $this->assertDestination($destination,$source,$pricing,$total,$marker,$reason,$typedDocuments);
            $this->assertQuote($destination,$pricing);
            // No source/Moodle effect is possible until the exact reservation is
            // durably bound by SIF and its independent write scope permits it.
            $this->response($this->sif->bindCourseChangeDestination($actor,$roles,$requestId,
                (int)$destination['ID'],(int)$destination['IDPAG'],$marker));
            if (!$closed) {
                $receipts=[];
                $status=(string)$source['INSC CURS'];
                if (in_array($status,['1','M'],true)) {
                    $shortname=(string)$source['ANY'].$source['CURS'].$source['MES'].$source['Grup'];
                    $receipts['edition']=$this->moodle->withdraw($shortname,trim((string)$source['usuari']));
                }
                if ((string)$source['PERENNE']==='1') $receipts['open_classroom']=$this->moodle->withdraw((string)$source['CURS'],trim((string)$source['usuari']));
                $this->closeSource($source,$destination,$marker,$completion,$actor,$reason,$receipts,$pricing,$total,$typedDocuments);
            }
            $handoff=$this->response($this->sif->confirmCourseChangeLegacyHandoff($actor,$roles,$requestId));
            if (($handoff['handoff']['completed'] ?? false)!==true) throw new RuntimeException('Academic handoff not confirmed; retry the same preparation',409);
            return ['ok'=>true,'academic_completed'=>true,'request_id'=>$requestId,
                'destination_id_insc'=>(int)$destination['ID'],'destination_idpag'=>(int)$destination['IDPAG'],
                'phase'=>'LEGACY_COMPLETED','idempotency_reused'=>$closed];
        } finally {
            $stmt=$this->web->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$lock]);
        }
    }

    private function reserve(array $source,array $pricing,string $total,string $marker,string $reason,bool $typedDocuments): array
    {
        $this->documentClassification($source,$typedDocuments);
        $idpag=$this->reserveIdpag();
        $quote=$pricing['contract_quote'];
        foreach (['base_amount','discount_amount','contract_amount','student_amount','entity_amount','contract_ref','approval_ref','approved_by','approved_at'] as $key) {
            if (!is_string($quote[$key] ?? null) || trim($quote[$key])==='') throw new RuntimeException('Frozen convention evidence is incomplete',409);
        }
        $this->web->beginTransaction();
        try {
            $current=$this->source((int)$source['ID'],(int)$source['IDPAG'],true);
            if ($this->documentClassification($current,$typedDocuments)!==$this->documentClassification($source,$typedDocuments)) {
                throw new RuntimeException('Academic document classification changed before reservation',409);
            }
            // Fixed identifiers only. Old schemas have neither classification
            // column; upgraded schemas copy both original values atomically.
            $documentColumns=$typedDocuments ? ',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT' : '';
            $obs=$this->cleanMarkers((string)$source['OBSERVACIONS']).' (Ve de '.$source['ANY'].$source['CURS'].$source['MES'].$source['Grup'].'). '.$reason.' '.$marker.' SIF_USOC_CC_REASON:'.hash('sha256',trim($reason));
            // Same personal/academic columns as original insertRegInscCanvi.
            // No old invoice, IDPAG, money or payment date is copied.
            $stmt=$this->web->prepare("INSERT INTO inscripcions (`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI{$documentColumns},ADRECA,
                Codi_Postal,Poblacio,PERFIL,Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
                `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,usuari,INSC_MAILING,CONEGUT,
                IDPAG,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,ENTITAT)
                SELECT ?,?,?,CURRENT_TIMESTAMP,NOM,COGNOMS,CORREU,DNI{$documentColumns},ADRECA,Codi_Postal,Poblacio,PERFIL,Titulacio,TELEFON,
                ?,0,0,NULL,NULL,'0',TIPUS_INSC,?,COMENTARIS,pag_observacions,0,usuari,INSC_MAILING,CONEGUT,?,4,1,'ENTITY_FINANCING','USOC'
                FROM inscripcions WHERE ID=? AND IDPAG=? AND `INSC CURS` IN ('0','1','M')");
            $stmt->execute([$pricing['year'],$pricing['month'],$pricing['course'],$total,$obs,$idpag,$source['ID'],$source['IDPAG']]);
            if ($stmt->rowCount()!==1) throw new RuntimeException('Source changed before destination reservation',409);
            $id=(int)$this->web->lastInsertId();
            $stmt=$this->web->prepare('INSERT INTO usoc_enrollment_contract_quote
                (ID_INSC,IDPAG,ID_PREU,COURSE_YEAR,COURSE_MONTH,COURSE_CODE,CONTRACT_REF,APPROVAL_REF,APPROVED_BY,
                 APPROVED_AT,VALID_UNTIL,BASE_AMOUNT,DISCOUNT_AMOUNT,CONTRACT_AMOUNT,STUDENT_AMOUNT,ENTITY_AMOUNT)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$id,$idpag,$pricing['price_id'],$pricing['year'],$pricing['month'],$pricing['course'],
                $quote['contract_ref'],$quote['approval_ref'],$quote['approved_by'],$quote['approved_at'],$quote['valid_until'] ?? null,$quote['base_amount'],$quote['discount_amount'],
                $quote['contract_amount'],$quote['student_amount'],$quote['entity_amount']]);
            $this->web->commit();
            return $this->destination($marker,(int)$source['ID']) ?? throw new RuntimeException('Reserved destination disappeared',409);
        } catch (Throwable $error) { if ($this->web->inTransaction()) $this->web->rollBack(); throw $error; }
    }

    private function closeSource(array $source,array $destination,string $marker,string $completion,string $actor,string $reason,array $receipts,array $pricing,string $total,bool $typedDocuments): void
    {
        $this->web->beginTransaction();
        try {
            $current=$this->source((int)$source['ID'],(int)$source['IDPAG'],true);
            foreach (['ANY','MES','CURS','Grup','usuari','PERENNE','DNI','INSC CURS','A_PAGAR','PAGAMENT'] as $key) {
                if (($current[$key] ?? null)!==($source[$key] ?? null)) throw new RuntimeException('Source changed during Moodle withdrawal; review required',409);
            }
            if ($this->documentClassification($current,$typedDocuments)!==$this->documentClassification($source,$typedDocuments)) {
                throw new RuntimeException('Academic document classification changed during Moodle withdrawal',409);
            }
            $currentDestination=$this->source((int)$destination['ID'],(int)$destination['IDPAG'],true);
            $this->assertDestination($currentDestination,$current,$pricing,$total,$marker,$reason,$typedDocuments);
            $this->assertQuote($currentDestination,$pricing);
            $stmt=$this->web->prepare("UPDATE inscripcions SET PAGAMENT=0,`INSC CURS`='C',PERENNE='X',
                DATA_BAIXA=CURRENT_TIMESTAMP,QUI_BAIXA=?,MOTIU_BAIXA=?,OBSERVACIONS=CONCAT(CONVERT(COALESCE(OBSERVACIONS,'') USING utf8mb4),' ',?) WHERE ID=? AND IDPAG=?");
            $stmt->execute([$actor,$reason.' (Passa a '.$destination['ANY'].$destination['CURS'].$destination['MES'].'A)',$marker,$source['ID'],$source['IDPAG']]);
            $stmt=$this->web->prepare("UPDATE inscripcions SET OBSERVACIONS=CONCAT(CONVERT(COALESCE(OBSERVACIONS,'') USING utf8mb4),' ',?,' ',?)
                WHERE ID=? AND IDPAG=? AND `INSC CURS`='0' AND PAGAMENT=0");
            $stmt->execute([$completion,'Moodle:'.json_encode($receipts,JSON_THROW_ON_ERROR),$destination['ID'],$destination['IDPAG']]);
            if ($stmt->rowCount()!==1) throw new RuntimeException('Destination changed during academic completion',409);
            $this->web->commit();
        } catch (Throwable $error) { if ($this->web->inTransaction()) $this->web->rollBack(); throw $error; }
    }

    private function reserveIdpag(): int
    {
        $lock='prisma_inscripcions_idpag_allocator';
        $stmt=$this->allocator->prepare('SELECT GET_LOCK(?,5)'); $stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn()!==1) throw new RuntimeException('IDPAG reservation busy',409);
        try {
            if ($this->allocator->exec('UPDATE idpag_sequence SET LAST_IDPAG=LAST_INSERT_ID(LAST_IDPAG+1) WHERE ID=1')!==1) throw new RuntimeException('Shared WEB IDPAG sequence unavailable',503);
            $id=UsocInput::positiveInt($this->allocator->query('SELECT LAST_INSERT_ID()')->fetchColumn(),'Invalid reserved IDPAG');
            $stmt=$this->web->prepare('SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?'); $stmt->execute([$id]);
            if ((int)$stmt->fetchColumn()!==0) throw new RuntimeException('Shared WEB IDPAG sequence conflicts with existing enrollment',409);
            return $id;
        } finally { $stmt=$this->allocator->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$lock]); }
    }

    private function source(int $id,int $idpag,bool $lock=false): array
    {
        $stmt=$this->web->prepare('SELECT * FROM inscripcions WHERE ID=? AND IDPAG=?'.($lock?' FOR UPDATE':''));
        $stmt->execute([$id,$idpag]); $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new RuntimeException('Academic source is absent or ambiguous',409);
        return $rows[0];
    }
    private function destination(string $marker,int $sourceId): ?array
    {
        $stmt=$this->web->prepare('SELECT * FROM inscripcions WHERE OBSERVACIONS LIKE ? LIMIT 3');
        $stmt->execute(['%'.$marker.'%']); $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        // A completed source also records the marker; never hide a changed destination.
        $rows=array_values(array_filter($rows,static fn(array $row): bool => (int)$row['ID']!==$sourceId));
        if (count($rows)>1) throw new RuntimeException('Duplicate academic reservation; review required',409);
        return $rows[0] ?? null;
    }
    private function assertDestination(array $dest,array $source,array $pricing,string $total,string $marker,string $reason,bool $typedDocuments): void
    {
        if ($this->documentClassification($dest,$typedDocuments)!==$this->documentClassification($source,$typedDocuments)) {
            throw new RuntimeException('Reserved academic document classification differs from source',409);
        }
        foreach (['ANY'=>'year','MES'=>'month','CURS'=>'course'] as $column=>$key) {
            if ((string)$dest[$column] !== (string)$pricing[$key]) throw new RuntimeException('Reserved destination edition differs from SIF',409);
        }
        if ((int)$dest['IDPAG']===(int)$source['IDPAG'] || strtoupper(trim((string)$dest['DNI']))!==strtoupper(trim((string)$source['DNI']))
            || $dest['USOC_PAYMENT_MODEL']!=='ENTITY_FINANCING' || (int)$dest['TIPUS_DESC']!==4 || (int)$dest['VALID_DESC']!==1
            || (string)$dest['INSC CURS']!=='0' || UsocInput::positiveMoney($dest['A_PAGAR'],'Invalid destination obligation')!==$total
            || (string)$dest['PAGAMENT']!=='0.00' || !str_contains((string)$dest['OBSERVACIONS'],$marker)
            || !str_contains((string)$dest['OBSERVACIONS'],'SIF_USOC_CC_REASON:'.hash('sha256',trim($reason)))) throw new RuntimeException('Reserved academic destination differs from checkpoint',409);
    }
    private function assertQuote(array $destination,array $pricing): void
    {
        $stmt=$this->web->prepare('SELECT q.*,DATE_FORMAT(q.APPROVED_AT,\'%Y-%m-%d %H:%i:%s\') AS APPROVAL_FROM,
            DATE_FORMAT(q.VALID_UNTIL,\'%Y-%m-%d %H:%i:%s\') AS APPROVAL_UNTIL,rev.QUOTE_ID AS REVOKED FROM usoc_enrollment_contract_quote q
            LEFT JOIN usoc_enrollment_quote_revocation rev ON rev.QUOTE_ID=q.ID
            WHERE q.ID_INSC=? AND q.IDPAG=? AND q.ID_PREU=? AND q.APPROVED_AT<=CURRENT_TIMESTAMP
              AND (q.VALID_UNTIL IS NULL OR q.VALID_UNTIL>=CURRENT_TIMESTAMP)' . ($this->web->inTransaction() ? ' FOR UPDATE' : ''));
        $stmt->execute([$destination['ID'],$destination['IDPAG'],$pricing['price_id']]); $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['REVOKED']!==null) throw new RuntimeException('Destination quote absent, revoked or ambiguous',409);
        $quote=$rows[0];
        foreach (['BASE_AMOUNT'=>'base_amount','DISCOUNT_AMOUNT'=>'discount_amount','CONTRACT_AMOUNT'=>'contract_amount',
            'STUDENT_AMOUNT'=>'student_amount','ENTITY_AMOUNT'=>'entity_amount','CONTRACT_REF'=>'contract_ref','APPROVAL_REF'=>'approval_ref','APPROVED_BY'=>'approved_by','APPROVAL_FROM'=>'approved_at','APPROVAL_UNTIL'=>'valid_until'] as $column=>$key) {
            if (($quote[$column] ?? null)!==($pricing['contract_quote'][$key] ?? null)) throw new RuntimeException('Destination convention differs from frozen approval',409);
        }
        foreach (['COURSE_YEAR'=>'year','COURSE_MONTH'=>'month','COURSE_CODE'=>'course'] as $column=>$key) {
            if ((string)$quote[$column] !== (string)$pricing[$key]) throw new RuntimeException('Destination quote edition differs from preparation',409);
        }
    }

    /** Read only the two optional UC087 columns; an incomplete upgrade is unsafe. */
    private function typedDocumentSchema(\PDO $db): bool
    {
        $stmt = $db->prepare(
            "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
               AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')"
        );
        if ($stmt === false) {
            throw new \RuntimeException('Academic document schema is unavailable', 503);
        }
        try {
            if ($stmt->execute() !== true) {
                throw new \RuntimeException('Academic document schema read failed', 503);
            }
            $this->documentReadSucceeded($stmt);
            $columns = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $this->documentReadSucceeded($stmt);
        } finally {
            $closed = $stmt->closeCursor();
        }
        if ($closed !== true) {
            throw new \RuntimeException('Academic document schema read did not close', 503);
        }
        return $this->documentSchemaFromColumns($columns);
    }

    private function documentReadSucceeded(\PDOStatement $stmt): void
    {
        $info = $stmt->errorInfo();
        if ($stmt->errorCode() !== '00000'
            || !is_array($info) || ($info[0] ?? null) !== '00000'
            || !in_array($info[1] ?? null, [null, 0, '0'], true)
            || !in_array($info[2] ?? null, [null, ''], true)) {
            throw new \RuntimeException('Academic document schema read is incomplete', 503);
        }
    }

    private function documentSchemaFromColumns(array $columns): bool
    {
        if ($columns === []) return false; // Pre-UC087 schema, unchanged legacy copy.
        if (count($columns) !== 2) {
            throw new \RuntimeException('Academic document schema is only partially available', 503);
        }
        $seen = [];
        foreach ($columns as $column) {
            $name = strtoupper((string) ($column['COLUMN_NAME'] ?? ''));
            $kind = strtolower((string) ($column['DATA_TYPE'] ?? ''));
            $length = $column['CHARACTER_MAXIMUM_LENGTH'] ?? null;
            $validType = $name === 'TIPUS_DOCUMENT' ? $kind === 'varchar'
                : ($name === 'PAIS_EMISSOR_DOCUMENT' && in_array($kind, ['char', 'varchar'], true));
            $minimum = $name === 'TIPUS_DOCUMENT' ? 24 : 2;
            if (!$validType || isset($seen[$name])
                || (!is_int($length) && !is_string($length)) || !ctype_digit((string) $length)
                || (int) $length < $minimum || ($column['IS_NULLABLE'] ?? null) !== 'YES'
                || ($column['EXTRA'] ?? null) !== '') {
                throw new \RuntimeException('Academic document columns require schema review', 503);
            }
            $seen[$name] = true;
        }
        return true;
    }

    /** Preserve the declared values exactly; never classify a legacy number. */
    private function documentClassification(array $row, bool $typedDocuments): array
    {
        $row = array_change_key_case($row, CASE_UPPER);
        $hasType = array_key_exists('TIPUS_DOCUMENT', $row);
        $hasCountry = array_key_exists('PAIS_EMISSOR_DOCUMENT', $row);
        if (!$typedDocuments) {
            if ($hasType || $hasCountry) {
                throw new \RuntimeException('Academic document schema changed during the operation', 409);
            }
            return ['type' => null, 'country' => null];
        }
        if (!$hasType || !$hasCountry) {
            throw new \RuntimeException('Academic document classification is incomplete', 409);
        }
        $type = $row['TIPUS_DOCUMENT'];
        $country = $row['PAIS_EMISSOR_DOCUMENT'];
        if ($type === null && $country === null) return ['type' => null, 'country' => null];
        if (!is_string($type) || !in_array($type, ['DNI', 'NIE', 'PASSAPORT', 'DOC_ID_ESTRANGER', 'ALTRE_ACREDITATIU'], true)
            || !is_string($country) || preg_match('/^[A-Z]{2}$/D', $country) !== 1
            || (in_array($type, ['DNI', 'NIE'], true) && $country !== 'ES')) {
            throw new \RuntimeException('Academic document classification is incomplete', 409);
        }
        return ['type' => $type, 'country' => $country];
    }

    private function assertTransactionalSchema(): void
    {
        foreach (['inscripcions','usoc_enrollment_contract_quote','idpag_sequence'] as $table) {
            $stmt=$this->web->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?'); $stmt->execute([$table]);
            if ($stmt->fetchColumn()!=='InnoDB') throw new RuntimeException('Academic WEB tables require InnoDB before activation',503);
        }
    }
    private function response(array $response): array
    {
        $status=(int)($response['_http_status'] ?? 200);
        if (($response['ok'] ?? false)!==true || $status>=400 || $status===0) {
            $code=in_array($status,[403,409,422],true) ? $status : 503;
            throw new RuntimeException((string)($response['error'] ?? 'SIF academic checkpoint unavailable'),$code);
        }
        return $response;
    }
    private function cleanMarkers(string $text): string
    {
        return (string)preg_replace('/SIF(?:(?:-USOC-CC:|_USOC_CC_ACADEMIC_COMPLETE:)[a-f0-9]{32}|_USOC_CC_REASON:[a-f0-9]{64})/','',$text);
    }
    private function canonical(array $value): array
    {
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as $key=>$item) if (is_array($item)) $value[$key]=$this->canonical($item);
        return $value;
    }
}
