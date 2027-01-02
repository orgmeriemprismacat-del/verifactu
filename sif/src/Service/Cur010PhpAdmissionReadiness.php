<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** PHP-only admission qualification. A schema and cooperative mutex alone
 * cannot establish that an independently deployed shared-account writer
 * participates. The private evidence is an operational attestation, not a flag
 * or a substitute for testing all actual writers. */
final class Cur010PhpAdmissionReadiness
{
    private const TABLES=['curs','inscripcions','intra_course_cancellation_2008','intra_cur010_edition_admission','intra_cur010_specialist_academic','regal','respGrups'];
    // Only the tables common to every edition cancellation. Child journals
    // are verified against the actual manifest before allocating its SIF root.
    private const RUNTIME_TABLES=['curs','cursos','aula','inscripcions','intra_cur010_edition_admission'];
    public const FAC044_SCHEMA_PROFILE='FAC044_WEB_SCOPE_V1';
    private const CHANNELS=['ALUMNE','CRONS','EXTERNAL_SQL','INTRANET','PAY','TUTOR','WEB'];
    private static function sha(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function rows(PDO $db,string $sql):array
    {return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);}
    public static function schemaDigest(PDO $db):string
    {return self::schema($db,false);}

    /** Independently bound FAC044 schema: legacy keys are admissible only
     * together with the live scope verification performed by the native owner.
     * CUR010's strict future qualification continues using its original digest. */
    public static function fac044SchemaDigest(PDO $db):string
    {return self::schema($db,false,true);}

