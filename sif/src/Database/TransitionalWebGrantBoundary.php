<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualLinkedRuntime;

/**
 * Check the actual grants of a known dedicated session, never its configured
 * username alone. Deliberately rejects inherited/unexpanded role grants,
 * wildcard DML, proxy, GRANT OPTION, EXECUTE and unfamiliar grant syntax.
 * Does not print account identifiers, GRANT text or credentials.
 */
final class TransitionalWebGrantBoundary
{
    private const PROFILES=[
        'reader'=>[],
        'legacy_guarded'=>['inscripcions'=>['nom','cognoms','correu','dni','telefon','adreca','codi_postal','poblacio',
            'perfil','titulacio','certificat','generat','obs cert','comentaris','observacions','insc_mailing',
            'correu_pendent_inici','correu_pendent_inici_gen','correu_info_certificat','enviat_correu_confirmacio',
            'correu_curs_superat','grup','reclamat','data_reclamacio'],'idpag_sequence'=>['last_idpag']],
        'shared_projection'=>['inscripcions'=>['pagament']],
        'payment_projection'=>['inscripcions'=>['pagament','data pag','insc curs']],
        'usoc_secretary'=>['inscripcions'=>['valid_desc','tipus_desc','a_pagar','usoc_payment_model','entitat']],
        'redsys_projection'=>['inscripcions'=>['pagament','data pag','insc curs','observacions']],
        'claim_projection'=>['inscripcions'=>['pagament','data pag','insc curs','observacions']],
        'invoice_summary'=>['inscripcions'=>['factura_relacionada','observacions'],'regal'=>['observacions'],
            'sif_legacy_summary_state'=>['version_no','num_visible','estat_cobrament','snapshot_hash','projection_key','updated_at']],
    ];

    // UC047 owns INSERT into exactly these versioned tables; immutable
    // history never receives UPDATE or DELETE.
    private const SUMMARY_INSERT=[
        'sif_legacy_summary_state'=>['uuid_factura','source_type','source_id','version_no','num_visible','estat_cobrament','snapshot_hash','projection_key'],
        'sif_legacy_summary_history'=>['uuid_factura','source_type','source_id','version_no','num_visible','estat_cobrament','snapshot_hash','projection_key'],
    ];

    public static function assertSession(PDO $db,string $kind,string $profile='reader'):void
    {
        ManualLinkedRuntime::assertCoherentFence();
        if(!ManualLinkedRuntime::fenceEnabled())return;
        $stage = 'SESSION';
        try{
            $schema=ManualLinkedRuntime::schema($kind);
            if($kind!=='web'&&$profile!=='reader')throw new \DomainException('Wrong writer target');
            if($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
                ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                ||$db->query('SELECT DATABASE()')->fetchColumn()!==$schema)
                throw new \DomainException('Wrong database session');
            $stage = 'SHOW_GRANTS';
            $rows=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
            $stage = 'SCHEMA_WILDCARD_MODE';
            // web and gestio have no SQL grant wildcard characters. The
            // MySQL-specific variable cannot affect the exact-name check for
            // these schemas, and need not exist on MariaDB/older MySQL.
            $literalSchemas=self::literalSchemaMode($db,$schema);
            $stage = 'GRANT_COMPARE';
            self::assertGrants($rows,$schema,$profile,$literalSchemas);
        }catch(\Throwable $error){
            error_log('PAY_WEB_GRANT_BOUNDARY stage=' . $stage . ' reason=' . self::safeFailureReason($error));
            throw SifException::unavailable('Transitional database privilege boundary not verified');
        }
    }

    private static function literalSchemaMode(PDO $db,string $schema):bool
    {
        if (preg_match('/^[a-zA-Z0-9]+$/D',$schema)===1) return false;
        return in_array($db->query('SELECT @@GLOBAL.partial_revokes')->fetchColumn(),[1,'1'],true);
    }

