<?php

declare(strict_types=1);

// Closed dispatch/source qualification only. No connection or SQL execution.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\StructureAdditivePrefixGuard;

const ADDITIVE_FILES = [
    '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql',
    '2026_10_08_000001_add_aeat_attempt_release_id.sql',
    '2026_10_08_000001_add_debt_claim_case.sql',
    '2026_10_08_000001_guard_active_usoc_course_change.sql',
    '2026_10_08_000002_add_notification_cancellation.sql',
    '2026_10_08_000008_add_seed_migration_ledger.sql',
    '2026_10_09_000038_add_novice_secretary_decision_journal.sql',
    '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql',
    '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql',
    '2026_10_11_000001_index_uc074_approval_lookup.sql',
    '2026_10_11_000002_add_commercial_course_invoice_coverage.sql',
    '2026_10_11_000002_add_redsys_course_balance_lock.sql',
    '2026_10_11_000002_course_redsys_fiscal_links.sql',
    '2026_10_11_000003_course_receipt_invoice_allocations.sql',
    '2026_10_12_000005_shared_receipt_fund_ownership.sql',
    '2026_10_12_000006_create_enrollment_payment_flow_lock.sql',
    '2026_10_12_000007_shared_verified_receipt_owner.sql',
    '2026_10_12_000008_manual_shared_receipt_payer_source.sql',
    '2026_10_12_000010_add_redsys_intent_revocation.sql',
    '2026_10_12_000011_add_payment_link_source_block.sql',
    '2026_10_12_000012_add_withdrawn_course_debt_authorization.sql',
];

function additivePureSelected(string $name): array
{
    if (!in_array($name,array_slice(ADDITIVE_FILES,6),true)) return [];
    $plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
    $limit=in_array($name,array_slice(ADDITIVE_FILES,10),true)?37:26;
    return array_slice(array_column($plan['files'],'migration_file'),0,$limit);
}

final class AdditiveNoConnectionPdo extends PDO
{
    public int $writes = 0;
    public int $reads = 0;
    public function __construct() {}
    public function query(string $query, ?int $fetchMode=null, mixed ...$args): PDOStatement|false
    {
        ++$this->reads;
        if (preg_match('/^SELECT\b/', ltrim($query)) !== 1) ++$this->writes;
        return false;
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        ++$this->reads;
        if (preg_match('/^SELECT\b/', ltrim($query)) !== 1) ++$this->writes;
        return false;
    }
    public function exec(string $statement): int|false
    { ++$this->writes; throw new LogicException('Planner must not execute SQL'); }
}

$passed=0;
$failures=[];
function additivePureTest(string $label, callable $run): void
{
    global $passed,$failures;
    try { $run(); ++$passed; echo 'PASS '.$label."\n"; }
    catch (Throwable $error) { $failures[]=$label.': '.$error->getMessage(); }
}

foreach (ADDITIVE_FILES as $file) {
    additivePureTest('closed dispatch '.$file, static function() use($file): void {
        if (!StructureAdditivePrefixGuard::supports($file)) throw new LogicException('Known canonical name rejected');
    });
    foreach ([false,true] as $postflight) {
        additivePureTest(($postflight ? 'postflight' : 'planning').' rejects unavailable metadata '.$file,
            static function() use($file,$postflight): void {
                $db=new AdditiveNoConnectionPdo();
                $guard=new StructureAdditivePrefixGuard();
                $error=null;
                try {
                    $path=dirname(__DIR__).'/database/migrations/'.$file;
                    if ($postflight) $guard->assertAfter($db,$path,additivePureSelected($file));
                    else $guard->executionSql($db,$path,additivePureSelected($file));
                } catch (RuntimeException $caught) { $error=$caught; }
                if ($error === null || $db->reads < 1 || $db->writes !== 0) {
                    throw new LogicException('Unknown metadata must fail before any write');
                }
            });
    }
}
foreach (['unknown.sql',strtoupper(ADDITIVE_FILES[0]),'./'.ADDITIVE_FILES[0],
    '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql'] as $file) {
    additivePureTest('reject unsupported dispatch '.$file, static function() use($file): void {
        if (StructureAdditivePrefixGuard::supports($file)) throw new LogicException('Unsupported name accepted');
    });
}