    private static function schema(PDO $db,bool $runtime,bool $fac044=false):string
    {
        $expected=$fac044 && getenv('SIF_ENV')==='preproduction'?'web_pre':'web_dev';
        if ($db->query('SELECT DATABASE()')->fetchColumn()!==$expected)
            throw new \RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE');
        $required=$fac044?array_values(array_unique(array_merge(self::TABLES,self::RUNTIME_TABLES)))
            :($runtime?self::RUNTIME_TABLES:self::TABLES);
        $tables="'".implode("','",$required)."'";
        $engines=self::rows($db,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($tables) ORDER BY BINARY TABLE_NAME");
        $actual=array_column($engines,'ENGINE','TABLE_NAME');
        foreach ($required as $t) {
            if (($actual[$t]??null)!=='InnoDB') {
                $reason=!array_key_exists($t,$actual)?'CUR010_WEB_TABLE_MISSING_':'CUR010_WEB_ENGINE_';
                throw new \RuntimeException($reason.strtoupper($t));
            }
        }
        $columns=self::rows($db,"SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,COLLATION_NAME,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($tables) ORDER BY BINARY TABLE_NAME,ORDINAL_POSITION");
        $by=[];foreach ($columns as $c) $by[$c['TABLE_NAME']][$c['COLUMN_NAME']]=$c;
        $marker=$by['intra_cur010_edition_admission']??[];
        foreach (['ANY','MES','CURS'] as $key) {
            $c=$by['curs'][$key]??null;$a=$marker[$key]??null;
            if (!$c||!$a||$c['COLUMN_TYPE']!==$a['COLUMN_TYPE']||$c['COLLATION_NAME']!==$a['COLLATION_NAME']||$a['IS_NULLABLE']!=='NO')
                throw new \RuntimeException('CUR010_WEB_MARKER_KEY_'.$key);
        }
        $r=$marker['REQUEST_ID']??[];
        if ($runtime && isset($by['curs']['CUR010_ADMISSION_REQUEST']))
            throw new \RuntimeException('CUR010_WEB_LEGACY_MARKER');
        if (isset($by['curs']['CUR010_ADMISSION_REQUEST'])||($r['COLUMN_TYPE']??null)!=='char(32)'||($r['COLLATION_NAME']??null)!=='ascii_bin'||($r['IS_NULLABLE']??null)!=='NO')
            throw new \RuntimeException('CUR010_WEB_MARKER_SCHEMA');
        $indexes=self::rows($db,"SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($tables) ORDER BY BINARY TABLE_NAME,BINARY INDEX_NAME,SEQ_IN_INDEX");
        $groups=[];foreach ($indexes as $ix) $groups[$ix['TABLE_NAME']][$ix['INDEX_NAME']][]=$ix;
        $exact=static function(array $parts,array $keys,bool $ordered):bool {
            if (count($parts)!==count($keys)) return false;
            foreach ($parts as $p) if ((int)$p['NON_UNIQUE']!==0||$p['SUB_PART']!==null) return false;
            $actual=array_column($parts,'COLUMN_NAME');
            if (!$ordered) {sort($actual);sort($keys);}
            return $actual===$keys;
        };
        if (!$exact($groups['intra_cur010_edition_admission']['PRIMARY']??[],['ANY','MES','CURS'],true)) throw new \RuntimeException('CUR010_WEB_MARKER_PK');
        $unique=false;foreach ($groups['curs']??[] as $parts) if ($exact($parts,['ANY','MES','CURS'],false)) $unique=true;
        $idpag=false;foreach ($groups['inscripcions']??[] as $parts) if (($parts[0]['COLUMN_NAME']??null)==='IDPAG'&&$parts[0]['SUB_PART']===null) $idpag=true;
        if (!$runtime&&!$fac044) {
            if (!$unique) throw new \RuntimeException('CUR010_WEB_EDITION_UNIQUE_INDEX');
            if (!$idpag) throw new \RuntimeException('CUR010_WEB_IDPAG_INDEX');
        } else {
            // PrisMa's original curs uses PRIMARY KEY (ID_CURS), with
            // separate indexes on ANY/MES/CURS. Accept that actual identity
            // instead of requiring a new composite unique index in DEV.
            // Every command still checks exactly one parent under edition
            // lock and FOR UPDATE, then exact roster/marker/commit readback.
            $legacy=false;
            foreach ($groups['curs']??[] as $parts) if ($exact($parts,['ID_CURS'],true)) $legacy=true;
            if (!$unique&&!$legacy) throw new \RuntimeException('CUR010_WEB_COURSE_ID_KEY');
            $enrollment=false;
            foreach ($groups['inscripcions']??[] as $parts) if ($exact($parts,['ID'],true)) $enrollment=true;
            if (!$enrollment) throw new \RuntimeException('CUR010_WEB_ENROLLMENT_ID_KEY');
            // A leading IDPAG index improves family lookups; it is retained
            // in the strict future CUR010 qualification, not a global DEV
            // blocker. FAC044 independently checks full IDPAG membership and
            // exactly one matching edition at every live ownership checkpoint.
            if ($fac044) {
                foreach (['ID','IDPAG','ANY','MES','CURS'] as $name)
                    if (!isset($by['inscripcions'][$name]))
                        throw new \RuntimeException('FAC044_WEB_MEMBER_COLUMN_MISSING');
            }
        }
        $metadata=[$engines,$columns,$indexes];
        return hash('sha256',json_encode($fac044?[self::FAC044_SCHEMA_PROFILE,$metadata]:$metadata,JSON_THROW_ON_ERROR));
    }
    /** The actual installed PAY files, not a git label or a simulated release. */
    public static function releaseDigest():string
    {
        static $digest=null;
        if ($digest!==null) return $digest;
        $root=dirname(__DIR__,2);
        $paths=['config/pay-domain-deployment.json'];
        foreach (['src/Service','src/Repository','public/api','scripts/cron'] as $dir) {
            $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir,\FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) if ($file->isFile()&&$file->getExtension()==='php') $paths[]=substr($file->getPathname(),strlen($root)+1);
        }
        sort($paths,SORT_STRING);$hashes=[];
        foreach ($paths as $p) {
            if (!is_file($root.'/'.$p)||is_link($root.'/'.$p)||($hash=hash_file('sha256',$root.'/'.$p))===false)
                throw new \RuntimeException('CUR010_RELEASE_EVIDENCE');
            $hashes[$p]=$hash;
        }
        return $digest=hash('sha256',json_encode($hashes,JSON_THROW_ON_ERROR));
    }
    public static function validate(array $p,string $server,string $schema,string $release,int $now,bool $fac044=false):bool
    {
        $scope=$p['fac044_projection']??null;
        $proofSchema=$fac044&&is_array($scope)&&($scope['schema_profile']??null)===self::FAC044_SCHEMA_PROFILE
            ?($scope['schema_sha256']??null):($fac044?null:($p['schema_sha256']??null));
        if (($p['version']??null)!==1||($p['database']??null)!==($fac044 && getenv('SIF_ENV')==='preproduction'?'web_pre':'web_dev')||$server===''||($p['server_uuid']??null)!==$server
            ||!self::sha($schema)||!self::sha($release)||$proofSchema!==$schema||($p['pay_release_sha256']??null)!==$release
            ||!is_int($p['reviewed_at']??null)||!is_int($p['expires_at']??null)||$p['reviewed_at']>$now||$p['expires_at']<=$now
            ||$p['expires_at']-$p['reviewed_at']>7*86400||!is_string($p['reviewer']??null)||trim($p['reviewer'])==='') return false;
        $channels=$p['channels']??null;
        if (!is_array($channels)) return false;
        $names=array_keys($channels);sort($names);if ($names!==self::CHANNELS) return false;
        foreach ($channels as $name=>$c) {
            if (!is_array($c)||!in_array($c['status']??null,['CENTRALIZED','READ_ONLY','DISABLED'],true)||!self::sha($c['inventory_sha256']??null)) return false;
            if (in_array($name,['WEB','PAY','INTRANET'],true)&&$c['status']!=='CENTRALIZED') return false;
            if ($name==='EXTERNAL_SQL'&&$c['status']!=='DISABLED') return false;
        }
        // Actual competing owner tests, including independently deployed writers.
        $probe=$p['concurrency']??[];
        return ($p['external_direct_sql_excluded']??null)===true
            &&($probe['server_uuid']??null)===$server
            &&is_int($probe['first_session']??null)&&$probe['first_session']>0
            &&is_int($probe['second_session']??null)&&$probe['second_session']>0&&$probe['first_session']!==$probe['second_session']
            &&($probe['contender_blocked']??null)===true&&($probe['contender_after_release']??null)===true
            &&self::sha($probe['actual_writer_cases_sha256']??null);
    }
    private static function privateFile(string $file,int $max):?string
    {
        if (!is_file($file)||is_link($file)) return null;
        $mode=fileperms($file);$size=filesize($file);
        if ($mode===false||$size===false||($mode&0077)!==0||$size<1||$size>$max) return null;
        $bytes=file_get_contents($file);
        return is_string($bytes)&&$bytes!==''?$bytes:null;
    }
    /** FAC044 files must be read-only to PHP and read through the existing
     * bounded private-file reader (open identity/size verification). */
    private static function fac044PrivateFile(string $file,int $max,string $kind):string
    {
        clearstatcache(true,$file);
        if (!file_exists($file)&&!is_link($file)) throw new \DomainException($kind.'_MISSING');
        $mode=@fileperms($file);
        if (is_link($file)||!is_file($file)||!is_int($mode)||($mode&0077)!==0
            ||!is_readable($file)||is_writable($file))
            throw new \DomainException($kind.'_PERMISSIONS_UNSAFE');
        try {return RefundRegistrationEvidenceSource::readPrivateFile($file,$max);}
        catch (\Prisma\Sif\Exception\SifException) {throw new \DomainException($kind.'_INVALID');}
    }

