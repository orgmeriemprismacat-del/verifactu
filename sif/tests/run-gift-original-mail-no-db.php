<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

use Prisma\Sif\Service\OriginalPaymentMailTemplate as Template;
use Prisma\Sif\Service\GiftValidityPolicy as Validity;

function checkGiftMail(bool $value,string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$paid=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->modify('-7 days')->format('Y-m-d H:i:s');
$expires=Validity::expiryFromMovement($paid);
$buy=static fn(bool $invoice,bool $resend=false)=>Template::gift(
    'Comprador <prova> & família','Curs d’educació <script>alert(1)</script>',
    '120.00','1234ABC',$paid,$expires,$invoice,$resend,'ABCDEFGH23'
);
$normal=$buy(true);
$separate=$buy(false);
$resend=$buy(false,true);
foreach ([$normal,$separate,$resend] as $mail) {
    checkGiftMail(str_contains($mail['html'],'Comprador &lt;prova&gt; &amp; família'),'buyer name escaped');
    checkGiftMail(!str_contains($mail['html'],'<script>') && str_contains($mail['html'],'&lt;script&gt;'),'course title escaped');
    checkGiftMail(str_contains($mail['text'],'120,00 EUR'),'exact localized amount');
    checkGiftMail(str_contains($mail['html'],'Data de caducitat') && str_contains($mail['text'],'un any des de la compra'),'original validity retained');
    checkGiftMail(str_contains($mail['html'],'Gràcies per haver escollit regalar'),'original thanks retained');
    checkGiftMail(str_contains($mail['text'],'Departament de Formació') && str_contains($mail['html'],'https://www.prisma.cat/avis-legal'),'shared corporate signature');
    checkGiftMail(!str_contains($mail['html'],'/targetes-regal/') && !str_contains($mail['text'],'/targetes-regal/'),'no old public card URL');
    checkGiftMail(!str_contains($mail['subject'],'1234ABC'),'subject without identifiers');
}
checkGiftMail(str_contains($normal['text'],'També t’adjuntem la factura.'),'fiscal PDF only when attached');
checkGiftMail(!str_contains($separate['text'],'canal fiscal autoritzat')&&!str_contains($separate['text'],'t’adjuntem la factura'),'omit fiscal wording when not attached');
checkGiftMail($normal['subject']==='Confirmació de pagament del val regal ABCDEFGH23' && $separate['subject']===$normal['subject'],'original buyer subject');
checkGiftMail($resend['subject']==='Reenviament de la targeta regal','resend subject unchanged');
checkGiftMail(!str_contains($normal['html'],'ABCDEFGH23') && !str_contains($normal['text'],'ABCDEFGH23'),'code stays outside buyer body');
checkGiftMail(!str_contains($resend['text'],'factura')&&str_contains($resend['text'],'vigència originals no han canviat'),'resend commercial only');
$failed=false;
try { Template::gift('Prova','Curs','120.00','1234ABC',$paid,'2099-01-01 00:00:00',false); } catch(Throwable) {$failed=true;}
checkGiftMail($failed,'unsubstantiated expiry rejected');
