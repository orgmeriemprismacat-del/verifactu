<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/ManualLinkedInvoiceResultReadModel.php';
use Prisma\Sif\Service\ManualLinkedInvoiceResultReadModel as R;
function check(bool $c,string $why):void {if(!$c)throw new RuntimeException($why);}
$f='a7663007-0c54-4f4e-9e97-e62132473a05';$p='2abff108-26bf-45d0-8389-2b8a2cc9c5e1';
check(R::document(null,$f)===['document_status'=>'PENDING','pdf_document_id'=>null],'no PDF yet');
$doc=['UUID_FACTURA'=>$f,'TIPUS'=>'PDF','ID'=>'123','ESTAT'=>'READY'];
check(R::document($doc,$f)['pdf_document_id']===123,'verified document metadata');
foreach(['UUID_FACTURA'=>$p,'TIPUS'=>'XML','ID'=>'99999999999','ESTAT'=>'PENDING'] as $k=>$v)
    check(R::document(array_replace($doc,[$k=>$v]),$f)['pdf_document_id']===null,'no usable PDF metadata for '.$k);
$t='MANUAL_INSTALLMENT_RECEIPT';
$row=['IDEMPOTENCY_KEY'=>'NOTIFY|'.$t.'|PAYMENT:'.$p,'TEMPLATE_CODE'=>$t,'TEMPLATE_VERSION'=>'v1',
    'UUID_FACTURA'=>$f,'UUID_PAYMENT'=>$p,'RECIPIENT_TYPE'=>'ALUMNE','CORRELATION_ID'=>'MANUAL|'.$p,'STATUS'=>'SENT'];
check(R::notice([$row],$f,$p,$t)===['receipt_notice_status'=>'SENT','receipt_notice_recipient'=>'ALUMNE'],'actual same notice');
foreach(['UUID_FACTURA'=>$p,'UUID_PAYMENT'=>$f,'RECIPIENT_TYPE'=>'GESTIO','TEMPLATE_CODE'=>'OTHER','STATUS'=>'UNKNOWN','CORRELATION_ID'=>'OTHER'] as $k=>$v)
    check(R::notice([array_replace($row,[$k=>$v])],$f,$p,$t)['receipt_notice_status']==='PENDING_OR_REVIEW','unrelated notice not accepted: '.$k);
check(R::notice([$row,$row],$f,$p,$t)['receipt_notice_status']==='PENDING_OR_REVIEW','duplicate not accepted');
check(R::notice([],$f,$p,$t)['receipt_notice_status']==='PENDING_OR_REVIEW','absence is not sent');
echo "PASS linked fiscal PDF metadata and exact committed receipt notice state\n";