    /** DEV transitional admission: validate actual schema only. Runtime owners
     * must independently hold and verify the edition/request leases and marker.
     * Operational writer accreditation remains separate and can be reapplied
     * after the responsible party reviews the deployed channels. */
    public static function runtimeReady(PDO $web):bool
    {return self::runtimeStatus($web)==='RUNTIME_READY';}

    /** Fixed safe codes; never return a raw PDO exception or data. */
    public static function runtimeStatus(PDO $web):string
    {
        if (getenv('SIF_ENV')!=='development') return 'SCHEMA_ENVIRONMENT';
        try {self::schema($web,true);return 'RUNTIME_READY';}
        catch (\RuntimeException $e) {
            $code=$e->getMessage();
            $known=['CUR010_WEB_SCHEMA_UNAVAILABLE','CUR010_WEB_MARKER_KEY_ANY','CUR010_WEB_MARKER_KEY_MES',
                'CUR010_WEB_MARKER_KEY_CURS','CUR010_WEB_LEGACY_MARKER','CUR010_WEB_MARKER_SCHEMA',
                'CUR010_WEB_MARKER_PK','CUR010_WEB_COURSE_ID_KEY','CUR010_WEB_ENROLLMENT_ID_KEY'];
            foreach (self::RUNTIME_TABLES as $t) {
                $known[]='CUR010_WEB_TABLE_MISSING_'.strtoupper($t);
                $known[]='CUR010_WEB_ENGINE_'.strtoupper($t);
            }
            return in_array($code,$known,true)?$code:'SCHEMA_METADATA_UNAVAILABLE';
        } catch (\Throwable) {return 'SCHEMA_METADATA_UNAVAILABLE';}
    }

