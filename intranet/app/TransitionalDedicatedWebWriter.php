<?php
declare(strict_types=1);

/** DEV/PRE/PROD dedicated WEB writer boundary. No flags are defined or set here.
 *  Mirror verbatim in WEB, INTRANET and SIF. Database grants, not SQL text,
 *  constrain raw mysqli/PDO calls, including transaction-local helpers.
 */
final class TransitionalDedicatedWebWriter
{
    private const PROFILES = ['LEGACY_SHARED'=>['inscripcions'=>['UPDATE'=>['nom','cognoms','correu','dni','telefon','adreca','codi_postal','poblacio','perfil','titulacio','certificat','generat','obs cert','comentaris','observacions','insc_mailing','correu_pendent_inici','correu_pendent_inici_gen','correu_info_certificat','enviat_correu_confirmacio','correu_curs_superat','grup','reclamat','data_reclamacio']]],'TASTET_ENROLLMENT'=>['inscripcions_reptes'=>['INSERT'=>['curs','data_insc','nom','cognoms','correu','dni','poblacio','comentaris','usuari_mdl','conegut']],'subscriptors'=>['INSERT'=>['correu','data']]],'ENROLLMENT'=>['inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data_insc','dni','entitat','fraccionat','idpag','insc_mailing','mes','nom','observacions','pag_observacions','pais_domicili','pais_emissor_document','perenne','perfil','poblacio','reclamat','telefon','tipus_desc','tipus_document','tipus_insc','titulacio','usoc_payment_model','usuari','valid_desc']],
'mailing'=>['INSERT'=>['mail','nom','usuari']],
'poblacions_validar'=>['INSERT'=>['cp','poble']],
'group_enrollment_attempts'=>['INSERT'=>['idpag','payload_sha256','request_key','return_token'],
'UPDATE'=>['notification_checked_at','notification_status']],
'uc107_enrollment_receipt'=>['INSERT'=>['academic_key','channel','payload_hash','request_hash','status'],
'UPDATE'=>['id_insc','idpag','return_token','status','updated_at']],
'course_enrollment_temporal_snapshot'=>['INSERT'=>['base_amount','curs_scope','descompte_id','discount_amount','enrollment_course_code','enrollment_edition','enrollment_hours','id_insc','id_preu','idpag','mes_scope','net_amount','percentatge','rule_evaluated_at_epoch','rule_fingerprint','rule_valid_from_epoch','rule_valid_to_epoch','tipus']],
'course_enrollment_stacked_coupon_snapshot'=>['INSERT'=>['base_amount','composite_fingerprint','coupon_acum','coupon_basis_amount','coupon_code','coupon_discount_amount','coupon_id','coupon_mode','coupon_percent','coupon_row_fingerprint','final_net_amount','id_insc','idpag','quote_fingerprint','temporal_discount_amount','temporal_net_amount','temporal_rule_fingerprint','total_discount_amount']],
'usoc_affiliate_enrollment_price_snapshot'=>['INSERT'=>['base_amount','course_code','course_hours','course_month','course_year','discount_amount','discount_ref_id','id_insc','id_preu','idpag','net_amount']],
'usoc_enrollment_contract_quote'=>['INSERT'=>['approval_ref','approved_at','approved_by','base_amount','contract_amount','contract_ref','course_code','course_month','course_year','discount_amount','entity_amount','id_insc','id_preu','idpag','student_amount','valid_until']],
'recent_titulat'=>['INSERT'=>['id_insc','validat']],
'course_enrollment_pricing_snapshot'=>['INSERT'=>['base_amount','discount_amount','discount_code','discount_kind','discount_mode','discount_pct','id_insc','idpag','net_amount','promotion_ref_id']],
'uc091_group_quote_snapshot'=>['INSERT'=>['idpag','revision','request_key','snapshot_sha256','snapshot_json','acceptance_token_sha256']],
'promocions'=>['UPDATE'=>['used']],
'web_sif_integration_outbox'=>['INSERT'=>['event_kind','idempotency_key','request_uuid','snapshot_sha256','source_id','source_kind','source_snapshot_json','status'],
'UPDATE'=>['ack_resource_uuid','attempts','claim_token','last_error_code','status','updated_at']],
'respGrups'=>['INSERT'=>['adreca','codi_postal','cognoms','correu','dni','idpag','nom','pais_emissor_document','poblacio','telefon','tipus_document']]],
'GIFT_RESERVATION'=>['regal'=>['INSERT'=>['adrecac','ccurs','codi','cpc','data','dedicatoria','desti','estil','import','mailc','nifc','nom_curs','nomc','observacions','origen','pais_domicili','pais_emissor_document_comprador','poblec','provinciac','telc','tipus_document_comprador']]],
'GIFT_REDEMPTION'=>['inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data_insc','dni','factura_relacionada','idpag','insc_mailing','mes','nom','observacions','pag_observacions','pais_domicili','pais_emissor_document','perenne','perfil','poblacio','telefon','tipus_document','tipus_insc','titulacio','usuari']],
'mailing'=>['INSERT'=>['mail','nom','usuari']],
'poblacions_validar'=>['INSERT'=>['cp','poble']]],
'ENROLLMENT_JOURNAL'=>['course_enrollment_attempt_journal'=>['INSERT'=>['academic_lock_key','attempt_id','created_at','state','updated_at'],
'UPDATE'=>['error_kind','id_insc','idpag','state','updated_at']]],
'WEB_ALLOCATOR'=>['idpag_sequence'=>['UPDATE'=>['last_idpag']]],
'INTRA_ALLOCATOR'=>['idpag_sequence'=>['UPDATE'=>['last_idpag']]],
'SENSITIVE_ENROLLMENT'=>['inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data_insc','dni','fraccionat','idpag','insc_mailing','mes','nom','observacions','pagament','pais_domicili','pais_emissor_document','perenne','perfil','poblacio','telefon','tipus_desc','tipus_document','titulacio','usuari','valid_desc']],
'uc020b_pending_enrollment_request'=>['INSERT'=>['academic_key','created_at','discount_type','gross_amount','id_insc','net_amount','quote_fingerprint','request_hash']]],
'EQUAL_CHANGE'=>['intra_course_change_2007'=>['INSERT'=>['actor','moodle_plan','new_idpag','old_idpag','phase','request_hash','snapshot_hash','source_id'],
'UPDATE'=>['phase','target_id']],
'inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data pag','data_insc','dni','factura_relacionada','fraccio','fraccionat','idpag','insc curs','insc_mailing','mes','nom','observacions','pag_observacions','pagament','perfil','poblacio','telefon','tipus_desc','tipus_insc','titulacio','usuari','valid_desc'],
'UPDATE'=>['data_baixa','insc curs','motiu_baixa','perenne','qui_baixa']]],
'COURSE_CHANGE_INTRA'=>['intra_course_change_request_2007'=>['INSERT'=>['actor','input_hash','operation_key','reviewed_amounts','reviewed_input','source_id','source_idpag']],'intra_course_change_2007'=>['INSERT'=>['actor','moodle_plan','new_idpag','old_idpag','paid_preparation','phase','request_hash','snapshot_hash','source_id','unpaid_notice_context'],'UPDATE'=>['paid_stage','phase','target_id','unpaid_moodle','unpaid_notice_ack']],'intra_course_change_notice_2007'=>['INSERT'=>['event_id','manifest','progress','revision','scope_sha256'],'UPDATE'=>['progress','revision']],'inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data pag','data_insc','dni','factura_relacionada','fraccio','fraccionat','idpag','insc curs','insc_mailing','mes','nom','observacions','pag_observacions','pagament','perenne','perfil','poblacio','telefon','tipus_desc','tipus_insc','titulacio','usuari','valid_desc'],'UPDATE'=>['data_baixa','insc curs','motiu_baixa','perenne','qui_baixa']]],
'COURSE_CHANGE_SIF'=>['intra_course_change_request_2007'=>['UPDATE'=>['sif_attempted_at']],'intra_course_change_2007'=>['UPDATE'=>['paid_academic','paid_moodle','paid_notice_ack','phase']],'intra_course_change_notice_2007'=>['INSERT'=>['event_id','manifest','progress','revision','scope_sha256'],'UPDATE'=>['progress','revision']],'inscripcions'=>['UPDATE'=>['data_baixa','fraccionat','insc curs','motiu_baixa','perenne','qui_baixa']]],
'COURSE_TERMS'=>['inscripcions'=>['UPDATE'=>['a_pagar','fraccionat']],'intra_course_terms'=>['INSERT'=>['request_key','digest','actor','enrollment_id','idpag','command_json','result_json','mail_digest','mail_state'],'UPDATE'=>['mail_state']]],
'CERTIFICATE'=>['inscripcions'=>['UPDATE'=>['obs cert']]],
'CANCELLATION'=>['inscripcions'=>['UPDATE'=>['data_baixa','insc curs','motiu_baixa','observacions','perenne','qui_baixa']]],
'USOC_CHANGE'=>['inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data pag','data_insc','dni','entitat','factura_relacionada','fraccio','fraccionat','idpag','insc curs','insc_mailing','mes','nom','observacions','pag_observacions','pagament','pais_emissor_document','perfil','poblacio','telefon','tipus_desc','tipus_document','tipus_insc','titulacio','usoc_payment_model','usuari','valid_desc'],
'UPDATE'=>['data_baixa','insc curs','motiu_baixa','observacions','pagament','perenne','qui_baixa']],
'usoc_enrollment_contract_quote'=>['INSERT'=>['approval_ref','approved_at','approved_by','base_amount','contract_amount','contract_ref','course_code','course_month','course_year','discount_amount','entity_amount','id_insc','id_preu','idpag','student_amount','valid_until']]],
'DISCOUNT_DOCUMENTARY'=>['inscripcions'=>['UPDATE'=>['a_pagar','tipus_desc','valid_desc']],
'discount_documentary_projection'=>['INSERT'=>['base_amount','decision','id_insc','idpag','original_amount','original_type','request_id','state','target_amount','target_type','uuid_validation']]],
'DISCOUNT_SENSITIVE'=>['inscripcions'=>['UPDATE'=>['a_pagar','tipus_desc','valid_desc']],
'uc020b_web_projection_receipt'=>['INSERT'=>['confirmation_sha256','decision_code','id_insc','new_net','old_net','proposal_sha256','quote_revision','receipt_sha256','recorded_at_utc','request_id','tipus_desc','uuid_operation','uuid_validation','valid_desc']]],
'DISCOUNT_NOVICE'=>['recent_titulat'=>['UPDATE'=>['validat']]]];

    public static function requested(): bool
    {
        $suffix=self::suffix();
        if($suffix==='DEV')return getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1';
        return $suffix!==null && (getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1');
    }
    public static function profiles(?string $environment=null): array
    {
        // UC-108 is a non-fiscal, opt-in credential scope; the historical fiscal
        // fence readiness/provisioning matrix must not require this account.
        $profiles=array_values(array_diff(array_keys(self::PROFILES),['TASTET_ENROLLMENT']));
        return in_array($environment,['PRE','PROD'],true)
            ?array_values(array_filter($profiles,static fn(string $p):bool=>!self::courseChange($p)&&$p!=='COURSE_TERMS')):$profiles;
    }
    private static function courseChange(string $profile):bool
    { return in_array($profile,['COURSE_CHANGE_INTRA','COURSE_CHANGE_SIF'],true); }
    /** Only these administrative tables may be reached from the existing
     * WEB transaction, by the explicit DEV owner profile. */
    private static function intraTable(string $profile):?string
    {
        return self::courseChange($profile)?'intra_course_change_notice_2007':
            ($profile==='COURSE_TERMS'?'intra_course_terms':null);
    }
    private static function suffix(): ?string
    { return match(getenv('SIF_ENV')){'development'=>'DEV','preproduction'=>'PRE','production'=>'PROD',default=>null}; }
    private static function deny(): never
    { throw new RuntimeException('Dedicated WEB writer unavailable or privileges not verified',503); }
    private static function qualify(string $profile): void
    {
        $suffix=self::suffix();
        $qualified=$suffix==='DEV'
            ? getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1'
                && getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')==='1'
                && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')==='1'
            : $suffix!==null && getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
                && getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1';
        // Terms already has an independent DEV gate. It does not require
        // enabling the common fence, but if requested that fence must be coherent.
        if($profile==='COURSE_TERMS'){
            if($suffix!=='DEV'||getenv('SIF_COURSE_TERMS_DEV')!=='1'
                ||(self::requested()&&!$qualified)||getenv('SIF_AEAT_ENABLED')!=='0'
                ||getenv('SIF_FISCAL_QR_ENABLED')!=='0')self::deny();
            return;
        }
        if(!isset(self::PROFILES[$profile])||!$qualified||(self::courseChange($profile)&&$suffix!=='DEV')
            ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0')self::deny();
    }
    public static function schema(): string
    {
        if (self::suffix() !== 'PROD') return match(self::suffix()){'DEV'=>'web_dev','PRE'=>'web_pre',default=>''};
        // This policy is deployed in independent PHP roots. Resolve the
        // commercial target using the local connector, never the history DB.
        if (is_file(__DIR__.'/SifDatabaseCredentialBoundary.php')) {
            require_once __DIR__.'/SifDatabaseCredentialBoundary.php';
            return SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db');
        }
        if (is_file(__DIR__.'/IntranetIdentityEnvironment.php')) {
            require_once __DIR__.'/IntranetIdentityEnvironment.php';
            return IntranetIdentityEnvironment::commercialWebSchema();
        }
        require_once __DIR__.'/WebRuntimeSecrets.php';
        $name = trim((string)WebRuntimeSecrets::databaseValue('WEB_DB_NAME'));
        if (!in_array($name,['gestio','web'],true)) self::deny();
        return $name;
    }
    public static function settings(string $profile,array $base): array
    {
        if($profile==='COURSE_TERMS')self::deny(); // central PAY owner, not a dedicated credential
        if(!self::requested()){if(self::courseChange($profile))self::deny();return $base;}
        self::qualify($profile);
        if($profile==='LEGACY_SHARED')self::deny(); // not a dedicated writer credential
        // UC071 INTRA uses the existing private WEB bundle, not another account.
        // Its exact DML scope is verified in the session below, not by sharing
        // or relaxing the physical grants policies of other owner profiles.
        if($profile==='COURSE_CHANGE_INTRA'){
            $configured=self::courseChangeIntraBase();
            if($base!==$configured)self::deny();
            return $configured;
        }
        $prefix='SIF_TRANSITIONAL_'.$profile.'_'.self::suffix();
        $user=getenv($prefix.'_USER');$password=getenv($prefix.'_PASSWORD');
        if(!is_string($user)||trim($user)===''||!is_string($password)||$password===''
            ||($base['name']??null)!==self::schema()||empty($base['host'])
            ||str_starts_with(strtolower($base['host']),'p:')
            ||strcasecmp($user,(string)($base['user']??''))===0||$password===($base['password']??null))self::deny();
        self::assertIndependent($user,$password,$profile);
        $base['user']=$user;$base['password']=$password;
        return $base;
    }
    /** INTRA certificate DEV only: canonical WEB bundle, with an independent
     * session and exact SQL checked by IntranetCertificateDevWebWriter.
     * Do not change settings()/assertGrants() for other profiles or PRE/PROD. */
    public static function certificateDevSettings(): array
    {
        if (self::suffix() !== 'DEV' || getenv('SIF_AEAT_ENABLED') !== '0'
            || getenv('SIF_FISCAL_QR_ENABLED') !== '0') self::deny();
        if (self::requested()) self::qualify('CERTIFICATE');
        require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
        $base=IntranetLegacyDatabaseConfig::read('WEB');
        self::assertNoOtherCredentials($base['user'],$base['password'],'CERTIFICATE',true);
        return $base;
    }

    /** DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01: no shared
     * legacy writer exemption. Only IntranetStudentAdminWebWriter consumes
     * this canonical DEV bundle and qualifies the exact administrative CAS. */
    public static function studentAdminDevSettings(): array
    {
        if (self::suffix()!=='DEV' || getenv('SIF_AEAT_ENABLED')!=='0'
            || getenv('SIF_FISCAL_QR_ENABLED')!=='0') self::deny();
        if (self::requested() && (getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1')) self::deny();
        require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
        $base=IntranetLegacyDatabaseConfig::read('WEB');
        self::assertNoOtherCredentials($base['user'],$base['password'],'STUDENT_ADMIN',true);
        return $base;
    }

    private static function courseChangeIntraBase():array
    {
        self::qualify('COURSE_CHANGE_INTRA');
        require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
        $base=IntranetLegacyDatabaseConfig::read('WEB');
        self::assertNoOtherCredentials($base['user'],$base['password'],'COURSE_CHANGE_INTRA',true);
        return $base;
    }

    public static function assertIndependent(string $user,string $password,string $profile): void
    {
        if($profile==='COURSE_TERMS')self::deny(); // never provision a dedicated terms account
        if(!self::requested()){if(self::courseChange($profile))self::deny();return;}
        self::qualify($profile);
        if(trim($user)===''||$password==='')self::deny();
        if($profile==='COURSE_CHANGE_INTRA'){
            // Compatibility name: this owner now proves the canonical existing
            // WEB bundle, not a separately provisioned credential.
            $base=self::courseChangeIntraBase();
            if($user!==$base['user']||!hash_equals($base['password'],$password))self::deny();
            return;
        }
        self::assertNoOtherCredentials($user,$password,$profile,false);
    }
    private static function assertNoOtherCredentials(string $user,string $password,string $profile,bool $reuseWeb):void
    {
        $prefixes=['WEB_DB','SIF_DB','SIF_LEGACY_DB','SIF_LEGACY_INTRANET_DB','SIF_LEGACY_HISTORY_DB','INTRA_STUDENT_AUDIT_DB','SIF_UC002_WEB_WRITER',
            'SIF_CLAIM_WEB_WRITER','SIF_REDSYS_WEB_WRITER','SIF_UC047_WEB_WRITE'];
        $existing=['DISCOUNT_DOCUMENTARY'=>'SIF_UC116_WEB_WRITE','DISCOUNT_NOVICE'=>'SIF_NOVICE_WEB_WRITE',
            'CANCELLATION'=>'SIF_ENROLLMENT_CANCELLATION_WEB','DISCOUNT_SENSITIVE'=>'SIF_UC020B_WEB_WRITE',
            'COURSE_CHANGE_SIF'=>'SIF_UC071_WEB_WRITE'];
        foreach($existing as $other=>$prefix)if($other!==$profile)$prefixes[]=$prefix;
        foreach(array_keys(self::PROFILES) as $other) {
            if($other!==$profile)$prefixes[]='SIF_TRANSITIONAL_'.$other.'_'.self::suffix();
            foreach(['DEV','PRE','PROD'] as $target)if($target!==self::suffix())$prefixes[]='SIF_TRANSITIONAL_'.$other.'_'.$target;
        }
        foreach($prefixes as $prefix){
            // Canonical existing WEB identities were validated (including same DEV
            // DSN for SIF_LEGACY_DB) by IntranetLegacyDatabaseConfig; never reuse
            // another operational, fiscal or PRE/PROD writer.
            if($reuseWeb&&in_array($prefix,['WEB_DB','SIF_LEGACY_DB'],true))continue;
            $u=getenv($prefix.'_USER');$p=getenv($prefix.'_PASSWORD');
            if((is_string($u)&&$u!==''&&strcasecmp($u,$user)===0)
                ||(is_string($p)&&$p!==''&&$p===$password))self::deny();
        }
    }
    public static function assertMysqli(mysqli $db,string $profile): void
    {
        if($profile==='COURSE_TERMS')self::deny(); // central PAY owner
        if(!self::requested()){if(self::courseChange($profile))self::deny();return;}
        self::qualify($profile);
        $stage = 'SCHEMA';
        try {
            if($profile==='COURSE_CHANGE_INTRA'){
                $stage='UC071_NATIVE_SQL_PREFLIGHT';
                require_once __DIR__.'/IntranetCourseChangeWebScope.php';
                IntranetCourseChangeWebScope::assertMysqli($db,self::courseChangeIntraBase()['user']);
                return;
            }
            $r=$db->query('SELECT DATABASE(), @@GLOBAL.partial_revokes');
            $row=$r->fetch_row();$r->free();
            if(($row[0]??null)!==self::schema())self::deny();
            $stage = 'GRANTS_QUERY';
            $r=$db->query('SHOW GRANTS FOR CURRENT_USER()');
            $grants=array_column($r->fetch_all(MYSQLI_NUM),0);$r->free();
            $stage = 'GRANTS_POLICY';
            self::assertGrants($grants,self::schema(),$profile,(string)$row[1]==='1');
        } catch(Throwable $e){
            if($profile==='COURSE_CHANGE_INTRA'&&$e instanceof IntranetCourseChangeWebQualificationFailure){
                error_log('INTRA_UC071_WEB_PREFLIGHT stage='.$e->stage.' probe='.$e->probe.' mysql_errno='.$e->mysqlErrno);
                throw $e;
            }
            $errno=$e instanceof mysqli_sql_exception?(int)$e->getCode():0;
            error_log('WEB_DEDICATED_WRITER_REJECTED profile='.$profile.' stage='.$stage.' mysql_errno='.$errno);
            self::deny();
        }
    }
    public static function assertPdo(PDO $db,string $profile,bool $journal=false): void
    {
        if(!self::requested()&&$profile!=='COURSE_TERMS'){if(self::courseChange($profile))self::deny();return;}
        self::qualify($profile);
        try {
            if($profile==='COURSE_CHANGE_INTRA'){
                require_once __DIR__.'/IntranetCourseChangeWebScope.php';
                IntranetCourseChangeWebScope::assertPdo($db,self::courseChangeIntraBase()['user']);
                return;
            }
            if($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
                ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))self::deny();
            $row=$db->query('SELECT DATABASE(), @@GLOBAL.partial_revokes')->fetch(PDO::FETCH_NUM);
            if(($row[0]??null)!==self::schema())self::deny();
            self::assertGrants($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN),
                self::schema(),$profile,(string)$row[1]==='1',$journal);
        }catch(Throwable){self::deny();}
    }
    /** Exact column grants; no broad writes, roles, proxy or delegation. The only
     * cross-schema exception is the named INTRA table of a DEV owner.
     * SELECT on the one WEB schema is needed by existing business validations.
     */
    public static function assertGrants(array $grants,string $schema,string $profile,bool $literal=false,bool $journal=false): void
    {
        if(!isset(self::PROFILES[$profile])||!in_array($schema,['web_dev','web_pre','gestio','web'],true)||!$grants)self::deny();
        if(self::intraTable($profile)!==null&&$schema!=='web_dev')self::deny();
        $expected=self::PROFILES[$profile];$actual=[];$read=false;
        if ($journal) {
            if ($profile!=='CANCELLATION' || $schema!=='web_pre' || self::suffix()!=='PRE') self::deny();
            $expected['intra_course_cancellation_2008']=[
                'INSERT'=>['enrollment_id','request_id','actor','source_hash','input_hash','decision_json','phase'],
                'UPDATE'=>['source_hash','input_hash','decision_json','phase'],
            ];
        }
        $intra=self::intraTable($profile);$intraRead=false;
        foreach($grants as $grant){
            if(!is_string($grant)||preg_match('/\bWITH\s+(?:GRANT|ADMIN)\s+OPTION\b/i',$grant)
                ||!preg_match('/^GRANT (.+) ON (\*|\x60[^\x60]+\x60)\.(\*|\x60[^\x60]+\x60) TO (.+)$/iD',$grant,$m))self::deny();
            $db=trim($m[2],'`');$table=trim($m[3],'`');
            if(strcasecmp($m[1],'USAGE')===0&&$db==='*'&&$table==='*')continue;
            $isIntra=$intra!==null&&$table===$intra;
            $dbExpected=$isIntra?'intra_dev':($table==='*'&&!$literal?str_replace('_','\\_',$schema):$schema);
            if($db!==$dbExpected)self::deny();
            foreach(preg_split('/,(?![^()]*\))/',$m[1]) as $priv){
                $priv=trim($priv);
                if(strcasecmp($priv,'SELECT')===0){if($isIntra)$intraRead=true;elseif($table==='*')$read=true;continue;}
                if($table==='*'||!preg_match('/^(INSERT|UPDATE)\s*\((.+)\)$/iD',$priv,$c))self::deny();
                $verb=strtoupper($c[1]);
                if(!isset($expected[$table][$verb]))self::deny();
                foreach(explode(',',$c[2]) as $col){
                    if(!preg_match('/^\s*(?:\x60([a-zA-Z0-9_ ]+)\x60|([a-zA-Z0-9_]+))\s*$/D',$col,$a))self::deny();
                    $name=strtolower($a[1]!==''?$a[1]:($a[2]??''));
                    if(!in_array($name,$expected[$table][$verb],true))self::deny();
                    $actual[$table][$verb][$name]=true;
                }
            }
        }
        if(!$read||($intra!==null&&!$intraRead))self::deny();
        if($profile==='LEGACY_SHARED')return; // optional safe academic subset, never enrollment or allocation
        foreach($expected as $table=>$verbs)foreach($verbs as $verb=>$columns)foreach($columns as $col)
            if(!isset($actual[$table][$verb][$col]))self::deny();
    }
    /** Only on the exact connection already proved to have the narrow grants.
     * SQL validity and column enforcement are MySQL's responsibility.
     */
    public static function assertPrepared(string $sql,string $profile): void
    {
        self::qualify($profile);
        if(preg_match('/^\s*SELECT\b/i',$sql)){\TransitionalLegacyWriterGuard::assertSql($sql);return;}
        if($profile==='COURSE_CHANGE_INTRA'){
            require_once __DIR__.'/IntranetCourseChangeWebScope.php';
            IntranetCourseChangeWebScope::mutation($sql);
            return;
        }
        if(!preg_match('/^\s*(INSERT\s+INTO|UPDATE)\s+(?:(`?intra_dev`?)\.)?`?([a-zA-Z0-9_]+)`?(?:\s|\()/i',$sql,$m))self::deny();
        $verb=strtoupper($m[1])==='UPDATE'?'UPDATE':'INSERT';
        $table=$m[3];$intra=self::intraTable($profile);
        if(($m[2]!==''&&$table!==$intra)||($m[2]===''&&$table===$intra)
            ||!isset(self::PROFILES[$profile][$table][$verb]))self::deny();
    }
}