foreach ([false,true] as $postflight) {
    additivePureTest(($postflight ? 'postflight' : 'planning').' rejects changed source before metadata',
        static function() use($postflight): void {
            $folder=sys_get_temp_dir().'/prisma-additive-source-'.bin2hex(random_bytes(8));
            if (!mkdir($folder,0700)) throw new RuntimeException('Private fixture creation failed');
            $path=$folder.'/'.ADDITIVE_FILES[0];
            file_put_contents($path,file_get_contents(dirname(__DIR__).'/database/migrations/'.ADDITIVE_FILES[0])."\n-- altered source\n");
            chmod($path,0600);
            $db=new AdditiveNoConnectionPdo();
            $caught=false;
            try {
                $guard=new StructureAdditivePrefixGuard();
                if ($postflight) $guard->assertAfter($db,$path);
                else $guard->executionSql($db,$path);
            } catch (RuntimeException) { $caught=true; }
            finally { unlink($path); rmdir($folder); }
            if (!$caught || $db->reads !== 0 || $db->writes !== 0) throw new LogicException('Changed source not rejected before metadata');
        });
}

foreach ([false,true] as $postflight) {
    additivePureTest(($postflight ? 'postflight' : 'planning').' rejects changed seed-ledger source before metadata',
        static function() use($postflight): void {
            $name='2026_10_08_000008_add_seed_migration_ledger.sql';
            $folder=sys_get_temp_dir().'/prisma-additive-seed-source-'.bin2hex(random_bytes(8));
            if (!mkdir($folder,0700)) throw new RuntimeException('Private fixture creation failed');
            $path=$folder.'/'.$name;
            file_put_contents($path,file_get_contents(dirname(__DIR__).'/database/migrations/'.$name)."\n-- altered source\n");
            chmod($path,0600);
            $db=new AdditiveNoConnectionPdo();
            $caught=false;
            try {
                $guard=new StructureAdditivePrefixGuard();
                if ($postflight) $guard->assertAfter($db,$path);
                else $guard->executionSql($db,$path);
            } catch (RuntimeException) { $caught=true; }
            finally { unlink($path); rmdir($folder); }
            if (!$caught || $db->reads !== 0 || $db->writes !== 0) throw new LogicException('Changed seed source not rejected before metadata');
        });
}

$selected=additivePureSelected('2026_10_09_000038_add_novice_secretary_decision_journal.sql');
$changed=$selected;$changed[0]='unknown.sql';
foreach ([$changed,['unknown.sql'],array_slice($selected,0,21)] as $invalid) {
    foreach ([false,true] as $postflight) {
        additivePureTest(($postflight?'postflight':'planning').' rejects nonoriginal or out-of-selection journal context '.count($invalid),
            static function() use($invalid,$postflight):void {
                $db=new AdditiveNoConnectionPdo();$caught=false;
                $path=dirname(__DIR__).'/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql';
                try {
                    $guard=new StructureAdditivePrefixGuard();
                    if ($postflight) $guard->assertAfter($db,$path,$invalid);
                    else $guard->executionSql($db,$path,$invalid);
                } catch(RuntimeException) { $caught=true; }
                if (!$caught || $db->reads!==0 || $db->writes!==0) throw new LogicException('Unqualified context reached database');
            });
    }
}

foreach ($failures as $failure) fwrite(STDERR,'FAIL '.$failure."\n");
echo 'RESULT '.$passed.' PASS / '.count($failures)." FAIL; no database connection\n";
exit($failures === [] ? 0 : 1);
