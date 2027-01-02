<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
/** Operator evidence is not a provider checksum or a restore test performed by
 * the software. Only this graph APPLY accepts this explicitly different proof. */
final class DevGraphPanelAuthorization {
    const FORMAT='PRISMA_GRAPH_PANEL_OPERATOR_BACKUP_V1';
    const FILE='panel-apply-authorization.json';
    const CANONICAL_CRON='32244248cbb0e3bbbb878dc2e82def358da772fee9a15abf5db259880dbd345f';
    static function need(bool $ok,string $code):void{if(!$ok)throw new DomainException($code);}
    static function hex(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    static function reference(mixed $v):bool{return is_string($v)&&strlen(trim($v))>=5&&strlen($v)<=160&&!preg_match('/[\x00-\x1f\x7f]/',$v);}
    static function create(array $preview,array $post,int $now):array {
        self::need(($preview['format']??null)==='PRISMA_DEV_HISTORICAL_GRAPH_V1'&&($preview['environment']??null)==='production'&&($preview['status']??null)==='FINISHED'&&($preview['mode']??null)==='PREVIEW'&&($preview['apply_ready']??null)===true&&is_int($preview['ready_count']??null)&&$preview['ready_count']>0&&self::hex($preview['report_sha256']??null)&&self::hex($preview['manifest_sha256']??null)&&($preview['flags_changed']??null)===0,'MASTER_GRAPH_PREVIEW_REQUIRED');
        self::need(($post['ack']??null)==='1'&&($post['graph_backup_confirmed']??null)==='1'&&self::reference($post['provider_backup_ref']??null)&&self::reference($post['manual_backup_ref']??null),'MASTER_GRAPH_BACKUP_CONFIRMATION');
        return ['format'=>self::FORMAT,'environment'=>'production','run'=>$preview['run'],'manifest_sha256'=>$preview['manifest_sha256'],'preview_sha256'=>$preview['report_sha256'],'ready_count'=>$preview['ready_count'],
            'provider'=>'Comvive','provider_backup_ref'=>trim($post['provider_backup_ref']),'manual_backup_ref'=>trim($post['manual_backup_ref']),
            'operator_confirmed_restore_available'=>true,'operator_confirmed_current_backup_scope'=>true,'operator_confirmed_writers_stopped'=>true,'provider_checksums_verified'=>false,'restore_tested_by_migrator'=>false,
            'approval'=>'APPLY_HISTORICAL_GRAPH','issued'=>$now,'expires'=>$now+82800];
    }
    static function validate(array $a,string $run,string $manifest,string $preview,int $now):void{
        self::need(($a['format']??null)===self::FORMAT&&($a['environment']??null)==='production'&&($a['run']??null)===$run&&self::hex($manifest)&&($a['manifest_sha256']??null)===$manifest&&self::hex($preview)&&($a['preview_sha256']??null)===$preview&&($a['approval']??null)==='APPLY_HISTORICAL_GRAPH'&&($a['provider']??null)==='Comvive'&&self::reference($a['provider_backup_ref']??null)&&self::reference($a['manual_backup_ref']??null)&&is_int($a['ready_count']??null)&&$a['ready_count']>0&&($a['operator_confirmed_restore_available']??null)===true&&($a['operator_confirmed_current_backup_scope']??null)===true&&($a['operator_confirmed_writers_stopped']??null)===true&&($a['provider_checksums_verified']??null)===false&&($a['restore_tested_by_migrator']??null)===false&&is_int($a['issued']??null)&&$a['issued']<=$now&&is_int($a['expires']??null)&&$a['expires']>$now&&$a['expires']-$a['issued']===82800,'GRAPH_PANEL_BACKUP_OR_FREEZE');
    }
}
