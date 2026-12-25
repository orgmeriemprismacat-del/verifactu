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
        'invoice_summary'=>['inscripcions'=>['factura_relacionada','observacions'],'regal'=>['observacions']],
    ];

    public static function assertSession(PDO $db,string $kind,string $profile='reader'):void
    {
        ManualLinkedRuntime::assertCoherentFence();
        if(!ManualLinkedRuntime::fenceEnabled())return;
        try{
            $schema=ManualLinkedRuntime::schema($kind);
            if($kind!=='web'&&$profile!=='reader')throw new \DomainException('Wrong writer target');
            if($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
                ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                ||$db->query('SELECT DATABASE()')->fetchColumn()!==$schema)
                throw new \DomainException('Wrong database session');
            $rows=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
            $literalSchemas=in_array($db->query('SELECT @@GLOBAL.partial_revokes')->fetchColumn(),[1,'1'],true);
            self::assertGrants($rows,$schema,$profile,$literalSchemas);
        }catch(\Throwable){throw SifException::unavailable('Transitional database privilege boundary not verified');}
    }

    /** Pure comparison: no connection, grant execution or credential use. */
    public static function assertGrants(array $grants,string $schema,string $profile,bool $literalSchemas=false):void
    {
        if(!array_key_exists($profile,self::PROFILES)||!in_array($schema,['web_dev','intra_dev','web_pre','gestio','intra_pre','intranet_prisma'],true)
            ||($profile!=='reader'&&!in_array($schema,['web_dev','web_pre','gestio'],true))||$grants===[])
            throw new \DomainException('Unknown grant profile');
        $expected=self::PROFILES[$profile];$actual=[];$read=false;
        foreach($grants as $grant){
            if(!is_string($grant)||preg_match('/\bWITH\s+(?:GRANT|ADMIN)\s+OPTION\b/i',$grant)
                ||!preg_match('/^GRANT (.+) ON (\*|\x60[^\x60]+\x60)\.(\*|\x60[^\x60]+\x60) TO (.+)$/iD',$grant,$m))
                throw new \DomainException('Unexpanded or unsafe grant');
            $priv=trim($m[1]);$db=trim($m[2],'`');$table=trim($m[3],'`');
            if(strcasecmp($priv,'USAGE')===0&&$db==='*'&&$table==='*')continue;
            $escaped=str_replace('_','\\_',$schema);
            if($table==='*'&&!$literalSchemas&&$db!==$escaped)throw new \DomainException('Database wildcard or cross-database grant');
            if($db!==$schema&&$db!==$escaped)throw new \DomainException('Cross-database grant');
            if(strcasecmp($priv,'SELECT')===0){if($table==='*')$read=true;continue;}
            if(strcasecmp($priv,'SELECT, UPDATE')===0||$table==='*')
                throw new \DomainException('Broad write grant');
            // SHOW GRANTS may combine table SELECT and column UPDATE.
            if(preg_match('/^SELECT,\s*(.+)$/iD',$priv,$p))$priv=$p[1];
            if(!preg_match('/^UPDATE\s*\((.+)\)$/iD',$priv,$cols)
                ||!isset($expected[$table]))throw new \DomainException('Unexpected privilege');
            foreach(explode(',',$cols[1]) as $column){
                if(!preg_match('/^\s*(?:\x60([a-zA-Z0-9_ ]+)\x60|([a-zA-Z0-9_]+))\s*$/D',$column,$c))
                    throw new \DomainException('Unexpected grant column');
                $name=strtolower($c[1]!==''?$c[1]:($c[2]??''));
                if(!in_array($name,$expected[$table],true))throw new \DomainException('Unexpected writable column');
                $actual[$table][$name]=true;
            }
        }
        if(!$read)throw new \DomainException('Schema reader grant missing');
        if($profile==='legacy_guarded')return; // safety audit, not a functionality certificate
        foreach($expected as $table=>$columns)
            foreach($columns as $column)
                if(!isset($actual[$table][$column]))throw new \DomainException('Required writer grant missing');
    }
}
