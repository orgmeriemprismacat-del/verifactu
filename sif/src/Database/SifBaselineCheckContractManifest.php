<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Pure, closed source catalogue shared by additive89 and baseline90 guards. */
final class SifBaselineCheckContractManifest
{
    public const SHA256 = '9edfd317f49d57bd01a5cf869fe9132848b19336f009d1e90edd01c6602ec722';

    /** No PDO, execution authority, migration90 application or global file count. */
    public static function load(): array
    {
        $path=__DIR__.'/sif-baseline-check-contracts.json';
        self::need(is_file($path)&&!is_link($path)
            &&hash_equals(self::SHA256,(string)hash_file('sha256',$path)), 'closed baseline catalogue SHA drift');
        $m=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        self::need(($m['format']??null)==='PRISMA_CLOSED_BASELINE_CHECK_RECONCILIATION_V1'
            &&($m['mysql_capture_version']??null)==='8.0.40'
            &&($m['migration_file']??null)==='2026_10_30_000002_reconcile_registered_baseline_checks.sql'
            &&($m['migration_sha256']??null)==='56b70f3d9160944dfb18a65951ea32d6ffb3308057ce27a2f6d5f3a35e356987'
            &&count($m['checks']??[])===53&&count($m['tables']??[])===19
            &&count($m['source_files_sha256']??[])===147
            &&count($m['original58_baseline_sources']??[])===58, 'closed baseline catalogue shape/identity differs');
        $seen=[];
        foreach ($m['checks'] as $check) {
            self::identifier($check['name']);self::identifier($check['table']);
            self::need(!isset($seen[$check['name']])&&isset($m['tables'][$check['table']])
                &&$check['referenced_columns']!==[]&&$check['enforced']==='YES'
                &&is_string($check['native_check_clause'])&&is_string($check['predicate_sql'])
                &&!str_contains($check['predicate_sql'],'\\')
                &&$check['add_sql']==='ALTER TABLE `'.$check['table'].'` ADD CONSTRAINT `'.$check['name'].'` CHECK ('.$check['predicate_sql'].');',
                'closed baseline CHECK expression/add identity differs');
            $seen[$check['name']]=true;
        }
        foreach ($m['source_files_sha256'] as $name=>$hash) {
            $file=dirname(__DIR__,2).'/database/migrations/'.$name;
            self::need(preg_match('/^[A-Za-z0-9_-]+\.sql$/D',$name)===1&&is_file($file)&&!is_link($file)
                &&is_string($hash)&&hash_equals($hash,(string)hash_file('sha256',$file)),
                'original baseline/successor source SHA differs: '.$name);
        }
        return $m;
    }

    private static function identifier(mixed $name): void
    {
        self::need(is_string($name)&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name)===1,
            'invalid closed baseline identifier');
    }

    private static function need(bool $ok,string $reason): void
    {
        if (!$ok) throw new \RuntimeException('SIF baseline CHECK reconciliation REVIEW: '.$reason);
    }
}
