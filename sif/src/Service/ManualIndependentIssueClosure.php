<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Retire a dispatched but unexecuted independent fiscal command. The
 * tombstone is durable and shares the original ISSUE command mutex. */
final class ManualIndependentIssueClosure
{
    private const RESOURCE='MANUAL_INDEPENDENT_ISSUE_CLOSURE';

    private static function validate(string $command,string $actor):void
    {
        if(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$command)!==1
            || $actor==='' || strlen($actor)>80)
            throw SifException::validation('Invalid independent issue closure identity');
    }

    private static function proof(string $command):array
    {
        return ['ok'=>true,'status'=>'ISSUE_CLOSED','command_id'=>$command,
            'can_repeat_issue'=>false,'no_fiscal_write'=>true,'no_money_write'=>true];
    }

    public static function closed(PDO $db,string $command,string $actor):?array
    {
        self::validate($command,$actor);
        $row=InvoicePaymentLinkService::one($db,
            'SELECT ACTOR_ID,RESULT FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? LIMIT 2',
            [self::RESOURCE,$command,'CLOSE']);
        if($row===null)return null;
        if($row['ACTOR_ID']!==$actor || $row['RESULT']!=='CLOSED')
            throw SifException::conflict('Independent issue closure ownership or evidence differs');
        // An unexpected later fiscal or monetary record is an incident,
        // never a reason to report a successful closure of that record.
        if($db->inTransaction())self::assertNoEvidence($db,$command);
        else (new TransactionRunner($db))->run(function(PDO $tx)use($command):void{self::assertNoEvidence($tx,$command);});
        return self::proof($command);
    }

    /** Must be called under the original command lock and an owning transaction. */
    private static function assertNoEvidence(PDO $db,string $command):void
    {
        if(!$db->inTransaction())throw new \LogicException('Issue closure requires an owning transaction');
        $key='INTRANET|INDEPENDENT|'.$command;
        $checks=[
            ['SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE',[$key]],
            ['SELECT UUID_PAYMENT FROM payment_transaction WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE',['PAYMENT|'.$key]],
            ['SELECT DS_ORDER FROM redsys_payment_intent WHERE SOURCE_TYPE=? AND SOURCE_ID=? LIMIT 2 FOR UPDATE',[ManualIndependentTpvService::ISSUE,$command]],
            ['SELECT COMMAND_ID FROM manual_invoice_independent_bank_audit WHERE COMMAND_ID=? LIMIT 2 FOR UPDATE',[$command]],
            ['SELECT COMMAND_ID FROM manual_invoice_independent_pending_audit WHERE COMMAND_ID=? LIMIT 2 FOR UPDATE',[$command]],
            ['SELECT COMMAND_ID FROM manual_independent_tpv_authorization WHERE COMMAND_ID=? LIMIT 2 FOR UPDATE',[$command]],
        ];
        foreach($checks as [$sql,$args]){
            if(InvoicePaymentLinkService::one($db,$sql,$args)!==null)
                throw SifException::conflict('Independent issue has fiscal, bank or TPV evidence; reconcile the original command');
        }
    }

    public static function close(PDO $db,array $config,array $actor,string $command):array
    {
        if(getenv('SIF_ENV')!=='development'||($config['env']??null)!=='development')
            throw SifException::unavailable('Manual issue closure is DEV-only');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $actor=(new InternalInvoiceIssueScopeResolver((array)($config['manual_workspace_acl_roles']??[])))->resolve($actor);
        $actor['effective_role']=$actor['invoice_issue_role'];
        $id=(string)($actor['actor_id']??'');
        self::validate($command,$id);
        return ManualIndependentTpvService::withCommand($db,$command,
            fn()=>(new TransactionRunner($db))->run(function(PDO $tx)use($config,$actor,$id,$command):array{
                $prior=self::closed($tx,$command,$id);
                if($prior!==null)return $prior;
                self::assertNoEvidence($tx,$command);
                $context=(new PaymentAuditContextFactory())->build(
                    $config,$actor,['correlation_id'=>$command],'CLOSE','INTRANET',self::RESOURCE);
                (new SifAuditEventRepository())->append($tx,$context+[
                    'result'=>'CLOSED','resource_type'=>self::RESOURCE,'resource_id'=>$command,
                    'changeset'=>['no_fiscal_write'=>true,'no_money_write'=>true]
                ]);
                return self::proof($command);
            }));
    }
}
