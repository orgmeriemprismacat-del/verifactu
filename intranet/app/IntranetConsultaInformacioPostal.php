<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetConsultaInformacioPostalPolicy.php';

/** #2063 address tuple for the selected enrollment, never fiscal identity. */
final class IntranetConsultaInformacioPostal
{
    public const COLUMNS=['pais_domicili'=>'PAIS_DOMICILI','cp'=>'Codi_Postal','poblacio'=>'Poblacio'];
    /** Return null on a pre-#2063 schema. Do not select missing columns. */
    public static function read(mysqli $db,int $id,string $dni): ?array
    {
        try {
            IntranetConsultaInformacioPostalPolicy::assertSchema($db,'inscripcions');
        } catch(RuntimeException $e) {
            if ($e->getMessage()==='ADDRESS_SCHEMA_MIGRATION_REQUIRED') return null;
            throw $e;
        }
        $stmt=$db->prepare('SELECT PAIS_DOMICILI,Codi_Postal,Poblacio FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2');
        if (!$stmt) throw new RuntimeException('Domicili no disponible',503);
        try {
            if (!$stmt->bind_param('is',$id,$dni)||!$stmt->execute()||!$stmt->store_result()||$stmt->num_rows!==1
                ||!$stmt->bind_result($country,$postal,$city)||$stmt->fetch()!==true)
                throw new RuntimeException('Domicili modificat o no disponible',409);
            return ['pais_domicili'=>$country,'cp'=>$postal,'poblacio'=>$city];
        } finally {$stmt->close();}
    }

    /** Retain exact old bytes; an unsupported historical value stays visible in read-only. */
    public static function fields(array $current): array
    {
        $fields=[];
        foreach (['pais_domicili'=>['País del domicili',2],'cp'=>['Codi postal',50],'poblacio'=>['Població',150]] as $key=>[$label,$max]) {
            $value=$current[$key];
            $editable=$value===null || (is_string($value)&&preg_match('//u',$value)===1
                && preg_match_all('/./us',$value)<=$max && preg_match('/[\p{C}<>]/u',$value)===0);
            $field=['key'=>$key,'label'=>$label,'value'=>$editable?$value:null,'editable'=>$editable,
                'multiline'=>false,'required'=>false,'max'=>$max,'append_only'=>false];
            if ($key==='pais_domicili') {
                $countries=IntranetConsultaInformacioPostalPolicy::countries();
                // Unknown historical country cannot be normalized or silently reassigned.
                if ($value!==null && $value!=='' && !in_array($value,$countries,true)) $field['editable']=false;
                $field['country_options']=$countries;
            }
            $fields[]=$field;
        }
        return $fields;
    }

    /** All three values are validated together; write only explicitly edited fields,
     * retain NULL/empty and original bytes of untouched siblings. */
    public static function plan(array $current,array $changes,bool $allowUnchanged=false): array
    {
        $next=$current;
        foreach ($changes as $key=>$change) {
            if (!isset(self::COLUMNS[$key])||!is_array($change)||count($change)!==2
                ||!array_key_exists('old',$change)||!is_string($change['value']??null))
                throw new RuntimeException('Canvi de domicili invàlid',422);
            if ($change['old']!==$current[$key]) throw new RuntimeException('Domicili modificat',409);
            // Do not allow overwriting a historically uneditable value through a crafted request.
            foreach (self::fields($current) as $field)
                if ($field['key']===$key && !$field['editable']) throw new RuntimeException('Domicili històric protegit',422);
            $next[$key]=$change['value'];
        }
        // A country must be stated when changing the migrated tuple; never infer ES.
        try {
            $normalized=IntranetConsultaInformacioPostalPolicy::validate($next['pais_domicili']??'',$next['cp']??'',$next['poblacio']??'');
        } catch(InvalidArgumentException $e) {
            throw new RuntimeException('Revisa el país, el codi postal i la població del domicili.',422);
        }
        $norm=['pais_domicili'=>$normalized['country'],'cp'=>$normalized['postal'],'poblacio'=>$normalized['city']];
        $sets=[];$new=[];$where=[];$old=[];
        foreach (self::COLUMNS as $key=>$column) {
            if (array_key_exists($key,$changes) && $norm[$key]!==$current[$key]
                && !($current[$key]===null && $norm[$key]==='')) {
                $sets[]='i.`'.$column.'`=?';$new[]=$norm[$key];
            }
            $where[]='(BINARY CONVERT(i.`'.$column.'` USING utf8mb4) <=> BINARY ?)';$old[]=$current[$key];
        }
        if (!$sets && !$allowUnchanged) throw new RuntimeException('No hi ha canvis de domicili per desar',422);
        return ['sets'=>$sets,'new'=>$new,'where'=>$where,'old'=>$old];
    }
}