    /** Do not emit SHOW GRANTS, account names, SQL text or raw PDO messages. */
    private static function safeFailureReason(\Throwable $error):string
    {
        if ($error instanceof \PDOException) {
            return (int)($error->errorInfo[1]??0)===1193?'UNSUPPORTED_DB_VARIABLE':'DATABASE_FAILURE';
        }
        $fixed=[
            'Wrong writer target'=>'WRONG_WRITER_TARGET',
            'Wrong database session'=>'WRONG_DATABASE_SESSION',
            'Unknown grant profile'=>'UNKNOWN_GRANT_PROFILE',
            'Unexpanded or unsafe grant'=>'UNEXPANDED_OR_UNSAFE_GRANT',
            'Database wildcard or cross-database grant'=>'WILDCARD_OR_CROSS_DATABASE_GRANT',
            'Cross-database grant'=>'CROSS_DATABASE_GRANT',
            'Unexpected privilege'=>'UNEXPECTED_PRIVILEGE',
            'Unexpected writable table'=>'UNEXPECTED_WRITABLE_TABLE',
            'Unexpected grant column'=>'UNEXPECTED_GRANT_COLUMN',
            'Unexpected writable column'=>'UNEXPECTED_WRITABLE_COLUMN',
            'Schema reader grant missing'=>'SCHEMA_READER_GRANT_MISSING',
            'Required writer grant missing'=>'REQUIRED_WRITER_GRANT_MISSING',
            'Required versioned insert grant missing'=>'REQUIRED_VERSIONED_INSERT_GRANT_MISSING',
        ];
        return $fixed[$error->getMessage()]??'UNCLASSIFIED';
    }

    /** Pure comparison: no connection, grant execution or credential use. */
    public static function assertGrants(array $grants,string $schema,string $profile,bool $literalSchemas=false):void
    {
        if(!array_key_exists($profile,self::PROFILES)||!in_array($schema,['web_dev','intra_dev','web_pre','gestio','web','intra_pre','intranet_prisma'],true)
            ||($profile!=='reader'&&!in_array($schema,['web_dev','web_pre','gestio','web'],true))||$grants===[])
            throw new \DomainException('Unknown grant profile');
        $expected=self::PROFILES[$profile];$actual=[];$read=false;
        $expectedInsert=$profile==='invoice_summary'?self::SUMMARY_INSERT:[];$actualInsert=[];
        foreach($grants as $grant){
            if(!is_string($grant)||preg_match('/\bWITH\s+(?:GRANT|ADMIN)\s+OPTION\b/i',$grant)
                ||!preg_match('/^GRANT (.+) ON (\*|\x60[^\x60]+\x60)\.(\*|\x60[^\x60]+\x60) TO (.+)$/iD',$grant,$m))
                throw new \DomainException('Unexpanded or unsafe grant');
            $priv=trim($m[1]);$db=trim($m[2],'`');$table=trim($m[3],'`');
            if(strcasecmp($priv,'USAGE')===0&&$db==='*'&&$table==='*')continue;
            $escaped=str_replace('_','\\_',$schema);
            if($table==='*'&&!$literalSchemas&&$db!==$escaped)throw new \DomainException('Database wildcard or cross-database grant');
            if($db!==$schema&&$db!==$escaped)throw new \DomainException('Cross-database grant');
            // SHOW GRANTS can combine column INSERT and UPDATE on the
            // same table. Split only outside column parentheses, then
            // validate each privilege independently.
            $parts=preg_split('/,\s*(?![^()]*\))/', $priv);
            foreach($parts as $part){
                $part=trim($part);
                if(strcasecmp($part,'SELECT')===0){if($table==='*')$read=true;continue;}
                if($table==='*'||!preg_match('/^(UPDATE|INSERT)\s*\((.+)\)$/iD',$part,$cols))
                    throw new \DomainException('Unexpected privilege');
                $insert=strtoupper($cols[1])==='INSERT';
                $permitted=$insert?$expectedInsert:$expected;
                if(!isset($permitted[$table]))throw new \DomainException('Unexpected writable table');
                foreach(explode(',',$cols[2]) as $column){
                    if(!preg_match('/^\s*(?:\x60([a-zA-Z0-9_ ]+)\x60|([a-zA-Z0-9_]+))\s*$/D',$column,$c))
                        throw new \DomainException('Unexpected grant column');
                    $name=strtolower($c[1]!==''?$c[1]:($c[2]??''));
                    if(!in_array($name,$permitted[$table],true))
                        throw new \DomainException('Unexpected writable column');
                    if($insert)$actualInsert[$table][$name]=true;
                    else $actual[$table][$name]=true;
                }
            }
        }
        if(!$read)throw new \DomainException('Schema reader grant missing');
        if($profile==='legacy_guarded')return; // safety audit, not a functionality certificate
        foreach($expected as $table=>$columns)
            foreach($columns as $column)
                if(!isset($actual[$table][$column]))throw new \DomainException('Required writer grant missing');
        foreach($expectedInsert as $table=>$columns)
            foreach($columns as $column)
                if(!isset($actualInsert[$table][$column]))throw new \DomainException('Required versioned insert grant missing');
    }
}
