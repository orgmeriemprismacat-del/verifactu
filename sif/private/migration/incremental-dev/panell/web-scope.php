<?php
declare(strict_types=1);
// Exclusively the private DEV migration owner. Never a general PAY reader/writer.
if(PHP_SAPI!=='cli'&&!defined('PRISMA_BATCH_PRIVATE'))exit(1);

use Prisma\Sif\Service\FiscalRuntimeFlags;

final class DevMigrationWebScope
{
    /** Exact canonical WEB account; no new credential, fallback or posted DSN. */
    public static function dsn(array $bundle,array $expected,string $schema): string
    {
        foreach(['dsn','user','password'] as $key){
            if(!is_string($bundle[$key]??null)||$bundle[$key]===''||
                !is_string($expected[$key]??null)||!hash_equals($expected[$key],$bundle[$key]))
                throw new DomainException('CONFIG_MISMATCH');
        }
        if(!empty($bundle['options']))throw new DomainException('CONFIG_MISMATCH');
        $dsn=$bundle['dsn'];
        if(!str_starts_with($dsn,'mysql:'))throw new DomainException('DSN_INVALID');
        $parts=[];
        foreach(explode(';',substr($dsn,6)) as $part){
            if($part==='')continue;
            if(!str_contains($part,'='))throw new DomainException('DSN_INVALID');
            [$key,$value]=array_map('trim',explode('=',$part,2));
            if(!in_array($key,['host','port','dbname','charset'],true)||isset($parts[$key])||
                $value===''||preg_match('/[\x00-\x1f\x7f]/',$value))throw new DomainException('DSN_INVALID');
            $parts[$key]=$value;
        }
        $port=$parts['port']??'3306';
        if(($parts['dbname']??null)!==$schema||empty($parts['host'])||
            str_starts_with(strtolower($parts['host']),'p:')||($parts['charset']??'utf8mb4')!=='utf8mb4'||
            !ctype_digit($port)||(int)$port<1||(int)$port>65535)throw new DomainException('DSN_INVALID');
        return $dsn;
    }

