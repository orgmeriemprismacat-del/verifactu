<?php

declare(strict_types=1);

/** SQL/transaction double for the real UC020b factory and services; no service classes replaced. */
class Uc020bProjectionFlowPdo extends PDO
{
    public const CASE_ID='22222222-2222-4222-8222-222222222222';
    public const OP='11111111-1111-4111-8111-111111111111';
    public const EVIDENCE='33333333-3333-4333-8333-333333333333';
    public array $data=[];
    public array $queries=[];
    public array $grants=[];
    public bool $active=false;
    public int $writes=0;
    public int $commits=0;
    public ?string $failSql=null;
    public string $readFailure='';
    public string $commitFailure='';
    private array $backup=[];

    public function __construct(public string $side)
    {
        if($side==='WEB'){
            $this->data=['web'=>['ID'=>712,'IDPAG'=>901,'PAGAMENT'=>'0.00','TIPUS_DESC'=>5,
                'DNI'=>'12345678Z','ANY'=>2026,'VALID_DESC'=>0,'A_PAGAR'=>'80.00','CURS'=>'CF01','MES'=>'OCT2026',
                'CORREU'=>'synthetic@example.test','INSC CURS'=>'0','GENERAT'=>0,'FACTURA_RELACIONADA'=>null],
                'catalogue'=>['clock'=>'2026-10-26 10:00:00','courses'=>[['ID_PREU'=>1,'HORES'=>'30']],
                    'base'=>[['IMPORT'=>'100.00']],'documentary'=>[['PREU'=>'80.00']],'ap'=>[['PREU'=>'90.00']],'history'=>[]],
                'receipt'=>null];
            $academic='uc107:reg:'.substr(hash('sha256',json_encode(['web_dev','12345678Z','CF01',2026,'OCT2026'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),0,54);
            // Checkout fixtures below use canonical two-character edition O1.
            $this->data['web']['MES']='O1';
            $academic='uc107:reg:'.substr(hash('sha256',json_encode(['web_dev','12345678Z','CF01',2026,'O1'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),0,54);
            $this->data['pending']=['REQUEST_HASH'=>str_repeat('b',64),'ACADEMIC_KEY'=>$academic,
                'QUOTE_FINGERPRINT'=>hash('sha256',json_encode(['academic_lock'=>$academic,'request_hash'=>str_repeat('b',64),
                    'course'=>'CF01','year'=>2026,'edition'=>'O1','type'=>5,'gross'=>'100.00','net'=>'80.00','idpag'=>901],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))];
            return;
        }
        $review=json_encode(['actor'=>'reviewer','validation'=>self::CASE_ID,
            'operation'=>self::OP,'subject'=>'INSCRIPCIO:712','decision'=>'APPROVED',
            'content_hash'=>str_repeat('a',64)],JSON_THROW_ON_ERROR);
        $this->data=[
            'operation'=>['UUID_OPERATION'=>self::OP,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712',
                'PRICE_SNAPSHOT_JSON'=>json_encode(['schema'=>'UC020B_WEB_PENDING_V1','idpag'=>901,'source_id'=>712,'request_sha256'=>str_repeat('b',64),'gross'=>'100.00','net'=>'80.00'],JSON_THROW_ON_ERROR),'CURRENCY'=>'EUR','STATUS'=>'PENDING_VALIDATION','GROSS_AMOUNT'=>'100.00',
                'DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00','PRODUCT_CODE'=>'CF01',
                'PRODUCT_EDITION'=>'O1','UUID_INTENT'=>null,'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null],
            'case'=>['UUID_VALIDATION'=>self::CASE_ID,'UUID_OPERATION'=>self::OP,
                'SUBJECT_PARTY_KEY'=>'INSCRIPCIO:712','DISCOUNT_TYPE'=>'5','STATUS'=>'APPROVED',
                'VALIDATED_BY'=>'reviewer','VALIDATED_AT'=>'2026-10-26 09:00:00',
                'RESULT_DISCOUNT_AMOUNT'=>null,'RULE_VERSION'=>'fixture-v1',
                'RULE_SNAPSHOT_JSON'=>json_encode(['kind'=>'SENSITIVE_DOCUMENTARY_PENDING',
                    'discount_type'=>'5','rule_version'=>'fixture-v1','public_text'=>'Descompte aplicat',
                    'price_applied'=>'NO','request_actor_sha256'=>str_repeat('b',64)],JSON_THROW_ON_ERROR)],
            'review'=>['REQUEST_ID'=>'fixture:review:01','WORK_KIND'=>'REVIEW','UUID_VALIDATION'=>self::CASE_ID,
                'UUID_EVIDENCE'=>self::EVIDENCE,'STATUS'=>'PENDING_PROJECTION',
                'PAYLOAD_JSON'=>$review,'PAYLOAD_HASH'=>hash('sha256',$review)],
            'evidence'=>['UUID_EVIDENCE'=>self::EVIDENCE,'UUID_VALIDATION'=>self::CASE_ID,
                'STORAGE_STATUS'=>'READY','ACCESS_CLASSIFICATION'=>'RESTRICTED',
                'CONTENT_HASH'=>str_repeat('a',64),'DELETED_AT'=>null],
            'projection'=>null,'erasure'=>null,'outbox'=>[],'party'=>['NIF_CIF'=>'12345678Z'],
        ];
    }
    public function inTransaction():bool{return $this->active;}
    public function getAttribute(int $attribute):mixed{
        if($attribute===PDO::ATTR_ERRMODE)return PDO::ERRMODE_EXCEPTION;
        throw new LogicException('Unmodeled PDO attribute');
    }
    public function beginTransaction():bool{
        if($this->active)throw new LogicException('Nested transaction');
        $this->backup=$this->data;$this->active=true;return true;
    }
    public function commit():bool{
        if(!$this->active)throw new LogicException('Commit without transaction');
        $failure=$this->commitFailure;$this->commitFailure='';
        if($failure==='before')throw new RuntimeException('Synthetic commit before durability');
        $this->active=false;++$this->commits;
        if($failure==='after')throw new RuntimeException('Synthetic commit after durability');
        return true;
    }
    public function rollBack():bool{
        if(!$this->active)throw new LogicException('Rollback without transaction');
        $this->data=$this->backup;$this->active=false;return true;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $query=preg_replace('/\s+/',' ',trim($query));$this->queries[]=$query;
        if($this->failSql!==null&&str_contains($query,$this->failSql)&&$this->readFailure==='prepare')return false;
        return new Uc020bProjectionFlowStatement($this,$query);
    }
}

final class Uc020bProjectionFlowStatement extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc020bProjectionFlowPdo $db,private string $sql){}
    private function fault(string $phase):bool{
        return $this->db->failSql!==null&&str_contains($this->sql,$this->db->failSql)
            &&$this->db->readFailure===$phase;
    }
    public function execute(?array $params=null):bool{
        if($this->fault('execute'))return false;
        $p=$params??[];$s=$this->sql;$d=&$this->db->data;$this->rows=[];$this->affected=0;
        if(str_starts_with($s,'SELECT 1 FROM '))return true;
        if(str_starts_with($s,'INSERT IGNORE INTO enrollment_payment_flow_lock'))return true;
        if(str_contains($s,'FROM enrollment_payment_flow_lock')){
            $this->rows=[['SOURCE_ID'=>$p[1]]];
        }elseif(str_contains($s,'SELECT CURRENT_TIMESTAMP AS quote_at')){$this->rows=[['quote_at'=>$d['catalogue']['clock']]];
        }elseif(str_contains($s,'FROM curs WHERE')||str_contains($s,'FROM curs c WHERE')){$this->rows=$d['catalogue']['courses'];
        }elseif(str_contains($s,'FROM preu WHERE')){$this->rows=$d['catalogue']['base'];
        }elseif(str_contains($s,'FROM descomptes WHERE')){$this->rows=$d['catalogue'][($p[1]??null)===1?'ap':'documentary'];
        }elseif(str_contains($s,'FROM params WHERE')){$this->rows=($p[0]??null)==='keyEncriptar' ? [['VALOR'=>'synthetic-only-mail-invitation-key']] : ($d['mail_alerts']??[]);
        }elseif(str_contains($s,'FROM fact_rels WHERE')){$this->rows=$d['invoice_origins']??[];
        }elseif(str_contains($s,'FROM information_schema.COLUMNS')){
            $this->rows=$d['academic_columns']??[];
        }elseif(str_contains($s,'FROM information_schema.TABLES')){
            $this->rows=$p!==[]?array_map(static fn($name)=>['TABLE_NAME'=>$name,'ENGINE'=>'InnoDB'],$p):[['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],
                ['TABLE_NAME'=>'uc020b_web_projection_receipt','ENGINE'=>'InnoDB']];
        }elseif(str_starts_with($s,'SELECT o.* FROM commercial_operation o ')){
            if(in_array((string)($p[0]??''),['712','901'],true))$this->rows=[$d['operation']];
        }elseif(str_contains($s,'FROM discount_validation v')){
            if(($p[0]??null)===Uc020bProjectionFlowPdo::CASE_ID)$this->rows=[$d['case']+$d['operation']];
        }elseif(str_contains($s,'FROM discount_evidence_access_grant')){
            $code=str_contains($s,' g ')?($p[2]??''):($p[2]??'');
            if($this->db->grants[$code]??false)$this->rows=[['UUID_VALIDATION'=>Uc020bProjectionFlowPdo::CASE_ID]];
        }elseif(str_contains($s,'FROM commercial_operation_party ')){$this->rows=[$d['party']];
        }elseif(str_contains($s,'FROM commercial_operation o ')){if(($p[0]??null)==='712')$this->rows=[$d['operation']];
        }elseif(str_contains($s,'FROM commercial_operation ')){
            if(($p[0]??null)===Uc020bProjectionFlowPdo::OP)$this->rows=[$d['operation']];
        }elseif(str_contains($s,'FROM discount_validation ')){
            if(in_array($p[0]??null,[Uc020bProjectionFlowPdo::CASE_ID,Uc020bProjectionFlowPdo::OP],true))$this->rows=[$d['case']];
        }elseif(str_contains($s,'FROM discount_evidence_work ')){
            if(str_contains($s,"WORK_KIND='ERASURE'")){
                if($d['erasure']!==null)$this->rows=[$d['erasure']];
            }elseif(str_contains($s,"WORK_KIND='REVIEW'")){
                if(($p[0]??null)===Uc020bProjectionFlowPdo::CASE_ID)$this->rows=[$d['review']];
            }elseif(str_contains($s,'UUID_EVIDENCE=?')){
                if($d['projection']!==null&&($p[0]??null)===Uc020bProjectionFlowPdo::EVIDENCE)$this->rows=[$d['projection']];
            }elseif($d['projection']!==null&&(($p[0]??null)===$d['projection']['REQUEST_ID']||(str_contains($s,'UUID_VALIDATION=?')&&($p[0]??null)===Uc020bProjectionFlowPdo::CASE_ID))){
                $this->rows=[$d['projection']];
            }
        }elseif(str_contains($s,'FROM discount_evidence ')){
            if(in_array($p[0]??null,[Uc020bProjectionFlowPdo::CASE_ID,Uc020bProjectionFlowPdo::EVIDENCE],true)&&is_array($d['evidence']))$this->rows=[$d['evidence']];
        }elseif(str_contains($s,'JOIN recent_titulat ')){
            $this->rows=$d['novice_join']??[];
        }elseif(str_contains($s,'FROM recent_titulat ')){
            $this->rows=$d['novice']??[];
        }elseif(str_contains($s,'FROM novice_secretary_decision_journal ')){
            $this->rows=$d['novice_journal']??[];
        }elseif(str_contains($s,'FROM inscripcions ')){
            if(str_contains($s,'WHERE DNI'))$this->rows=$d['catalogue']['history'];
            elseif(str_contains($s,'WHERE IDPAG=?'))$this->rows=$d['payer_rows']??[['ID'=>$d['web']['ID']]];
            elseif(($p[0]??null)===712)$this->rows=[$d['web']];
        }elseif(str_contains($s,'FROM uc020b_pending_enrollment_request ')){$this->rows=[$d['pending']];
        }elseif(str_contains($s,'FROM uc020b_web_projection_receipt ')){
            if(($p[0]??null)===712&&$d['receipt']!==null)$this->rows=[$d['receipt']];
        }elseif(str_contains($s,'SELECT UTC_TIMESTAMP() AS utc_now')){
            $this->rows=[['utc_now'=>'2026-10-26 10:00:00']];
        }elseif(str_contains($s,'FROM notification_outbox ')){
            if(isset($d['outbox'][$p[0]]))$this->rows=[$d['outbox'][$p[0]]];
            elseif(str_contains($s,'UUID_NOTIFICATION=?'))foreach($d['outbox'] as $notice){if($notice['UUID_NOTIFICATION']===($p[0]??null))$this->rows=[$notice];}
        }elseif(str_starts_with($s,'UPDATE discount_validation SET RESULT_DISCOUNT_AMOUNT=')){
            $this->write();
            if($d['case']['RESULT_DISCOUNT_AMOUNT']===null&&$p[1]===Uc020bProjectionFlowPdo::CASE_ID){
                $d['case']['RESULT_DISCOUNT_AMOUNT']=$p[0];$this->affected=1;
            }
        }elseif(str_starts_with($s,'INSERT INTO discount_evidence_work')){
            $this->write();if($d['projection']!==null)throw new LogicException('Duplicate work');
            $d['projection']=array_combine(['REQUEST_ID','UUID_VALIDATION','UUID_EVIDENCE','ACTOR_ID','PAYLOAD_HASH','PAYLOAD_JSON'],$p)
                +['WORK_KIND'=>'PRICE_PROJECTION','STATUS'=>str_contains($s,"'READY_FOR_WEB'")?'READY_FOR_WEB':'WAITING_RECONFIRMATION'];$this->affected=1;
        }elseif(str_starts_with($s,'UPDATE discount_evidence_work')){
            $this->write();
            if(str_contains($s,"WORK_KIND='ERASURE'")){
                if($d['erasure']!==null)$this->rows=[$d['erasure']];
            }elseif(str_contains($s,"WORK_KIND='REVIEW'")){
                if($d['review']['STATUS']==='PENDING_PROJECTION'&&$d['review']['PAYLOAD_HASH']===$p[1]){
                    $d['review']['STATUS']='DONE';$this->affected=1;
                }
            }else{
                $target=str_contains($s,"STATUS='READY_FOR_WEB' WHERE")?'READY_FOR_WEB':'DONE';
                $prior=$target==='READY_FOR_WEB'?'WAITING_RECONFIRMATION':'READY_FOR_WEB';
                if($d['projection']['STATUS']===$prior&&$d['projection']['REQUEST_ID']===$p[2]
                    &&$d['projection']['PAYLOAD_HASH']===$p[3]){
                    $d['projection']['PAYLOAD_JSON']=$p[0];$d['projection']['PAYLOAD_HASH']=$p[1];
                    $d['projection']['STATUS']=$target;$this->affected=1;
                }
            }
        }elseif(str_starts_with($s,'UPDATE inscripcions SET')){
            $this->write();
            if($d['web']['VALID_DESC']===0&&$d['web']['ID']===$p[3]
                &&(string)$d['web']['TIPUS_DESC']===(string)$p[4]&&$d['web']['A_PAGAR']===$p[5]
                &&$d['web']['CURS']===$p[6]&&$d['web']['MES']===$p[7]){
                $d['web']['TIPUS_DESC']=$p[0];$d['web']['VALID_DESC']=$p[1];$d['web']['A_PAGAR']=$p[2];$this->affected=1;
            }
        }elseif(str_starts_with($s,'INSERT INTO uc020b_web_projection_receipt')){
            $this->write();if($d['receipt']!==null)throw new LogicException('Duplicate receipt');
            preg_match('/\(([^)]+)\) VALUES/',$s,$match);
            $d['receipt']=array_combine(array_map('trim',explode(',',$match[1])),$p);$this->affected=1;
        }elseif(str_starts_with($s,'INSERT INTO notification_outbox')){
            $this->write();if(isset($d['outbox'][$p[1]]))throw new LogicException('Duplicate outbox');
            $d['outbox'][$p[1]]=array_combine(['UUID_NOTIFICATION','IDEMPOTENCY_KEY','TEMPLATE_CODE',
                'TEMPLATE_VERSION','RECIPIENT_TYPE','RECIPIENT_HASH','PAYLOAD_JSON','UUID_FACTURA',
                'UUID_PAYMENT','CORRELATION_ID'],$p)+['STATUS'=>'PENDING'];$this->affected=1;
        }else{throw new LogicException('Unmodeled query: '.$s);}
        return true;
    }
    private function write():void{
        if(!$this->db->active)throw new LogicException('Mutation outside transaction');
        ++$this->db->writes;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if($this->fault('fetchAll'))throw new PDOException('Synthetic rows failure');return $this->rows;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if($this->fault('fetch'))throw new PDOException('Synthetic row failure');return $this->rows[0]??false;
    }
    public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?array_values($this->rows[0])[$column]:false;}
    public function rowCount():int{return $this->affected;}
    public function errorCode():?string{return '00000';}
    public function errorInfo():array{return ['00000',null,null];}
    public function closeCursor():bool{return true;}
}
