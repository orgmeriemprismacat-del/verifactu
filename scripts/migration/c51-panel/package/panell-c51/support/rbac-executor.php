<?php
declare(strict_types=1);
/** Execute the byte-bound SQL emitted by the existing RBAC preparer. */
function c51ExecuteRbac(PDO $db,string $schema,string $uuid,string $rollback,string $commit): array
{
    if ($schema!=='intra_dev' && !preg_match('/^migration_lab_[a-z0-9_]+$/D',$schema)) {
        throw new RuntimeException('UNAPPROVED_SCHEMA');
    }
    if (preg_match_all('/^ROLLBACK;$/m',$rollback)!==1 || preg_match_all('/^COMMIT;$/m',$rollback)!==0
        || $commit!==str_replace("\nROLLBACK;\n","\nCOMMIT;\n",$rollback)
        || !preg_match('/^-- PRIVATE DATA MIGRATION: verified snapshot SHA256: [a-f0-9]{64}$/m',$commit)) {
        throw new RuntimeException('CANONICAL_RBAC_SQL_PAIR_REQUIRED');
    }
    $identity=$db->query('SELECT DATABASE() AS db,@@server_uuid AS uuid')->fetch(PDO::FETCH_ASSOC);
    if (!is_array($identity) || $identity['db']!==$schema || strcasecmp($identity['uuid'],$uuid)!==0 || $db->inTransaction()) {
        throw new RuntimeException('RBAC_TARGET_IDENTITY_CHANGED');
    }
    $tables=['intra_user_role','intra_apartat_permission','intra_role_permission'];
    (new Prisma\Sif\Database\DirectTriggerMetadataVisibility())->assertForTables($db,$tables);
    $statement=$db->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME IN (?,?,?)');
    $statement->execute([$schema,...$tables]);$engines=$statement->fetchAll(PDO::FETCH_ASSOC);$statement->closeCursor();
    if (count($engines)!==3) throw new RuntimeException('RBAC_TABLES_MISSING');
    foreach ($engines as $row) if (strcasecmp($row['ENGINE'],'InnoDB')!==0) throw new RuntimeException('RBAC_TRANSACTIONAL_TABLES_REQUIRED');
    $statement=$db->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=? AND EVENT_OBJECT_TABLE IN (?,?,?)');
    $statement->execute([$schema,...$tables]);$triggers=$statement->fetchColumn();$statement->closeCursor();
    if ((int)$triggers!==0) throw new RuntimeException('RBAC_TRIGGER_REVIEW_REQUIRED');
    $execute=static function(string $sql) use($db):void {
        $s=$db->query($sql);
        if (!$s instanceof PDOStatement) throw new RuntimeException('RBAC_SQL_EXECUTION_FAILED');
        try { do { if ($s->columnCount()>0) $s->fetchAll(PDO::FETCH_ASSOC); } while ($s->nextRowset()); }
        finally { $s->closeCursor(); }
        if ($db->inTransaction()) throw new RuntimeException('RBAC_TRANSACTION_NOT_CLOSED');
    };
    try { $execute($rollback); $execute($commit); }
    catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    return ['status'=>'CANONICAL_RBAC_SQL_EXECUTED_POSTCHECK_REQUIRED','schema'=>$schema,
        'rollback_test_executed'=>true,'commit_executed'=>true,'SIF_ledger_changed'=>false,
        'permissions_reconciled'=>false,'ready_for_cutover'=>false];
}
