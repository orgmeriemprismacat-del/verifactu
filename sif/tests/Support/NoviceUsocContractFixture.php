<?php
declare(strict_types=1);

/** Synthetic IO only; the real contract reader and funded validator execute. */
final class NoviceUsocContractDb extends PDO
{
    public array $novice; public array $decisions; public array $people; public array $receipts;
    public array $apOperations=[]; public array $apValidations=[]; public array $apLines=[]; public array $apPeople=[];
    public array $financing=[];
    public bool $tx=true; public string $sqlstate='00000'; public int $reads=0; public int $writes=0;
    public function __construct(string $route)
    {
        $this->novice=['UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111','SOURCE_TYPE'=>'CURS',
            'SOURCE_ID'=>'712','PRODUCT_CODE'=>'JASOM','PRODUCT_EDITION'=>'2026/NOV','NET_AMOUNT'=>'80.00'];
        $approved=in_array($route,['AFFILIATE','FUNDED'],true); $type=match($route){'ORDINARY'=>0,'AP'=>1,default=>4};
        $request='22222222-2222-4222-8222-222222222222';
        $this->decisions=[['ID_INSC'=>712,'STATE'=>'COMMITTED','DESIRED_VALID_DESC'=>$approved?1:2,
            'LEGACY_AFTER_VALID_DESC'=>$approved?1:2,'ACTOR_ID'=>'secretary','REQUEST_ID'=>$request,
            'LEGACY_STATE_HASH'=>hash('sha256',json_encode(['ID'=>712,'TIPUS_DESC'=>$type,'VALID_DESC'=>$approved?1:2],JSON_THROW_ON_ERROR))]];
        $this->people=[['PARTY_KEY'=>'person:student','NIF_CIF'=>'12345678Z','SUBJECT_PARTY_KEY'=>'person:student','STATUS'=>'VALIDATED']];
        $net=match($route){'ORDINARY'=>'100.00','AP'=>'90.00','FUNDED'=>'10.00',default=>'80.00'};
        $snapshot=['inscription'=>['ID'=>712,'IDPAG'=>500,'ANY'=>2026,'MES'=>'NOV','CURS'=>'JASOM',
            'NOM'=>'Joana','COGNOMS'=>'Prova','DNI'=>'12.345.678-Z','A_PAGAR'=>$net],
            'course'=>['NOM_CURS'=>'JASOM prova','ID_PREU'=>7],
            'payment'=>['idpag'=>500,'amount'=>$net,'contract_total'=>$net],
            'operation'=>['uuid'=>'33333333-3333-4333-8333-333333333333','line_uuid'=>'44444444-4444-4444-8444-444444444444']];
        if($route!=='AP')$snapshot['inscription']+=['TIPUS_DESC'=>$type,'VALID_DESC'=>$approved?1:2];
        if($route==='ORDINARY'){
            $snapshot['uc019_denied_ordinary_price']=['origin'=>'DENIED_USOC_ORDINARY',
                'price_rule_version'=>'UC019_DENIED_ORDINARY_FROZEN_V1','request_id'=>$request,
                'id_insc'=>712,'idpag'=>500,'price_id'=>7,'base_amount'=>'100.00','discount_amount'=>'0.00',
                'net_amount'=>'100.00','entity_amount'=>'0.00'];
        }elseif($route==='AP'){
            $snapshot['discount']=['origin'=>'ALUMNE_PRISMA','mode'=>'FIXED_PRICE','base'=>'100.00','amount'=>'10.00',
                'rule_version'=>'UC019_DENIED_AP_FROZEN_V1','validation_uuid'=>'55555555-5555-4555-8555-555555555555',
                'text'=>'Descompte Alumne PrisMa','internal_reason'=>'discount_validation:55555555-5555-4555-8555-555555555555'];
            $price=['gross_amount'=>'100.00','discount_amount'=>'10.00','net_amount'=>'90.00','course_title'=>'JASOM prova',
                'price_rule_version'=>'UC019_DENIED_AP_FROZEN_V1','price_source'=>['id_preu'=>7,'request_id'=>$request],
                'tax_snapshot'=>['regime'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00']];
            $this->apOperations=[['UUID_OPERATION'=>$snapshot['operation']['uuid'],'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'712',
                'PRODUCT_CODE'=>'JASOM','PRODUCT_EDITION'=>'2026/NOV','CURRENCY'=>'EUR','IDEMPOTENCY_KEY'=>'UC020|ALUMNE_PRISMA|INSCRIPCIO:712',
                'NET_AMOUNT'=>'90.00','GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'10.00','PRICE_SNAPSHOT_JSON'=>json_encode($price)]];
            $rule=['decision'=>'ELIGIBLE','reason'=>'USOC_DENIAL_OFFER_AT_DECISION_TIME','rule_version'=>'UC019_DENIED_AP_FROZEN_V1',
                'evidence'=>['source_type'=>'USOC_DENIAL_OFFER','source_id'=>712,'request_id'=>$request]];
            $this->apValidations=[['UUID_VALIDATION'=>$snapshot['discount']['validation_uuid'],'UUID_OPERATION'=>$snapshot['operation']['uuid'],
                'DISCOUNT_TYPE'=>'ALUMNE_PRISMA','STATUS'=>'VALIDATED','RULE_VERSION'=>'UC019_DENIED_AP_FROZEN_V1',
                'RESULT_DISCOUNT_AMOUNT'=>'10.00','SUBJECT_PARTY_KEY'=>'person:student','RULE_SNAPSHOT_JSON'=>json_encode($rule)]];
            $this->apLines=[['UUID_LINE'=>$snapshot['operation']['line_uuid'],'UUID_OPERATION'=>$snapshot['operation']['uuid'],
                'PARTICIPANT_PARTY_KEY'=>'person:student','PRODUCT_CODE'=>'JASOM','PRODUCT_EDITION'=>'2026/NOV',
                'NET_AMOUNT'=>'90.00','PRICE_RULE_VERSION'=>'UC019_DENIED_AP_FROZEN_V1']];
            $this->apPeople=[['PARTY_KEY'=>'person:student','NIF_CIF'=>'12345678Z']];
        }elseif($route==='AFFILIATE'){
            $snapshot['inscription']+=['USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT','IMPORT_BASE'=>'100.00','DESC_IMPORT'=>'20.00'];
            $snapshot['discount']=['origin'=>'AFILIACIO_USOC','mode'=>'AMOUNT','base'=>'100.00','amount'=>'20.00',
                'text'=>'Descompte per afiliació USOC','internal_reason'=>'Classificació comercial acreditada en la inscripció'];
        }elseif($route==='FUNDED'){
            $snapshot['inscription']['USOC_PAYMENT_MODEL']='ENTITY_FINANCING';
            unset($snapshot['payment']['contract_total']);
            $snapshot['usoc_checkout_model']='ENTITY_FINANCING';
            $terms=['contract_ref'=>'USOC-CONTRACT-2026','approval_ref'=>'descomptes:77|approved','price_id'=>7,
                'base_amount'=>'100.00','discount_amount'=>'20.00','contract_amount'=>'80.00','student_amount'=>'10.00','entity_amount'=>'70.00'];
            $snapshot['usoc_approved_terms']=['source'=>'WEB_USOC_CONTRACT']+$terms;
            $snapshot['usoc']=$terms+['tipus_desc'=>4,'valid_desc'=>1];
        }else throw new RuntimeException('Unknown fixture route');
        $this->receipts=[['UUID_PAYMENT'=>'66666666-6666-4666-8666-666666666666','UUID_FACTURA'=>'77777777-7777-4777-8777-777777777777',
            'UUID_INTENT'=>'88888888-8888-4888-8888-888888888888','IMPORT'=>$net,'IMPORT_ASSIGNAT'=>$net,'DS_ORDER'=>'123400000001',
            'PAYMENT_IDPAG'=>500,'IDPAG'=>500,'SOURCE_TYPE'=>$route==='FUNDED'?'USOC_ALUMNE':'CURS','SOURCE_ID'=>'712',
            'CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>$net,'SNAPSHOT_JSON'=>json_encode($snapshot)]];
        if($route==='FUNDED')$this->financing=[['UUID_CASE'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','ID_INSC'=>712,'IDPAG'=>500,
            'UUID_STUDENT_INVOICE'=>$this->receipts[0]['UUID_FACTURA'],'UUID_ENTITY_INVOICE'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            'STUDENT_AMOUNT'=>'10.00','ENTITY_AMOUNT'=>'70.00','STUDENT_PAYMENT_STATUS'=>'PAID','ENTITY_PAYMENT_STATUS'=>'PAID','STATUS'=>'FINANCING_RECONCILED']];
    }
    public function inTransaction():bool{return $this->tx;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {return new NoviceUsocContractStmt($this,preg_replace('/\s+/',' ',trim($query)));}
    public function snapshot(Closure $change,int $index=0):void
    {$s=json_decode($this->receipts[$index]['SNAPSHOT_JSON'],true);$change($s);$this->receipts[$index]['SNAPSHOT_JSON']=json_encode($s);}
}
final class NoviceUsocContractStmt extends PDOStatement
{
    private array $rows=[];
    public function __construct(private NoviceUsocContractDb $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        if(!str_starts_with($this->sql,'SELECT ')){$this->db->writes++;throw new RuntimeException('Unexpected mutation');}
        ++$this->db->reads;
        if(str_contains($this->sql,'FROM usoc_validation_decision')){
            if($params!==[712])throw new RuntimeException('Decision source mismatch');
            $this->rows=$this->db->decisions;
        }elseif(str_contains($this->sql,'FROM usoc_financing_case'))$this->rows=$this->db->financing;
        elseif(str_contains($this->sql,'FROM commercial_operation_party p JOIN discount_validation')){
            if($params!==[$this->db->novice['UUID_OPERATION']])throw new RuntimeException('Novice source mismatch');
            $this->rows=$this->db->people;
        }elseif(str_contains($this->sql,'FROM payment_transaction pt')){
            foreach(["pt.ESTAT='CONFIRMED'","pt.TIPUS_MOVIMENT='CHARGE'",'BINARY i.DS_ORDER=BINARY pt.DS_ORDER',"rel.SOURCE_TYPE='INSCRIPCIO'","entity_rel.RELATION_TYPE='USOC_ENTITY'",'FOR UPDATE'] as $guard)
                if(!str_contains($this->sql,$guard))throw new RuntimeException('Receipt selection lost '.$guard);
            $this->rows=$this->db->receipts;
        }elseif(str_contains($this->sql,'FROM commercial_operation_line'))$this->rows=$this->db->apLines;
        elseif(str_contains($this->sql,'FROM commercial_operation_party'))$this->rows=$this->db->apPeople;
        elseif(str_contains($this->sql,'FROM commercial_operation'))$this->rows=$this->db->apOperations;
        elseif(str_contains($this->sql,'FROM discount_validation'))$this->rows=$this->db->apValidations;
        else throw new RuntimeException('Unexpected query '.$this->sql);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function errorCode():?string{return $this->db->sqlstate;}
}
