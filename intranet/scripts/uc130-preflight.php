<?php
declare(strict_types=1);

/** Read-only, CLI-only UC130 pre-activation inspection. Never executes runtime PHP,
 * DDL, GRANT, flags, payment requests or email. No credential values are emitted.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

final class Uc130Preflight
{
    public const INTRA_TABLES=['uc130_commercial_group','uc130_membership','uc130_commercial_line',
        'uc130_commercial_draft','uc130_confirmation_journal','uc130_audit_event',
        'uc130_uc107_association','uc130_payment_handoff','uc130_payment_handoff_request','uc130_owner_checkout_request'];
    public const WEB_TABLES=['inscripcions','aula','curs','preu','descomptes_grup','uc107_enrollment_receipt'];
    public const SIF_TABLES=['payment_transaction','payment_allocation','factura','factura_linia','fact_rels',
        'redsys_payment_intent','redsys_notifications','redsys_callback_queue','redsys_verified_intent_retirement'];
    public const SIF_AUX_TABLES=['uc130_receipt_fence_mutex','uc130_billing_consent'];
    private array $checks=[];

    public function run(array $options,array $connections=[]):array
    {
        $this->checks=[];
        $root=realpath($options['root']??dirname(__DIR__,2));
        if (!$root) { $this->add('source_root','FAIL','SOURCE_ROOT_UNAVAILABLE');return $this->report(); }
        $this->filesystem($root,$options);
        if (($options['database']??false)!==true) {
            foreach (['intranet','web','sif'] as $channel) $this->add($channel.'.database','BLOCKED','DATABASE_NOT_REQUESTED');
            return $this->report();
        }
        $environment=$options['environment']??getenv('SIF_ENV');
        if (!in_array($environment,['development','test'],true)) {
            $this->add('environment','BLOCKED','DEVELOPMENT_OR_TEST_REQUIRED');return $this->report();
        }
        $expected=$environment==='development'
            ?['intranet'=>'intra_dev','web'=>'web_dev','sif'=>'sif_dev']
            :['intranet'=>'uc130_test','web'=>'uc130_web_test','sif'=>'uc130_sif_test'];
        $opened=[];
        foreach ($expected as $channel=>$database) {
            try {
                $db=$connections[$channel]??self::connect($channel);
                $opened[$channel]=$db;
                $this->inspectDatabase($db,$channel,$database,$root,(bool)($options['lock-probe']??false));
            } catch (Throwable) { $this->add($channel.'.connection','BLOCKED','CONNECTION_OR_METADATA_UNAVAILABLE'); }
        }
        if(($options['owner-database']??false)===true){
            try{
                $owner=$connections['owner']??self::connect('owner');
                if(isset($opened['sif']))$this->inspectOwnerRelationship($opened['sif'],$owner);
                else $this->add('owner.authority_comparison','BLOCKED','FISCAL_READER_CONNECTION_REQUIRED_FOR_COMPARISON');
                $this->inspectOwnerDatabase($owner,$expected['sif']);
            }catch(Throwable){$this->add('owner.connection','BLOCKED','SEPARATE_OWNER_CONNECTION_OR_METADATA_UNAVAILABLE');}
        }else $this->add('owner.database','BLOCKED','SEPARATE_OWNER_DATABASE_NOT_REQUESTED');
        return $this->report();
    }

    public function inspectDatabase(PDO $db,string $channel,string $expectedDatabase,string $root,bool $lockProbe=false):void
    {
        if (!in_array($channel,['intranet','web','sif'],true)) throw new InvalidArgumentException('Invalid channel');
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') { $this->add($channel.'.driver','FAIL','MYSQL_REQUIRED');return; }
        $version=(string)$db->query('SELECT VERSION()')->fetchColumn();
        $this->add($channel.'.version',preg_match('/^8\./',$version)?'PASS':'FAIL','MYSQL8_REQUIRED');
        if ($db->query('SELECT DATABASE()')->fetchColumn()!==$expectedDatabase) {
            $this->add($channel.'.schema','FAIL','DATABASE_BOUNDARY_MISMATCH');return;
        }
        $this->add($channel.'.schema','PASS','DATABASE_BOUNDARY_MATCH');
        $tables=match($channel){'intranet'=>self::INTRA_TABLES,'web'=>self::WEB_TABLES,'sif'=>array_merge(self::SIF_TABLES,self::SIF_AUX_TABLES)};
        $marks=implode(',',array_fill(0,count($tables),'?'));
        $q=$db->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.$marks.')');
        $q->execute($tables);$found=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as$row)$found[$row['TABLE_NAME']]=$row['ENGINE'];
        foreach($tables as$table)$this->add($channel.'.table.'.$table,($found[$table]??null)==='InnoDB'?'PASS':'FAIL','INNODB_TABLE_REQUIRED');
        if ($channel==='intranet')$this->intranetIntegrity($db);
        if ($channel==='sif')$this->sifProtocol($db,$root,$lockProbe);
        $this->grants($db,$channel,$expectedDatabase);
    }

    public function inspectOwnerDatabase(PDO $db,string $expectedDatabase):void
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'){$this->add('owner.driver','FAIL','MYSQL_REQUIRED');return;}
        $this->add('owner.version',preg_match('/^8\./',(string)$db->query('SELECT VERSION()')->fetchColumn())?'PASS':'FAIL','MYSQL8_REQUIRED');
        if($db->query('SELECT DATABASE()')->fetchColumn()!==$expectedDatabase){$this->add('owner.schema','FAIL','DATABASE_BOUNDARY_MISMATCH');return;}
        $this->add('owner.schema','PASS','DATABASE_BOUNDARY_MATCH');
        $q=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='uc130_billing_consent'");
        $this->add('owner.consent_engine',$q->fetchColumn()==='InnoDB'?'PASS':'FAIL','INNODB_CONSENT_TABLE_REQUIRED');
        $summary=self::summarizeGrants($db->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_NUM),$expectedDatabase);
        $rights=$summary['table_rights']['uc130_billing_consent'];
        $this->add('owner.consent_capabilities',$rights['SELECT']&&$rights['INSERT']?'PASS':'BLOCKED','OWNER_CONSENT_SELECT_INSERT_REQUIRED');
        $this->add('owner.consent_append_only',!$rights['UPDATE']&&!$rights['DELETE']?'PASS':'FAIL','CONSENT_UPDATE_DELETE_MUST_NOT_BE_GRANTED');
        if($summary['role_or_unparsed_grants'])$this->add('owner.grant_review','BLOCKED','EFFECTIVE_ROLE_PRIVILEGES_REQUIRE_REVIEW');
        $this->add('owner.native_contract','BLOCKED','CANONICAL_OWNER_WRITER_GRANTS_AND_CONFIGURATION_REQUIRE_OWNER_REVIEW');
    }

    /** Compare actual connection metadata, never DSN strings or private PHP.
     * A matching schema name alone cannot establish the same fiscal authority.
     * Identifiers and account names stay private: the report contains codes only.
     */
    public function inspectOwnerRelationship(PDO $reader,PDO $owner):void
    {
        $this->add('owner.connection_separation',$reader!==$owner?'PASS':'FAIL',
            $reader!==$owner?'DISTINCT_OWNER_PDO_CONFIRMED':'OWNER_AND_FISCAL_READER_PDO_MUST_BE_DISTINCT');
        try {
            $readerServer=$reader->query('SELECT @@server_uuid')->fetchColumn();
            $ownerServer=$owner->query('SELECT @@server_uuid')->fetchColumn();
            if(!is_string($readerServer)||!preg_match('/^[a-f0-9-]{36}$/Di',$readerServer)
                ||!is_string($ownerServer)||!preg_match('/^[a-f0-9-]{36}$/Di',$ownerServer)) {
                $this->add('owner.server_identity','FAIL','VALID_SIF_SERVER_UUID_REQUIRED');
            }else $this->add('owner.server_identity',hash_equals($readerServer,$ownerServer)?'PASS':'FAIL',
                hash_equals($readerServer,$ownerServer)?'SAME_SIF_SERVER_UUID_CONFIRMED':'SIF_SERVER_UUID_MISMATCH');
        }catch(Throwable){$this->add('owner.server_identity','BLOCKED','SIF_SERVER_UUID_METADATA_UNAVAILABLE');}
        try {
            $readerAccount=$reader->query('SELECT CURRENT_USER()')->fetchColumn();
            $ownerAccount=$owner->query('SELECT CURRENT_USER()')->fetchColumn();
            if(!is_string($readerAccount)||$readerAccount===''||!str_contains($readerAccount,'@')
                ||!is_string($ownerAccount)||$ownerAccount===''||!str_contains($ownerAccount,'@')) {
                $this->add('owner.account_separation','BLOCKED','EFFECTIVE_SIF_ACCOUNTS_METADATA_UNAVAILABLE');
            }else $this->add('owner.account_separation',!hash_equals($readerAccount,$ownerAccount)?'PASS':'FAIL',
                !hash_equals($readerAccount,$ownerAccount)?'DISTINCT_SIF_ACCOUNTS_CONFIRMED':'OWNER_AND_FISCAL_READER_ACCOUNTS_MUST_BE_DISTINCT');
        }catch(Throwable){$this->add('owner.account_separation','BLOCKED','EFFECTIVE_SIF_ACCOUNTS_METADATA_UNAVAILABLE');}
    }

    public function report():array
    {
        $states=array_column($this->checks,'status');
        return ['tool'=>'UC130-PREFLIGHT-V1','status'=>in_array('FAIL',$states,true)?'FAIL':(in_array('BLOCKED',$states,true)?'BLOCKED':'PASS'),
            'scope'=>'read-only pre-activation checks; each PASS applies only to the named check',
            'activation_authorized'=>false,'hosting_flow_verified'=>false,'writes_performed'=>false,
            'checks'=>$this->checks];
    }

    private function filesystem(string $root,array $options):void
    {
        foreach (['pdo_mysql','mysqli','mbstring','openssl','json'] as $extension)
            $this->add('php.'.$extension,extension_loaded($extension)?'PASS':'FAIL','PHP_EXTENSION_REQUIRED');
        $this->add('php.version',PHP_VERSION_ID>=80400?'PASS':'FAIL','PHP84_REQUIRED');
        $selectedDocument=isset($options['document-root'])?realpath($options['document-root']):false;
        $document=$selectedDocument&&is_dir($selectedDocument)?$selectedDocument:false;
        $documentPrefix=$document?rtrim($document,'/').'/':'';
        $manifest=$root.'/intranet/config/uc130-deployment-manifest.json';
        if (!is_file($manifest))$this->add('package.manifest','BLOCKED','DEPLOYMENT_MANIFEST_MISSING');
        else {
            try {
                $data=json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
                if (!isset($data['entries'])||!is_array($data['entries'])||$data['entries']===[])throw new RuntimeException('Empty manifest');
                foreach($data['entries']as$entry){
                    $path=$entry['source']??null;
                    if(!is_string($path)||str_starts_with($path,'/')||str_contains($path,'..')||preg_match('~(?:^|/)(?:original|codi-drive|\.git|\.env)(?:/|$)~',$path)) {
                        $this->add('package.manifest','FAIL','UNSAFE_MANIFEST_PATH');continue;
                    }
                    $full=$root.'/'.$path;$resolved=realpath($full);
                    $this->add('package.file.'.$path,$resolved&&str_starts_with($resolved,$root.'/')&&is_file($full)&&!is_link($full)?'PASS':'FAIL','MANIFEST_SOURCE_REQUIRED');
                    if(($entry['category']??'')==='public-intranet'&&$document){
                        $destination=$entry['destination']??'';
                        if(!is_string($destination)||!str_starts_with($destination,'public-intranet/')||str_contains($destination,'..')){
                            $this->add('hosting.public_file','FAIL','UNSAFE_PUBLIC_DESTINATION');continue;
                        }
                        $installed=$document.'/'.substr($destination,strlen('public-intranet/'));
                        $target=realpath($installed);
                        $equal=$resolved&&$target&&str_starts_with($target,$documentPrefix)&&is_file($target)
                            &&hash_equals(hash_file('sha256',$resolved),hash_file('sha256',$target));
                        $this->add('hosting.file.'.substr($destination,strlen('public-intranet/')),$equal?'PASS':'FAIL','INSTALLED_PUBLIC_HASH_MATCH_REQUIRED');
                    }
                }
            }catch(Throwable){$this->add('package.manifest','FAIL','MANIFEST_INVALID');}
        }
        $runtime=$options['runtime-file']??getenv('PRISMA_UC130_RUNTIME_FILE');
        $this->add('runtime.document_root',$document?'PASS':($selectedDocument?'FAIL':'BLOCKED'),$document?'DOCUMENT_ROOT_DIRECTORY_SELECTED':($selectedDocument?'DOCUMENT_ROOT_MUST_BE_DIRECTORY':'DOCUMENT_ROOT_NOT_VERIFIED'));
        if (!is_string($runtime)||$runtime==='')$this->add('runtime.private_file','BLOCKED','PRIVATE_RUNTIME_NOT_CONFIGURED');
        else {
            $path=realpath($runtime);
            $safe=$document&&$path&&is_file($path)&&is_readable($path)&&$path!==$document&&!str_starts_with($path,$documentPrefix);
            $this->add('runtime.private_file',$safe?'PASS':'FAIL','RUNTIME_MUST_RESOLVE_OUTSIDE_DOCUMENT_ROOT');
            // Deliberately do not require this PHP file: configuration code may
            // connect or mutate independently of the diagnostic's read-only scope.
        }
        $fence=$options['receipt-fence-code']??null;
        if (!is_string($fence)||$fence==='')$this->add('runtime.receipt_code','BLOCKED','PRIVATE_RECEIPT_CODE_NOT_SELECTED');
        else {
            $actual=realpath($fence);$canonical=$root.'/sif/src/Service/Uc130ReceiptFence.php';
            $safe=$document&&$actual&&is_file($actual)&&!str_starts_with($actual,$documentPrefix)&&is_file($canonical)
                &&hash_equals(hash_file('sha256',$canonical),hash_file('sha256',$actual));
            $this->add('runtime.receipt_code',$safe?'PASS':'FAIL','PRIVATE_CANONICAL_FENCE_CODE_REQUIRED');
        }
        $autoload=$options['owner-autoload-code']??null;
        if(!is_string($autoload)||$autoload==='')$this->add('runtime.owner_autoload','BLOCKED','PRIVATE_PAY_OWNER_AUTOLOAD_NOT_SELECTED');
        else{
            $actual=realpath($autoload);$canonical=$root.'/sif/src/autoload.php';
            $safe=$document&&$actual&&is_file($actual)&&!str_starts_with($actual,$documentPrefix)&&is_file($canonical)
                &&hash_equals(hash_file('sha256',$canonical),hash_file('sha256',$actual));
            $this->add('runtime.owner_autoload',$safe?'PASS':'FAIL','PRIVATE_CANONICAL_OWNER_AUTOLOAD_REQUIRED');
        }
        // A PHP configuration must never be evaluated merely to inspect its
        // owner object, HMAC secret, DB handles or terminal. Those are separate
        // private owner/operator checks and remain explicitly unverified here.
        $this->add('runtime.owner_configuration','BLOCKED','PRIVATE_OWNER_OBJECT_SECRET_TERMINAL_REVIEW_REQUIRED');
        $this->add('hosting.aliases','BLOCKED','EFFECTIVE_VHOST_ALIASES_AND_PHP_USER_REVIEW_REQUIRED');
        $this->add('runtime.activation_gate',getenv('PRISMA_UC130_ENABLED')==='1'?'BLOCKED':'PASS',
            getenv('PRISMA_UC130_ENABLED')==='1'?'ALREADY_ENABLED_NOT_AUTHORIZED_BY_PREFLIGHT':'ACTIVATION_REMAINS_OFF');
        $origins=getenv('INTRANET_ALLOWED_ORIGINS');
        $this->add('runtime.origins',is_string($origins)&&preg_match('~^https://[^\s/,]+(?:,https://[^\s/,]+)*$~D',$origins)?'PASS':'BLOCKED','EXPLICIT_HTTPS_ORIGINS_REQUIRED');
    }

    private function intranetIntegrity(PDO $db):void
    {
        $expected=['uc130_commercial_group'=>['PRIMARY'=>['group_id']],
            'uc130_membership'=>['PRIMARY'=>['membership_id'],'exclusive_active_enrollment'=>['source_system','active_enrollment_id']],
            'uc130_commercial_line'=>['PRIMARY'=>['group_id','commercial_version','source_system','enrollment_id']],
            'uc130_commercial_draft'=>['PRIMARY'=>['draft_id']],
            'uc130_confirmation_journal'=>['PRIMARY'=>['group_id','request_id']],
            'uc130_audit_event'=>['PRIMARY'=>['event_id']],
            'uc130_uc107_association'=>['PRIMARY'=>['association_id'],'uc130_association_register'=>['group_id','actor','register_request_id'],
                'uc130_association_resume'=>['group_id','actor','last_client_request_id']],
            'uc130_payment_handoff'=>['PRIMARY'=>['handoff_id'],'uc130_handoff_snapshot'=>['payload_hash']],
            'uc130_payment_handoff_request'=>['PRIMARY'=>['group_id','request_id']],
            'uc130_owner_checkout_request'=>['PRIMARY'=>['group_id','request_id']]];
        $rows=$db->query('SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX')->fetchAll(PDO::FETCH_ASSOC);
        $indexes=[];foreach($rows as$r)if((int)$r['NON_UNIQUE']===0)$indexes[$r['TABLE_NAME']][$r['INDEX_NAME']][]=$r['COLUMN_NAME'];
        foreach($expected as$table=>$keys)foreach($keys as$key=>$columns)
            $this->add('intranet.index.'.$table.'.'.$key,($indexes[$table][$key]??null)===$columns?'PASS':'FAIL','EXACT_UNIQUE_KEY_REQUIRED');
        $q=$db->query("SELECT COLUMN_NAME,EXTRA,GENERATION_EXPRESSION,ORDINAL_POSITION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='uc130_membership' AND COLUMN_NAME IN ('ended_at','active_enrollment_id')");
        $columns=[];foreach($q->fetchAll(PDO::FETCH_ASSOC)as$row)$columns[$row['COLUMN_NAME']]=$row;
        $active=$columns['active_enrollment_id']??[];
        $expression=preg_replace('/[\s`()]+/','',strtolower((string)($active['GENERATION_EXPRESSION']??'')));
        $valid=str_contains((string)($active['EXTRA']??''),'STORED GENERATED')
            &&$expression==='casewhenended_atisnullthenenrollment_idelsenullend'
            &&($columns['ended_at']['ORDINAL_POSITION']??PHP_INT_MAX)<($active['ORDINAL_POSITION']??0);
        $this->add('intranet.active_membership_expression',$valid?'PASS':'FAIL','EXACT_ACTIVE_MEMBERSHIP_EXPRESSION_REQUIRED');
    }

    private function sifProtocol(PDO $db,string $root,bool $lockProbe):void
    {
        $code=$root.'/sif/src/Service/Uc130ReceiptFence.php';
        if(!is_file($code)){$this->add('sif.protocol','BLOCKED','CANONICAL_PROTOCOL_CODE_MISSING');return;}
        require_once $code;
        $class=\Prisma\Sif\Service\Uc130ReceiptFence::class;
        try {
            $flags=$db->query('SELECT @@GLOBAL.read_only AS read_only,@@GLOBAL.super_read_only AS super_read_only')->fetch(PDO::FETCH_ASSOC);
            $this->add('sif.primary',is_array($flags)&&(int)$flags['read_only']===0&&(int)$flags['super_read_only']===0?'PASS':'FAIL','WRITABLE_PRIMARY_REQUIRED');
        }catch(Throwable){$this->add('sif.primary','BLOCKED','PRIMARY_STATUS_PRIVILEGE_UNAVAILABLE');}
        try{$this->add('sif.incoming_replica',$db->query('SHOW REPLICA STATUS')->fetchAll(PDO::FETCH_ASSOC)===[]?'PASS':'FAIL','INCOMING_REPLICATION_UNSUPPORTED');}
        catch(Throwable){$this->add('sif.incoming_replica','BLOCKED','REPLICATION_METADATA_PRIVILEGE_UNAVAILABLE');}
        try {$version=$db->query('SELECT protocol_version FROM uc130_receipt_fence_mutex WHERE mutex_id=1')->fetchColumn();
            $this->add('sif.sentinel',$version===$class::PROTOCOL_VERSION?'PASS':'FAIL','EXACT_PROTOCOL_SENTINEL_REQUIRED');
        }catch(Throwable){$this->add('sif.sentinel','FAIL','SENTINEL_UNAVAILABLE');}
        $expected=$class::expectedTriggers();
        $q=$db->prepare('SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,ACTION_ORIENTATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN ('.implode(',',array_fill(0,count($expected),'?')).')');
        $q->execute(array_keys($expected));$seen=[];$valid=true;
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as$row){
            $e=$expected[$row['TRIGGER_NAME']]??null;$seen[]=$row['TRIGGER_NAME'];
            $normalize=static fn(string$s):string=>preg_replace('/\s+/',' ',trim($s));
            $valid=$valid&&$e!==null&&$row['EVENT_OBJECT_TABLE']===$e['table']&&$row['ACTION_TIMING']===$e['timing']
                &&$row['EVENT_MANIPULATION']===$e['event']&&$row['ACTION_ORIENTATION']==='ROW'
                &&$normalize($row['ACTION_STATEMENT'])===$normalize($e['body']);
        }
        $this->add('sif.triggers',!$valid?'FAIL':(count($seen)===count($expected)?'PASS':'BLOCKED'),
            !$valid?'TRIGGER_BODY_MISMATCH':(count($seen)===count($expected)?'EXACT_27_TRIGGERS_VISIBLE':'TRIGGERS_MISSING_OR_NOT_VISIBLE'));
        $tables=self::SIF_TABLES;$q=$db->prepare('SELECT REFERENCED_TABLE_NAME,(UNIQUE_CONSTRAINT_SCHEMA=DATABASE()) AS SAME_SCHEMA FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($tables),'?')).") AND (UPDATE_RULE IN ('CASCADE','SET NULL') OR DELETE_RULE IN ('CASCADE','SET NULL'))");
        $q->execute($tables);$safe=true;foreach($q->fetchAll(PDO::FETCH_ASSOC)as$row)$safe=$safe&&(int)$row['SAME_SCHEMA']===1&&in_array($row['REFERENCED_TABLE_NAME'],$tables,true);
        $this->add('sif.cascades',$safe?'PASS':'FAIL','NO_UNGUARDED_CASCADING_PARENT');
        if(!$lockProbe)$this->add('sif.lock_probe','BLOCKED','TRANSIENT_LOCK_PROBE_NOT_REQUESTED');
        else try {
            $calls=0;$result=(new $class($db,2))('preflight','readiness',[1],static function()use(&$calls):string{++$calls;return 'READ_ONLY_PROBE';});
            $this->add('sif.lock_probe',$calls===1&&$result==='READ_ONLY_PROBE'?'PASS':'FAIL','PROTOCOL_CALLBACK_ONCE_NO_WRITES');
        }catch(Throwable){$this->add('sif.lock_probe','BLOCKED','PROTOCOL_LOCK_PROBE_UNAVAILABLE');}
    }

    /** Summarizes capabilities without ever returning raw SHOW GRANTS text. */
    public static function summarizeGrants(array $rows,string $database):array
    {
        $write=false;$trigger=false;$unknown=false;$ddl=false;$replication=false;
        $tableRights=[];
        foreach(array_unique(array_merge(self::INTRA_TABLES,self::WEB_TABLES,self::SIF_TABLES,self::SIF_AUX_TABLES))as$table)
            $tableRights[$table]=array_fill_keys(['SELECT','INSERT','UPDATE','DELETE','LOCK TABLES','TRIGGER'],false);
        foreach($rows as$row){$grant=is_array($row)?(string)reset($row):(string)$row;
            if(!preg_match('/^GRANT (.+) ON (.+) TO /i',$grant,$m)){$unknown=true;continue;}
            $priv=strtoupper($m[1]);$scope=str_replace('`','',$m[2]);
            if($scope!=='*.*'&&!str_starts_with($scope,$database.'.'))continue;
            // Column grants and role grants require a human effective-grant
            // review; do not infer whole-table capabilities from them.
            if(str_contains($priv,'(')){$unknown=true;continue;}
            $privileges=array_map('trim',explode(',',$priv));$all=in_array('ALL PRIVILEGES',$privileges,true);
            $has=static fn(string$name):bool=>$all||in_array($name,$privileges,true);
            $trigger=$trigger||$has('TRIGGER');
            $ddl=$ddl||$has('CREATE')||$has('ALTER')||$has('DROP')||str_contains(strtoupper($grant),'WITH GRANT OPTION');
            $replication=$replication||($scope==='*.*'&&$has('REPLICATION CLIENT'));
            $mutex=$scope===$database.'.uc130_receipt_fence_mutex';
            if($has('INSERT')||$has('DELETE')||($has('UPDATE')&&!$mutex))$write=true;
            foreach($tableRights as$table=>&$rights){
                if(!in_array($scope,['*.*',$database.'.*',$database.'.'.$table],true))continue;
                foreach($rights as$name=>&$granted)$granted=$granted||$has($name);
                unset($granted);
            }unset($rights);
        }
        return ['data_write_capability'=>$write,'trigger_ddl_capability'=>$trigger,'broad_ddl_capability'=>$ddl,
            'replication_client'=>$replication,'role_or_unparsed_grants'=>$unknown,'table_rights'=>$tableRights];
    }
    private function grants(PDO $db,string $channel,string $database):void
    {
        try {
            $summary=self::summarizeGrants($db->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_NUM),$database);
            if($channel==='sif'||$channel==='web')$this->add($channel.'.data_write_privilege',$summary['data_write_capability']?'FAIL':'PASS','SOURCE_FINANCIAL_DML_MUST_NOT_BE_GRANTED');
            if($summary['trigger_ddl_capability'])$this->add($channel.'.trigger_ddl_review','BLOCKED','TRIGGER_DDL_CAPABILITY_REQUIRES_OPERATOR_REVIEW');
            if($summary['broad_ddl_capability'])$this->add($channel.'.ddl_review','BLOCKED','DDL_OR_GRANT_CAPABILITY_REQUIRES_OPERATOR_REVIEW');
            if($summary['role_or_unparsed_grants'])$this->add($channel.'.grant_review','BLOCKED','EFFECTIVE_ROLE_PRIVILEGES_REQUIRE_REVIEW');
            $tables=match($channel){'intranet'=>self::INTRA_TABLES,'web'=>self::WEB_TABLES,'sif'=>array_merge(self::SIF_TABLES,self::SIF_AUX_TABLES)};
            $select=true;foreach($tables as$table)$select=$select&&$summary['table_rights'][$table]['SELECT'];
            $this->add($channel.'.select_privileges',$select?'PASS':'BLOCKED','EXPLICIT_SELECT_CAPABILITIES_REQUIRED');
            if($channel==='web'){
                $lock=true;foreach(array_diff(self::WEB_TABLES,['uc107_enrollment_receipt'])as$table)$lock=$lock&&$summary['table_rights'][$table]['LOCK TABLES'];
                $this->add('web.lock_privileges',$lock?'PASS':'BLOCKED','SELECT_PLUS_LOCK_TABLES_REQUIRED_WITHOUT_FINANCIAL_DML');
            }
            if($channel==='sif'){
                $this->add('sif.mutex_privileges',$summary['table_rights']['uc130_receipt_fence_mutex']['UPDATE']?'PASS':'BLOCKED','MUTEX_ONLY_UPDATE_REQUIRED');
                $this->add('sif.replication_privilege',$summary['replication_client']?'PASS':'BLOCKED','REPLICATION_CLIENT_REQUIRED');
            }
            if($channel==='intranet'){
                $rights=$summary['table_rights']['uc130_audit_event'];
                $this->add('intranet.audit_grants',$rights['SELECT']&&$rights['INSERT']&&!$rights['UPDATE']&&!$rights['DELETE']?'PASS':'FAIL','AUDIT_INSERT_SELECT_ONLY_NO_UPDATE_DELETE');
            }
        }catch(Throwable){$this->add($channel.'.grants','BLOCKED','GRANT_METADATA_UNAVAILABLE');}
    }

    private static function connect(string $channel):PDO
    {
        $prefix=match($channel){'intranet'=>'SIF_LEGACY_INTRANET_DB','web'=>'SIF_LEGACY_DB','sif'=>'SIF_DB','owner'=>'SIF_UC130_OWNER_DB'};
        $dsn=getenv($prefix.'_DSN');$user=getenv($prefix.'_USER');
        if(!is_string($dsn)||!str_starts_with($dsn,'mysql:')||!is_string($user)||$user==='')throw new RuntimeException('Not configured');
        return new PDO($dsn,$user,getenv($prefix.'_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    }
    private function add(string $id,string $status,string $code):void {$this->checks[]=['id'=>$id,'status'=>$status,'code'=>$code];}
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    try {
        $options=[];
        foreach(array_slice($argv,1)as$arg){
            if(in_array($arg,['--database','--lock-probe','--owner-database'],true)){$options[substr($arg,2)]=true;continue;}
            if(preg_match('/^--(root|document-root|runtime-file|receipt-fence-code|owner-autoload-code)=(.+)$/D',$arg,$m)){$options[$m[1]]=$m[2];continue;}
            throw new InvalidArgumentException('Unsupported argument');
        }
        if(isset($options['lock-probe'])&&!isset($options['database']))throw new InvalidArgumentException('Database mode required');
        if(isset($options['owner-database'])&&!isset($options['database']))throw new InvalidArgumentException('Database mode required');
        $report=(new Uc130Preflight())->run($options);
        echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        exit($report['status']==='PASS'?0:($report['status']==='FAIL'?1:2));
    }catch(Throwable){echo '{"tool":"UC130-PREFLIGHT-V1","status":"FAIL","code":"PREFLIGHT_ARGUMENT_OR_RUNTIME_ERROR","writes_performed":false}' . "\n";exit(1);}
}
