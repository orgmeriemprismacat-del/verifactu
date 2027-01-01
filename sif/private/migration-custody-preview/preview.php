<?php
declare(strict_types=1);
/** Observation only. No call to HistoricalInvoiceDocumentCustodyService::custody. */
final class MigrationCustodyPreview
{
    const FORMAT='PRISMA_HISTORICAL_CUSTODY_PREVIEW_V1';
    static function need(bool $ok,string $code):void{if(!$ok)throw new DomainException($code);}
    static function config(array $c):void{
        self::need(($c['environment']??null)==='production'&&MigrationMasterWorkflow::runName($c['run']??null)
            &&is_int($c['source_id']??null)&&$c['source_id']>0&&in_array($c['type']??null,['PDF','XML'],true)
            &&is_string($c['original_sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$c['original_sha256'])===1
            &&is_array($c['ca']??null)&&!array_diff(array_keys($c['ca']),['gestio','web','factures']),'CUSTODY_CONFIG');
        foreach($c['ca'] as $ca)self::need(is_string($ca),'CUSTODY_CA');
    }
    static function signature(string $data,string $type):bool{
        return $type==='PDF'?str_starts_with($data,'%PDF-'):($type==='XML'&&str_starts_with(ltrim(preg_replace('/^\xEF\xBB\xBF/','',$data)),'<'));
    }
    static function metadata(array $docs,string $hash):string{
        if(!$docs)return 'ABSENT';
        if(count($docs)!==1)return 'AMBIGUOUS';
        if(strtolower((string)($docs[0]['HASH_FITXER']??''))!==$hash)return 'DIFFERENT';
        return 'SAME_HASH';
    }
    static function assess(array $cfg,array $db,string $sourceDir,string $storeRoot,int $maxBytes):array{
        $hash=$cfg['original_sha256'];$source=$cfg['source_id'];$type=$cfg['type'];
        $o=MigrationCoverageSupport::read($db['gestio'],'SELECT id,num,import,E_FACT,generada,factura_relacionada FROM factures WHERE id=? LIMIT 2',[$source]);
        $cov=MigrationCoverageSupport::coverage($db['factures'],[$source])[$source]??[];
        if(count($o)!==1||!MigrationCoverageSupport::goodCoverage($cov,$source)||
            !MigrationCoverageSupport::fieldMatch($cov[0],['NUM_VISIBLE'=>$o[0]['num'],'TOTAL'=>$o[0]['import'],'E_FACT'=>$o[0]['E_FACT']],['TOTAL']))
            return ['assessment'=>'ORIGINAL_CLAIM_REVIEW'];
        $uuid=$cov[0]['UUID_FACTURA'];
        $rels=MigrationCoverageSupport::read($db['factures'],"SELECT ID FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? AND RELATION_TYPE='HISTORIC_LINK' AND FACTURA_RELACIONADA=? LIMIT 2",[$uuid,$source,$o[0]['factura_relacionada']]);
        if(count($rels)!==1)return ['assessment'=>'ORIGINAL_BRIDGE_REVIEW'];
        $file=$sourceDir.'/'.$hash.'.'.strtolower($type);
        if(!MigrationMasterWorkflow::privateFile($file))return ['assessment'=>'ORIGINAL_BYTES_MISSING_OR_NOT_PRIVATE'];
        $original=new \Prisma\Sif\Service\PrivateDocumentStore($sourceDir,$maxBytes);
        try{$bytes=$original->readVerified($file,$hash);}
        catch(\Throwable){return ['assessment'=>'ORIGINAL_BYTES_HASH_REVIEW'];}
        if(!self::signature(substr($bytes,0,512),$type))return ['assessment'=>'ORIGINAL_SIGNATURE_REVIEW'];
        unset($bytes);
        $docs=MigrationCoverageSupport::read($db['factures'],'SELECT ID,HASH_FITXER,STORAGE_REF,ESTAT FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS=? ORDER BY ID LIMIT 3',[$uuid,$type]);
        $status=self::metadata($docs,$hash);
        if($status==='AMBIGUOUS'||$status==='DIFFERENT')return ['assessment'=>'DOCUMENT_METADATA_CONFLICT'];
        if($status==='ABSENT')return ['assessment'=>'ORIGINAL_BYTES_MATCH_CUSTODY_AUTHORITY_REQUIRED'];
        try{
            $store=new \Prisma\Sif\Service\PrivateDocumentStore($storeRoot,$maxBytes);
            $store->readVerified((string)$docs[0]['STORAGE_REF'],$hash);
        }catch(\Throwable){return ['assessment'=>'EXISTING_STORAGE_REVIEW'];}
        return ['assessment'=>$docs[0]['ESTAT']==='ARCHIVED'?'EXISTING_ARCHIVED_BYTES_MATCH':'EXISTING_METADATA_STATE_REVIEW'];
    }
}
