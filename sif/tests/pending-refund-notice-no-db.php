<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundIncidentNotice as Notice;
require dirname(__DIR__).'/src/autoload.php';
$event=['display_json'=>json_encode(['reference'=>'DEV-001','student'=>'Alumna <b>Prova</b>',
    'course'=>'Música','dni'=>'PRIVATE-DNI','charges'=>['PRIVATE-TOKEN']],JSON_THROW_ON_ERROR),
    'reserved_cents'=>6543,'created_at'=>'2026-12-12 10:00:00','actor_name'=>'Operador',
    'reason'=>'Redsys · <script>test</script>','case_id'=>'11111111-1111-4111-8111-111111111111'];
foreach (['secretaria'=>'secretaria@prisma.cat','gestio'=>'gestio@prisma.cat','suport'=>'suport.informatic@prisma.cat'] as $key=>$to) {
    $message=Notice::render($event+['action_name'=>'incident'],$key);
    if ($message['to']!==$to || str_contains($message['html'],'<script>')
        || str_contains(json_encode($message,JSON_THROW_ON_ERROR),'PRIVATE-')
        || !str_contains($message['text'],'65,43 €')
        || !str_contains($message['html'],'/gestio/devolucions/#cas/'.$event['case_id'])
        || $message['attachments']!==[]) throw new RuntimeException('Unexpected incident message');
}
foreach (['intranet','invalid'] as $target) {
    try { Notice::render($event+['action_name'=>'incident'],$target); throw new RuntimeException('Invalid target accepted'); }
    catch (DomainException) {}
}
foreach ([['reserved_cents'=>'65.43'],['reserved_cents'=>-1],['case_id'=>'../../invalid'],['action_name'=>'unknown']] as $bad) {
    try { Notice::render($bad+($event+['action_name'=>'incident']),'secretaria'); throw new RuntimeException('Invalid facts accepted'); }
    catch (DomainException) {}
}
echo "PASS FAC044 notice\n";
foreach (['PARTIAL'=>'Retorn parcial registrat','COMPLETED'=>'Retorn complet registrat'] as $kind=>$subject) {
    $message=Notice::render($event+['action_name'=>$kind,'cents'=>3500],'resguard');
    if ($message['to']!=='resguard.gestio@formacio.prisma.cat' || !str_contains($message['subject'],$subject)
        || !str_contains($message['subject'],'35,00 €') || str_contains($message['html'],'<script>')
        || !str_contains($message['text'],'confirmació de la projecció WEB') || str_contains($message['text'],'65,43 €')) throw new RuntimeException('Wrong management receipt');
}