    /** No PDO is returned to the browser or a generic PAY service. */
    public static function open(array $runtime,array $configured): PDO
    {
        if(($runtime['env']??null)!=='development'||getenv('SIF_ENV')!=='development'||
            FiscalRuntimeFlags::aeatEnabled()||FiscalRuntimeFlags::qrEnabled()||
            getenv('SIF_AEAT_PRODUCTION_ENABLED')==='1'||isset($runtime['shared_dev_owner'])||
            ($runtime['legacy_db_profile']??'reader')!=='reader')throw new DomainException('DEV_SCOPE');
        \SifDatabaseCredentialBoundary::assertSafe($runtime);
        $bundle=$runtime['legacy_db']??[];
        $dsn=self::dsn($configured,$bundle,'web_dev');
        $db=new PDO($dsn,$bundle['user'],$bundle['password'],[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_TIMEOUT=>3
        ]);
        if($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'||$db->inTransaction())
            throw new DomainException('WRONG_SCHEMA');
        // Keep the same charset as the canonical PAY connection without changing server configuration.
        $db->exec('SET NAMES utf8mb4');
        $who=$db->query('SELECT CURRENT_USER()')->fetchColumn();
        if(!is_string($who)||$who==='')throw new DomainException('WEB_IDENTITY');
        unset($who);
        return $db;
    }

    private static function quote(string $name):string
    {
        if($name===''||strlen($name)>128||preg_match('/[\x00-\x1f\x7f]/',$name))
            throw new DomainException('WEB_CATALOG');
        return '`'.str_replace('`','``',$name).'`';
    }

    /**
     * Closed catalogue of ordinary ROWS and specialised WEB writes already owned
     * by base.php, preus.php, canvi.php, runner.php. Excludes params, intranet,
     * review routes, deletion and arbitrary SQL. Not a grant change.
     */
    public static function catalog(array $map):array
    {
        $catalog=[];
        foreach($map as $t=>$m){
            if(($m['dest']??null)!=='web_dev'||in_array($t,['params','intranet'],true))continue;
            if(!is_string($t)||!preg_match('/^[a-zA-Z0-9_]+$/D',$t)||!is_array($m['cols']??null)||
                !$m['cols']||!is_array($m['pk']??null)||!$m['pk']||array_diff($m['pk'],$m['cols']))
                throw new DomainException('WEB_CATALOG');
            $extra=match($t){
                'inscripcions'=>['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','USOC_PAYMENT_MODEL'],
                'respGrups'=>['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'],default=>[]
            };
            $catalog[$t]=['read'=>['*'],'insert'=>array_values(array_unique([...$m['cols'],...$extra])),
                'update'=>array_values(array_unique([...array_diff($m['cols'],$m['pk']),...($t==='inscripcions'?['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT']:[])])),'keys'=>$m['pk']];
        }
        $extra=[
            'prisma_migration_v3'=>['read'=>['job_key','body_hash','evidence'],
                'insert'=>['job_key','body_hash','plan_hash','job_type','evidence']],
            'idpag_sequence'=>['read'=>['ID','LAST_IDPAG'],'insert'=>['ID','LAST_IDPAG'],'update'=>['LAST_IDPAG'],'keys'=>['ID']],
            'uc107_enrollment_receipt'=>['read'=>['ID_INSC','IDPAG']],
            'course_enrollment_attempt_journal'=>['read'=>['ID_INSC','IDPAG']],
            'fact_rels'=>['read'=>['*'],'insert'=>['FACTURA_RELACIONADA','SIF_UUID_FACTURA','TIPUS_DOCUMENT','FORMA_PAGAMENT','SYNC_STATE','IDEMPOTENCY_KEY']],
            'course_enrollment_pricing_snapshot'=>['read'=>['*'],'insert'=>['ID_INSC','IDPAG','BASE_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT','DISCOUNT_KIND','DISCOUNT_CODE','DISCOUNT_MODE','DISCOUNT_PCT','PROMOTION_REF_ID']],
            'usoc_affiliate_enrollment_price_snapshot'=>['read'=>['*'],'insert'=>['ID_INSC','IDPAG','BASE_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT','ID_PREU','COURSE_YEAR','COURSE_MONTH','COURSE_CODE','COURSE_HOURS','DISCOUNT_REF_ID']],
            'historical_course_change_evidence'=>['read'=>['*'],'insert'=>['SOURCE_ENROLLMENT_ID','TARGET_ENROLLMENT_ID','SOURCE_COURSE_KEY','TARGET_COURSE_KEY','SOURCE_ENROLLED_AT','TARGET_ENROLLED_AT','SOURCE_CANCELLED_AT','SOURCE_IDPAG_SNAPSHOT','TARGET_IDPAG_SNAPSHOT','SOURCE_INVOICE_REF_SNAPSHOT','TARGET_INVOICE_REF_SNAPSHOT','SOURCE_AMOUNT_SNAPSHOT','TARGET_AMOUNT_SNAPSHOT','TARGET_PAID_SNAPSHOT','MANAGEMENT_FEE_HINT','MANAGEMENT_FEE_AMOUNT','EVIDENCE_RULE','EVIDENCE_HASH','EVIDENCE_JSON','SIF_SYNC_STATUS','FINANCIAL_REVIEW_STATUS']],
        ];
        foreach($extra as $table=>$spec){
            if(isset($catalog[$table]))throw new DomainException('WEB_CATALOG_COLLISION');
            $catalog[$table]=$spec;
        }
        if(!isset($catalog['inscripcions'],$catalog['cursos']))throw new DomainException('WEB_CATALOG');
        // Check the migration ledger and inscription core first; everything else follows.
        $first=[];
        foreach(['prisma_migration_v3','inscripcions','idpag_sequence','cursos'] as $name)$first[$name]=$catalog[$name];
        return $first+$catalog;
    }

    /** Only EXPLAIN statements with constant empty predicates; never EXPLAIN ANALYZE. */
    public static function probeStatements(array $catalog):array
    {
        $statements=[];
        foreach($catalog as $table=>$spec){
            $t=self::quote($table);
            foreach($spec as $kind=>$cols){
                if($kind==='keys'||!$cols)continue;
                $quoted=array_map([self::class,'quote'],$cols);
                $sql=match($kind){
                    'read'=>'EXPLAIN SELECT '.($cols===['*']?'*':implode(',',$quoted)).' FROM '.$t.' WHERE 1=0',
                    'insert'=>'EXPLAIN INSERT INTO '.$t.' ('.implode(',',$quoted).') SELECT '.implode(',',array_fill(0,count($cols),'NULL')).' WHERE 1=0',
                    'update'=>'EXPLAIN UPDATE '.$t.' SET '.implode(',',array_map(fn($col)=>$col.'='.$col,$quoted)).' WHERE 1=0',
                    default=>throw new DomainException('WEB_CATALOG')
                };
                $statements[]=[$table,$kind,$sql];
            }
        }
        return $statements;
    }

    /** Closed, sanitized permission/structure outcome. No query or row data returned. */
    public static function probe(PDO $db,array $map,int $budgetMs=8000):array
    {
        if($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'||$db->inTransaction())
            throw new DomainException('WRONG_SCHEMA');
        if($db->exec('SET SESSION lock_wait_timeout=2')===false)throw new DomainException('WEB_PROBE_TIMEOUT');
        $statements=self::probeStatements(self::catalog($map));
        $result=['total'=>count($statements),'checked'=>0,'ok'=>0,'failed'=>[],'status'=>'PENDENT'];
        $deadline=hrtime(true)+max(0,$budgetMs)*1000000;
        foreach($statements as [$table,$kind,$sql]){
            if(hrtime(true)>=$deadline)break;
            $result['checked']++;
            try{
                $q=$db->prepare($sql);
                if(!$q||!$q->execute())throw new RuntimeException('EXPLAIN_FAILED');
                $q->closeCursor();
                $result['ok']++;
            }catch(Throwable $e){
                $n=$e instanceof PDOException?(int)($e->errorInfo[1]??0):0;
                $code=match($n){
                    1044,1045,1142,1143,1227,1370=>'PERMIS_DENEGAT',
                    1054,1146,1136,1364,3105=>'ESTRUCTURA_PENDENT',
                    1064,1235,1295,1792=>'EXPLAIN_NO_VERIFICAT',
                    2002,2003,2006,2013=>'CONNEXIO',
                    default=>'NO_VERIFICAT'
                };
                $result['failed'][]=['table'=>$table,'operation'=>$kind,'reason'=>$code.($n>0&&$n<65536?' ('.$n.')':'')];
                if($code==='CONNEXIO')break;
            }
        }
        $result['status']=$result['failed']?'REVISIO_NECESSARIA':
            ($result['checked']===$result['total']?'CATALOG_EXPLAIN_OK':'COMPROVACIO_INCOMPLETA');
        return $result;
    }

    /** A future apply verifies the exact native SQL shape once per WEB session.
     * Only the existing closed migration engine calls this, after its plan checks.
     */
    private static ?WeakMap $writers=null;
    public static function registerWriter(PDO $db,array $map):void
    {
        if(getenv('SIF_ENV')!=='development'||$db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new DomainException('WEB_SCOPE');
        self::$writers??=new WeakMap();
        self::$writers[$db]=['catalog'=>self::catalog($map),'seen'=>[]];
    }
    /** Exact SQL shapes emitted by insertRow(), patch() and the IDPAG CAS. */
    public static function assertWriteShape(array $catalog,string $sql,array $args):void
    {
        if(preg_match('/\AINSERT INTO `([a-zA-Z0-9_]+)` \((.+)\) VALUES \((\?(?:,\?)*)\)\z/D',$sql,$m)){
            $allowed=array_map([self::class,'quote'],$catalog[$m[1]]['insert']??[]);
            $cols=explode(',',$m[2]);
            if(!$allowed||array_diff($cols,$allowed)||count($cols)!==count(array_unique($cols))||
                count($cols)!==substr_count($m[3],'?')||count($args)!==count($cols))
                throw new DomainException('WEB_SCOPE_SQL');
            if($m[1]==='idpag_sequence'&&($cols!==['`ID`','`LAST_IDPAG`']||$args[0]!==1||!is_int($args[1])||$args[1]<0))
                throw new DomainException('WEB_SCOPE_SQL');
            return;
        }
        if($sql==='UPDATE idpag_sequence SET LAST_IDPAG=? WHERE ID=? AND LAST_IDPAG=?'&&count($args)===3&&
            ($catalog['idpag_sequence']['update']??[])===['LAST_IDPAG'])return;
        if(preg_match('/\AUPDATE `([a-zA-Z0-9_]+)` SET (.+) WHERE (.+)\z/D',$sql,$m)){
            if($m[1]==='idpag_sequence')throw new DomainException('WEB_SCOPE_SQL');
            $entry=$catalog[$m[1]]??[];
            if($m[1]==='inscripcions'&&(str_contains($m[2],'`TIPUS_DOCUMENT`')||str_contains($m[2],'`PAIS_EMISSOR_DOCUMENT`'))){
                if($sql!=='UPDATE `inscripcions` SET `TIPUS_DOCUMENT`=?,`PAIS_EMISSOR_DOCUMENT`=?,`antibug`=`antibug` WHERE `ID`=?'
                    ||count($args)!==3||!in_array($args[0],['DNI','NIE'],true)||$args[1]!=='ES'
                    ||($entry['keys']??[])!==['ID']||array_diff(['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','antibug'],$entry['update']??[])
                    ||!is_string($args[2])||!preg_match('/^[1-9][0-9]{0,9}$/D',$args[2]))
                    throw new DomainException('WEB_SCOPE_SQL');
                return;
            }

            $allowed=array_map(fn($col)=>self::quote($col).'=?',$entry['update']??[]);
            $set=explode(',',$m[2]);
            $where=implode(' AND ',array_map(fn($key)=>self::quote($key).'=?',$entry['keys']??[]));
            if(!$allowed||!$where||$m[3]!==$where||array_diff($set,$allowed)||
                count($set)!==count(array_unique($set))||count($args)!==count($set)+count($entry['keys']))
                throw new DomainException('WEB_SCOPE_SQL');
            return;
        }
        throw new DomainException('WEB_SCOPE_SQL');
    }
    public static function beforeWrite(PDO $db,string $sql,array $args):void
    {
        if(self::$writers===null||!isset(self::$writers[$db]))return;
        if(!$db->inTransaction())throw new DomainException('WEB_SCOPE_TRANSACTION');
        $state=self::$writers[$db];
        self::assertWriteShape($state['catalog'],$sql,$args);
        if(isset($state['seen'][$sql]))return;
        $q=$db->prepare('EXPLAIN '.$sql);
        if(!$q||!$q->execute($args))throw new DomainException('WEB_SCOPE_EXPLAIN');
        $q->closeCursor();
        // EXPLAIN can emit diagnostic notes (e.g. rewritten SQL). Do not carry
        // those into the following DML's fail-closed SHOW WARNINGS guard.
        $clean=$db->query('SELECT 1');
        if(!$clean)throw new DomainException('WEB_SCOPE_EXPLAIN');
        $clean->closeCursor();
        $state['seen'][$sql]=true;self::$writers[$db]=$state;
    }
}
