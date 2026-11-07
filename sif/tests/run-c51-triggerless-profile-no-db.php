<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\SifTriggerlessStructureProfile as Audit;

function t(bool $pass,string $reason):void {
    if (!$pass) throw new RuntimeException('C51_TRIGGERLESS_TEST_'.$reason);
}
try {
    Audit::assertNoTriggerSql("ALTER TABLE example ADD COLUMN c INT");
    Audit::assertNoTriggerSql("CREATE TABLE example (ID BIGINT PRIMARY KEY)");
    foreach (["CREATE TRIGGER x BEFORE INSERT ON t FOR EACH ROW SET @x=1",
              "DROP TRIGGER IF EXISTS x"] as $forbidden) {
        try { Audit::assertNoTriggerSql($forbidden);throw new RuntimeException('FORBIDDEN_SQL_ACCEPTED'); }
        catch (RuntimeException $e) {
            t($e->getMessage()==='C51_TRIGGERLESS_TRIGGER_DDL_FORBIDDEN','FAIL_CLOSED');
        }
    }
    $reviewPath=(string)($argv[1]??'');
    if($reviewPath==='') {
        echo "PASS trigger DDL rejection; run with existing full review path to test 77/12/1 immutable inventory\n";
        exit(0);
    }
    if(!is_file($reviewPath)||is_link($reviewPath))throw new RuntimeException('REVIEW_PATH_INVALID');
    $bytes=file_get_contents($reviewPath);
    t(is_string($bytes)&&hash('sha256',$bytes)===Audit::REVIEW_SHA256,'REVIEW_SHA');
    $review=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    $plan=Audit::inspect($review,dirname(__DIR__).'/database/migrations');
    t($plan['read_only']===true&&$plan['candidates_count']===77
        &&$plan['blocked_count']===13
        &&$plan['canonical_ledger_modified']===false
        &&$plan['schema_only_application_ready']===false
        &&$plan['original_149_can_be_certified_complete']===false,'SOURCE_INVENTORY');
    echo "PASS 77 nontrigger source candidates; 12 original prefix trigger sources + hold91 BLOCKED; no writes\n";
} catch(Throwable $e) {
    fwrite(STDERR,$e->getMessage().PHP_EOL);
    exit(1);
}
