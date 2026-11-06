<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Closed CHECK transitions approved by EXEC20, in isolated laboratories only.
 * All inspection is SELECT-only. No grants, fiscal services or second ledger.
 * Mixed UC090 files delegate their other effects to StructureRemainingPrefixGuard.
 */
final class StructureCheckTransitionGuard
{
    public function __construct(private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    private const BASELINE_SHA = 'c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5';
    private const WITHDRAWN_CREATE = '2026_10_12_000012_add_withdrawn_course_debt_authorization.sql';
    private const WITHDRAWN_EXTEND = '2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql';
    private const GRANT_CREATE = '2026_10_27_000095_uc090_commercial_authorities.sql';
    private const CAPACITY = '2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
    private const CAPACITY_SHA = 'e40fe65af1e689937f9ccf2dd93c77e8c92b82680276163fe5b6937564de7089';
    private const SOURCES = [
        self::WITHDRAWN_EXTEND => '68e87360efb93afb4cd0b0468095fe760f300753a95c370a20fc9abca61d1a9c',
        '2026_10_27_000104_uc090_refund_review_grant.sql' => '728f6427c02e909ea232ed52f7fc658f43b3fe3c1b9a8c430617f9abd143fe0f',
        '2026_10_28_000105_uc090_notification_recovery_grant.sql' => '60cd8b7c41562a66c9e05ef4c962cbebd7c8fbf89aabb33ce7c8c10b6b0ec9ef',
        '2026_10_28_000107_uc090_family_fiscal_allocation.sql' => '03a448e704be0401eb2a4f0c143d18cf6925ff64f3aaf030754cc367689fded2',
        '2026_10_28_000111_uc090_family_credit_settlement.sql' => '8635c5a7b0ad18db08a712ac215c88adfbf5f96c957841eda81f64cf94df5dd9',
        '2026_10_28_000112_uc090_family_refund_attestation.sql' => 'ee865d2b80883137a27e40de109d75b64531484ea115ff71b0d76f1acc40da3e',
        '2026_10_28_000113_uc090_family_notification_contact.sql' => '827c96d10c3ddca98346ed0ee3525eeb7879a1470b74301b1630d6618c4e71ff',
        '2026_10_28_000114_uc090_family_notification_reconciliation.sql' => '6f4a53debc3b918d5ceffa26b1fb36b376efd0c69a41051e407b39ab52785943',
    ];
    /** Latest producer comes from the canonical ledger, never the selection. */
    private const GRANT_PRODUCERS = [67=>7,76=>7,78=>8,80=>11,84=>12,85=>13,86=>14,87=>15];
    private const GRANT_ACTIONS = [
        'UC090_APPROVE_POSTPAY','UC090_AUTHORIZE_PRICE','UC090_ATTACH_PROOF',
        'UC090_REVIEW_PROOF','UC090_AUTHORIZE_PAYER','UC090_SETTLE_CREDIT',
        'UC090_SETTLE_REFUND','UC090_RECONCILE_NOTIFICATION',
        'UC090_AUTHORIZE_FAMILY_FISCAL','UC090_EXECUTE_FAMILY_FISCAL',
        'UC090_SETTLE_FAMILY_PAYER','UC090_SETTLE_FAMILY_CREDIT',
        'UC090_SETTLE_FAMILY_REFUND','UC090_NOTIFY_FAMILY_PAYER',
        'UC090_RECONCILE_FAMILY_NOTIFICATION',
    ];
    private const WITHDRAWN_BASE_STATES = ['PREPARED_NOT_PAYABLE','CANCELLED','REVIEW_REQUIRED'];
    private const WITHDRAWN_FINAL_STATES = ['PREPARED_NOT_PAYABLE','LINK_ISSUED','REDSYS_PENDING','SETTLED','CANCELLED','REVIEW_REQUIRED'];
    private const OLD_GENERATED = "(case when (`STATE` = _utf8mb4'PREPARED_NOT_PAYABLE') then `ID_INSC` else NULL end)";
    private const NEW_GENERATED = "(case when (`STATE` in (_utf8mb4'PREPARED_NOT_PAYABLE',_utf8mb4'LINK_ISSUED',_utf8mb4'REDSYS_PENDING')) then `ID_INSC` else NULL end)";

    public static function supports(string $name): bool { return isset(self::SOURCES[$name]); }

    public function executionSql(\PDO $db,string $file,array $selected=[]): string
    {
        $actions=$this->actions($db,$file,$selected,false);
        return $actions===[]?'DO 0':implode("\n\n",$actions);
    }

    /** Every returned statement is atomic. No DROP-only fragment can escape. */
    public function executionStatements(\PDO $db,string $file,array $selected=[]): array
    { return $this->actions($db,$file,$selected,true); }

    /** UC090 postflight checks only this component of a mixed canonical file. */
    public function assertAfter(\PDO $db,string $file,array $selected=[]): void
    {
        $name=basename($file);$this->source($file,self::SOURCES[$name]??'');
        $context=$this->context($db,$selected);$step=$this->step($context,$name);
        if ($name===self::WITHDRAWN_EXTEND) {
            $state=$this->withdrawn($db,$context);
            $this->need($state['profile']==='FINAL','withdrawn successor is not complete');
            return;
        }
        $state=$this->grant($db,$context);
        $this->need($state['present']===true && $state['action_count']>=self::GRANT_PRODUCERS[$step],
            'UC090 successor CHECK is not complete');
    }

    /** Complete source37 postflight, including only ledger-qualified source38. */
    public function assertWithdrawnReplay(\PDO $db,array $selected): void
    {
        $context=$this->context($db,$selected);
        $this->need(count($selected)>=38,'withdrawn extension is outside selected prefix');
        $state=$this->withdrawn($db,$context);
        $this->need($state['present']===true,'withdrawn predecessor table is absent');
    }

    /** Shared by CREATE67 and capacity89; strict full physical/data contract. */
    public function assertUc090ReviewerTable(\PDO $db,array $selected): array
    { return $this->grant($db,$this->context($db,$selected)); }

    /** Closed physical profile only; caller must qualify the ordinary89 ledger. */
    public function assertUc090CapacityPredecessorOrSuccessor(\PDO $db): array
    { return $this->reviewerPhysical($db,[30,64],[15],false); }

    /** Closed physical postflight; never returns SQL or authorizes a transition. */
    public function assertUc090CapacitySuccessor(\PDO $db): array
    { return $this->reviewerPhysical($db,[64],[15],false); }

    /** Public literals support capacity tests without inventing another policy. */
    public static function reviewerActionCodes(): array { return self::GRANT_ACTIONS; }

    private function actions(\PDO $db,string $file,array $selected,bool $forExecution): array
    {
        $name=basename($file);
        $this->need(self::supports($name),'unsupported immutable CHECK transition');
        $source=$this->source($file,self::SOURCES[$name]);
        $context=$this->context($db,$selected);$step=$this->step($context,$name);
        if ($name===self::WITHDRAWN_EXTEND) {
            $state=$this->withdrawn($db,$context);
            $this->need(!$forExecution || $state['present'],'execution requires physical predecessor37');
            if ($state['profile']==='FINAL') return [];
            $this->need($context['registered']<38,'registered38 has incomplete physical contract');
            if ($forExecution) $this->need($context['registered']===37,'withdrawn CHECK execution is not the first pending canonical file');
            $result=[];
            if (!$state['extended']) $result[]=$this->lines($source,4,13);
            $result[]=$this->withdrawnAtomicAlter();
            return $result;
        }
        $state=$this->grant($db,$context);
        $this->need(!$forExecution || $state['present'],'execution requires physical UC090 reviewer table');
        $target=self::GRANT_PRODUCERS[$step];
        // source76 repeats source67 verbatim: qualify, never DROP redundantly.
        if ($step===76 || ($state['present'] && $state['action_count']>=$target)) return [];
        $this->need($context['registered']<$step,'registered UC090 CHECK producer is physically incomplete');
        if ($forExecution) $this->need($context['registered']+1===$step,'CHECK execution is not the first pending canonical file');
        return [$this->grantAtomicAlter($target)];
    }

    private function withdrawnAtomicAlter(): string
    {
        return "ALTER TABLE withdrawn_course_debt_authorization\n"
            ."  DROP CHECK chk_withdrawn_auth_state,\n"
            ."  ADD CONSTRAINT chk_withdrawn_auth_state CHECK (STATE IN ('PREPARED_NOT_PAYABLE','LINK_ISSUED','REDSYS_PENDING','SETTLED','CANCELLED','REVIEW_REQUIRED')),\n"
            ."  MODIFY COLUMN ACTIVE_ID_INSC BIGINT GENERATED ALWAYS AS (\n"
            ."    CASE WHEN STATE IN ('PREPARED_NOT_PAYABLE','LINK_ISSUED','REDSYS_PENDING') THEN ID_INSC ELSE NULL END\n"
            ."  ) STORED;";
    }

    private function grantAtomicAlter(int $count): string
    {
        $values=implode(',',array_map(static fn(string $x):string=>"'$x'",array_slice(self::GRANT_ACTIONS,0,$count)));
        return "ALTER TABLE uc090_postpayment_reviewer_grant\n  DROP CHECK chk_uc090_review_action,\n"
            ."  ADD CONSTRAINT chk_uc090_review_action CHECK (ACTION_CODE IN ($values));";
    }

    /**
     * Source37 base, source38 first additive ALTER, or complete atomic successor.
     * A six-state CHECK with old generated expression is never silently adopted.
     */
    private function withdrawn(\PDO $db,array $context): array
    {
        $this->source($this->migration(self::WITHDRAWN_CREATE),'1074b0d1384f557ac36f01fc990f3026c82bcb4c2fc707370ebfc56e186ae3b2');
        $this->source($this->migration(self::WITHDRAWN_EXTEND),self::SOURCES[self::WITHDRAWN_EXTEND]);
        $table='withdrawn_course_debt_authorization';$present=$this->table($db,$table,true);
        $this->need(count($context['selected'])>=38,'source38 is not selected');
        if (!$present) {
            $this->need($context['registered']<37,'registered withdrawn predecessor table is absent');
            $this->noTriggers($db,[$table]);
            $this->constraintNames($db,$table,['chk_withdrawn_auth_amount','chk_withdrawn_auth_state','fk_withdrawn_auth_invoice'],false);
            return ['present'=>false,'extended'=>false,'profile'=>'FORECAST'];
        }
        $this->need($context['registered']>=36,'unregistered future withdrawn table requires review');
        $this->noTriggers($db,[$table]);
        $columns=$this->columns($db,$table);
        $extended=isset($columns['LINK_TOKEN_SHA256']);
        $base=[
            'UUID_AUTH'=>['char(36)','NO'], 'ID_INSC'=>['bigint','NO'], 'IDPAG'=>['int','NO'],
            'UUID_FACTURA'=>['char(36)','NO'], 'AMOUNT'=>['decimal(12,2)','NO'],
            'SNAPSHOT_SHA256'=>['char(64)','NO',null,'','','ascii_bin','ascii'],
            'STATE'=>['varchar(40)','NO','PREPARED_NOT_PAYABLE'], 'ACTOR_ID'=>['varchar(120)','NO'],
            'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
            'UPDATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED on update CURRENT_TIMESTAMP(6)'],
            'ACTIVE_ID_INSC'=>['bigint','YES',null,'STORED GENERATED'],
        ];
        $extensions=[
            'LINK_TOKEN_SHA256'=>['char(64)','YES',null,'','','ascii_bin','ascii'],
            'LINK_EXPIRES_AT'=>['datetime(6)','YES'], 'UUID_INTENT'=>['char(36)','YES'],
            'DS_ORDER'=>['varchar(40)','YES'],
            'BILLING_SNAPSHOT_HASH'=>['char(64)','YES',null,'','','ascii_bin','ascii'],
            'PAYER_SNAPSHOT_JSON'=>['json','YES'],
        ];
        $expected=$extended?$base+$extensions:$base;
        $this->need(array_keys($columns)===array_keys($expected),'withdrawn column set/order differs');
        $checks=$this->checks($db,$table);
        $this->need(array_keys($checks)===['chk_withdrawn_auth_amount','chk_withdrawn_auth_state'],'withdrawn CHECK set differs');
        $this->need($this->expression($checks['chk_withdrawn_auth_amount'],'(`AMOUNT` > 0)'),'withdrawn amount CHECK differs');
        $old=$this->expression($checks['chk_withdrawn_auth_state'],$this->inExpression('STATE',self::WITHDRAWN_BASE_STATES));
        $new=$this->expression($checks['chk_withdrawn_auth_state'],$this->inExpression('STATE',self::WITHDRAWN_FINAL_STATES));
        $this->need($old||$new,'withdrawn CHECK clause is absent or divergent');
        if ($context['registered']>=38) $this->need($new&&$extended,'registered withdrawn successor is incomplete');
        if ($extended||$new) $this->need($context['registered']>=37,'future withdrawn extension has no canonical predecessor');
        $this->need(!$new||$extended,'withdrawn CHECK widened before exact nullable columns');
        $base['ACTIVE_ID_INSC'][4]=$new?self::NEW_GENERATED:self::OLD_GENERATED;
        $expected=$extended?$base+$extensions:$base;
        $ordinal=0;foreach($expected as $field=>$definition) $this->column($columns[$field],$field,++$ordinal,...$definition);
        $indexes=[
            'PRIMARY'=>[true,['UUID_AUTH']], 'idx_withdrawn_auth_invoice'=>[false,['UUID_FACTURA','STATE']],
            'idx_withdrawn_auth_legacy'=>[false,['ID_INSC','IDPAG']], 'uq_withdrawn_active_origin'=>[true,['ACTIVE_ID_INSC']],
        ];
        if ($extended) $indexes += [
            'uq_withdrawn_link_token'=>[true,['LINK_TOKEN_SHA256']], 'uq_withdrawn_intent'=>[true,['UUID_INTENT']],
            'uq_withdrawn_order'=>[true,['DS_ORDER']],
        ];
        $this->assertIndexes($db,$table,$indexes);
        $this->foreign($db,$table,'fk_withdrawn_auth_invoice','UUID_FACTURA','factura','UUID_FACTURA');
        $this->zero($db,"SELECT COUNT(*) FROM `$table` WHERE NOT (AMOUNT>0)",'withdrawn amount divergence');
        $predicate=$this->inPredicate('STATE',$new?self::WITHDRAWN_FINAL_STATES:self::WITHDRAWN_BASE_STATES);
        $this->zero($db,"SELECT COUNT(*) FROM `$table` WHERE NOT ($predicate)",'withdrawn state divergence');
        $this->zero($db,"SELECT COUNT(*) FROM (SELECT ID_INSC FROM `$table` WHERE STATE IN ('PREPARED_NOT_PAYABLE','LINK_ISSUED','REDSYS_PENDING') GROUP BY ID_INSC HAVING COUNT(*)>1) d",'prospective active inscription collision');
        if($extended) foreach(['LINK_TOKEN_SHA256','UUID_INTENT','DS_ORDER'] as $field)
            $this->zero($db,"SELECT COUNT(*) FROM (SELECT `$field` FROM `$table` WHERE `$field` IS NOT NULL GROUP BY `$field` HAVING COUNT(*)>1) d",'prospective withdrawn unique collision');
        $this->constraintNames($db,$table,['chk_withdrawn_auth_amount','chk_withdrawn_auth_state','fk_withdrawn_auth_invoice'],true);
        return ['present'=>true,'extended'=>$extended,'profile'=>$new?'FINAL':($extended?'ADDITIVE_PREFIX':'BASE')];
    }