    /** Child-only physical prerequisites, checked against the exact roster
     * before creating a durable root. Not documentary qualification. */
    public static function ownerDependenciesReady(PDO $web,array $owners):bool
    {
        try {
            if (getenv('SIF_ENV')!=='development'||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') return false;
            $tables=[];
            foreach ($owners as $owner) {
                if ($owner==='ORDINARY') {$tables[]='intra_course_cancellation_2008';continue;}
                if (!in_array($owner,['PACK','GRUP','USOC','REGAL'],true)) return false;
                $tables[]='intra_cur010_specialist_academic';
                $tables[]='regal'; // specialist scope reads gift relationships
                if ($owner==='GRUP') $tables[]='respGrups';
            }
            $tables=array_unique($tables);
            if ($tables===[]) return true;
            $quoted="'".implode("','",$tables)."'";
            $actual=array_column(self::rows($web,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($quoted)"),'ENGINE','TABLE_NAME');
            foreach ($tables as $t) if (($actual[$t]??null)!=='InnoDB') return false;
            return true;
        } catch (\Throwable) {return false;}
    }

    /** Diagnostic only: strict future CUR010 certification prerequisites.
     * Always return the known cause instead of an unlabelled null digest. */
    public static function strictSchemaDiagnostic(PDO $web):array
    {
        if (getenv('SIF_ENV')!=='development') return ['status'=>'SCHEMA_ENVIRONMENT','sha256'=>null];
        try {return ['status'=>'SCHEMA_READY','sha256'=>self::schemaDigest($web)];}
        catch (\Throwable $e) {return ['status'=>self::schemaFailureCode($e),'sha256'=>null];}
    }

    /** The FAC044 profile retains all required transactional tables, exact
     * primary identities and marker contract, without requiring the future
     * edition/IDPAG indexes. It is not proof of any live scope or writer. */
    public static function fac044SchemaDiagnostic(PDO $web):array
    {
        if (!TransitionalBusinessRuntime::individualCancellation()) return ['status'=>'SCHEMA_ENVIRONMENT','sha256'=>null];
        try {return ['status'=>'FAC044_SCHEMA_READY','sha256'=>self::fac044SchemaDigest($web)];}
        catch (\Throwable $e) {return ['status'=>self::schemaFailureCode($e),'sha256'=>null];}
    }

    private static function schemaFailureCode(\Throwable $e):string
    {
        $known=['CUR010_WEB_SCHEMA_UNAVAILABLE','CUR010_WEB_MARKER_KEY_ANY','CUR010_WEB_MARKER_KEY_MES',
            'CUR010_WEB_MARKER_KEY_CURS','CUR010_WEB_LEGACY_MARKER','CUR010_WEB_MARKER_SCHEMA',
            'CUR010_WEB_MARKER_PK','CUR010_WEB_COURSE_ID_KEY','CUR010_WEB_ENROLLMENT_ID_KEY',
            'CUR010_WEB_EDITION_UNIQUE_INDEX','CUR010_WEB_IDPAG_INDEX','FAC044_WEB_MEMBER_COLUMN_MISSING'];
        foreach (array_unique(array_merge(self::TABLES,self::RUNTIME_TABLES)) as $table) {
            $known[]='CUR010_WEB_TABLE_MISSING_'.strtoupper($table);
            $known[]='CUR010_WEB_ENGINE_'.strtoupper($table);
        }
        return $e instanceof \RuntimeException&&in_array($e->getMessage(),$known,true)
            ?$e->getMessage():'SCHEMA_METADATA_UNAVAILABLE';
    }

    /** Evidence-only certification. Never equate runtimeReady with qualification. */
    public static function qualified(PDO $web):bool
    {return self::diagnostic($web,false)==='QUALIFIED';}

    /** FAC044 reuses the same private accreditation and exact tested writer
     * inventory, but CUR010-only approval does not grant FAC044 coverage.
     * The additional scope must be explicitly reviewed by the custodian.
     * No generated evidence, default true or runtime flag. */
    public static function fac044Qualified(PDO $web):bool
    {return self::diagnostic($web,false,true)==='QUALIFIED';}

    public static function fac044ScopeValid(array $proof,string $casesDigest):bool
    {
        $scope=$proof['fac044_projection']??null;
        $channels=['CRONS','CUR010','EXTERNAL_SQL','FAC044_REFUND','FAC044_TRANSFER',
            'INTRANET_MONEY','PAY_CALLBACKS','UC071','WEB_PAYMENTS'];
        if (!is_array($scope) || ($scope['reviewed']??null)!==true
            || ($scope['schema_profile']??null)!==self::FAC044_SCHEMA_PROFILE
            || !self::sha($scope['schema_sha256']??null)
            || !self::sha($casesDigest)
            || ($scope['writer_cases_sha256']??null)!==$casesDigest
            || ($proof['concurrency']['actual_writer_cases_sha256']??null)!==$casesDigest
            || !is_array($scope['cases']??null)) return false;
        $actual=$scope['cases'];sort($actual,SORT_STRING);
        return $actual===$channels;
    }

    /** Safe status for developer diagnostics. No proof is created here. */
    public static function diagnostic(PDO $web,bool $inspectSchema=true,bool $fac044=false):string
    {
        if (getenv('SIF_ENV')!=='development' && (!$fac044 || !TransitionalBusinessRuntime::individualCancellation())) return 'PROOF_INVALID';
        $dir=dirname(__DIR__,2).'/private/config';
        $schema=null;
        if ($inspectSchema) {
            try {$schema=$fac044?self::fac044SchemaDigest($web):self::schemaDigest($web);}
            catch (\Throwable) {return 'SCHEMA_INVALID';}
        }
        try {
            if ($fac044) {
                try {RefundRegistrationEvidenceSource::assertPrivateDirectory($dir);}
                catch (\Prisma\Sif\Exception\SifException) {return 'PROOF_DIRECTORY_UNSAFE';}
                clearstatcache(true,$dir);
                if (is_writable($dir)) return 'PROOF_DIRECTORY_UNSAFE';
            }
            $path=$dir.'/cur010-php-admission-proof.json';
            $raw=$fac044?self::fac044PrivateFile($path,65536,'PROOF'):self::privateFile($path,65536);
            if ($raw===null) return 'PROOF_MISSING';
            $p=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if ($schema===null) {
                try {$schema=$fac044?self::fac044SchemaDigest($web):self::schemaDigest($web);}
                catch (\Throwable $e) {return self::schemaFailureCode($e);}
            }
            if (!is_array($p)||!self::validate($p,(string)$web->query('SELECT @@server_uuid')->fetchColumn(),$schema,self::releaseDigest(),time(),$fac044)) return 'PROOF_INVALID';
            $inventories=[];
            foreach (self::CHANNELS as $channel) {
                $path=$dir.'/cur010-php-admission-'.strtolower($channel).'.json';
                $bytes=$fac044?self::fac044PrivateFile($path,2097152,'INVENTORY'):self::privateFile($path,2097152);
                if ($bytes===null||!hash_equals($p['channels'][$channel]['inventory_sha256'],hash('sha256',$bytes))) return 'INVENTORY_INVALID';
                if ($fac044) {
                    $inventory=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
                    if (!is_array($inventory)) return 'INVENTORY_INVALID';
                    $inventories[$channel]=$inventory;
                }
            }
            $path=$dir.'/cur010-php-admission-writer-cases.ndjson';
            $cases=$fac044?self::fac044PrivateFile($path,2097152,'WRITER_CASES'):self::privateFile($path,2097152);
            if ($cases===null || !hash_equals($p['concurrency']['actual_writer_cases_sha256'],hash('sha256',$cases)))
                return 'WRITER_CASES_INVALID';
            if ($fac044) {
                if (!self::fac044ScopeValid($p,hash('sha256',$cases))) return 'FAC044_SCOPE_UNVERIFIED';
                if (!Fac044WriterAccreditation::valid($p,$inventories,$cases)) return 'FAC044_WRITER_CASES_UNVERIFIED';
            }
            return 'QUALIFIED';
        } catch (\DomainException $e) {
            $code=$e->getMessage();
            return $fac044&&in_array($code,[
                'PROOF_MISSING','PROOF_PERMISSIONS_UNSAFE','PROOF_INVALID',
                'INVENTORY_MISSING','INVENTORY_PERMISSIONS_UNSAFE','INVENTORY_INVALID',
                'WRITER_CASES_MISSING','WRITER_CASES_PERMISSIONS_UNSAFE','WRITER_CASES_INVALID',
            ],true)?$code:'PROOF_INVALID';
        } catch (\Throwable) {return 'PROOF_INVALID';}
    }
}
