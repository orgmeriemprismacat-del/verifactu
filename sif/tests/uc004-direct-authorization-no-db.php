<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver;
function expectStatus(callable $fn, int $status, string $contains): void {
    try { $fn(); } catch (SifException $e) {
        if ($e->getCode() === $status && str_contains($e->getMessage(), $contains)) return;
        throw $e;
    }
    throw new RuntimeException('Expected authorization failure: '.$status);
}
expectStatus(fn()=>new InternalInvoiceBeforePaymentScopeResolver(['',' ']),503,'SIF_INVOICE_BEFORE_PAYMENT_WRITE_ROLES');
$resolver=new InternalInvoiceBeforePaymentScopeResolver([' secretaria ', 'SECRETARIA']);
expectStatus(fn()=>$resolver->resolve(['actor_id'=>'actor','roles'=>['DEVELOPER']]),403,'not authorized');
expectStatus(fn()=>$resolver->resolve(['actor_id'=>'','roles'=>['SECRETARIA']]),403,'actor is required');
$actor=$resolver->resolve(['actor_id'=>'actor','roles'=>['OTHER','secretaria']]);
if ($actor['invoice_before_payment_write_role']!=='SECRETARIA' || $actor['invoice_before_payment_scope']!==['issue'=>true,'preview'=>true]) throw new RuntimeException('Explicit write role not preserved');
foreach (['environments/development.runtime-secrets.example.ini','pay-domain.development.runtime-secrets.example.ini','pay-domain.runtime-secrets.example.ini'] as $name) {
    $s=file_get_contents(dirname(__DIR__).'/config/'.$name);
    if (!str_contains($s,'SIF_INVOICE_BEFORE_PAYMENT_WRITE_ROLES=""')) throw new RuntimeException('Missing deny-by-default template: '.$name);
}
$route=file_get_contents(dirname(__DIR__).'/public/api/factures/before-payment.php');
foreach (['UC004_WRITE_ROLES_NOT_CONFIGURED','UC004_AUTHORIZATION_DEPENDENCY_UNAVAILABLE'] as $code) {
    if (!str_contains($route,$code)) throw new RuntimeException('Missing diagnostic '.$code);
}
echo "UC004 authorization checks passed; no DB or emission\n";
