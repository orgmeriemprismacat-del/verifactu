<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalInvoiceIssueScopeResolver;
use Prisma\Sif\Service\ManualWorkspaceSectionAcl;
use Prisma\Sif\Service\PaymentAuditContextFactory;

function check(bool $valid,string $label):void {
    if(!$valid)throw new RuntimeException('FAIL '.$label);
}
function reject(callable $fn,int $code):void {
    try{$fn();}catch(SifException $e){check($e->getCode()===$code,'expected rejection');return;}
    throw new RuntimeException('FAIL unexpected authorization');
}
$id='11111111-1111-4111-8111-111111111111';
$config=['env'=>'development'];
$factory=new PaymentAuditContextFactory();
// Exact composition of the existing PAY manual ACL, resolver and closure audit.
foreach(['0','78','1'] as $role){
    foreach([$role,(int)$role] as $signedRole){
        $actor=['actor_id'=>'operator','request_id'=>'request-fixture','roles'=>[$signedRole]];
        $allowed=ManualWorkspaceSectionAcl::matchRoles($actor['roles'],$role,$role,$role);
        $actor=(new InternalInvoiceIssueScopeResolver($allowed))->resolve($actor);
        // CLOSE_ISSUE route and its service both resolve the actor.
        $actor=(new InternalInvoiceIssueScopeResolver($allowed))->resolve($actor);
        check($actor['roles']===[$role],'canonical textual role');
        check($actor['invoice_issue_role']===$role,'exact authorized role as string');
        $actor['effective_role']=$actor['invoice_issue_role'];
        $context=$factory->build($config,$actor,['correlation_id'=>$id],'CLOSE','INTRANET','MANUAL_INDEPENDENT_ISSUE_CLOSURE');
        check($context['actor_role']===$role,'original numeric role survives audit');
        check($context['action']==='CLOSE'&&$context['correlation_id']===$id&&$context['actor_id']==='operator'
            &&$context['actor_type']==='HUMAN'&&$context['source_channel']==='INTRANET','closure audit identity unchanged');
    }
}
$actor=['actor_id'=>'operator','request_id'=>'request-fixture','roles'=>['78','0']];
$resolved=(new InternalInvoiceIssueScopeResolver(['0']))->resolve($actor);
check($resolved['invoice_issue_role']==='0','only resolved edit role chosen');
$context=$factory->build($config,$resolved+['effective_role'=>'0'],[],'CLOSE','INTRANET');
check($context['actor_role']==='0','zero retained in mixed roles');
check($factory->build($config,array_replace($actor,['roles'=>['','0','78']]),[],'CLOSE','INTRANET')['actor_role']==='0','default zero retained after empty filtering');
reject(fn()=>(new InternalInvoiceIssueScopeResolver(['1']))->resolve($actor),403);
reject(fn()=>$factory->build($config,$resolved+['effective_role'=>'1'],[],'CLOSE','INTRANET'),422);
reject(fn()=>$factory->build($config,$resolved+['effective_role'=>0],[],'CLOSE','INTRANET'),422);
$named=(new InternalInvoiceIssueScopeResolver(['facturacio']))->resolve(['actor_id'=>'operator','request_id'=>'request-fixture','roles'=>[' facturacio ','FACTURACIO']]);
check($named['roles']===['FACTURACIO']&&$named['invoice_issue_role']==='FACTURACIO','named roles and deduplication unchanged');
check($factory->build($config,$named+['effective_role'=>'FACTURACIO'],[],'CLOSE','INTRANET')['actor_role']==='FACTURACIO','named role audit unchanged');
echo "PASS manual independent issue closure numeric and named role audit contract (no DB)\n";
