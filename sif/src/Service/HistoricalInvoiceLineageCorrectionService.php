<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Appends three exact source-reviewed documentary annotations, never edits invoices or edges. */
final class HistoricalInvoiceLineageCorrectionService
{
    public function __construct(
        private TransactionRunner $transactions,
        private HistoricalInvoiceLineageCorrectionPermit $permit,
        private ?OperationalEventRepository $operations=null,
        private ?SifAuditEventRepository $audits=null
    ) {
        $this->operations??=new OperationalEventRepository(new UuidGenerator());
        $this->audits??=new SifAuditEventRepository(new UuidGenerator());
    }

    public function annotate(): array
    {
        return $this->transactions->run(function(\PDO $db): array {
            $p=HistoricalInvoiceLineageCorrectionPermit::class;$reader=HistoricalInvoiceLineageCorrectionReadModel::class;
            $target=$reader::rows($db,'SELECT DATABASE() AS DB_NAME,@@skip_networking AS SKIP_NETWORKING');
            $env=strtoupper(trim((string)getenv('SIF_ENV')));
            $p::need($db->getAttribute(\PDO::ATTR_ERRMODE)===\PDO::ERRMODE_EXCEPTION && count($target)===1
                && (($env==='TEST'&&preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$target[0]['DB_NAME'])===1&&(int)$target[0]['SKIP_NETWORKING']===1)
                    ||(in_array($env,['DEV','DEVELOPMENT'],true)&&$target[0]['DB_NAME']==='sif_dev')),
                'Historical lineage annotation requires controlled SIF DEV or owned TEST LAB');
            $coverage=(new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
            $p::need(HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($coverage),'Canonical historical identity ledger or backfill is not ready');
            // Same deterministic order for concurrent attempts. No header is updated.
            $uuids=array_keys($this->permit->expectedGraph());sort($uuids,SORT_STRING);
            foreach($uuids as $uuid)$reader::rows($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            $bodies=[];foreach($uuids as $uuid)$bodies[$uuid]=$reader::body($db,$uuid,true);
            $p::need($p::hash($bodies)===$p::BODY_SHA256,'Reviewed historical bodies or identity claims have diverged');
            $states=[];$raw=[];
            foreach($this->permit->operations()as $operation) {
                $uuid=$operation['rectification']['uuid'];
                $raw[$uuid]=$reader::rows($db,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY ID FOR UPDATE',[$uuid]);
                $p::need(count($raw[$uuid])===1&&$p::hash($p::normalizeRows($raw[$uuid])[0])===$p::hash($operation['raw_edge']),
                    'Raw lineage edge missing, changed or duplicated');
                $reader::assertBody($operation,$bodies);
                $pair=$reader::pair($db,$uuid,true);
                if($pair['audit']===[]&&$pair['operational']===[])$states[]=false;
                else {$annotation=$reader::validatePair($pair,$raw[$uuid]);$p::need($p::hash($annotation)===$p::hash($p::annotation($operation)),'Existing lineage annotation conflicts');$states[]=true;}
            }
            $existing=count(array_filter($states));
            $p::need($existing===0||$existing===3,'Partial historical lineage annotation cohort requires review');
            if($existing===3)return ['ok'=>true,'idempotency_reused'=>true,'new_annotations'=>0,'new_operational_events'=>0,'new_audit_events'=>0,'raw_edge_or_invoice_changes'=>0];
            $occurred=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u');
            foreach($this->permit->operations()as $operation) {
                $uuid=$operation['rectification']['uuid'];
                // Both repositories hash the exact supplied snapshot encoding.
                // MySQL JSON reorders object keys on read; publish the same
                // established canonical representation used by the reader.
                $before=$reader::canonicalSnapshot($p::before($operation));
                $after=$reader::canonicalSnapshot($p::annotation($operation));
                $this->operations->append($db,[
                    'operation_type'=>$p::ACTION,'source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>(string)$operation['rectification']['legacy_id'],
                    'uuid_factura'=>$uuid,'uuid_payment'=>null,'fiscal_impact'=>'NONE','economic_impact'=>'NONE',
                    'status'=>'COMPLETED','reason_code'=>'APPROVED_LINEAGE_ANNOTATION','before_snapshot'=>$before,'after_snapshot'=>$after,
                    'actor_type'=>'PROCESS','actor_id'=>'historical-lineage-preparation','actor_role'=>null,
                    'source_channel'=>'MIGRACIO','correlation_id'=>$p::correlation(),'occurred_at'=>$occurred,
                ]);
                $this->audits->append($db,[
                    'request_id'=>$p::correlation(),'correlation_id'=>$p::correlation(),'action'=>$p::ACTION,'result'=>'SUCCEEDED',
                    'resource_type'=>'FACTURA','resource_id'=>$uuid,'source_environment'=>$env==='TEST'?'TEST':'DEVELOPMENT',
                    'source_channel'=>'MIGRACIO','actor_type'=>'PROCESS','actor_id'=>'historical-lineage-preparation','actor_role'=>null,
                    'reason_code'=>'APPROVED_LINEAGE_ANNOTATION','before_snapshot'=>$before,'after_snapshot'=>$after,
                    'changeset'=>$after,'occurred_at'=>$occurred,
                ]);
                $reader::validatePair($reader::pair($db,$uuid,true),$raw[$uuid]);
            }
            // Recheck all historical material after appending the technical events.
            $afterBodies=[];foreach($uuids as $uuid)$afterBodies[$uuid]=$reader::body($db,$uuid,true);
            $p::need($p::hash($afterBodies)===$p::BODY_SHA256,'Historical source material changed while annotating');
            foreach($this->permit->operations()as $operation) {
                $uuid=$operation['rectification']['uuid'];$afterEdges=$reader::rows($db,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY ID FOR UPDATE',[$uuid]);
                $reader::validatePair($reader::pair($db,$uuid,true),$afterEdges);
            }
            return ['ok'=>true,'idempotency_reused'=>false,'new_annotations'=>3,'new_operational_events'=>3,'new_audit_events'=>3,
                'raw_edge_or_invoice_changes'=>0,'financial_effect'=>'NONE','decision_id'=>$p::DECISION_ID,'artifact_sha256'=>$p::ARTIFACT_SHA256];
        });
    }
}
