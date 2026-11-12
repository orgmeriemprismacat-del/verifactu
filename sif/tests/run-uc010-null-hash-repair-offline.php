<?php
declare(strict_types=1);
/** Offline source contract. No MySQL, HTTP, AEAT or configuration secrets. */
$root=dirname(__DIR__);
$old=file_get_contents($root.'/database/migrations/2026_10_08_000007_harden_uc010_authoritative_clock.sql');
$new=file_get_contents($root.'/database/migrations/2026_11_12_000001_uc010_reject_null_payload_hash.sql');
$guard=file_get_contents($root.'/src/Database/Uc010MigrationSafetyGuard.php');
if (!is_string($old)||!is_string($new)||!is_string($guard)) throw new RuntimeException('Missing sources');
$n=0;
$ok=static function(bool $b,string $what)use(&$n):void {
 if (!$b) throw new RuntimeException('FAIL: '.$what);
 ++$n;
};
$extract=static function(string $sql,string $name):string {
 $from=strpos($sql,'CREATE TRIGGER '.$name."\n");
 if ($from===false)throw new RuntimeException('Missing '.$name);
 $to=strpos($sql,"\nEND;",$from);
 if ($to===false)throw new RuntimeException('Unclosed '.$name);
 return substr($sql,$from,$to+5-$from);
};
$from="OR NEW.IDEMPOTENCY_PAYLOAD_HASH NOT REGEXP '^[0-9a-f]{64}$'";
$to="OR NEW.IDEMPOTENCY_PAYLOAD_HASH IS NULL\n       ".$from;
foreach(['trg_sif_version_validate_insert','trg_sif_declaration_validate_insert']as $name){
 $before=$extract($old,$name); $after=$extract($new,$name);
 $ok(substr_count($before,$from)===1,'one baseline predicate');
 $ok(str_replace($from,$to,$before)===$after,'exact preservation '.$name);
 $ok(substr_count($after,'NEW.IDEMPOTENCY_PAYLOAD_HASH IS NULL')===1,'null rejected '.$name);
 $ok(str_contains($new,'DROP TRIGGER IF EXISTS '.$name.';'),'drop '.$name);
 $ok(str_contains($guard,"'".$name."'"),'guard '.$name);
}
preg_match_all('/^CREATE TRIGGER /m',$new,$creates);
preg_match_all('/^DROP TRIGGER IF EXISTS /m',$new,$drops);
$ok(count($creates[0])===2 && count($drops[0])===2,'only two triggers');
$ok(!preg_match('/^\s*(?:INSERT INTO|UPDATE\s+[A-Za-z_]|DELETE FROM|TRUNCATE)\b/im',$new),'no independent DML');
$ok(!preg_match('/\b(?:SET\s+GLOBAL|DEFINER|CREATE\s+TABLE|ALTER\s+TABLE)\b/i',$new),'no global/table mutation');
$ok(str_contains($guard,"case '2026_11_12_000001_uc010_reject_null_payload_hash.sql'"),'new guard');
$ok(str_contains($guard,"'NEW.IDEMPOTENCY_PAYLOAD_HASH IS NULL'"),'fail closed partial DDL');
$required=[
 'trg_operational_event_uc010_no_delete','trg_operational_event_uc010_no_update',
 'trg_sif_audit_event_uc010_no_delete','trg_sif_audit_event_uc010_no_update',
 'trg_sif_declaration_no_delete','trg_sif_declaration_no_update',
 'trg_sif_declaration_validate_insert','trg_sif_version_activation_no_delete',
 'trg_sif_version_activation_no_update','trg_sif_version_activation_validate_chain',
 'trg_sif_version_activation_validate_insert','trg_sif_version_no_delete',
 'trg_sif_version_state_no_delete','trg_sif_version_state_validate_pointer',
 'trg_sif_version_validate_insert','trg_sif_version_validate_update'
];
foreach($required as $name)$ok(str_contains($guard,"'".$name."'"),'required '.$name);
echo "UC010 null-hash source: ".$n." PASS, 0 FAIL\n";