    private function grant(\PDO $db,array $context): array
    {
        $this->need(count($context['selected'])>=67,'UC090 reviewer producer67 is not selected');
        $registered=$context['registered'];$latest=7;
        foreach(self::GRANT_PRODUCERS as $step=>$size)if($step<=$registered)$latest=$size;
        $allowed=[$latest];
        if(isset(self::GRANT_PRODUCERS[$registered+1]))$allowed[]=self::GRANT_PRODUCERS[$registered+1];
        $state=$this->reviewerPhysical($db,[30,64],$allowed,true);
        if(!$state['present']) $this->need($registered<67,'registered UC090 reviewer table is absent');
        else {
            $this->need($registered>=66,'unregistered future UC090 reviewer table requires review');
            if($state['action_width']===64) $this->need(count($context['selected'])>=89&&$registered>=88,'UC090 capacity successor is premature');
            if($registered>=89) $this->need($state['action_width']===64,'registered capacity89 is incomplete');
        }
        return $state+['registered_prefix_count'=>$registered];
    }

    /** One full physical/data policy; only closed callers choose its profiles. */
    private function reviewerPhysical(\PDO $db,array $allowedWidths,array $allowedCounts,bool $allowAbsent): array
    {
        $this->source($this->migration(self::GRANT_CREATE),'cff14eed7fd3ce8bd202b4e51e5ae727fb1b7f73bd5dc8859ae63462bf4c2054');
        $table='uc090_postpayment_reviewer_grant';$present=$this->table($db,$table,true);
        $this->noTriggers($db,[$table]);
        if(!$present) {
            $this->need($allowAbsent,'UC090 reviewer capacity table is absent');
            $this->constraintNames($db,$table,['chk_uc090_review_action','fk_uc090_review_request'],false);
            return ['present'=>false,'action_width'=>30,'action_count'=>0];
        }
        $columns=$this->columns($db,$table);
        $this->need(isset($columns['ACTION_CODE']),'UC090 ACTION_CODE absent');
        $width=match($columns['ACTION_CODE']['COLUMN_TYPE']) {'varchar(30)'=>30,'varchar(64)'=>64,default=>0};
        $this->need(in_array($width,$allowedWidths,true),'UC090 ACTION_CODE capacity diverges');
        $expected=[
            'REQUEST_ID'=>['char(36)','NO'], 'ACTOR_ID'=>['varchar(100)','NO'],
            'ACTION_CODE'=>['varchar('.$width.')','NO'], 'GRANTED_BY'=>['varchar(100)','NO'],
            'EXPIRES_AT'=>['datetime','NO'], 'REVOKED_AT'=>['datetime','YES'],
            'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
        ];
        $this->need(array_keys($columns)===array_keys($expected),'UC090 reviewer column set/order differs');
        $ordinal=0;foreach($expected as $field=>$definition)$this->column($columns[$field],$field,++$ordinal,...$definition);
        $this->assertIndexes($db,$table,[
            'PRIMARY'=>[true,['REQUEST_ID','ACTOR_ID','ACTION_CODE']],
            'idx_uc090_review_expiry'=>[false,['EXPIRES_AT','REVOKED_AT']],
        ]);
        $this->foreign($db,$table,'fk_uc090_review_request','REQUEST_ID','uc090_postpayment_request','REQUEST_ID');
        $checks=$this->checks($db,$table);
        $this->need(array_keys($checks)===['chk_uc090_review_action'],'UC090 reviewer CHECK set differs');
        $count=0;
        foreach(array_unique(array_values(self::GRANT_PRODUCERS)) as $size)
            if($this->expression($checks['chk_uc090_review_action'],$this->inExpression('ACTION_CODE',array_slice(self::GRANT_ACTIONS,0,$size))))$count=$size;
        $this->need($count!==0,'UC090 CHECK is absent or divergent');
        $this->need(in_array($count,$allowedCounts,true),'UC090 CHECK has no registered or first-pending producer');
        $predicate=$this->inPredicate('ACTION_CODE',array_slice(self::GRANT_ACTIONS,0,$count));
        $this->zero($db,"SELECT COUNT(*) FROM `$table` WHERE NOT ($predicate)",'UC090 existing action row divergence');
        $this->constraintNames($db,$table,['chk_uc090_review_action','fk_uc090_review_request'],true);
        return ['present'=>true,'action_width'=>$width,'action_count'=>$count];
    }

    /** Immutable original88 plus exactly the additive capacity89; no hash grafts. */
    private function context(\PDO $db,array $selected): array
    {
        $path=dirname(__DIR__,3).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json';
        $raw=$this->source($path,self::BASELINE_SHA);$plan=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        $pending=array_column($plan['files'],'migration_file');
        $this->need(count($pending)===88,'original CHECK baseline count differs');
        $capacity=is_file($this->migration(self::CAPACITY));
        if($capacity){$this->source($this->migration(self::CAPACITY),self::CAPACITY_SHA);$pending[]=self::CAPACITY;}
        $baselineExtension='2026_10_30_000002_reconcile_registered_baseline_checks.sql';
        $baselinePath=$this->migration($baselineExtension);$hasBaseline=is_file($baselinePath);
        if($hasBaseline){$this->need($capacity,'baseline reconciliation requires prior capacity extension');
            $this->source($baselinePath,'56b70f3d9160944dfb18a65951ea32d6ffb3308057ce27a2f6d5f3a35e356987');$pending[]=$baselineExtension;}
        $this->need(array_is_list($selected)&&count($selected)>=38&&count($selected)<=count($pending)
            &&$selected===array_slice($pending,0,count($selected)),'CHECK selection is not an exact original bounded prefix');
        $identity=$this->rows($db,'SELECT DATABASE() AS CHECK_LAB_SCHEMA,VERSION() AS CHECK_LAB_VERSION');
        $this->need(count($identity)===1&&array_keys($identity[0])===['CHECK_LAB_SCHEMA','CHECK_LAB_VERSION']
            &&is_string($identity[0]['CHECK_LAB_SCHEMA'])
            &&(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$identity[0]['CHECK_LAB_SCHEMA'])===1
                || $this->devTransitionAuthority?->permitsSchema($identity[0]['CHECK_LAB_SCHEMA']) === true)
            &&$identity[0]['CHECK_LAB_VERSION']==='8.0.40','CHECK transitions require isolated MySQL8.0.40 laboratory');
        $canonical=[];$files=glob(dirname(__DIR__,2).'/database/migrations/*.sql')?:[];sort($files,SORT_STRING);
        foreach($files as $file){$this->need(!is_link($file),'canonical CHECK source is symlinked');$hash=hash_file('sha256',$file);
            $this->need(is_string($hash),'canonical CHECK source unreadable');$canonical[basename($file)]=$hash;}
        $hold=HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION;
        if (isset($canonical[$hold])) {
            $this->need($canonical[$hold]===HistoricalInvoiceCoexistenceHoldMigrationGuard::SOURCE_SHA256,
                'recognized C43 successor source changed');
            unset($canonical[$hold]);
        }
        $this->need(count($canonical)===(146+($capacity?1:0)+($hasBaseline?1:0)),'canonical CHECK source inventory differs');
        foreach($plan['files'] as $item)$this->need(($canonical[$item['migration_file']]??null)===$item['sha256'],'original CHECK source changed');
        $baseline=array_diff_key($canonical,array_flip($pending));$this->need(count($baseline)===58,'CHECK ledger baseline differs');
        $rows=$this->rows($db,'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE');$applied=[];
        foreach($rows as $row){$this->need(array_keys($row)===['MIGRATION_FILE','SHA256']&&is_string($row['MIGRATION_FILE'])
            &&!isset($applied[$row['MIGRATION_FILE']])
                && (($canonical[$row['MIGRATION_FILE']]??null)===$row['SHA256']
                    || ($row['MIGRATION_FILE']===HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION
                        && $row['SHA256']===HistoricalInvoiceCoexistenceHoldMigrationGuard::SOURCE_SHA256)), 'CHECK ledger row/hash diverges');
            $applied[$row['MIGRATION_FILE']]=$row['SHA256'];}
        $applied=(new HistoricalInvoiceCoexistenceHoldMigrationGuard())->historicalPrefixLedger($db,$canonical,$applied);
        foreach($baseline as $name=>$hash)$this->need(($applied[$name]??null)===$hash,'original CHECK baseline record absent');
        $registered=0;foreach($selected as $name){if(!isset($applied[$name]))break;++$registered;}
        $this->need(count($applied)===58+$registered,'CHECK ledger is not a contiguous selected prefix');
        return ['selected'=>$selected,'pending'=>$pending,'registered'=>$registered];
    }

    private function step(array $context,string $name): int
    {
        $position=array_search($name,$context['selected'],true);
        $this->need(is_int($position),'CHECK source is outside selection');return $position+1;
    }

    private function table(\PDO $db,string $table,bool $optional=false): bool
    {
        $rows=$this->rows($db,'SELECT TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT
            FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
        if($optional&&$rows===[])return false;
        $this->need($rows===[['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci','CREATE_OPTIONS'=>'','TABLE_COMMENT'=>'']],
            'CHECK table engine/collation/options differ: '.$table);return true;
    }

    private function columns(\PDO $db,string $table): array
    {
        $result=[];
        foreach($this->rows($db,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
            GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT,ORDINAL_POSITION
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$table]) as $row){
            $this->need(is_string($row['COLUMN_NAME']??null)&&!isset($result[$row['COLUMN_NAME']]),'duplicate or unknown CHECK column metadata');
            $result[$row['COLUMN_NAME']]=$row;
        }return $result;
    }

    private function column(array $row,string $name,int $ordinal,string $type,string $nullable,
        ?string $default=null,string $extra='',string $expression='',string $collation='utf8mb4_unicode_ci',string $charset='utf8mb4'): void
    {
        $text=str_starts_with($type,'char(')||str_starts_with($type,'varchar(');
        $this->need(array_keys($row)===['COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','EXTRA','GENERATION_EXPRESSION',
            'CHARACTER_SET_NAME','COLLATION_NAME','COLUMN_COMMENT','ORDINAL_POSITION']&&$row['COLUMN_NAME']===$name
            &&$row['COLUMN_TYPE']===$type&&$row['IS_NULLABLE']===$nullable&&$row['ORDINAL_POSITION']===$ordinal
            &&($row['COLUMN_DEFAULT']===$default||($default==='CURRENT_TIMESTAMP(6)'&&$row['COLUMN_DEFAULT']==='current_timestamp(6)'))
            &&strtolower($row['EXTRA'])===strtolower($extra)&&$this->expression($row['GENERATION_EXPRESSION'],$expression)
            &&$row['CHARACTER_SET_NAME']===($text?$charset:null)&&$row['COLLATION_NAME']===($text?$collation:null)&&$row['COLUMN_COMMENT']==='',
            'CHECK column definition differs: '.$name);
    }

    private function assertIndexes(\PDO $db,string $table,array $specs): void
    {
        $actual=[];
        foreach($this->rows($db,'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,
            INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$table]) as $row)$actual[$row['INDEX_NAME']][]=$row;
        $wanted=[];
        foreach($specs as $name=>[$unique,$fields])foreach($fields as $i=>$field)$wanted[$name][]=[
            'INDEX_NAME'=>$name,'NON_UNIQUE'=>$unique?0:1,'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$field,'SUB_PART'=>null,
            'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null];
        ksort($actual);ksort($wanted);$this->need($actual===$wanted,'CHECK table index set/definition differs: '.$table);
    }

    private function foreign(\PDO $db,string $table,string $name,string $child,string $parent,string $field): void
    {
        $actual=$this->rows($db,'SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,
            k.POSITION_IN_UNIQUE_CONSTRAINT,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
            (k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE,r.MATCH_OPTION
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION',[$table]);
        $this->need($actual===[['CONSTRAINT_NAME'=>$name,'COLUMN_NAME'=>$child,'ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,
            'REFERENCED_TABLE_NAME'=>$parent,'REFERENCED_COLUMN_NAME'=>$field,'SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE']],
            'CHECK table foreign key differs: '.$table);
        $this->table($db,$parent);$this->noTriggers($db,[$parent]);$columns=$this->columns($db,$parent);
        $this->need(isset($columns[$field]),'CHECK FK parent field absent');
        $this->column($columns[$field],$field,$columns[$field]['ORDINAL_POSITION'],'char(36)','NO');
        $keys=$this->rows($db,'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,
            INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$parent]);
        $groups=[];foreach($keys as $key)$groups[$key['INDEX_NAME']][]=$key;$unique=false;
        foreach($groups as $key=>$parts)if($parts===[['INDEX_NAME'=>$key,'NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>$field,'SUB_PART'=>null,
            'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null]])$unique=true;
        $this->need($unique,'CHECK FK parent full unique key absent');
        $this->zero($db,"SELECT COUNT(*) FROM `$table` c LEFT JOIN `$parent` p ON c.`$child`=p.`$field` WHERE p.`$field` IS NULL",'CHECK FK existing orphan');
    }

    private function checks(\PDO $db,string $table): array
    {
        $checks=[];
        foreach($this->rows($db,'SELECT t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c
            ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE=\'CHECK\'
            ORDER BY t.CONSTRAINT_NAME',[$table]) as $row){
            $this->need(array_keys($row)===['CONSTRAINT_NAME','ENFORCED','CHECK_CLAUSE']&&$row['ENFORCED']==='YES'
                &&is_string($row['CHECK_CLAUSE'])&&!isset($checks[$row['CONSTRAINT_NAME']]),'CHECK enforcement or metadata differs');
            $checks[$row['CONSTRAINT_NAME']]=$row['CHECK_CLAUSE'];
        }return $checks;
    }

    private function constraintNames(\PDO $db,string $table,array $names,bool $present): void
    {
        $in=implode(',',array_fill(0,count($names),'?'));
        $rows=$this->rows($db,"SELECT TABLE_NAME,CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ($in) ORDER BY CONSTRAINT_NAME",$names);
        $wanted=[];if($present){sort($names,SORT_STRING);foreach($names as $name)$wanted[]=['TABLE_NAME'=>$table,'CONSTRAINT_NAME'=>$name];}
        $this->need($rows===$wanted,'schema-wide CHECK/FK constraint name collision');
    }

    private function noTriggers(\PDO $db,array $tables): void
    {
        (new DirectTriggerMetadataVisibility())->assertForTables($db,$tables,true);
        $in=implode(',',array_fill(0,count($tables),'?'));
        $this->need($this->rows($db,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ($in)",$tables)===[],
            'CHECK table has an unqualified trigger');
    }

    private function inExpression(string $field,array $values): string
    { return "(`$field` in (".implode(',',array_map(static fn(string $x):string=>"_utf8mb4'$x'",$values)).'))'; }
    private function inPredicate(string $field,array $values): string
    { return "`$field` IN (".implode(',',array_map(static fn(string $x):string=>"'$x'",$values)).')'; }
    private function expression(mixed $actual,string $expected): bool
    { return is_string($actual)&&in_array($actual,[$expected,str_replace("'","\\'",$expected)],true); }
    private function migration(string $name): string { return dirname(__DIR__,2).'/database/migrations/'.$name; }
    private function lines(string $source,int $first,int $last): string
    { return trim(implode("\n",array_slice(explode("\n",$source),$first-1,$last-$first+1))); }
    private function source(string $file,string $hash): string
    {
        $this->need($hash!==''&&is_file($file)&&!is_link($file),'closed CHECK source is absent/symlinked/unsupported');
        $raw=file_get_contents($file);$this->need(is_string($raw)&&hash_equals($hash,hash('sha256',$raw)),'closed CHECK source hash differs');return $raw;
    }
    private function zero(\PDO $db,string $sql,string $reason): void
    {
        $rows=$this->rows($db,$sql);$this->need(count($rows)===1&&count($rows[0])===1&&in_array(array_values($rows[0])[0],[0,'0'],true),$reason);
    }
    private function rows(\PDO $db,string $sql,array $params=[]): array
    {
        $statement=$db->prepare($sql);$this->need($statement instanceof \PDOStatement&&$statement->execute($params)===true,'CHECK metadata query failed');
        $rows=$statement->fetchAll(\PDO::FETCH_ASSOC);$this->need(is_array($rows)&&array_is_list($rows),'CHECK metadata result unqualified');
        foreach($rows as $row)$this->need(is_array($row),'CHECK metadata row unqualified');return $rows;
    }
    private function need(bool $condition,string $reason): void
    { if(!$condition)throw new \RuntimeException('SIF CHECK transition REVIEW: '.$reason); }
}
